<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Spreadsheet;
use App\Services\Uniforms\UniformImporter;
use App\Services\Uniforms\UniformSizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Ukuran seragam karyawan: ringkasan untuk pengadaan, daftar + ubah cepat,
 * impor dari Excel "Data Seragam" (pratinjau dulu), ekspor daftar & rekap jumlah.
 */
class UniformController extends Controller
{
    private const SESSION = 'uniform_import';

    public function index(Request $request): View
    {
        $f = $this->filters($request);
        // Distribusi & angka utama mengikuti saringan seksi/cari, tetapi tidak saringan ukuran itu sendiri
        $scope = $this->base($f, withSizeFilters: false);

        $total = (clone $scope)->count();
        $complete = (clone $scope)->whereNotNull('shirt_size')->whereNotNull('pants_size')->count();
        $partial = (clone $scope)->where(fn ($q) => $q->whereNull('shirt_size')->orWhereNull('pants_size'))
            ->where(fn ($q) => $q->whereNotNull('shirt_size')->orWhereNotNull('pants_size'))->count();
        $self = (clone $scope)->where('sizes_source', 'self')->count();
        $selfRecent = (clone $scope)->where('sizes_source', 'self')->where('sizes_updated_at', '>=', now()->subDays(30))->count();

        $shirts = (clone $scope)->whereNotNull('shirt_size')->select('shirt_size', DB::raw('count(*) as n'))->groupBy('shirt_size')->pluck('n', 'shirt_size');
        $pants = (clone $scope)->whereNotNull('pants_size')->select('pants_size', DB::raw('count(*) as n'))->groupBy('pants_size')->pluck('n', 'pants_size');

        $users = $this->base($f)->orderBy('name')->paginate(30)->withQueryString();

        return view('admin.uniforms.index', [
            'f' => $f,
            'users' => $users,
            'stats' => ['total' => $total, 'complete' => $complete, 'partial' => $partial, 'missing' => $total - $complete - $partial, 'self' => $self, 'selfRecent' => $selfRecent],
            'shirtDist' => collect(UniformSizes::SHIRT)->mapWithKeys(fn ($s) => [$s => (int) ($shirts[$s] ?? 0)]),
            'pantsDist' => collect(UniformSizes::pants())->mapWithKeys(fn ($p) => [$p => (int) ($pants[$p] ?? 0)]),
            'departments' => User::where('is_active', true)->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'open' => UniformSizes::isOpen(),
            'settings' => ['open' => Setting::get('uniform_open', '1') === '1', 'deadline' => Setting::get('uniform_deadline'), 'note' => Setting::get('uniform_note')],
            'lastImport' => ActivityLog::where('action', 'uniform.import')->latest()->first(),
        ]);
    }

