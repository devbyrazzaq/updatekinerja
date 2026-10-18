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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kartu Total Pagu dan Total Pengajuan di Verifikasi Pengajuan mengikuti tab,
 * penyaring, dan pencarian tabel di bawahnya.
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

    public function test_tab_perlu_diverifikasi_menjumlahkan_pengajuan_yang_menunggu(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, ['activeTab' => 'perlu'])
            ->assertSee('Total Pagu')
            ->assertSee('Rp 150.000.000')
            ->assertSee('Pagu 2 unit kerja pada tabel')
            ->assertSee('Total Pengajuan')
            ->assertSee('Rp 35.000.000')
            ->assertSee('3 pengajuan');
    }

    public function test_tab_sudah_direspon_menjumlahkan_pengajuan_yang_sudah_diverifikasi(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, ['activeTab' => 'direspon'])
            ->assertSee('Rp 100.000.000')
            ->assertSee('Pagu 1 unit kerja pada tabel')
            ->assertSee('Rp 40.000.000')
            ->assertSee('1 pengajuan');
    }

    public function test_total_mengikuti_penyaring_unit_kerja(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, [
            'activeTab' => 'perlu',
            'tableFilters' => ['unit_kerja_id' => ['value' => (string) $this->unitB->id]],
        ])
            ->assertSee('Rp 50.000.000')
            ->assertSee('Rp 5.000.000')
            ->assertSee('10,0% dari pagu')
            ->assertDontSee('Rp 35.000.000');
    }

    public function test_total_mengikuti_pencarian_tabel(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, [
            'activeTab' => 'perlu',
            'tableSearch' => 'Unit B',
        ])
            ->assertSee('Rp 50.000.000')
            ->assertSee('Rp 5.000.000');
    }

    public function test_tanpa_pengajuan_di_tabel_totalnya_nol(): void
    {
        Livewire::test(VerifikasiPengajuanOverview::class, ['activeTab' => 'ditolak'])
            ->assertSee('Pagu 0 unit kerja pada tabel')
            ->assertSee('0 pengajuan')
            ->assertDontSee('dari pagu');
    }
}
