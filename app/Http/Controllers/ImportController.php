<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Import;
use App\Models\MarketShop;
use App\Models\PastOrder;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Warehouse;
use App\Support\AutoDesk;
use App\Support\ImportDesk;
use App\Support\MoveDesk;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImportController extends Controller
{
    /** Produk dan data sistem lama untuk admin sahaja. */
    private static function kinds(): array
    {
        return Gate::check('admin') ? Import::kinds() : array_intersect_key(Import::kinds(), ['orders' => 1]);
    }

    /** Had 5 MB, atau kurang kalau PHP di server ditetapkan lebih kecil. */
    private static function limit(): int
    {
        return (int) min(5 << 20, UploadedFile::getMaxFilesize());
    }

    private static function mine(Import $i): Import
    {
        abort_unless(isset(self::kinds()[$i->kind]), 404);

        return $i;
    }

    public function index(Request $r)
    {
        $kinds = self::kinds();
        $kind = is_string($r->input('kind')) && isset($kinds[$r->input('kind')]) ? $r->input('kind') : 'orders';

        return view('import.index', ['kind' => $kind, 'kinds' => $kinds, 'fields' => ImportDesk::fields($kind), 'max' => ImportDesk::MAX[$kind],
            'past' => Import::with('user')->whereIn('kind', array_keys($kinds))->latest('id')->limit(8)->get()]);
    }

    /** Fail contoh. Untuk produk, boleh juga dapat fail yang dah berisi produk sekarang. */
    public function template(Request $r, string $kind)
    {
        abort_unless(isset(self::kinds()[$kind]), 404);
        $f = ImportDesk::fields($kind);
        $head = array_column($f, 0);
        $wide = array_column($f, 2);
        $title = Import::kinds()[$kind];
        if ($kind === 'products' && $r->boolean('full')) {
            $rm = fn (int $sen) => $sen / 100;
            $w = Warehouse::here($r)->id ?? Warehouse::main()->id;
            $rows = Product::where('active', true)->with('stocks')->orderBy('name')->orderBy('variant')->lazy(500)->map(fn ($p) => [$p->sku, $p->name, (string) $p->variant, $rm($p->price), $p->bundle ? '' : $rm($p->cost), $p->bundle ? '' : ($p->stocks->firstWhere('warehouse_id', $w)->on_hand ?? 0), $p->low_at, $p->grams ?: '', (string) $p->barcode, (string) $p->shelfAt($w)]);

            return Sheet::send('orderia-'.Str::slug($title).'-'.today()->toDateString().'.xlsx', [$title => [$head, $rows, $wide]]);
        }
        $n = count(reset($f)[3]);

        return Sheet::send('orderia-'.Str::slug($title).'.xlsx', [
            $title => [$head, [], $wide],
            __('Example') => [$head, array_map(fn ($i) => array_map(fn ($x) => $x[3][$i], $f), range(0, $n - 1)), $wide],
            __('Guide') => [[__('Column'), __('Required'), __('What to fill in')], array_map(fn ($x) => [$x[0], $x[1] ? __('Yes') : __('No'), $x[4]], $f), [28, 12, 70]],
        ]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(self::kinds()))], 'file' => ['required', 'file', 'max:'.intdiv(self::limit(), 1024), 'extensions:xlsx,csv,txt']],
            ['file.required' => __('Choose a file first.'), 'file.max' => __('The file can be up to :n MB.', ['n' => intdiv(self::limit(), 1 << 20)]), 'file.uploaded' => __('The file can be up to :n MB.', ['n' => intdiv(self::limit(), 1 << 20)]), 'file.extensions' => __('This is not an Excel file. Save it as .xlsx or .csv first.')]);
        set_time_limit(120);
        [$sheet, $map] = ImportDesk::open($d['kind'], Sheet::read($r->file('file')));
        if (! $sheet['rows']) {
            throw ValidationException::withMessages(['file' => __('There are no rows in this file. The first row must hold the column names.')]);
        }
        Import::tidy();
        $opts = self::opts($r, $d['kind']);
        if ($d['kind'] === 'past') {
            $opts['date'] = MoveDesk::order(array_map(fn ($c) => $c[$map['date'] ?? -1] ?? '', $sheet['rows']));
        }
        $i = Import::create(['user_id' => $r->user()->id, 'kind' => $d['kind'], 'name' => Str::limit(Str::squish(basename($r->file('file')->getClientOriginalName())), 146), 'map' => $map, 'opts' => $opts, 'total' => count($sheet['rows'])]);
        $i->keep($sheet);

        return redirect()->route('import.show', $i);
    }

    public function show(Request $r, Import $import)
    {
        self::mine($import);
        if ($import->status === 'done') {
            return view('import.done', ['i' => $import, 'sheet' => $import->hasProblems() ? $import->sheet() : null]);
        }
        $sheet = $import->sheet() ?? abort(404);
        $miss = ImportDesk::missing($import);
        $all = collect($miss ? [] : ImportDesk::check($import, $sheet, $r->user()));
        $n = $all->countBy('state')->all() + ['new' => 0, 'change' => 0, 'same' => 0, 'bad' => 0];
        $see = is_string($r->input('see')) && ($n[$r->input('see')] ?? 0) ? $r->input('see') : ($n['bad'] && $r->input('see') !== 'all' ? 'bad' : 'all');
        $rows = $see === 'all' ? $all->sortBy(fn ($x) => $x['state'] !== 'bad')->values() : $all->where('state', $see)->values();
        $page = min(max(1, $r->integer('page', 1)), max(1, (int) ceil($rows->count() / 25)));

        return view('import.show', ['i' => $import, 'sheet' => $sheet, 'fields' => ImportDesk::fields($import->kind), 'miss' => $miss, 'n' => $n, 'see' => $see, 'over' => ImportDesk::MAX[$import->kind] < $n['new'] + $n['change'] ? ImportDesk::MAX[$import->kind] : 0,
            'rm' => $all->where('state', 'new')->sum('rm'), 'couriers' => $r->user()->team->couriers(), 'sellers' => Seller::choices(), 'auto' => AutoDesk::rules($r->user()->team)->isNotEmpty() || ($import->opts['courier'] ?? null) === 'auto', 'channels' => array_filter(config('orderia.channels'), fn ($c) => $c['manual']), 'gudang' => $import->kind === 'products' ? Warehouse::choices() : collect(),
            'dua' => $import->kind === 'past' && isset($import->map['date']) && MoveDesk::twoWays(array_map(fn ($c) => $c[$import->map['date']] ?? '', $sheet['rows'])),
            'orang' => $import->kind === 'past' ? ['new' => $all->where('state', 'new')->where('link', false)->pluck('data.row.phone')->unique()->count(), 'none' => $all->where('state', 'new')->whereNull('link')->count()] : null,
            'rows' => new LengthAwarePaginator($rows->forPage($page, 25), $rows->count(), 25, $page, ['path' => $r->url(), 'query' => ['see' => $see]])]);
    }

    /** Tukar padanan lajur atau pilihan, kemudian semak semula. */
    public function update(Request $r, Import $import)
    {
        self::mine($import);
        abort_unless($import->status === 'draft', 404);
        if ($r->has('map')) {
            $d = $r->validate(['map' => 'array', 'map.*' => 'nullable|integer|min:0|max:59'])['map'];
            $d = array_map('intval', array_filter(array_intersect_key($d, ImportDesk::fields($import->kind)), fn ($v) => $v !== null));
            if (count($d) !== count(array_unique($d))) {
                throw ValidationException::withMessages(['map' => __('One Excel column can only be used once.')]);
            }
            $import->map = $d;
        }
        if ($r->has('opts')) {
            $import->opts = self::opts($r, $import->kind);
        }
        $import->save();

        return redirect()->route('import.show', $import);
    }

    public function run(Request $r, Import $import)
    {
        self::mine($import);
        if ($import->status !== 'done') {
            if (ImportDesk::missing($import)) {
                return back();
            }
            set_time_limit(600);
            // Tutup tab di tengah jalan tak patut memotong kerja separuh.
            ignore_user_abort(true);
            ImportDesk::run($import, $r->user());
        }

        return redirect()->route('import.show', $import);
    }

    public function problems(Import $import)
    {
        abort_unless(self::mine($import)->status === 'done' && $import->hasProblems(), 404);
        $s = $import->sheet();
        $wide = count($s['head']);
        $rows = [];
        foreach ($s['rows'] as $n => $c) {
            $rows[] = [...array_pad($c, $wide, ''), $s['why'][$n] ?? ''];
        }

        return Sheet::send('orderia-'.Str::slug(__('Problems')).'-'.$import->id.'.xlsx', [__('Problems') => [[...$s['head'], __('Problem')], $rows, [...array_fill(0, $wide, 18), 60]]]);
    }

    public function destroy(Import $import)
    {
        self::mine($import);
        abort_unless($import->status === 'draft', 404);
        $import->drop();
        $import->delete();

        return redirect()->route('import', ['kind' => $import->kind])->with('ok', __('The file was removed. Nothing was imported.'));
    }

    /** Tarik balik data sistem lama yang tersalah masuk. */
    public function undo(Import $import)
    {
        abort_unless(self::mine($import)->canUndo(), 404);
        set_time_limit(300);
        $n = MoveDesk::undo($import);

        return back()->with('ok', $import->kind === 'past' ? trans_choice(':n old order removed.|:n old orders removed.', $n['orders'], ['n' => number_format($n['orders'])]) : trans_choice(':n customer removed.|:n customers removed.', $n['customers'], ['n' => number_format($n['customers'])]));
    }

    /** Tiga langkah untuk kedai yang datang daripada sistem lain. */
    public function move()
    {
        $last = Import::whereIn('kind', ['products', ...ImportDesk::MOVES])->where('status', 'done')->whereNull('undone_at')->selectRaw('kind, max(done_at) as at')->groupBy('kind')->pluck('at', 'kind');
        $past = PastOrder::toBase()->selectRaw('count(*) as n, min(placed_at) as a, max(placed_at) as b')->first();

        return view('import.move', ['last' => $last, 'n' => ['products' => Product::count(), 'customers' => Customer::count(), 'past' => (int) $past->n], 'past' => $past, 'market' => MarketShop::open()->exists()]);
    }

    private static function opts(Request $r, string $kind): array
    {
        if ($kind === 'products') {
            return ['stock' => $r->boolean('opts.stock'), 'warehouse' => Warehouse::choices()[$r->integer('opts.warehouse') ?: $r->user()->warehouse_id]->id ?? null];
        }
        if ($kind === 'customers') {
            return ['replace' => $r->boolean('opts.replace')];
        }
        if ($kind === 'past') {
            return ['date' => $r->input('opts.date') === 'mdy' ? 'mdy' : 'dmy', 'channel' => isset(config('orderia.channels')[$r->string('opts.channel')->value()]) ? $r->string('opts.channel')->value() : null];
        }
        $couriers = $r->user()->team->couriers();
        $pick = fn (string $k, array $ok) => in_array($r->input("opts.$k"), $ok, true) ? $r->input("opts.$k") : $ok[0];

        return ['channel' => $pick('channel', array_keys(array_filter(config('orderia.channels'), fn ($c) => $c['manual']))), 'courier' => $pick('courier', [...(AutoDesk::rules($r->user()->team)->isNotEmpty() ? ['auto'] : []), ...array_keys($couriers)]), 'pay' => $pick('pay', ['cod', 'bank', 'paid']),
            'seller' => ($r->has('opts') ? Seller::choices()[$r->integer('opts.seller')] ?? null : Seller::mine($r->user()))?->id,
            'notify' => $r->boolean('opts.notify'), 'again' => $r->boolean('opts.again')];
    }
}
