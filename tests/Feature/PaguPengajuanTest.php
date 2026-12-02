<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPagu;
use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusRealisasi;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ListPengajuanProgramKerjas;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ViewPengajuanProgramKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Widgets\PengajuanProgramKerjaOverview;
use App\Filament\Resources\RealisasiProgramKerjas\Pages\ListRealisasiProgramKerjas;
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
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pengajuan yang melampaui pagu hanya bisa disimpan sebagai draf (lihat
 * PengajuanMelebihiPaguTest). Realisasi baru unit kerja dikunci selama total
 * pengajuan yang diterima melampaui pagu — mis. setelah pimpinan menurunkan pagu —
 * sampai alokasinya diturunkan lewat aksi Ubah Anggaran.
 */
class PaguPengajuanTest extends TestCase
{
    use RefreshDatabase;

    protected TahunKerja $tahunKerja;

    protected UnitKerja $unit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filament.default_filesystem_disk'));

        $periode = Periode::create([
            'name' => 'Periode 2026',
            'start_datetime' => now(),
            'end_datetime' => now()->addYear(),
        ]);

        $this->tahunKerja = TahunKerja::create([
            'periode_id' => $periode->id,
            'name' => 'TA 2026',
            'tahun' => 2026,
            'start_datetime' => now(),
            'end_datetime' => now()->addYear(),
            'status' => EnumStatusTahunKerja::Berjalan,
        ]);

