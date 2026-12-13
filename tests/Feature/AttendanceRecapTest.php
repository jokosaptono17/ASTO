<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Rekap absensi (PR #17): angka agregat, pembanding periode, saringan & muat-langsung. */
class AttendanceRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gl;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-13 10:00:00');
        $this->admin = User::factory()->admin()->activated()->create(['nrp' => 'KT16026']);
        $this->gl = User::factory()->activated()->create(['nrp' => 'KT16018', 'role' => 'gl']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeSession(string $when, string $type = 'P5M', ?User $host = null): AttendanceSession
    {
        $start = Carbon::parse($when);
        $s = new AttendanceSession([
            'attendance_type_id' => AttendanceType::firstWhere('name', $type)->id, 'title' => $type.' '.$start->format('j M'),
            'date' => $start->toDateString(), 'starts_at' => $start, 'opens_at' => $start->copy()->subMinutes(30), 'closes_at' => $start->copy()->addHour(),
            'late_after' => 10, 'location' => 'WS 25', 'checkin_mode' => 'gps', 'host_id' => ($host ?? $this->gl)->id,
        ]);
        $s->created_by = ($host ?? $this->gl)->id;
        $s->save();

        return $s;
    }

    private function record(AttendanceSession $s, string $nrp, string $name, array $attrs = []): AttendanceRecord
    {
        return AttendanceRecord::create($attrs + [
            'attendance_session_id' => $s->id, 'nrp' => $nrp, 'name' => $name, 'department' => 'SERVICE REPAIR RM', 'role' => 'audience',
            'fatigue' => 'fit', 'sleep_minutes' => 400, 'checked_in_at' => $s->starts_at, 'is_late' => false, 'method' => 'gps', 'geo_status' => 'inside',
        ]);
    }

    public function test_totals_comparison_and_attention_list(): void
    {
        // Periode ini: 1–13 Des (13 hari). Pembanding: 18–30 Nov.
        $a = $this->makeSession('2026-12-02 07:00');
        $b = $this->makeSession('2026-12-09 13:00', 'Safety Talk');
        $this->record($a, 'KT20001', 'ANDI KURNIAWAN', ['fatigue' => 'risk', 'is_late' => true]);
        $this->record($b, 'KT20001', 'ANDI KURNIAWAN', ['fatigue' => 'risk']);
        $this->record($a, 'KT20002', 'BAYU SETIAWAN', ['fatigue' => 'coaching', 'department' => null]);
        $this->record($b, 'KT20003', 'DONI PRASETYO', ['role' => 'pemateri']);
        $old = $this->makeSession('2026-11-20 07:00');
        $this->record($old, 'KT20001', 'ANDI KURNIAWAN');
        $this->record($old, 'KT20002', 'BAYU SETIAWAN');

        $res = $this->actingAs($this->admin)->get('/admin/absensi/rekap?from=2026-12-01&to=2026-12-13')->assertOk();
        $stats = $res->viewData('stats');
        $this->assertSame(4, $stats['total']);
        $this->assertSame(3, $stats['people']);
        $this->assertSame(1, $stats['late']);
        $this->assertSame(2, $stats['risk']);
        $this->assertSame(2, $stats['sessions']);
        $this->assertSame(2, $res->viewData('previous')['total']);
        $this->assertSame(1, $res->viewData('previous')['sessions']);
        $this->assertSame('day', $res->viewData('bucket'));
        $this->assertCount(13, $res->viewData('series'));
        $this->assertSame(2, $res->viewData('series')[1]['total']); // 2 Des
        $this->assertSame('KT20001', $res->viewData('watch')->first()->nrp); // 2× fatigue risk
        $this->assertSame('KT20003', $res->viewData('speakers')->first()->nrp);
        $this->assertSame(['SERVICE REPAIR RM', 'Tanpa seksi'], $res->viewData('sections')->pluck('name')->all());
        $res->assertSee('Perlu perhatian')->assertSee('Andi Kurniawan')->assertSee('dibanding 18 Nov');
    }

    public function test_filters_combine_and_chips_are_listed(): void
    {
        $a = $this->makeSession('2026-12-02 07:00');
        $this->record($a, 'KT20001', 'ANDI KURNIAWAN', ['is_late' => true]);
        $this->record($a, 'KT20002', 'BAYU SETIAWAN', ['department' => null]);
        $this->record($a, 'KT20003', 'DONI PRASETYO', ['role' => 'pemateri']);

        $this->actingAs($this->admin);
        $this->assertSame(1, $this->get('/admin/absensi/rekap?late=1')->viewData('stats')['total']);
        $this->assertSame(1, $this->get('/admin/absensi/rekap?department=-')->viewData('stats')['total']);
        $this->assertSame(1, $this->get('/admin/absensi/rekap?role=pemateri')->viewData('stats')['total']);
        // NRP boleh diketik berspasi, nama tak peka huruf besar
        $this->assertSame(1, $this->get('/admin/absensi/rekap?q=KT 20003')->viewData('stats')['total']);
        $this->assertSame(1, $this->get('/admin/absensi/rekap?q=bayu')->viewData('stats')['total']);

        $res = $this->get('/admin/absensi/rekap?late=1&q=andi');
        $this->assertSame(['late', 'q'], collect($res->viewData('active'))->pluck('key')->all());
        $res->assertSee('Hanya terlambat');
    }

    public function test_live_request_returns_result_region_and_export_follows_filters(): void
    {
        $a = $this->makeSession('2026-12-02 07:00');
        $this->record($a, 'KT20001', 'ANDI KURNIAWAN');

        $this->actingAs($this->admin)->get('/admin/absensi/rekap?q=andi', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('id="rekap-hasil"', false)->assertSee('data-live-href', false)->assertSee('x-data="liveFilter(', false);
        $this->get('/admin/absensi/rekap/ekspor?q=andi')->assertOk()->assertDownload();
    }

    public function test_long_ranges_are_grouped_per_week_or_month(): void
    {
        $this->actingAs($this->admin);
        $this->assertSame('week', $this->get('/admin/absensi/rekap?from=2026-06-01&to=2026-12-13')->viewData('bucket'));
        $month = $this->get('/admin/absensi/rekap?from=2025-01-01&to=2026-12-13');
        $this->assertSame('month', $month->viewData('bucket'));
        $this->assertCount(24, $month->viewData('series'));
    }

    public function test_gl_only_sees_own_or_routine_sessions(): void
    {
        $mine = $this->makeSession('2026-12-02 07:00');
        $foreign = $this->makeSession('2026-12-03 07:00', 'P5M', $this->admin);
        $this->record($mine, 'KT20001', 'ANDI KURNIAWAN');
        $this->record($foreign, 'KT20002', 'BAYU SETIAWAN');

        $res = $this->actingAs($this->gl)->get('/admin/absensi/rekap');
        $this->assertSame(1, $res->viewData('stats')['total']);
        $res->assertDontSee('Bayu Setiawan');
    }
}
