<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rekap absensi. Saringan berlaku langsung tanpa tombol (liveFilter di app.js memuat ulang
 * bagian hasil), jadi semua angka dihitung dengan agregat SQL — tetap cepat walau rentangnya setahun.
 */
class AttendanceRecapController extends Controller
{
    /** Pilihan cepat rentang tanggal: [label, dari, sampai]. */
    public static function presets(): array
    {
        $today = now()->startOfDay();

        return [
            'hari-ini' => ['Hari ini', $today->copy(), $today->copy()],
            '7-hari' => ['7 hari', $today->copy()->subDays(6), $today->copy()],
            'bulan-ini' => ['Bulan ini', $today->copy()->startOfMonth(), $today->copy()],
            'bulan-lalu' => ['Bulan lalu', $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            '90-hari' => ['90 hari', $today->copy()->subDays(89), $today->copy()],
            'tahun-ini' => ['Tahun ini', $today->copy()->startOfYear(), $today->copy()],
        ];
    }

    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $days = (int) $from->diffInDays($to) + 1;
        $user = $request->user();

        $totals = $this->totals($this->aggregate($request, $from, $to));
        // Periode pembanding: panjang sama, tepat sebelum periode ini
        $prevTo = $from->copy()->subDay()->endOfDay();
        $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();
        $previous = $this->totals($this->aggregate($request, $prevFrom, $prevTo));

        $countSessions = fn (Carbon $a, Carbon $b) => AttendanceSession::visibleTo($user)->whereBetween('starts_at', [$a, $b])
            ->when($request->query('type'), fn ($q, $t) => $q->where('attendance_type_id', $t))->count();
        $sessions = $countSessions($from, $to);
        $previous['sessions'] = $countSessions($prevFrom, $prevTo);

        // Grafik: per hari (≤ 62 hari), per minggu (≤ 1 tahun), lebih panjang per bulan
        $perDay = $this->aggregate($request, $from, $to)
            ->selectRaw('date(s.starts_at) as d, count(*) as total, sum(case when attendance_records.is_late = 1 then 1 else 0 end) as late, sum(case when attendance_records.fatigue = ? then 1 else 0 end) as risk', ['risk'])
            ->groupByRaw('date(s.starts_at)')->get()->keyBy(fn ($r) => substr((string) $r->d, 0, 10));
        $bucket = $days <= 62 ? 'day' : ($days <= 366 ? 'week' : 'month');
        $series = $this->series($from, $to, $bucket, $perDay);

        $types = AttendanceType::orderBy('sort_order')->get();
        $byType = $this->aggregate($request, $from, $to)
            ->selectRaw('s.attendance_type_id as type_id, count(*) as total, count(distinct attendance_records.nrp) as people, sum(case when attendance_records.is_late = 1 then 1 else 0 end) as late, sum(case when attendance_records.fatigue = ? then 1 else 0 end) as risk, count(distinct s.id) as sessions', ['risk'])
            ->groupBy('s.attendance_type_id')->get()
            ->map(fn ($r) => ['type' => $types->firstWhere('id', $r->type_id), 'total' => (int) $r->total, 'people' => (int) $r->people, 'late' => (int) $r->late, 'risk' => (int) $r->risk, 'sessions' => (int) $r->sessions])
            ->filter(fn ($r) => $r['type'])->sortByDesc('total')->values();

        $sections = $this->aggregate($request, $from, $to)
            ->selectRaw("coalesce(attendance_records.department, '') as name, count(*) as total, count(distinct attendance_records.nrp) as people, sum(case when attendance_records.is_late = 1 then 1 else 0 end) as late, sum(case when attendance_records.fatigue = 'coaching' then 1 else 0 end) as coaching, sum(case when attendance_records.fatigue = 'risk' then 1 else 0 end) as risk")
            ->groupByRaw("coalesce(attendance_records.department, '')")->orderByDesc('total')->get()
            ->map(fn ($r) => ['name' => $r->name ?: 'Tanpa seksi', 'total' => (int) $r->total, 'people' => (int) $r->people, 'late' => (int) $r->late, 'coaching' => (int) $r->coaching, 'risk' => (int) $r->risk]);

        $speakers = $this->aggregate($request, $from, $to)->where('attendance_records.role', 'pemateri')
            ->selectRaw('attendance_records.nrp, max(attendance_records.name) as name, count(*) as total')
            ->groupBy('attendance_records.nrp')->orderByDesc('total')->limit(5)->get();

        // Perlu perhatian: orang yang berulang kali fatigue risk / terlambat pada periode ini
        $watch = $this->aggregate($request, $from, $to)
            ->selectRaw("attendance_records.nrp, max(attendance_records.name) as name, max(attendance_records.department) as department, sum(case when attendance_records.fatigue = 'risk' then 1 else 0 end) as risk, sum(case when attendance_records.is_late = 1 then 1 else 0 end) as late")
            ->groupBy('attendance_records.nrp')
            ->havingRaw("sum(case when attendance_records.fatigue = 'risk' then 1 else 0 end) >= 2 or sum(case when attendance_records.is_late = 1 then 1 else 0 end) >= 3")
            ->orderByRaw("sum(case when attendance_records.fatigue = 'risk' then 1 else 0 end) desc")->limit(6)->get();

        $records = $this->listQuery($request, $from, $to)->with('session.type', 'location')
            ->orderByDesc('checked_in_at')->paginate(30)->withQueryString();

        return view('admin.attendance.recap', [
            'from' => $from, 'to' => $to, 'days' => $days,
            'presets' => collect(self::presets())->map(fn ($p) => ['label' => $p[0], 'from' => $p[1]->toDateString(), 'to' => $p[2]->toDateString()]),
            'prevFrom' => $prevFrom, 'prevTo' => $prevTo,
            'types' => $types,
            'locations' => AttendanceLocation::orderBy('name')->get(['id', 'name']),
            'departments' => AttendanceRecord::whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'stats' => $totals + ['sessions' => $sessions],
            'previous' => $previous,
            'series' => $series, 'bucket' => $bucket,
            'byType' => $byType,
            'sections' => $sections,
            'speakers' => $speakers,
            'watch' => $watch,
            'records' => $records,
            'active' => $this->activeFilters($request, $types),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        [$from, $to] = $this->range($request);
        $path = AttendanceExport::write($this->listQuery($request, $from, $to)->with('session.type', 'location')->orderBy('checked_in_at')->get(), 'Rekap');

        return response()->download($path, 'rekap-absensi-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx')->deleteFileAfterSend();
    }

    /** @return array{0:Carbon,1:Carbon} */
    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $request->query('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->startOfMonth();
        $to = $request->query('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /** Sesi yang boleh dilihat pengguna pada rentang ini (subquery id). */
    private function sessionIds(Request $request, Carbon $from, Carbon $to)
    {
        return AttendanceSession::visibleTo($request->user())
            ->whereBetween('starts_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->query('type'), fn ($q, $t) => $q->where('attendance_type_id', $t))
            ->select('id');
    }

    /** Saringan per kehadiran (kolom diberi nama tabel agar aman dipakai bersama join). */
    private function applyFilters(Builder $q, Request $request): Builder
    {
        $t = 'attendance_records.';

        return $q
            ->when($request->query('department'), fn ($q, $d) => $d === '-' ? $q->whereNull($t.'department') : $q->where($t.'department', $d))
            ->when($request->query('fatigue'), fn ($q, $f) => $q->where($t.'fatigue', $f))
            ->when($request->query('late') === '1', fn ($q) => $q->where($t.'is_late', true))
            ->when($request->query('geo') === 'unverified', fn ($q) => $q->where($t.'geo_status', 'unverified'))
            ->when($request->query('area'), fn ($q, $a) => $q->where($t.'attendance_location_id', $a))
            ->when($request->query('role') === 'pemateri', fn ($q) => $q->where($t.'role', 'pemateri'))
            ->when(trim((string) $request->query('q')), function ($q, $s) use ($t) {
                // NRP boleh diketik berspasi ("KT 16026"); nama disimpan huruf besar
                $s = mb_strtoupper($s);
                $nrp = '%'.str_replace(' ', '', $s).'%';

                return $q->where(fn ($w) => $w->where($t.'nrp', 'like', $nrp)->orWhere($t.'name', 'like', '%'.$s.'%'));
            });
    }

    /** Daftar kehadiran (model utuh untuk tabel detail & ekspor). */
    private function listQuery(Request $request, Carbon $from, Carbon $to): Builder
    {
        return $this->applyFilters(AttendanceRecord::query()->whereIn('attendance_records.attendance_session_id', $this->sessionIds($request, $from, $to)), $request);
    }

    /** Dasar agregat: kehadiran + sesi (untuk tanggal & jenis kegiatan). */
    private function aggregate(Request $request, Carbon $from, Carbon $to): Builder
    {
        return $this->applyFilters(
            AttendanceRecord::query()
                ->join('attendance_sessions as s', 's.id', '=', 'attendance_records.attendance_session_id')
                ->whereIn('attendance_records.attendance_session_id', $this->sessionIds($request, $from, $to)),
            $request,
        );
    }

    private function totals(Builder $q): array
    {
        $r = $q->selectRaw("count(*) as total, count(distinct attendance_records.nrp) as people,
            sum(case when attendance_records.is_late = 1 then 1 else 0 end) as late,
            sum(case when attendance_records.fatigue = 'fit' then 1 else 0 end) as fit,
            sum(case when attendance_records.fatigue = 'coaching' then 1 else 0 end) as coaching,
            sum(case when attendance_records.fatigue = 'risk' then 1 else 0 end) as risk,
            sum(case when attendance_records.role = 'pemateri' then 1 else 0 end) as speaker,
            sum(case when attendance_records.geo_status = 'unverified' then 1 else 0 end) as unverified")->toBase()->first();

        return collect((array) $r)->map(fn ($v) => (int) $v)->all();
    }

    /** Deret grafik dengan isian nol untuk hari tanpa kehadiran. */
    private function series(Carbon $from, Carbon $to, string $bucket, Collection $perDay): Collection
    {
        $out = collect();
        $cursor = $from->copy()->startOfDay();
        while ($cursor->lte($to) && $out->count() < 400) { // batas pengaman
            [$start, $end, $label, $full] = match ($bucket) {
                'day' => [$cursor->copy(), $cursor->copy(), $cursor->format('j'), $cursor->locale('id')->translatedFormat('l, j M Y')],
                'week' => [$cursor->copy(), $cursor->copy()->addDays(6)->min($to), $cursor->locale('id')->translatedFormat('j M'), 'Minggu '.$cursor->locale('id')->translatedFormat('j M').' – '.$cursor->copy()->addDays(6)->min($to)->locale('id')->translatedFormat('j M Y')],
                default => [$cursor->copy(), $cursor->copy()->endOfMonth()->min($to), $cursor->locale('id')->translatedFormat('M y'), $cursor->locale('id')->translatedFormat('F Y')],
            };
            $sum = ['total' => 0, 'late' => 0, 'risk' => 0];
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                if ($row = $perDay->get($d->toDateString())) {
                    $sum['total'] += (int) $row->total;
                    $sum['late'] += (int) $row->late;
                    $sum['risk'] += (int) $row->risk;
                }
            }
            $out->push($sum + ['label' => $label, 'full' => $full, 'weekend' => $bucket === 'day' && $start->isWeekend(),
                'today' => $start->lte(now()) && $end->gte(now()->startOfDay()), 'month_start' => $bucket === 'day' && ($start->day === 1 || $out->isEmpty())]);
            // Hari setelah akhir ember ini (akhir bulan + 1 = tanggal 1 bulan berikutnya)
            $cursor = $end->copy()->addDay()->startOfDay();
        }

        return $out;
    }

    /** Daftar saringan aktif (untuk chip yang bisa dihapus satu per satu). */
    private function activeFilters(Request $request, Collection $types): array
    {
        $chips = [];
        if ($t = $request->query('type')) {
            $chips[] = ['key' => 'type', 'label' => 'Kegiatan: '.($types->firstWhere('id', (int) $t)?->name ?? $t)];
        }
        if ($d = $request->query('department')) {
            $chips[] = ['key' => 'department', 'label' => 'Seksi: '.($d === '-' ? 'Tanpa seksi' : $d)];
        }
        if ($a = $request->query('area')) {
            $chips[] = ['key' => 'area', 'label' => 'Area: '.(AttendanceLocation::find($a)?->name ?? $a)];
        }
        if ($f = $request->query('fatigue')) {
            $chips[] = ['key' => 'fatigue', 'label' => 'Fatigue: '.(AttendanceRecord::FATIGUE[$f]['label'] ?? $f)];
        }
        if ($request->query('late') === '1') {
            $chips[] = ['key' => 'late', 'label' => 'Hanya terlambat'];
        }
        if ($request->query('geo') === 'unverified') {
            $chips[] = ['key' => 'geo', 'label' => 'Lokasi belum pasti'];
        }
        if ($request->query('role') === 'pemateri') {
            $chips[] = ['key' => 'role', 'label' => 'Hanya pemateri'];
        }
        if ($q = trim((string) $request->query('q'))) {
            $chips[] = ['key' => 'q', 'label' => '“'.$q.'”'];
        }

        return $chips;
    }
}
