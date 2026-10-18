<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPagu;
use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Pages\MonitoringPengajuan;
use App\Filament\Pages\Widgets\MonitoringPengajuanOverview;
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
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Monitoring Pengajuan: pengajuan program kerja lintas unit kerja pada satu tahun
 * kerja, mengikuti pembatasan data pengguna.
 */
class MonitoringPengajuanTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private UnitKerja $unitA;

    private UnitKerja $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        $periode = Periode::create([
            'name' => 'Periode 2026',
            'start_datetime' => now(),
            'end_datetime' => now()->addYear(),
        ]);

        $this->tahunKerja = TahunKerja::create([
            'periode_id' => $periode->id,
            'name' => 'TA 2026',
            'start_datetime' => now(),
            'end_datetime' => now()->addYear(),
            'status' => EnumStatusTahunKerja::Berjalan,
        ]);

        $this->unitA = UnitKerja::create(['name' => 'Biro Akademik']);
        $this->unitB = UnitKerja::create(['name' => 'Biro Umum']);
    }

    public function test_pengguna_berakses_seluruh_unit_melihat_pengajuan_semua_unit(): void
    {
        $this->actingAs($this->penggunaPenuh());

        $pengajuanA = $this->pengajuan($this->unitA);
        $pengajuanB = $this->pengajuan($this->unitB);

        Livewire::test(MonitoringPengajuan::class)
            ->assertOk()
            ->assertSee('seluruh unit kerja')
            ->assertCanSeeTableRecords([$pengajuanA, $pengajuanB])
            ->assertTableColumnExists('unitKerja.name')
            ->assertTableColumnExists('status_pagu');
    }

    public function test_penyaring_unit_kerja_dan_tahun_kerja(): void
    {
        $this->actingAs($this->penggunaPenuh());

        $tahunLalu = TahunKerja::create([
            'periode_id' => $this->tahunKerja->periode_id,
            'name' => 'TA 2025',
            'start_datetime' => now()->subYear(),
            'end_datetime' => now()->subDay(),
            'status' => EnumStatusTahunKerja::Selesai,
        ]);

        $pengajuanA = $this->pengajuan($this->unitA);
        $pengajuanB = $this->pengajuan($this->unitB);
        $pengajuanLalu = $this->pengajuan($this->unitA, tahunKerja: $tahunLalu);

        Livewire::test(MonitoringPengajuan::class)
            ->assertCanNotSeeTableRecords([$pengajuanLalu])
            ->set('data.unitKerjaId', $this->unitA->id)
            ->assertCanSeeTableRecords([$pengajuanA])
            ->assertCanNotSeeTableRecords([$pengajuanB])
            ->set('data.tahunKerjaId', $tahunLalu->id)
            ->assertCanSeeTableRecords([$pengajuanLalu])
            ->assertCanNotSeeTableRecords([$pengajuanA]);
    }

    public function test_pengguna_unit_hanya_melihat_unitnya(): void
    {
        $user = User::factory()->create(['unit_kerja_id' => $this->unitA->id]);
        $user->givePermissionTo(Permission::findOrCreate(MonitoringPengajuan::getPagePermission(), 'web'));
        $this->actingAs($user);

        $pengajuanA = $this->pengajuan($this->unitA);
        $pengajuanB = $this->pengajuan($this->unitB);

        Livewire::test(MonitoringPengajuan::class)
            ->assertCanSeeTableRecords([$pengajuanA])
            ->assertCanNotSeeTableRecords([$pengajuanB]);
    }

    public function test_status_pagu_dan_ringkasan_lintas_unit(): void
    {
        $this->actingAs($this->penggunaPenuh());

        PaguAnggaran::create(['tahun_kerja_id' => $this->tahunKerja->id, 'unit_kerja_id' => $this->unitA->id, 'amount' => 10_000_000]);
        PaguAnggaran::create(['tahun_kerja_id' => $this->tahunKerja->id, 'unit_kerja_id' => $this->unitB->id, 'amount' => 5_000_000]);

        $sesuai = $this->pengajuan($this->unitA, 4_000_000, EnumStatusPengajuan::Diterima);
        $melebihi = $this->pengajuan($this->unitB, 6_000_000, EnumStatusPengajuan::Diterima);

        Livewire::test(MonitoringPengajuan::class)
            ->assertTableColumnStateSet('status_pagu', EnumStatusPagu::SesuaiPagu, $sesuai)
            ->assertTableColumnStateSet('status_pagu', EnumStatusPagu::MelebihiPagu, $melebihi);

        $widget = Livewire::test(MonitoringPengajuanOverview::class, [
            'tahunKerjaId' => $this->tahunKerja->id,
            'permissionLingkup' => MonitoringPengajuan::getPagePermission(),
        ])->assertSee('Rp 15.000.000');

        $this->assertSame(15_000_000.0, $widget->instance()->batasPagu());
        $this->assertSame(10_000_000.0, $widget->instance()->totalDiajukan());
        $this->assertSame(5_000_000.0, $widget->instance()->selisih());
    }

    public function test_rincian_pengajuan_bisa_dibuka(): void
    {
        $this->actingAs($this->penggunaPenuh());

        $pengajuan = $this->pengajuan($this->unitB);

        Livewire::test(MonitoringPengajuan::class)
            ->mountAction(TestAction::make('view')->table($pengajuan))
            ->assertMountedActionModalSee('Rincian Pengajuan Program Kerja');
    }

    private function penggunaPenuh(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('bypass_data_scope', 'web'));

        return $user;
    }

    private function pengajuan(
        UnitKerja $unit,
        float $alokasi = 1_000_000,
        EnumStatusPengajuan $status = EnumStatusPengajuan::Diajukan,
        ?TahunKerja $tahunKerja = null,
    ): PengajuanProgramKerja {
        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => ($tahunKerja ?? $this->tahunKerja)->id,
            'unit_kerja_id' => $unit->id,
            'bidang_id' => Bidang::firstOrCreate(['code' => 'B1'], ['name' => 'Akademik'])->id,
            'kategori_id' => Kategori::firstOrCreate(['code' => 'K1'], ['name' => 'Pendidikan'])->id,
            'program_id' => Program::firstOrCreate(['name' => 'Tridharma'])->id,
            'name' => 'Program '.$unit->name.' '.fake()->unique()->word(),
            'is_active' => true,
        ]);

        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $unit->id,
            'alokasi_anggaran' => $alokasi,
            'aktifitas' => 'Pelaksanaan kegiatan.',
            'status' => $status,
        ]);
    }
}
