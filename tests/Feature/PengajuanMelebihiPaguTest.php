<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ListPengajuanProgramKerjas;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ViewPengajuanProgramKerja;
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
use Tests\TestCase;

/**
 * Biro tidak bisa mengajukan pengajuan yang membuat total pengajuan beredarnya
 * (diajukan + diterima) melampaui pagu, atau selama pagunya belum ditetapkan —
 * tetapi pengajuan tersebut tetap bisa disimpan sebagai draf.
 */
class PengajuanMelebihiPaguTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private UnitKerja $unit;

    private PenawaranProgramKerja $penawaran;

    protected function setUp(): void
    {
        parent::setUp();

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $this->tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'tahun' => 2026, 'start_datetime' => now(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
        $this->unit = UnitKerja::create(['name' => 'Fakultas Teknik']);
        $this->penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B1', 'name' => 'B'])->id,
            'kategori_id' => Kategori::create(['code' => 'K1', 'name' => 'K'])->id,
            'program_id' => Program::create(['name' => 'P'])->id,
            'name' => 'Prokerja',
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unit->id]));
    }

    private function pagu(float $amount): void
    {
        PaguAnggaran::create(['tahun_kerja_id' => $this->tahunKerja->id, 'unit_kerja_id' => $this->unit->id, 'amount' => $amount]);
    }

    private function pengajuan(float $alokasi, EnumStatusPengajuan $status): PengajuanProgramKerja
    {
        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $this->penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => $alokasi,
            'status' => $status,
        ]);
    }

    public function test_alasan_menghitung_pengajuan_diajukan_dan_diterima(): void
    {
        $this->pagu(10_000_000);
        $this->pengajuan(4_000_000, EnumStatusPengajuan::Diterima);
        $this->pengajuan(3_000_000, EnumStatusPengajuan::Diajukan);
        // Draf, revisi, dan ditolak tidak memakai pagu.
        $this->pengajuan(9_000_000, EnumStatusPengajuan::Draft);
        $this->pengajuan(9_000_000, EnumStatusPengajuan::Ditolak);

        $muat = $this->pengajuan(3_000_000, EnumStatusPengajuan::Draft);
        $lebih = $this->pengajuan(5_000_000, EnumStatusPengajuan::Draft);

        $this->assertNull($muat->alasanTidakDapatDiajukan());
        $this->assertSame(
            'Anggaran yang diajukan melebihi pagu sebesar Rp 2.000.000 (sisa pagu yang dapat diajukan Rp 3.000.000). Turunkan nominal pengajuan, atau simpan sebagai draf terlebih dahulu.',
            $lebih->alasanTidakDapatDiajukan(),
        );
    }

    public function test_aksi_ajukan_di_halaman_detail_terkunci_bila_melebihi_pagu(): void
    {
        $this->pagu(5_000_000);
        $pengajuan = $this->pengajuan(6_000_000, EnumStatusPengajuan::Draft);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionVisible('ajukan')
            ->assertActionDisabled('ajukan')
            ->callAction('ajukan');

        $this->assertSame(EnumStatusPengajuan::Draft, $pengajuan->refresh()->status);
    }

    public function test_aksi_ajukan_kembali_terkunci_bila_pagu_belum_ditetapkan(): void
    {
        $pengajuan = $this->pengajuan(1_000_000, EnumStatusPengajuan::Revisi);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionDisabled('ajukanKembali');

        $this->assertStringContainsString('Pagu anggaran unit kerja belum ditetapkan', $pengajuan->alasanTidakDapatDiajukan());
    }

    public function test_aksi_ajukan_di_tabel_terkunci_bila_melebihi_pagu_dan_terbuka_bila_muat(): void
    {
        $this->pagu(5_000_000);
        $lebih = $this->pengajuan(6_000_000, EnumStatusPengajuan::Draft);
        $muat = $this->pengajuan(5_000_000, EnumStatusPengajuan::Draft);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertActionDisabled(TestAction::make('ajukan')->table($lebih))
            ->assertActionEnabled(TestAction::make('ajukan')->table($muat))
            ->callAction(TestAction::make('ajukan')->table($muat))
            ->assertNotified('Pengajuan berhasil diajukan');

        $this->assertSame(EnumStatusPengajuan::Diajukan, $muat->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Draft, $lebih->refresh()->status);
    }

    public function test_aksi_massal_ajukan_hanya_mengajukan_yang_belum_diajukan_dan_muat_pagu(): void
    {
        $this->pagu(5_000_000);
        $draf = $this->pengajuan(3_000_000, EnumStatusPengajuan::Draft);
        $revisi = $this->pengajuan(2_000_000, EnumStatusPengajuan::Revisi);
        $melampaui = $this->pengajuan(1_000_000, EnumStatusPengajuan::Draft);

        // Tiap pengajuan muat sendiri-sendiri, tetapi yang ketiga melampaui pagu
        // setelah dua pengajuan sebelumnya ikut membebaninya.
        Livewire::test(ListPengajuanProgramKerjas::class)
            ->selectTableRecords([$draf, $revisi, $melampaui])
            ->callAction(TestAction::make('ajukanMassal')->table()->bulk())
            ->assertNotified('2 pengajuan berhasil diajukan');

        $this->assertSame(EnumStatusPengajuan::Diajukan, $draf->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diajukan, $revisi->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Draft, $melampaui->refresh()->status);
        $this->assertSame(1, $draf->logs()->where('status', EnumStatusPengajuan::Diajukan->value)->count());
    }

    public function test_pengajuan_yang_sudah_diajukan_tidak_dapat_dipilih_untuk_aksi_massal(): void
    {
        $this->pagu(5_000_000);
        $diajukan = $this->pengajuan(1_000_000, EnumStatusPengajuan::Diajukan);
        $draf = $this->pengajuan(1_000_000, EnumStatusPengajuan::Draft);

        $table = Livewire::test(ListPengajuanProgramKerjas::class)->instance()->getTable();

        $this->assertFalse($table->isRecordSelectable($diajukan));
        $this->assertTrue($table->isRecordSelectable($draf));
    }

    public function test_kartu_peringatan_menyebut_kelebihan_termasuk_draf(): void
    {
        $this->pagu(10_000_000);
        $this->pengajuan(8_000_000, EnumStatusPengajuan::Diterima);
        $this->pengajuan(4_500_000, EnumStatusPengajuan::Draft);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Anggaran pengajuan melebihi pagu')
            ->assertSee('hanya dapat disimpan sebagai draf')
            ->assertSee('Total Pengajuan')
            ->assertSee('Rp 12.500.000')
            ->assertSee('Rp 2.500.000')
            ->assertDontSee('realisasi baru tertahan');
    }

    public function test_kartu_pagu_belum_ditetapkan_menjelaskan_hanya_bisa_draf(): void
    {
        $this->pengajuan(1_000_000, EnumStatusPengajuan::Draft);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertSee('Pagu belum ditetapkan')
            ->assertSee('Pengajuan tetap dapat disimpan sebagai draf, tetapi belum dapat diajukan sampai pagu ditetapkan.');
    }
}
