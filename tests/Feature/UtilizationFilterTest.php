<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R7: filter periode Laporan Utilisasi diterapkan otomatis (tanpa tombol "Tampilkan Laporan"), lewat query string. */
class UtilizationFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LAB_HEAD]));
    }

    public function test_filter_otomatis_tanpa_tombol_tampilkan_laporan(): void
    {
        $html = $this->get(route('dashboard.utilization'))->assertOk()->getContent();

        // Tombol kirim hanya di <noscript>; form dikirim otomatis lewat navigasi SPA dan divalidasi di klien.
        $this->assertMatchesRegularExpression('/<noscript><button type="submit" class="cs-btn cs-btn-primary">Tampilkan Laporan<\/button><\/noscript>/', $html);
        $this->assertSame(1, substr_count($html, 'Tampilkan Laporan'));
        $this->assertMatchesRegularExpression('/<form method="GET" action="[^"]+\/dashboard\/utilization"[^>]*data-spa-submit[^>]*data-cs-validate/', $html);
        $this->assertSame(2, substr_count($html, 'data-auto-submit data-auto-submit-delay="600"'));
        $this->assertStringContainsString('data-min-from="start_date"', $html);
        $this->assertStringContainsString('Laporan diperbarui otomatis saat tanggal diubah.', $html);
    }

    public function test_periode_dari_query_string_dan_unduh_excel_memakai_periode_aktif(): void
    {
        $response = $this->get(route('dashboard.utilization', ['start' => '2026-11-02', 'end' => '2026-11-14']))->assertOk();

        $this->assertSame(['2026-11-02', '2026-11-14'], [$response->viewData('period')['start'], $response->viewData('period')['end']]);
        $response->assertSee('value="2026-11-02"', false)
            ->assertSee('value="2026-11-14"', false)
            ->assertSee(e(route('dashboard.utilization.export', ['start' => '2026-11-02', 'end' => '2026-11-14'])), false)
            ->assertSee('>Reset</a>', false);
    }

    public function test_rentang_terbalik_atau_tanggal_tidak_valid_menampilkan_galat_di_bawah_field(): void
    {
        $this->from(route('dashboard.utilization'))
            ->get(route('dashboard.utilization', ['start' => '2026-11-14', 'end' => '2026-11-02']))
            ->assertRedirect(route('dashboard.utilization'))
            ->assertSessionHasErrors(['end' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);

        $this->from(route('dashboard.utilization'))
            ->get(route('dashboard.utilization', ['start' => '2026-11-02']))
            ->assertSessionHasErrors(['end' => 'Tanggal akhir wajib diisi bersama tanggal awal.']);

        $this->from(route('dashboard.utilization'))->followingRedirects()
            ->get(route('dashboard.utilization', ['start' => '2026-11-14', 'end' => '2026-11-02']))
            ->assertOk()
            ->assertSee('<p id="end-error" class="cs-form-error">Tanggal akhir tidak boleh sebelum tanggal awal.</p>', false);
    }
}
