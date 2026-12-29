<?php

namespace App\Support\Courier;

use App\Models\CourierLink;
use App\Models\Shipment;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/** Gabungkan label rasmi courier jadi satu PDF, supaya beratus parcel boleh dicetak sekali. */
class LabelPdf
{
    /**
     * @param  Collection<int,Shipment>  $all
     * @param  array<int,string>  $more  PDF daripada marketplace
     * @param  array<int,string>  $bad  order marketplace yang labelnya gagal
     */
    public static function make(Collection $all, array $more = [], array $bad = []): string
    {
        $demo = ! app()->isProduction() && CourierLink::where('demo', true)->exists();
        $files = [];
        foreach ($all->chunk(20) as $part) {
            $files += $demo ? $part->mapWithKeys(fn ($s) => [$s->id => EasyParcelDemo::label($s)])->all() : self::fetch($part);
        }
        $pdf = new Fpdi;
        $pdf->SetAutoPageBreak(false);
        $n = 0;
        foreach ([...$all->map(fn ($s) => [$files[$s->id] ?? '', "#{$s->order->number} ($s->awb)"]), ...array_map(fn ($f) => [$f, 'marketplace'], $more)] as [$file, $name]) {
            try {
                $pages = $pdf->setSourceFile(StreamReader::createByString($file));
                for ($i = 1; $i <= $pages; $i++) {
                    $t = $pdf->importPage($i);
                    $z = $pdf->getTemplateSize($t);
                    $pdf->AddPage($z['orientation'], [$z['width'], $z['height']]);
                    $pdf->useTemplate($t);
                    $n++;
                }
            } catch (\Throwable) {
                $bad[] = $name;
            }
        }
        if (! $n) {
            throw new CourierError(__('The labels could not be opened. Try again in a moment.'));
        }
        if ($bad) {
            // Jangan diam-diam tertinggal: senarai yang gagal dicetak di muka terakhir.
            $pdf->AddPage('P', [105, 148]);
            $pdf->SetMargins(8, 8, 8);
            $pdf->SetXY(8, 10);
            $pdf->SetFont('Helvetica', 'B', 13);
            $pdf->MultiCell(89, 6, self::latin(__('These labels could not be added. Print them again or open them in EasyParcel or the marketplace.')));
            $pdf->SetFont('Helvetica', '', 11);
            $pdf->Ln(3);
            $pdf->MultiCell(89, 5, implode(', ', $bad));
        }

        return $pdf->Output('S');
    }

    /** @return array<int,string> */
    private static function fetch(Collection $part): array
    {
        $ok = $part->filter(fn ($s) => self::trusted((string) $s->label_url));
        $got = Http::pool(fn (Pool $p) => $ok->map(fn ($s) => $p->as((string) $s->id)->withoutRedirecting()->connectTimeout(8)->timeout(25)->get($s->label_url))->all());

        return collect($got)->filter(fn ($r) => $r instanceof Response && $r->successful() && strlen($r->body()) < 5_000_000 && str_starts_with($r->body(), '%PDF'))->map(fn ($r) => $r->body())->all();
    }

    /** Server hanya mengambil fail daripada EasyParcel, bukan sebarang alamat. */
    public static function trusted(string $url): bool
    {
        $u = parse_url($url);
        $h = strtolower($u['host'] ?? '');

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['user']) && ! isset($u['port'])
            && (preg_match('/(^|\.)easyparcel\.(com|my)$/', $h) || (preg_match('/^s3[.-]ap-southeast-1\.amazonaws\.com$/', $h) && preg_match('#^/easyparcel[a-z-]*/#i', $u['path'] ?? '')) || preg_match('/^easyparcel[a-z-]*\.s3[.-]ap-southeast-1\.amazonaws\.com$/', $h));
    }

    private static function latin(string $s): string
    {
        return mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
    }
}
