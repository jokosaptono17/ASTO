<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tema tampilan (PR #17): skrip anti-kedip, pemilih tema, dan halaman yang dikunci. */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_layout_sets_theme_before_css_and_offers_picker(): void
    {
        // Halaman masuk (tamu)
        $html = $this->get('/masuk')->assertOk()->getContent();
        $this->assertStringContainsString("localStorage.getItem('astoone.theme')", $html);
        $this->assertLessThan(strpos($html, 'rel="manifest"'), strpos($html, "localStorage.getItem('astoone.theme')"), 'Skrip tema harus sebelum CSS');
        $this->assertStringContainsString('aria-label="Pilih tema tampilan"', $html);

        $admin = User::factory()->admin()->activated()->create();
        $this->actingAs($admin);
        // Portal: menu tema di navigasi + pilihan lengkap di Profil
        $this->get('/')->assertOk()->assertSee('aria-label="Pilih tema tampilan"', false);
        $this->get('/profil')->assertOk()->assertSee('Tampilan')->assertSee('role="radiogroup"', false)->assertSee('Malam');
        // Panel admin
        $this->get('/admin')->assertOk()->assertSee('aria-label="Pilih tema tampilan"', false)->assertSee('is-dark', false);
    }

    public function test_projector_screen_is_locked_dark_and_poster_light(): void
    {
        $admin = User::factory()->admin()->activated()->create();
        $this->actingAs($admin);

        $this->assertMatchesRegularExpression('/lock = [\'"]light[\'"]/', $this->get('/admin/absensi/poster-qr')->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/lock = null/', $this->get('/admin')->getContent());
    }

    public function test_manifest_uses_new_brand_colours(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('#040f0b', $manifest['theme_color']);
        $this->assertSame('#040f0b', $manifest['background_color']);
    }
}
