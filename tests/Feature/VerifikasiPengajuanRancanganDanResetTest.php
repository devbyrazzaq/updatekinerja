<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusRealisasi;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ViewVerifikasiPengajuan;
use App\Filament\Resources\VerifikasiPengajuans\Widgets\VerifikasiPengajuanOverview;
use App\Models\Bidang;
use App\Models\Kategori;
use App\Models\PaguAnggaran;
use App\Models\PenawaranProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Models\Periode;
use App\Models\Program;
use App\Models\RealisasiProgramKerja;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\ResetPengajuanMelebihiPagu;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VerifikasiPengajuanRancanganDanResetTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private User $pengaju;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->pengaju = User::factory()->create();

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $this->tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'start_datetime' => now(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
    }

    private function unit(string $nama, ?float $pagu = null): UnitKerja
    {
        $unit = UnitKerja::create(['name' => $nama]);

        if ($pagu !== null) {
            PaguAnggaran::create(['tahun_kerja_id' => $this->tahunKerja->id, 'unit_kerja_id' => $unit->id, 'amount' => $pagu]);
        }

        return $unit;
    }

    private function pengajuan(UnitKerja $unit, float $alokasi, EnumStatusPengajuan $status): PengajuanProgramKerja
    {
        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $unit->id,
            'bidang_id' => Bidang::firstOrCreate(['code' => 'B1'], ['name' => 'B'])->id,
            'kategori_id' => Kategori::firstOrCreate(['code' => 'K1'], ['name' => 'K'])->id,
            'program_id' => Program::firstOrCreate(['name' => 'P'])->id,
            'name' => 'Prokerja '.$unit->name,
            'is_active' => true,
        ]);

        $diputuskan = in_array($status, [EnumStatusPengajuan::Diterima, EnumStatusPengajuan::Revisi, EnumStatusPengajuan::Ditolak], true);

        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $unit->id,
            'user_id' => $this->pengaju->id,
            'alokasi_anggaran' => $alokasi,
            'status' => $status,
            'catatan_verifikasi' => $diputuskan ? 'Catatan' : null,
            'verifikator_id' => $diputuskan ? auth()->id() : null,
            'diverifikasi_at' => $diputuskan ? now() : null,
        ]);
    }

    public function test_tab_rancangan_biro_hanya_memuat_draf_tanpa_aksi_selain_detail(): void
    {
        $unit = $this->unit('Biro A', 50_000_000);
        $draf = $this->pengajuan($unit, 1_000_000, EnumStatusPengajuan::Draft);
        $menunggu = $this->pengajuan($unit, 1_000_000, EnumStatusPengajuan::Diajukan);

        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'rancangan'])
            ->assertCanSeeTableRecords([$draf])
            ->assertCanNotSeeTableRecords([$menunggu])
            ->assertActionHidden(TestAction::make('verifikasi')->table($draf))
            ->assertActionHidden(TestAction::make('batalkanPersetujuan')->table($draf))
            ->assertActionVisible(TestAction::make('view')->table($draf))
            ->assertActionHidden(TestAction::make('verifikasiMassal')->table()->bulk())
            ->assertActionHidden(TestAction::make('batalkanPersetujuanMassal')->table()->bulk());

        // Draf tidak ikut tab lain.
        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertCanSeeTableRecords([$menunggu])
            ->assertCanNotSeeTableRecords([$draf]);

        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon'])
            ->assertCanNotSeeTableRecords([$draf]);

        Livewire::test(ViewVerifikasiPengajuan::class, ['record' => $draf->getRouteKey()])
            ->assertOk()
            ->assertActionHidden('terima')
            ->assertActionHidden('revisi');
    }

    public function test_penyaring_tampil_di_section_di_atas_tab_dan_memengaruhi_widget(): void
    {
        $unitA = $this->unit('Biro A', 50_000_000);
        $unitB = $this->unit('Biro B', 50_000_000);
        $milikA = $this->pengajuan($unitA, 2_000_000, EnumStatusPengajuan::Diajukan);
        $milikB = $this->pengajuan($unitB, 3_000_000, EnumStatusPengajuan::Diajukan);

        $halaman = Livewire::test(ListVerifikasiPengajuans::class)
            ->assertSeeInOrder(['Penyaring', 'Unit Kerja', 'Rancangan Biro'])
            ->assertDontSee('Dari Tanggal')
            ->assertCanSeeTableRecords([$milikA, $milikB])
            ->filterTable('unit_kerja_id', $unitA->id)
            ->assertCanSeeTableRecords([$milikA])
            ->assertCanNotSeeTableRecords([$milikB]);

        Livewire::test(VerifikasiPengajuanOverview::class, $halaman->instance()->getWidgetData())
            ->assertSee('Rp 2.000.000')
            ->assertDontSee('Rp 5.000.000');
    }

    public function test_reset_mengembalikan_pengajuan_biro_melebihi_atau_tanpa_pagu_ke_draf(): void
    {
        $tanpaPagu = $this->unit('Biro Tanpa Pagu');
        $menungguTanpaPagu = $this->pengajuan($tanpaPagu, 1_000_000, EnumStatusPengajuan::Diajukan);
        $ditolakTanpaPagu = $this->pengajuan($tanpaPagu, 1_000_000, EnumStatusPengajuan::Ditolak);

        $melebihi = $this->unit('Biro Melebihi', 10_000_000);
        $diterimaMelebihi = $this->pengajuan($melebihi, 6_000_000, EnumStatusPengajuan::Diterima);
        $revisiMelebihi = $this->pengajuan($melebihi, 6_000_000, EnumStatusPengajuan::Revisi);
        $berealisasi = $this->pengajuan($melebihi, 1_000_000, EnumStatusPengajuan::Diterima);
        RealisasiProgramKerja::create([
            'pengajuan_program_kerja_id' => $berealisasi->id,
            'name' => 'Kegiatan',
            'anggaran_digunakan' => 500_000,
            'status' => EnumStatusRealisasi::Diajukan,
        ]);

        $sesuai = $this->unit('Biro Sesuai', 10_000_000);
        $diterimaSesuai = $this->pengajuan($sesuai, 5_000_000, EnumStatusPengajuan::Diterima);

        $pratinjau = collect(app(ResetPengajuanMelebihiPagu::class)->pratinjau($this->tahunKerja->id))->keyBy('nama');

        $this->assertSame(['Biro Melebihi', 'Biro Tanpa Pagu'], $pratinjau->keys()->all());
        $this->assertEquals(3_000_000, $pratinjau['Biro Melebihi']['kelebihan']);
        $this->assertSame(3, $pratinjau['Biro Melebihi']['jumlah']);
        $this->assertTrue($pratinjau['Biro Tanpa Pagu']['pagu_belum_ditetapkan']);

        $halaman = Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionVisible('resetPengajuanMelebihiPagu')
            ->mountAction('resetPengajuanMelebihiPagu');

        $halaman
            ->setActionData(['catatan' => 'Penyesuaian pagu', 'captcha_answer' => $this->jawabanCaptchaAktif($halaman)])
            ->callMountedAction()
            ->assertNotified('3 pengajuan dikembalikan ke draf');

        foreach ([$menungguTanpaPagu, $diterimaMelebihi, $revisiMelebihi] as $pengajuan) {
            $pengajuan->refresh();
            $this->assertSame(EnumStatusPengajuan::Draft, $pengajuan->status);
            $this->assertNull($pengajuan->verifikator_id);
            $this->assertStringContainsString('karena pagu anggaran', $pengajuan->logs()->latest('id')->first()->description);
        }

        $this->assertSame(EnumStatusPengajuan::Ditolak, $ditolakTanpaPagu->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diterima, $berealisasi->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diterima, $diterimaSesuai->refresh()->status);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->pengaju->id]);

        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'rancangan'])
            ->assertCanSeeTableRecords([$menungguTanpaPagu, $diterimaMelebihi, $revisiMelebihi]);
    }

    public function test_reset_dengan_captcha_salah_tidak_mengubah_apa_pun(): void
    {
        $pengajuan = $this->pengajuan($this->unit('Biro Tanpa Pagu'), 1_000_000, EnumStatusPengajuan::Diajukan);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class),
            TestAction::make('resetPengajuanMelebihiPagu'),
            jawabanBenar: false,
        )->assertNotified('Gagal!');

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
    }

    public function test_reset_tanpa_biro_melebihi_pagu_memberi_tahu_tidak_ada_perubahan(): void
    {
        $pengajuan = $this->pengajuan($this->unit('Biro Sesuai', 10_000_000), 5_000_000, EnumStatusPengajuan::Diajukan);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class),
            TestAction::make('resetPengajuanMelebihiPagu'),
        )->assertNotified('Tidak ada pengajuan yang perlu di-reset');

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
    }
}
