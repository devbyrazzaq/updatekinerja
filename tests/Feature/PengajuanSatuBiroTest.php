<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ListPengajuanProgramKerjas;
use App\Filament\Resources\PengajuanProgramKerjas\Widgets\PengajuanProgramKerjaOverview;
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
 * Menu Pengajuan Program Kerja khusus satu biro: pengguna unit melihat unit kerja
 * aktifnya sendiri tanpa penyaring, sedangkan pengguna berakses seluruh unit harus
 * memilih satu unit kerja lebih dulu sebelum datanya tampil.
 */
class PengajuanSatuBiroTest extends TestCase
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

    public function test_pengguna_unit_hanya_melihat_biro_sendiri_tanpa_penyaring(): void
    {
        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unitA->id]));

        $milikSendiri = $this->pengajuan($this->unitA);
        $milikLain = $this->pengajuan($this->unitB);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertDontSee('Tampilkan Data')
            ->assertSee('Pengajuan program kerja Biro Akademik.')
            ->assertCanSeeTableRecords([$milikSendiri])
            ->assertCanNotSeeTableRecords([$milikLain]);
    }

    public function test_pengguna_berakses_seluruh_unit_memilih_unit_sebelum_data_tampil(): void
    {
        $this->actingAs($this->penggunaPenuh());

        $pengajuanA = $this->pengajuan($this->unitA);
        $pengajuanB = $this->pengajuan($this->unitB);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Tampilkan Data')
            ->assertSee('Pilih unit kerja terlebih dahulu')
            ->assertCanNotSeeTableRecords([$pengajuanA, $pengajuanB])
            ->set('unitKerjaId', $this->unitB->id)
            ->assertCanSeeTableRecords([$pengajuanB])
            ->assertCanNotSeeTableRecords([$pengajuanA])
            ->assertSee('Pengajuan program kerja Biro Umum.');
    }

    public function test_peringatan_pagu_menyebut_unit_sendiri(): void
    {
        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unitA->id]));

        $this->pengajuan($this->unitA);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Pagu belum ditetapkan')
            ->assertSee('Pagu unit kerja Anda untuk TA 2026 masih Rp 0.');
    }

    public function test_peringatan_melebihi_pagu_menampilkan_angka_unit(): void
    {
        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unitA->id]));

        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unitA->id,
            'amount' => 5_000_000,
        ]);
        $this->pengajuan($this->unitA, 8_000_000, EnumStatusPengajuan::Diterima);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Pengajuan yang diterima melebihi pagu')
            ->assertSee('Kelebihan')
            ->assertSee('Rp 3.000.000');
    }

    public function test_ringkasan_menunggu_pilihan_unit(): void
    {
        $this->actingAs($this->penggunaPenuh());

        $this->pengajuan($this->unitA);

        $widget = Livewire::test(PengajuanProgramKerjaOverview::class)
            ->assertSee('Periode 2026')
            ->assertSee('TA 2026')
            ->assertSee('Pilih unit kerja terlebih dahulu');

        $this->assertTrue($widget->instance()->menungguUnit());
        $this->assertSame(0.0, $widget->instance()->totalDiajukan());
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
    ): PengajuanProgramKerja {
        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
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