        $this->unit = UnitKerja::create(['name' => 'Fakultas Teknik']);

        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unit->id]));
    }

    public function test_status_pagu_belum_ditetapkan_saat_pagu_nol(): void
    {
        $pengajuan = $this->pengajuan(10_000_000, EnumStatusPengajuan::Diajukan);

        $this->assertSame(EnumStatusPagu::BelumDitetapkan, $pengajuan->statusPagu());

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertCanSeeTableRecords([$pengajuan])
            ->assertSee('Pagu belum ditetapkan')
            ->assertSee('Fakultas Teknik');
    }

    public function test_pengajuan_yang_belum_diterima_hanya_diukur_terhadap_sisa_pagu(): void
    {
        $this->pagu(10_000_000);

        $diterima = $this->pengajuan(6_000_000, EnumStatusPengajuan::Diterima);
        $masihMuat = $this->pengajuan(4_000_000, EnumStatusPengajuan::Diajukan);
        $melampaui = $this->pengajuan(5_000_000, EnumStatusPengajuan::Draft);
        $ditolak = $this->pengajuan(50_000_000, EnumStatusPengajuan::Ditolak);

        $this->assertSame(EnumStatusPagu::SesuaiPagu, $diterima->statusPagu());
        $this->assertSame(EnumStatusPagu::SesuaiPagu, $masihMuat->statusPagu());
        $this->assertSame(EnumStatusPagu::MelebihiSisaPagu, $melampaui->statusPagu());
        $this->assertNull($ditolak->statusPagu());

        // Kartu peringatan menghitung seluruh rencana anggaran termasuk draf (6 + 4 + 5
        // = 15 jt dari pagu 10 jt), sedangkan yang ditolak diabaikan.
        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Anggaran pengajuan melebihi pagu')
            ->assertSee('Rp 5.000.000');
    }

    public function test_pagu_diturunkan_mengunci_realisasi_sampai_alokasi_disesuaikan(): void
    {
        $pagu = $this->pagu(100_000_000);
        $pengajuan = $this->pengajuan(80_000_000, EnumStatusPengajuan::Diterima);
        $realisasi = $this->realisasi($pengajuan);

        $this->assertTrue($realisasi->dapatDiajukan());

        // Pimpinan menurunkan pagu dari 100 jt menjadi 50 jt.
        $pagu->update(['amount' => 50_000_000]);

        $this->assertSame(EnumStatusPagu::MelebihiPagu, $pengajuan->statusPagu());
        $this->assertFalse($realisasi->fresh()->dapatDiajukan());

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Anggaran pengajuan melebihi pagu')
            ->assertSee('Kelebihan')
            ->assertSee('Rp 30.000.000');

        Livewire::test(ListRealisasiProgramKerjas::class)
            ->callAction(TestAction::make('ajukanRealisasi')->table($realisasi), $this->dataProposal())
            ->assertNotified('Pengajuan yang diterima melebihi pagu');

        $this->assertSame(EnumStatusRealisasi::Draft, $realisasi->fresh()->status);

        // Unit kerja menurunkan plotting anggaran pengajuan yang sudah diterima.
        Livewire::test(ListPengajuanProgramKerjas::class)
            ->callAction(TestAction::make('ubahAlokasi')->table($pengajuan), ['alokasi_anggaran' => 50_000_000])
            ->assertHasNoFormErrors()
            ->assertNotified('Alokasi anggaran diperbarui');

        $this->assertEquals(50_000_000, (float) $pengajuan->fresh()->alokasi_anggaran);
        $this->assertSame(EnumStatusPengajuan::Diterima, $pengajuan->fresh()->status);
        $this->assertTrue($realisasi->fresh()->dapatDiajukan());

        Livewire::test(ListRealisasiProgramKerjas::class)
            ->callAction(TestAction::make('ajukanRealisasi')->table($realisasi), $this->dataProposal())
            ->assertNotified('Realisasi berhasil diajukan');
    }

    public function test_perbaikan_revisi_tidak_terkunci_pelampauan_pagu(): void
    {
        $this->pagu(5_000_000);
        $pengajuan = $this->pengajuan(10_000_000, EnumStatusPengajuan::Diterima);
        $realisasi = $this->realisasi($pengajuan, EnumStatusRealisasi::Revisi);

        $this->assertTrue($realisasi->dapatDiajukan());
    }

    public function test_ubah_anggaran_hanya_untuk_pengajuan_diterima(): void
    {
        $this->pagu(10_000_000);
        $draf = $this->pengajuan(1_000_000, EnumStatusPengajuan::Draft);
        $diajukan = $this->pengajuan(1_000_000, EnumStatusPengajuan::Diajukan);
        $diterima = $this->pengajuan(1_000_000, EnumStatusPengajuan::Diterima);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertActionHidden(TestAction::make('ubahAlokasi')->table($draf))
            ->assertActionHidden(TestAction::make('ubahAlokasi')->table($diajukan))
            ->assertActionVisible(TestAction::make('ubahAlokasi')->table($diterima));

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $diterima->getRouteKey()])
            ->assertActionVisible('ubahAlokasi')
            ->assertSee(EnumStatusPagu::SesuaiPagu->getLabel());
    }

    public function test_ubah_anggaran_tidak_boleh_di_bawah_anggaran_yang_dipakai_realisasi(): void
    {
        $this->pagu(10_000_000);
        $pengajuan = $this->pengajuan(8_000_000, EnumStatusPengajuan::Diterima);
        $this->realisasi($pengajuan, EnumStatusRealisasi::Diajukan, anggaranDigunakan: 6_000_000);
        $this->realisasi($pengajuan, EnumStatusRealisasi::Draft, anggaranDigunakan: 2_000_000);

        // Hanya realisasi yang sudah berjalan (6 jt) yang menjadi batas bawah.
        Livewire::test(ListPengajuanProgramKerjas::class)
            ->callAction(TestAction::make('ubahAlokasi')->table($pengajuan), ['alokasi_anggaran' => 5_000_000])
            ->assertHasFormErrors(['alokasi_anggaran']);

        $this->assertEquals(8_000_000, (float) $pengajuan->fresh()->alokasi_anggaran);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->callAction(TestAction::make('ubahAlokasi')->table($pengajuan), ['alokasi_anggaran' => 6_000_000])
            ->assertHasNoFormErrors();

        $this->assertEquals(6_000_000, (float) $pengajuan->fresh()->alokasi_anggaran);
        $this->assertDatabaseHas('pengajuan_program_kerja_logs', [
            'pengajuan_program_kerja_id' => $pengajuan->id,
            'status' => EnumStatusPengajuan::Diterima->value,
        ]);
        $this->assertStringContainsString(
            'alokasi anggaran dari',
            $pengajuan->logs()->latest('id')->value('description'),
        );
    }

    public function test_ubah_anggaran_tetap_boleh_melebihi_pagu_dengan_peringatan(): void
    {
        $this->pagu(10_000_000);
        $pengajuan = $this->pengajuan(5_000_000, EnumStatusPengajuan::Diterima);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->callAction(TestAction::make('ubahAlokasi')->table($pengajuan), ['alokasi_anggaran' => 12_000_000])
            ->assertHasNoFormErrors()
            ->assertNotified('Alokasi anggaran diperbarui');

        $this->assertEquals(12_000_000, (float) $pengajuan->fresh()->alokasi_anggaran);
        $this->assertSame(EnumStatusPagu::MelebihiPagu, $pengajuan->fresh()->statusPagu());
    }

    public function test_ringkasan_menampilkan_periode_tahun_kerja_pagu_diajukan_dan_selisih(): void
    {
        $this->pagu(10_000_000);
        $this->pengajuan(6_000_000, EnumStatusPengajuan::Diterima);
        $this->pengajuan(3_000_000, EnumStatusPengajuan::Draft);
        $this->pengajuan(50_000_000, EnumStatusPengajuan::Ditolak);

        $widget = Livewire::test(PengajuanProgramKerjaOverview::class, ['unitKerjaId' => $this->unit->id])
            ->assertSee('Periode 2026')
            ->assertSee('TA 2026')
            ->assertSee('Rp 10.000.000')
            ->assertSee('Rp 9.000.000')
            ->assertSee('Rp 1.000.000');

        $this->assertSame(10_000_000.0, $widget->instance()->batasPagu());
        $this->assertSame(9_000_000.0, $widget->instance()->totalDiajukan());
        $this->assertSame(6_000_000.0, $widget->instance()->totalDiterima());
        $this->assertSame(1_000_000.0, $widget->instance()->selisih());
        $this->assertSame('success', $widget->instance()->warnaSelisih());
    }

    public function test_ringkasan_menghitung_program_kerja_dan_pengajuan_yang_sudah_dan_belum_diajukan(): void
    {
        $this->pagu(100_000_000);
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Diterima);
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Diajukan);
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Draft);
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Revisi);
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Ditolak);

        // Setiap pengajuan membuat program kerjanya sendiri: lima program kerja, dua di
        // antaranya sudah diajukan. Pengajuan yang ditolak tidak ikut dihitung.
        $widget = Livewire::test(PengajuanProgramKerjaOverview::class, ['unitKerjaId' => $this->unit->id])
            ->assertSee('Total Program Kerja')
            ->assertSee('2 sudah diajukan · 3 belum diajukan')
            ->assertSee('Total Pengajuan Program Kerja')
            ->assertSee('2 sudah diajukan · 2 belum diajukan (draf/revisi)');

        $this->assertSame(5, $widget->instance()->jumlahProgramKerja());
        $this->assertSame(2, $widget->instance()->jumlahProgramKerjaDiajukan());
        $this->assertSame(4, $widget->instance()->jumlahPengajuan());
        $this->assertSame(2, $widget->instance()->jumlahPengajuanDiajukan());
    }

    public function test_ringkasan_menandai_usulan_yang_melampaui_pagu(): void
    {
        $this->pagu(10_000_000);
        $this->pengajuan(6_000_000, EnumStatusPengajuan::Diterima);
        $this->pengajuan(7_000_000, EnumStatusPengajuan::Diajukan);

        $widget = Livewire::test(PengajuanProgramKerjaOverview::class, ['unitKerjaId' => $this->unit->id])
            ->assertSee('Diajukan Melebihi Pagu')
            ->assertSee('−Rp 3.000.000', false);

        $this->assertSame(-3_000_000.0, $widget->instance()->selisih());
        $this->assertSame('warning', $widget->instance()->warnaSelisih());
    }

    public function test_ringkasan_saat_pagu_belum_ditetapkan(): void
    {
        $this->pengajuan(5_000_000, EnumStatusPengajuan::Diajukan);

        // Pagu yang belum ditetapkan dihitung Rp 0: selisihnya minus seluruh pengajuan.
        $widget = Livewire::test(PengajuanProgramKerjaOverview::class, ['unitKerjaId' => $this->unit->id])
            ->assertSee('Pagu belum ditetapkan, dihitung dari Rp 0')
            ->assertSee('−Rp 5.000.000', false);

        $this->assertSame(-5_000_000.0, $widget->instance()->selisih());
        $this->assertSame('warning', $widget->instance()->warnaSelisih());
    }

    protected function pagu(float $amount): PaguAnggaran
    {
        return PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => $amount,
        ]);
    }

    protected function pengajuan(float $alokasi, EnumStatusPengajuan $status): PengajuanProgramKerja
    {
        $penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::firstOrCreate(['code' => 'B1'], ['name' => 'Akademik'])->id,
            'kategori_id' => Kategori::firstOrCreate(['code' => 'K1'], ['name' => 'Pendidikan'])->id,
            'program_id' => Program::firstOrCreate(['name' => 'Tridharma'])->id,
            'name' => 'Kegiatan '.fake()->unique()->word(),
            'is_active' => true,
        ]);

        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => $alokasi,
            'aktifitas' => 'Pelaksanaan kegiatan.',
            'status' => $status,
        ]);
    }

    protected function realisasi(
        PengajuanProgramKerja $pengajuan,
        EnumStatusRealisasi $status = EnumStatusRealisasi::Draft,
        float $anggaranDigunakan = 1_000_000,
    ): RealisasiProgramKerja {
        return RealisasiProgramKerja::factory()->create([
            'pengajuan_program_kerja_id' => $pengajuan->id,
            'anggaran_digunakan' => $anggaranDigunakan,
            'status' => $status,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function dataProposal(): array
    {
        return ['proposal_path' => [UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf')]];
    }
}
