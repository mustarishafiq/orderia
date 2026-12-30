<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReadOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriteOptions;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** Baca dan tulis fail Excel. Fail dari luar tak dipercayai, jadi saiz sebenar disemak sebelum dibuka. */
class Sheet
{
    public const MAX_ROWS = 5000;

    private const MAX_COLS = 60;

    /** Saiz selepas dibuka. Fail zip kecil boleh mengembang jadi bergigabait. */
    private const MAX_BYTES = 80 * 1024 * 1024;

    /** @return array<int,array<int,string>> nombor baris Excel => sel */
    public static function read(UploadedFile $f): array
    {
        $head = (string) file_get_contents($f->getRealPath(), false, null, 0, 4);
        try {
            $rows = str_starts_with($head, "PK\x03\x04") ? self::xlsx($f->getRealPath()) : self::csv($f->getRealPath(), $head);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            self::no(__('This file cannot be read. Open it in Excel, save it again as .xlsx, then try once more.'));
        }
        if (count($rows) < 2) {
            self::no(__('There are no rows in this file. The first row must hold the column names.'));
        }

        return $rows;
    }

    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->numFiles > 2000 || $zip->locateName('xl/workbook.xml') === false) {
            self::no(__('This is not an Excel file. Save it as .xlsx or .csv first.'));
        }
        // Saiz yang ditulis dalam zip boleh ditipu, jadi buka dan kira betul-betul.
        for ($i = 0, $sum = 0; $i < $zip->numFiles; $i++) {
            if (! ($s = $zip->getStreamIndex($i))) {
                self::no(__('This file is locked or damaged. Remove the password and save it again.'));
            }
            while (! feof($s) && ($part = fread($s, 1 << 20)) !== false) {
                if (($sum += strlen($part)) > self::MAX_BYTES) {
                    self::no(__('This file is too big. Split it into smaller files.'));
                }
                if ($part === '') {
                    break;
                }
            }
            fclose($s);
        }
        $zip->close();

        $o = new ReadOptions;
        $o->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $r = new Reader($o);
        $r->open($path);
        $rows = [];
        try {
            foreach ($r->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }
                $blank = 0;
                foreach ($sheet->getRowIterator() as $n => $row) {
                    $c = self::trim(array_map(self::text(...), array_slice($row->getCells(), 0, self::MAX_COLS)));
                    if (! $c) {
                        // Ada fail yang diwarnakan sampai baris terakhir Excel walaupun kosong.
                        if (++$blank > 20000) {
                            break;
                        }

                        continue;
                    }
                    $blank = 0;
                    $rows[$n] = $c;
                    self::full($rows);
                }
                break;
            }
        } finally {
            $r->close();
        }

        return $rows;
    }

    private static function csv(string $path, string $head): array
    {
        $t = (string) file_get_contents($path);
        if (str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF")) {
            $t = mb_convert_encoding(substr($t, 2), 'UTF-8', $head[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }
        if (str_contains($t, "\0")) {
            self::no(__('This is not an Excel file. Save it as .xlsx or .csv first.'));
        }
        $t = preg_replace('/^\xEF\xBB\xBF/', '', $t);
        $t = mb_check_encoding($t, 'UTF-8') ? $t : mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        $first = strtok($t, "\r\n") ?: '';
        $by = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
        $f = fopen('php://temp', 'r+');
        fwrite($f, str_replace(["\r\n", "\r"], "\n", $t));
        rewind($f);
        $rows = [];
        for ($n = 1; ($c = fgetcsv($f, null, $by, '"', '')) !== false; $n++) {
            // Eksport kita sendiri letak ' di depan teks yang nampak macam formula.
            $c = self::trim(array_map(fn ($v) => self::clean(preg_replace("/^'(?=[=+\-@])/", '', (string) $v)), array_slice($c, 0, self::MAX_COLS)));
            if ($c) {
                $rows[$n] = $c;
                self::full($rows);
            }
        }

        return $rows;
    }

    private static function text(Cell $c): string
    {
        // Teks yang bermula dengan = turut sampai sebagai formula, tanpa jawapan.
        $v = $c instanceof FormulaCell ? ($c->getComputedValue() ?? $c->getValue()) : ($c instanceof ErrorCell ? '#ERROR' : $c->getValue());

        return self::clean(match (true) {
            $v instanceof DateTimeInterface => $v->format('d/m/Y'),
            $v instanceof \DateInterval => $v->format('%H:%I'),
            is_bool($v) => $v ? '1' : '0',
            // Nombor telefon dan barcode dalam Excel ialah nombor. Jangan jadi 6.01E+10.
            is_float($v) => fmod($v, 1.0) === 0.0 && abs($v) < 1e15 ? sprintf('%.0f', $v) : rtrim(rtrim(sprintf('%.6F', $v), '0'), '.'),
            default => (string) $v,
        });
    }

    private static function clean(string $v): string
    {
        $v = trim(preg_replace('/[\p{Cc}\p{Zs}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]+/u', ' ', $v) ?? '');

        return Str::limit(preg_match('/^#(N\/A|REF!|VALUE!|DIV\/0!|NAME\?|NUM!|NULL!)$/', $v) ? '#ERROR' : $v, 1000, '');
    }

    private static function trim(array $c): array
    {
        while ($c && end($c) === '') {
            array_pop($c);
        }

        return array_values($c);
    }

    private static function full(array $rows): void
    {
        if (count($rows) > self::MAX_ROWS + 1) {
            self::no(__('One file can hold up to :n rows. Split it into smaller files.', ['n' => number_format(self::MAX_ROWS)]));
        }
    }

    private static function no(string $why): never
    {
        throw ValidationException::withMessages(['file' => $why]);
    }

    /** Excel hanya boleh menampung 1,048,576 baris dalam satu helaian. */
    public const SPLIT = 1000000;

    /**
     * @param  array<string,array{0:array<int,string>,1:iterable,2:array<int,int>}>  $sheets  nama helaian => [tajuk, baris, lebar]
     * @param  callable|null  $tick  dipanggil setiap beberapa ribu baris untuk kerja yang lama
     * @return int bilangan baris yang ditulis. Bila $tick diberi, helaian yang tak ada baris ditinggalkan
     */
    public static function write(string $path, array $sheets, ?callable $tick = null, ?string $tmp = null): int
    {
        $o = new WriteOptions;
        $o->SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY = false;
        $tmp && $o->setTempFolder($tmp);
        $w = new Writer($o);
        $w->openToFile($path);
        $top = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('0A7D72');
        $day = (new Style)->setFormat('dd/mm/yyyy');
        $time = (new Style)->setFormat('dd/mm/yyyy hh:mm');
        $cell = fn ($v) => match (true) {
            is_int($v), is_float($v) => new NumericCell($v, null),
            $v instanceof DateTimeInterface => new DateTimeCell($v, $v->format('His') === '000000' ? $day : $time),
            // Teks sentiasa jadi teks. Kalau tak, teks yang bermula dengan = akan jadi formula.
            default => new StringCell(self::safe((string) $v), null),
        };
        $used = $sum = 0;
        foreach ($sheets as $title => [$head, $rows, $wide]) {
            $open = function (int $part) use ($w, &$used, $title, $head, $wide, $top) {
                $s = $used++ ? $w->addNewSheetAndMakeItCurrent() : $w->getCurrentSheet();
                $s->setName(Str::limit(preg_replace('/[\\\\\/?*:\[\]]/', ' ', $title), 27, '').($part > 1 ? " $part" : ''));
                foreach ($wide as $i => $n) {
                    $s->setColumnWidth($n, $i + 1);
                }
                $w->addRow(new Row(array_map(fn ($v) => new StringCell($v, null), $head), $top));
            };
            $tick || $open(1);
            $n = 0;
            foreach ($rows as $row) {
                if ($n % self::SPLIT === 0 && ($n || $tick)) {
                    $open(intdiv($n, self::SPLIT) + 1);
                }
                $w->addRow(new Row(array_map($cell, array_values($row))));
                ++$n % 5000 === 0 && $tick && $tick();
            }
            $sum += $n;
        }
        $w->close();

        return $sum;
    }

    /** Aksara kawalan merosakkan fail Excel, dan satu sel hanya boleh menampung 32,767 huruf. */
    private static function safe(string $v): string
    {
        if (strlen($v) <= 32000 && ! preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/', $v) && preg_match('//u', $v)) {
            return $v;
        }

        return mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', mb_scrub($v)) ?? '', 0, 32000);
    }

    public static function send(string $name, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'orderia');
        self::write($path, $sheets);

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }
}
