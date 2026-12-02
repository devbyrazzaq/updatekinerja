<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusRealisasi;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Models\Bidang;
use App\Models\Kategori;
use App\Models\PenawaranProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Models\Periode;
use App\Models\Program;
use App\Models\RealisasiProgramKerja;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BatalkanPersetujuanPengajuanTest extends TestCase
{
    use RefreshDatabase;

    private User $pengaju;

    private UnitKerja $unit;

    private PenawaranProgramKerja $penawaran;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->pengaju = User::factory()->create();

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'start_datetime' => now(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
        $this->unit = UnitKerja::create(['name' => 'Unit A']);
        $this->penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B1', 'name' => 'B'])->id,
            'kategori_id' => Kategori::create(['code' => 'K1', 'name' => 'K'])->id,
            'program_id' => Program::create(['name' => 'P'])->id,
            'name' => 'Prokerja',
            'is_active' => true,
        ]);
    }

    private function pengajuan(EnumStatusPengajuan $status): PengajuanProgramKerja
    {
        $diverifikasi = $status !== EnumStatusPengajuan::Diajukan;

        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $this->penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => $this->pengaju->id,
            'alokasi_anggaran' => 10000000,
            'status' => $status,
            'catatan_verifikasi' => $diverifikasi ? 'Catatan lama' : null,
            'verifikator_id' => $diverifikasi ? auth()->id() : null,
            'diverifikasi_at' => $diverifikasi ? now() : null,
        ]);
    }

    private function realisasi(PengajuanProgramKerja $pengajuan, EnumStatusRealisasi $status): RealisasiProgramKerja
    {
        return RealisasiProgramKerja::create([
            'pengajuan_program_kerja_id' => $pengajuan->id,
            'name' => 'Kegiatan',
            'anggaran_digunakan' => 5000000,
            'status' => $status,
        ]);
    }

    private function assertKembaliMenungguVerifikasi(PengajuanProgramKerja $pengajuan): void
    {
        $pengajuan->refresh();

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->status);
        $this->assertNull($pengajuan->verifikator_id);
        $this->assertNull($pengajuan->diverifikasi_at);
        $this->assertNull($pengajuan->catatan_verifikasi);
    }

    public function test_aksi_per_baris_hanya_tampil_untuk_pengajuan_diterima(): void
    {
        $diterima = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $revisi = $this->pengajuan(EnumStatusPengajuan::Revisi);
        $menunggu = $this->pengajuan(EnumStatusPengajuan::Diajukan);

        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon'])
            ->assertActionVisible(TestAction::make('batalkanPersetujuan')->table($diterima))
            ->assertActionHidden(TestAction::make('batalkanPersetujuan')->table($revisi));

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionHidden(TestAction::make('batalkanPersetujuan')->table($menunggu));
    }

    public function test_aksi_per_baris_mengembalikan_pengajuan_ke_antrean_verifikasi(): void
    {
        $pengajuan = $this->pengajuan(EnumStatusPengajuan::Diterima);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon']),
            TestAction::make('batalkanPersetujuan')->table($pengajuan),
            ['alasan' => 'Salah klik setuju'],
        )->assertHasNoActionErrors()->assertNotified('Persetujuan dibatalkan');

        $this->assertKembaliMenungguVerifikasi($pengajuan);

        $log = $pengajuan->logs()->latest('id')->first();
        $this->assertSame(EnumStatusPengajuan::Diajukan, $log->status);
        $this->assertStringContainsString('membatalkan persetujuan', $log->description);
        $this->assertStringContainsString('Salah klik setuju', $log->description);

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->pengaju->id]);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertCanSeeTableRecords([$pengajuan]);
    }

    public function test_alasan_wajib_diisi(): void
    {
        $pengajuan = $this->pengajuan(EnumStatusPengajuan::Diterima);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon']),
            TestAction::make('batalkanPersetujuan')->table($pengajuan),
            ['alasan' => ''],
        )->assertHasActionErrors(['alasan' => 'required']);

        $this->assertSame(EnumStatusPengajuan::Diterima, $pengajuan->refresh()->status);
    }

    public function test_jawaban_captcha_salah_tidak_membatalkan_persetujuan(): void
    {
        $pengajuan = $this->pengajuan(EnumStatusPengajuan::Diterima);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon']),
            TestAction::make('batalkanPersetujuan')->table($pengajuan),
            ['alasan' => 'Salah klik'],
            jawabanBenar: false,
        )->assertNotified('Gagal!');

        $this->assertSame(EnumStatusPengajuan::Diterima, $pengajuan->refresh()->status);
        $this->assertNotNull($pengajuan->verifikator_id);
    }

    public function test_pengajuan_dengan_realisasi_aktif_tidak_dapat_dibatalkan(): void
    {
        $pengajuan = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $this->realisasi($pengajuan, EnumStatusRealisasi::Draft);

        $this->jalankanAksiCaptcha(
            Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon']),
            TestAction::make('batalkanPersetujuan')->table($pengajuan),
            ['alasan' => 'Salah klik'],
        )->assertNotified('Persetujuan tidak dapat dibatalkan');

        $this->assertSame(EnumStatusPengajuan::Diterima, $pengajuan->refresh()->status);
    }

    public function test_realisasi_ditolak_atau_dibatalkan_tidak_menghalangi_pembatalan(): void
    {
        $pengajuan = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $this->realisasi($pengajuan, EnumStatusRealisasi::Ditolak);
        $this->realisasi($pengajuan, EnumStatusRealisasi::Dibatalkan);

        $this->assertTrue($pengajuan->batalkanPersetujuan(auth()->id(), 'Salah klik'));
        $this->assertKembaliMenungguVerifikasi($pengajuan);
    }

    public function test_aksi_massal_hanya_tampil_di_tab_sudah_direspon(): void
    {
        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon'])
            ->assertActionVisible(TestAction::make('batalkanPersetujuanMassal')->table()->bulk());

        Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'perlu'])
            ->assertActionHidden(TestAction::make('batalkanPersetujuanMassal')->table()->bulk());
    }

    public function test_aksi_massal_membatalkan_yang_memenuhi_syarat_dan_melewati_sisanya(): void
    {
        $diterimaA = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $diterimaB = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $revisi = $this->pengajuan(EnumStatusPengajuan::Revisi);
        $berealisasi = $this->pengajuan(EnumStatusPengajuan::Diterima);
        $this->realisasi($berealisasi, EnumStatusRealisasi::Diajukan);

        $halaman = Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => 'direspon'])
            ->selectTableRecords([$diterimaA, $diterimaB, $revisi, $berealisasi]);

        $this->jalankanAksiCaptcha(
            $halaman,
            TestAction::make('batalkanPersetujuanMassal')->table()->bulk(),
            ['alasan' => 'Penyesuaian pagu'],
        )->assertHasNoActionErrors()->assertNotified('2 persetujuan pengajuan dibatalkan');

        $this->assertKembaliMenungguVerifikasi($diterimaA);
        $this->assertKembaliMenungguVerifikasi($diterimaB);
        $this->assertSame(EnumStatusPengajuan::Revisi, $revisi->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diterima, $berealisasi->refresh()->status);
    }
}
