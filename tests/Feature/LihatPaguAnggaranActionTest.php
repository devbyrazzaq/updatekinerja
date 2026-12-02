<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PaguAnggarans\PaguAnggaranResource;
use App\Filament\Resources\PaguAnggarans\Widgets\PaguAnggaranOverview;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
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
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Aksi header "Pagu Anggaran" di Verifikasi Pengajuan membuka widget ringkasan dan
 * tabel pagu anggaran di slide-over, lewat komponen pagu-anggaran-panel.
 */
class LihatPaguAnggaranActionTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private UnitKerja $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $this->tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'start_datetime' => now()->subYear(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
        $this->unit = UnitKerja::create(['name' => 'Biro Akademik']);
    }

    public function test_aksi_tampil_dan_membuka_slide_over_pagu_anggaran(): void
    {
        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionVisible('lihatPaguAnggaran')
            ->mountAction('lihatPaguAnggaran')
            ->assertActionMounted('lihatPaguAnggaran')
            ->assertMountedActionModalSee('Data Pagu Anggaran TA 2026')
            ->assertMountedActionModalSeeHtml('wire:name="pagu-anggaran-panel"');
    }

    public function test_aksi_tersembunyi_tanpa_hak_lihat_pagu_anggaran(): void
    {
        Permission::findOrCreate(PaguAnggaranResource::getPermissionName('view_any'), 'web');

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionHidden('lihatPaguAnggaran');
    }

    public function test_panel_menampilkan_widget_dan_tabel_pagu_anggaran(): void
    {
        $pagu = PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 100_000_000,
        ]);

        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B1', 'name' => 'B'])->id,
            'kategori_id' => Kategori::create(['code' => 'K1', 'name' => 'K'])->id,
            'program_id' => Program::create(['name' => 'P'])->id,
            'name' => 'Prokerja Biro Akademik',
            'is_active' => true,
        ]);

        PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 40_000_000,
            'status' => EnumStatusPengajuan::Diterima,
        ]);

        Livewire::test('pagu-anggaran-panel')
            ->assertOk()
            ->assertSeeLivewire(PaguAnggaranOverview::class)
            ->assertCanSeeTableRecords([$pagu])
            ->assertSee('Biro Akademik')
            ->assertTableColumnStateSet('disetujui_amount', 40_000_000.0, $pagu);
    }
}
