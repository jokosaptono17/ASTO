<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Spreadsheet;
use App\Services\Uniforms\UniformImporter;
use App\Services\Uniforms\UniformSizes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Ukuran seragam: isi sendiri di Profil, kelola admin, impor "Data Seragam" dengan pratinjau. */
class UniformTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $mech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->activated()->create(['nrp' => 'KT16026', 'name' => 'JOKO SAPTONO']);
        $this->mech = User::factory()->activated()->create(['nrp' => 'KT16042', 'name' => 'AHMAD FAUZI', 'department' => 'REPAIR HAULING']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** File tiruan dengan tata letak seperti Seragam 2027.xlsx: baris 1 nomor kolom, baris 2 judul. */
    private function file(array $rows, string $sheet = 'Data Seragam'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'srg').'.xlsx';
        Spreadsheet::writeXlsx($path, array_merge([
            ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'],
            ['No', 'NRP', 'NAMA', 'GENDER', 'POSISI', 'DEPARTEMEN', 'SITE', 'UKURAN BAJU', 'UKURAN CELANA', 'KEMEJA LAPANGAN (BIRU)'],
        ], $rows), $sheet);

        return new UploadedFile($path, 'Seragam 2027.xlsx', null, null, true);
    }

    public function test_normalizes_sizes(): void
    {
        $this->assertSame('2XL', UniformSizes::shirt(' xxl '));
        $this->assertSame('3XL', UniformSizes::shirt('XXXL'));
        $this->assertSame('L', UniformSizes::shirt('large'));
        $this->assertSame('M', UniformSizes::shirt('m'));
        $this->assertNull(UniformSizes::shirt('#N/A'));
        $this->assertNull(UniformSizes::shirt('0'));
        $this->assertSame(32, UniformSizes::pantsSize('32'));
        $this->assertSame(34, UniformSizes::pantsSize('34.0'));
        $this->assertSame(30, UniformSizes::pantsSize(' 30 inch'));
        $this->assertNull(UniformSizes::pantsSize('0'));
        $this->assertNull(UniformSizes::pantsSize('#N/A'));
        $this->assertNull(UniformSizes::pantsSize('99'));
    }

    public function test_employee_updates_own_sizes_from_profile(): void
    {
        $this->actingAs($this->mech)->get('/profil')->assertOk()->assertSee('Ukuran seragam')->assertSee('Isi ukuran seragam');

        $this->actingAs($this->mech)->patch('/profil/seragam', ['shirt_size' => 'XL', 'pants_size' => 33])
            ->assertRedirect(route('profile').'#seragam')->assertSessionHas('toast');

        $this->mech->refresh();
        $this->assertSame('XL', $this->mech->shirt_size);
        $this->assertSame(33, $this->mech->pants_size);
        $this->assertSame('self', $this->mech->sizes_source);
        $this->assertNotNull($this->mech->sizes_updated_at);
        $this->assertTrue(ActivityLog::where('action', 'uniform.self')->exists());

        $this->actingAs($this->mech)->get('/profil')->assertSee('Perbarui ukuran')->assertSee('Diperbarui sendiri');
    }

    public function test_validation_and_closed_window(): void
    {
        $this->actingAs($this->mech)->patch('/profil/seragam', ['shirt_size' => 'XXL', 'pants_size' => 60])
            ->assertSessionHasErrors(['shirt_size', 'pants_size']);

        Setting::put(['uniform_open' => '0']);
        $this->actingAs($this->mech)->patch('/profil/seragam', ['shirt_size' => 'L', 'pants_size' => 32])->assertSessionHas('toast');
        $this->assertNull($this->mech->fresh()->shirt_size);
        $this->actingAs($this->mech)->get('/profil')->assertSee('Pembaruan ukuran sedang ditutup');

        // Dibuka lagi, tetapi batas waktu sudah lewat
        Setting::put(['uniform_open' => '1', 'uniform_deadline' => '2026-12-10']);
        Carbon::setTestNow('2026-12-11 08:00:00');
        $this->assertFalse(UniformSizes::isOpen());
        Carbon::setTestNow('2026-12-10 23:00:00');
        $this->assertTrue(UniformSizes::isOpen());
    }

    public function test_home_reminder_only_when_missing_and_open(): void
    {
        $this->actingAs($this->mech)->get('/')->assertOk()->assertSee('Lengkapi ukuran seragam');
        UniformSizes::apply($this->mech, 'L', 32, 'self');
        $this->actingAs($this->mech->fresh())->get('/')->assertDontSee('Lengkapi ukuran seragam');
    }

    public function test_only_admin_can_open_uniform_admin(): void
    {
        $she = User::factory()->activated()->create(['role' => 'she']);
        $this->actingAs($this->mech)->get('/admin/seragam')->assertForbidden();
        $this->actingAs($she)->get('/admin/seragam')->assertForbidden();
        $this->actingAs($this->mech)->patchJson('/admin/seragam/'.$this->mech->id, ['shirt_size' => 'S'])->assertForbidden();
    }

    public function test_admin_dashboard_filters_and_quick_edit(): void
    {
        UniformSizes::apply($this->mech, 'L', 32, 'self');
        User::factory()->activated()->create(['nrp' => 'KT17001', 'name' => 'BUDI', 'department' => 'PLANT', 'shirt_size' => 'M']);

        $this->actingAs($this->admin)->get('/admin/seragam')->assertOk()
            ->assertSee('Ukuran seragam')->assertSee('KT16042')->assertSee('Pratinjau impor');
        $this->actingAs($this->admin)->get('/admin/seragam?status=sebagian')->assertOk()->assertSee('KT17001')->assertDontSee('KT16042');
        $this->actingAs($this->admin)->get('/admin/seragam?baju=L')->assertOk()->assertSee('KT16042')->assertDontSee('KT17001');
        $this->actingAs($this->admin)->get('/admin/seragam?q=budi')->assertOk()->assertSee('KT17001')->assertDontSee('KT16042');

        $this->actingAs($this->admin)->patchJson('/admin/seragam/'.$this->mech->id, ['shirt_size' => '2XL', 'pants_size' => 36])
            ->assertOk()->assertJson(['ok' => true, 'changed' => true, 'shirt' => '2XL', 'pants' => 36]);
        $this->assertSame('admin', $this->mech->fresh()->sizes_source);

        $this->actingAs($this->admin)->patchJson('/admin/seragam/'.$this->mech->id, ['shirt_size' => 'XXL'])->assertStatus(422);
    }

    public function test_admin_settings(): void
    {
        $this->actingAs($this->admin)->post('/admin/seragam/pengaturan', ['uniform_deadline' => '2026-12-31', 'uniform_note' => 'Pengadaan seragam 2027'])
            ->assertSessionHas('toast');
        $this->assertFalse(UniformSizes::isOpen()); // checkbox tidak dikirim = ditutup
        $this->assertSame('Pengadaan seragam 2027', UniformSizes::note());

        $this->actingAs($this->admin)->post('/admin/seragam/pengaturan', ['uniform_open' => '1', 'uniform_deadline' => '2026-12-31']);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->assertTrue(UniformSizes::isOpen());
        $this->actingAs($this->mech)->get('/profil')->assertSee('Bisa diubah sampai 31 Desember 2026');
    }

    public function test_import_preview_then_apply(): void
    {
        $self = User::factory()->activated()->create(['nrp' => 'KT17002', 'name' => 'CICI']);
        UniformSizes::apply($self, 'S', 28, 'self');
        $same = User::factory()->activated()->create(['nrp' => 'KR20001', 'name' => 'DEDI']);
        UniformSizes::apply($same, 'M', 30, 'admin');
        $bad = User::factory()->activated()->create(['nrp' => 'KB19003', 'name' => 'EKO']);

        $file = $this->file([
            ['1', 'KT16042', 'AHMAD FAUZI', 'L', 'MEKANIK', 'PLANT', 'ASTO', 'XXL', '34'],
            ['2', 'KT17002', 'CICI', 'P', 'ADMIN', 'HRM', 'ASTO', 'M', '30'],
            ['3', 'KR20001', 'DEDI', 'L', 'MEKANIK', 'PLANT', 'ASTO', 'M', '30'],
            ['4', 'KB19003', 'EKO', 'L', 'MEKANIK', 'PLANT', 'ASTO', '#N/A', '0'],
            ['5', 'KT99999', 'TIDAK ADA', 'L', 'MEKANIK', 'PLANT', 'ASTO', 'L', '32'],
            ['6', 'KT16026', 'JOKO SAPTONO', 'L', 'INSTRUKTUR', 'PLANT', 'ASTO', 'XL', '#N/A'],
            ['', '', '', '', '', '', '', '', ''],
        ]);

        $this->actingAs($this->admin)->post('/admin/seragam/impor', ['file' => $file])->assertRedirect(route('admin.uniforms.preview'));
        $this->actingAs($this->admin)->get('/admin/seragam/impor')->assertOk()
            ->assertSee('Seragam 2027.xlsx')->assertSee('karyawan akan diperbarui')
            ->assertSee('KT99999')->assertSee('Lindungi isian karyawan');

        // Tidak ada yang tersimpan sebelum diterapkan
        $this->assertNull($this->mech->fresh()->shirt_size);

        $this->actingAs($this->admin)->post('/admin/seragam/impor/terapkan', ['overwrite_self' => 0])->assertRedirect(route('admin.uniforms.index'));

        $this->assertSame(['2XL', 34, 'import'], [$this->mech->fresh()->shirt_size, $this->mech->fresh()->pants_size, $this->mech->fresh()->sizes_source]);
        $this->assertSame(['S', 28, 'self'], [$self->fresh()->shirt_size, $self->fresh()->pants_size, $self->fresh()->sizes_source]); // dilindungi
        $this->assertSame('admin', $same->fresh()->sizes_source); // sama → tidak disentuh
        $this->assertNull($bad->fresh()->shirt_size); // tidak sah → tidak diubah
        $this->assertSame(['XL', null], [$this->admin->fresh()->shirt_size, $this->admin->fresh()->pants_size]); // sebagian
        $this->assertTrue(ActivityLog::where('action', 'uniform.import')->exists());

        // Sesi impor sudah dipakai
        $this->actingAs($this->admin)->get('/admin/seragam/impor')->assertRedirect(route('admin.uniforms.index'));
    }

    public function test_import_can_overwrite_self_when_asked(): void
    {
        UniformSizes::apply($this->mech, 'S', 28, 'self');
        $file = $this->file([['1', 'kt 16042', 'AHMAD', 'L', 'M', 'P', 'ASTO', 'L', '32']]);
        $this->actingAs($this->admin)->post('/admin/seragam/impor', ['file' => $file]);
        $this->actingAs($this->admin)->get('/admin/seragam/impor?timpa=1')->assertOk()->assertSee('Simpan 1 perubahan');
        $this->actingAs($this->admin)->post('/admin/seragam/impor/terapkan', ['overwrite_self' => 1]);
        $this->assertSame('L', $this->mech->fresh()->shirt_size);
    }

    public function test_importer_falls_back_to_column_positions(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'srg').'.xlsx';
        Spreadsheet::writeXlsx($path, [
            ['1', 'KT16042', 'AHMAD', '', '', '', '', 'm', '31'],
        ], 'Sheet1');
        $rows = app(UniformImporter::class)->parse($path, 'xlsx');
        $this->assertSame([['nrp' => 'KT16042', 'name' => 'AHMAD', 'shirt_raw' => 'm', 'pants_raw' => '31', 'shirt' => 'M', 'pants' => 31]], $rows);
    }

    public function test_import_rejects_unreadable_file(): void
    {
        $file = $this->file([['1', 'bukan nrp', 'X', '', '', '', '', 'L', '32']]);
        $this->actingAs($this->admin)->from('/admin/seragam')->post('/admin/seragam/impor', ['file' => $file])
            ->assertRedirect('/admin/seragam')->assertSessionHasErrors('file');
    }

    public function test_exports(): void
    {
        UniformSizes::apply($this->mech, 'L', 32, 'self');
        $this->actingAs($this->admin)->get('/admin/seragam/ekspor')->assertOk()->assertDownload();
        $this->actingAs($this->admin)->get('/admin/seragam/rekap?department=REPAIR+HAULING')->assertOk()->assertDownload();
        $this->actingAs($this->admin)->get('/admin/pengguna/ekspor')->assertOk()->assertDownload();
    }

    public function test_user_form_saves_sizes_as_admin_source(): void
    {
        $this->actingAs($this->admin)->get('/admin/pengguna/'.$this->mech->id.'/edit')->assertOk()->assertSee('Ukuran seragam');
        $this->actingAs($this->admin)->put('/admin/pengguna/'.$this->mech->id, [
            'nrp' => 'KT16042', 'name' => 'AHMAD FAUZI', 'role' => 'user', 'is_active' => 1, 'shirt_size' => 'M', 'pants_size' => 30,
        ])->assertRedirect(route('admin.users.index'));
        $this->assertSame(['M', 30, 'admin'], [$this->mech->fresh()->shirt_size, $this->mech->fresh()->pants_size, $this->mech->fresh()->sizes_source]);
        $this->actingAs($this->admin)->get('/admin/pengguna?q=KT16042')->assertSee('M · 30');
    }

    public function test_mentari_answers_own_sizes(): void
    {
        UniformSizes::apply($this->mech, 'XL', 34, 'self');
        $this->actingAs($this->mech)->postJson('/mentari/chat', ['message' => 'ukuran baju saya berapa?'])
            ->assertOk()->assertSee('baju XL, celana 34', false);
    }
}