    /** Ubah cepat dari daftar (JSON) atau dari formulir pengguna (redirect). */
    public function update(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $data = $this->validateSizes($request);
        $changed = UniformSizes::apply($user, $data['shirt_size'], $data['pants_size'], 'admin');

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'changed' => $changed, 'shirt' => $user->shirt_size, 'pants' => $user->pants_size]);
        }

        return back()->with('toast', $changed ? "Ukuran seragam {$user->displayName()} disimpan." : 'Tidak ada perubahan.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'uniform_deadline' => ['nullable', 'date'],
            'uniform_note' => ['nullable', 'string', 'max:160'],
        ], [], ['uniform_deadline' => 'batas waktu', 'uniform_note' => 'catatan']);
        Setting::put([
            'uniform_open' => $request->boolean('uniform_open') ? '1' : '0',
            'uniform_deadline' => $data['uniform_deadline'] ?? null,
            'uniform_note' => $data['uniform_note'] ?? null,
        ]);
        ActivityLog::record('uniform.settings', 'Pembaruan ukuran seragam oleh karyawan '.($request->boolean('uniform_open') ? 'dibuka' : 'ditutup'));

        return back()->with('toast', $request->boolean('uniform_open') ? 'Karyawan bisa memperbarui ukuran seragam.' : 'Pembaruan ukuran oleh karyawan ditutup.');
    }

    /** Langkah 1: unggah → baca → simpan hasil baca di sesi → pratinjau. */
    public function import(Request $request, UniformImporter $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240']], [
            'file.mimes' => 'Gunakan file Excel (.xlsx) atau CSV.',
        ], ['file' => 'file']);
        $file = $request->file('file');

        try {
            $entries = $importer->parse($file->getRealPath(), $file->getClientOriginalExtension() ?: 'xlsx');
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'File tidak bisa dibaca. Pastikan formatnya .xlsx (bukan .xls lama) lalu coba lagi.']);
        }
        $request->session()->put(self::SESSION, ['name' => $file->getClientOriginalName(), 'at' => now()->toIso8601String(), 'entries' => $entries]);

        return redirect()->route('admin.uniforms.preview');
    }

    /** Langkah 2: pratinjau perubahan sebelum diterapkan. */
    public function preview(Request $request, UniformImporter $importer): View|RedirectResponse
    {
        $stash = $request->session()->get(self::SESSION);
        if (! $stash) {
            return redirect()->route('admin.uniforms.index')->with('toast', 'Unggah file Data Seragam dulu.');
        }
        $keepSelf = $request->query('timpa') !== '1';

        return view('admin.uniforms.preview', [
            'plan' => $importer->plan($stash['entries'], $keepSelf),
            'file' => $stash['name'],
            'keepSelf' => $keepSelf,
        ]);
    }

    /** Langkah 3: terapkan. */
    public function apply(Request $request, UniformImporter $importer): RedirectResponse
    {
        $stash = $request->session()->pull(self::SESSION);
        if (! $stash) {
            return redirect()->route('admin.uniforms.index')->with('toast', 'Sesi impor sudah habis. Unggah ulang filenya.');
        }
        $n = $importer->apply($importer->plan($stash['entries'], ! $request->boolean('overwrite_self')), $stash['name']);

        return redirect()->route('admin.uniforms.index')->with('toast', $n ? "{$n} ukuran seragam diperbarui dari {$stash['name']}." : 'Tidak ada ukuran yang berubah.');
    }

    public function cancelImport(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('admin.uniforms.index');
    }

    /** Daftar per karyawan (mengikuti saringan). */
    public function export(Request $request): BinaryFileResponse
    {
        return $this->download($request, recap: false);
    }

    /** Rekap jumlah per ukuran per seksi — bahan pemesanan ke vendor. */
    public function recap(Request $request): BinaryFileResponse
    {
        return $this->download($request, recap: true);
    }

    private function download(Request $request, bool $recap): BinaryFileResponse
    {
        $f = $this->filters($request);
        $path = storage_path('app/private/seragam-'.Str::random(6).'.xlsx');
        @mkdir(dirname($path), 0775, true);

        if ($recap) {
            $people = $this->base($f, withSizeFilters: false)->get(['department', 'shirt_size', 'pants_size']);
            $bySection = $people->groupBy(fn ($u) => $u->department ?: 'Tanpa seksi')->sortKeys();
            $pantsUsed = collect(UniformSizes::pants())->filter(fn ($p) => $people->contains('pants_size', $p))->values();

            $rows = [array_merge(['UKURAN BAJU — SEKSI'], UniformSizes::SHIRT, ['Belum diisi', 'Total'])];
            foreach ($bySection->put('SEMUA SEKSI', $people) as $section => $g) {
                $rows[] = array_merge([$section], array_map(fn ($s) => $g->where('shirt_size', $s)->count() ?: '', UniformSizes::SHIRT), [$g->whereNull('shirt_size')->count() ?: '', $g->count()]);
            }
            $rows[] = [];
            $rows[] = array_merge(['UKURAN CELANA (inci) — SEKSI'], $pantsUsed->all(), ['Belum diisi', 'Total']);
            foreach ($bySection as $section => $g) {
                $rows[] = array_merge([$section], $pantsUsed->map(fn ($p) => $g->where('pants_size', $p)->count() ?: '')->all(), [$g->whereNull('pants_size')->count() ?: '', $g->count()]);
            }
            Spreadsheet::writeXlsx($path, $rows, 'Rekap ukuran', array_merge([30], array_fill(0, max(count(UniformSizes::SHIRT), $pantsUsed->count()) + 2, 8)));
            $name = 'Rekap ukuran seragam '.now()->format('Ymd').'.xlsx';
        } else {
            $rows = [['NRP', 'NAMA', 'SEKSI', 'JABATAN', 'UKURAN BAJU', 'UKURAN CELANA', 'SUMBER', 'DIPERBARUI']];
            foreach ($this->base($f)->orderBy('department')->orderBy('name')->get() as $u) {
                $rows[] = [$u->nrp, $u->name, $u->department, $u->position, $u->shirt_size, $u->pants_size,
                    UniformSizes::SOURCES[$u->sizes_source] ?? '', $u->sizes_updated_at?->format('d/m/Y H:i')];
            }
            Spreadsheet::writeXlsx($path, $rows, 'Ukuran seragam', [12, 32, 22, 24, 12, 14, 20, 16]);
            $name = 'Ukuran seragam karyawan '.now()->format('Ymd').'.xlsx';
        }

        return response()->download($path, $name)->deleteFileAfterSend();
    }

    /* ------------------------------------------------------------------ */

    private function validateSizes(Request $request): array
    {
        return $request->validate([
            'shirt_size' => ['nullable', Rule::in(UniformSizes::SHIRT)],
            'pants_size' => ['nullable', 'integer', 'between:'.UniformSizes::PANTS_MIN.','.UniformSizes::PANTS_MAX],
        ], [], ['shirt_size' => 'ukuran baju', 'pants_size' => 'ukuran celana']) + ['shirt_size' => null, 'pants_size' => null];
    }

    private function filters(Request $request): array
    {
        $status = (string) $request->query('status');

        return [
            'q' => mb_substr(trim((string) $request->query('q')), 0, 60),
            'department' => (string) $request->query('department'),
            'status' => in_array($status, ['lengkap', 'belum', 'sebagian'], true) ? $status : '',
            'shirt' => in_array($request->query('baju'), UniformSizes::SHIRT, true) ? $request->query('baju') : '',
            'pants' => ($p = UniformSizes::pantsSize($request->query('celana'))) ? $p : null,
            'source' => array_key_exists((string) $request->query('sumber'), UniformSizes::SOURCES) ? (string) $request->query('sumber') : '',
        ];
    }

    private function base(array $f, bool $withSizeFilters = true): Builder
    {
        $q = User::query()->where('is_active', true);
        if ($f['q'] !== '') {
            $compact = str_replace(' ', '', $f['q']);
            $like = '%'.addcslashes(mb_strtoupper($f['q']), '%_\\').'%';
            $q->where(fn ($w) => $w->where('nrp', 'like', '%'.addcslashes(mb_strtoupper($compact), '%_\\').'%')->orWhere('name', 'like', $like)->orWhere('position', 'like', $like));
        }
        if ($f['department'] === '-') {
            $q->whereNull('department');
        } elseif ($f['department'] !== '') {
            $q->where('department', $f['department']);
        }
        if ($withSizeFilters) {
            match ($f['status']) {
                'lengkap' => $q->whereNotNull('shirt_size')->whereNotNull('pants_size'),
                'belum' => $q->whereNull('shirt_size')->whereNull('pants_size'),
                'sebagian' => $q->where(fn ($w) => $w->whereNull('shirt_size')->orWhereNull('pants_size'))->where(fn ($w) => $w->whereNotNull('shirt_size')->orWhereNotNull('pants_size')),
                default => null,
            };
            $q->when($f['shirt'], fn ($w, $s) => $w->where('shirt_size', $s))
                ->when($f['pants'], fn ($w, $p) => $w->where('pants_size', $p))
                ->when($f['source'], fn ($w, $s) => $w->where('sizes_source', $s));
        }

        return $q;
    }
}
