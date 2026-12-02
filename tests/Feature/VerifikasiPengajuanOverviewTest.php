<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Filament\Resources\VerifikasiPengajuans\Widgets\VerifikasiPengajuanOverview;
use App\Models\Bidang;
use App\Models\Kategori;
use App\Models\PaguAnggaran;
use App\Models\PenawaranProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Models\Periode;
use App\Models\Program;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Models\User;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kartu Total Pagu dan Total Pengajuan di Verifikasi Pengajuan menjumlahkan seluruh
 * pengajuan yang sedang beredar (diajukan, revisi, diterima) dibanding pagu. Hanya
 * penyaring unit kerja yang memengaruhinya — tab dan pencarian tabel tidak.
 */
class VerifikasiPengajuanOverviewTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private UnitKerja $unitA;

    private UnitKerja $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $this->tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'start_datetime' => now()->subYear(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
        $this->unitA = UnitKerja::create(['name' => 'Unit A']);
        $this->unitB = UnitKerja::create(['name' => 'Unit B']);

        $this->pagu($this->unitA, 100000000);
        $this->pagu($this->unitB, 50000000);

        $this->pengajuan($this->unitA, 10000000, EnumStatusPengajuan::Diajukan);
        $this->pengajuan($this->unitA, 20000000, EnumStatusPengajuan::Diajukan);
        $this->pengajuan($this->unitB, 5000000, EnumStatusPengajuan::Diajukan);
        $this->pengajuan($this->unitA, 40000000, EnumStatusPengajuan::Diterima, terverifikasi: true);
    }

    private function pagu(UnitKerja $unit, float $amount): PaguAnggaran
    {
        return PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $unit->id,
            'amount' => $amount,
        ]);
    }

    private function pengajuan(UnitKerja $unit, float $alokasi, EnumStatusPengajuan $status, bool $terverifikasi = false): PengajuanProgramKerja
    {
        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $unit->id,
            'bidang_id' => Bidang::create(['code' => 'B'.fake()->unique()->numerify('##'), 'name' => 'B'])->id,
            'kategori_id' => Kategori::create(['code' => 'K'.fake()->unique()->numerify('##'), 'name' => 'K'])->id,
            'program_id' => Program::create(['name' => 'P'])->id,
            'name' => 'Prokerja '.$unit->name.' '.fake()->unique()->numerify('###'),
            'is_active' => true,
        ]);

        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $unit->id,
            'alokasi_anggaran' => $alokasi,
            'status' => $status,
            'verifikator_id' => $terverifikasi ? auth()->id() : null,
        ]);
    }

    public function test_halaman_menampilkan_widget_ringkasan(): void
    {
        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertSeeLivewire(VerifikasiPengajuanOverview::class);
    }

    public function test_total_pengajuan_mencakup_yang_diajukan_dan_diterima(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, ['activeTab' => 'perlu'])
            ->assertSee('Total Pagu')
            ->assertSee('Rp 150.000.000')
            ->assertSee('Pagu seluruh unit kerja')
            ->assertSee('Total Pengajuan')
            ->assertSee('Rp 75.000.000')
            ->assertSee('50,0% dari pagu')
            ->assertSee('4 pengajuan, 1 diterima');
    }

    public function test_total_tidak_berubah_mengikuti_tab(): void
    {
        foreach (['direspon', 'ditolak', 'rancangan'] as $tab) {
            Livewire::test(VerifikasiPengajuanOverview::class, ['activeTab' => $tab])
                ->assertSee('Rp 150.000.000')
                ->assertSee('Rp 75.000.000')
                ->assertSee('4 pengajuan, 1 diterima');
        }
    }

    public function test_revisi_ikut_dihitung_sedangkan_draf_dan_ditolak_tidak(): void
    {
        $this->pengajuan($this->unitB, 7000000, EnumStatusPengajuan::Revisi, terverifikasi: true);
        $this->pengajuan($this->unitB, 9000000, EnumStatusPengajuan::Ditolak, terverifikasi: true);
        $this->pengajuan($this->unitB, 11000000, EnumStatusPengajuan::Draft);

        Livewire::test(VerifikasiPengajuanOverview::class)
            ->assertSee('Rp 82.000.000')
            ->assertSee('5 pengajuan, 1 diterima');
    }

    public function test_total_mengikuti_penyaring_unit_kerja(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, [
            'activeTab' => 'perlu',
            'tableFilters' => ['unit_kerja_id' => ['value' => (string) $this->unitA->id]],
        ])
            ->assertSee('Rp 100.000.000')
            ->assertSee('Pagu Unit A')
            ->assertSee('Rp 70.000.000')
            ->assertSee('70,0% dari pagu')
            ->assertSee('3 pengajuan, 1 diterima')
            ->assertDontSee('Rp 75.000.000');
    }

    public function test_pencarian_tabel_tidak_memengaruhi_total(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, [
            'activeTab' => 'perlu',
            'tableSearch' => 'Unit B',
        ])
            ->assertSee('Rp 150.000.000')
            ->assertSee('Rp 75.000.000');
    }

    public function test_unit_tanpa_pagu_dan_pengajuan_totalnya_nol(): void
    {
        $unitC = UnitKerja::create(['name' => 'Unit C']);

        Livewire::test(VerifikasiPengajuanOverview::class, [
            'tableFilters' => ['unit_kerja_id' => ['value' => (string) $unitC->id]],
        ])
            ->assertSee('Pagu Unit C')
            ->assertSee('0 pengajuan, 0 diterima')
            ->assertDontSee('dari pagu');
    }

    public function test_badge_tab_mengikuti_penyaring_unit_kerja(): void
    {
        $halaman = Livewire::test(ListVerifikasiPengajuans::class);

        $badgeTanpaPenyaring = $this->badgeTab($halaman->instance());

        $halaman->filterTable('unit_kerja_id', $this->unitB->id);

        $badgeUnitB = $this->badgeTab($halaman->instance());

        $this->assertSame('1', $badgeUnitB['perlu']);
        $this->assertSame('0', $badgeUnitB['direspon']);
        $this->assertNotSame($badgeTanpaPenyaring['perlu'], $badgeUnitB['perlu']);

        $halaman->filterTable('unit_kerja_id', $this->unitA->id);

        $this->assertSame('1', $this->badgeTab($halaman->instance())['direspon']);
    }

    /**
     * @return array<string, string|null>
     */
    private function badgeTab(ListVerifikasiPengajuans $halaman): array
    {
        return array_map(fn (Tab $tab): ?string => (string) $tab->getBadge(), $halaman->getCachedTabs());
    }
}
