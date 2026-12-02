<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ViewVerifikasiPengajuan;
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

class VerifikasiPengajuanPaguTest extends TestCase
{
    use RefreshDatabase;

    private TahunKerja $tahunKerja;

    private UnitKerja $unit;

    private PenawaranProgramKerja $penawaran;

    private User $pengaju;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->pengaju = User::factory()->create(['name' => 'Budi Pengaju']);

        $periode = Periode::create(['name' => 'P1', 'start_datetime' => now(), 'end_datetime' => now()->addYear()]);
        $this->tahunKerja = TahunKerja::create(['periode_id' => $periode->id, 'name' => 'TA 2026', 'start_datetime' => now(), 'end_datetime' => now()->addYear(), 'status' => EnumStatusTahunKerja::Berjalan]);
        $this->unit = UnitKerja::create(['name' => 'Unit A']);
        $this->penawaran = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B1', 'name' => 'B'])->id,
            'kategori_id' => Kategori::create(['code' => 'K1', 'name' => 'K'])->id,
            'program_id' => Program::create(['name' => 'P'])->id,
            'name' => 'Prokerja',
            'is_active' => true,
        ]);
    }

    private function tetapkanPagu(float $amount): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => $amount,
        ]);
    }

    private function pengajuan(float $alokasi = 4_000_000, EnumStatusPengajuan $status = EnumStatusPengajuan::Diajukan): PengajuanProgramKerja
    {
        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $this->penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => $this->pengaju->id,
            'alokasi_anggaran' => $alokasi,
            'aktifitas' => 'Seminar nasional',
            'status' => $status,
            'verifikator_id' => $status === EnumStatusPengajuan::Diajukan ? null : auth()->id(),
            'diverifikasi_at' => $status === EnumStatusPengajuan::Diajukan ? null : now(),
        ]);
    }

    public function test_verifikasi_terkunci_bila_pagu_belum_ditetapkan(): void
    {
        $pengajuan = $this->pengajuan();

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionVisible(TestAction::make('verifikasi')->table($pengajuan))
            ->assertActionDisabled(TestAction::make('verifikasi')->table($pengajuan))
            ->callAction(TestAction::make('verifikasi')->table($pengajuan), ['hasil' => 'setuju']);

        $this->assertSame(
            'Pagu anggaran unit kerja belum ditetapkan, pengajuan ini tidak dapat diverifikasi.',
            $pengajuan->alasanVerifikasiTerkunciPagu(),
        );

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
    }

    public function test_verifikasi_terkunci_bila_melebihi_sisa_pagu(): void
    {
        $this->tetapkanPagu(10_000_000);
        $this->pengajuan(7_000_000, EnumStatusPengajuan::Diterima);
        $pengajuan = $this->pengajuan(4_000_000);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionDisabled(TestAction::make('verifikasi')->table($pengajuan));

        $this->assertSame(
            'Pengajuan melebihi sisa pagu anggaran unit kerja (sisa Rp 3.000.000), pengajuan ini tidak dapat diverifikasi.',
            $pengajuan->alasanVerifikasiTerkunciPagu(),
        );
    }

    public function test_verifikasi_dapat_dilakukan_bila_masih_dalam_pagu(): void
    {
        $this->tetapkanPagu(10_000_000);
        $pengajuan = $this->pengajuan();

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionEnabled(TestAction::make('verifikasi')->table($pengajuan))
            ->callAction(TestAction::make('verifikasi')->table($pengajuan), ['hasil' => 'setuju'])
            ->assertHasNoActionErrors();

        $this->assertSame(EnumStatusPengajuan::Diterima, $pengajuan->refresh()->status);
    }

    public function test_halaman_detail_mengunci_terima_dan_revisi_bila_pagu_belum_ditetapkan(): void
    {
        $pengajuan = $this->pengajuan();

        Livewire::test(ViewVerifikasiPengajuan::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionDisabled('terima')
            ->assertActionDisabled('revisi');
    }

    public function test_verifikasi_massal_melewati_pengajuan_tanpa_pagu(): void
    {
        $pengajuan = $this->pengajuan();

        Livewire::test(ListVerifikasiPengajuans::class)
            ->selectTableRecords([$pengajuan])
            ->callAction(TestAction::make('verifikasiMassal')->table()->bulk(), ['hasil' => 'setuju'])
            ->assertNotified('0 pengajuan diverifikasi');

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
    }

    public function test_verifikasi_massal_berhenti_saat_sisa_pagu_habis(): void
    {
        $this->tetapkanPagu(10_000_000);
        $pertama = $this->pengajuan(6_000_000);
        $kedua = $this->pengajuan(6_000_000);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->selectTableRecords([$pertama, $kedua])
            ->callAction(TestAction::make('verifikasiMassal')->table()->bulk(), ['hasil' => 'setuju'])
            ->assertNotified('1 pengajuan diverifikasi');

        $this->assertSame(EnumStatusPengajuan::Diterima, $pertama->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diajukan, $kedua->refresh()->status);
    }

    public function test_verifikasi_massal_hanya_tampil_di_tab_perlu_diverifikasi(): void
    {
        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertActionVisible(TestAction::make('verifikasiMassal')->table()->bulk());

        foreach (['direspon', 'ditolak'] as $tab) {
            Livewire::test(ListVerifikasiPengajuans::class, ['activeTab' => $tab])
                ->assertActionHidden(TestAction::make('verifikasiMassal')->table()->bulk());
        }
    }

    public function test_aktivitas_dan_pengaju_tampil_sebagai_deskripsi_kolom(): void
    {
        $pengajuan = $this->pengajuan();

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertTableColumnHasDescription('penawaranProgramKerja.name', 'Seminar nasional', $pengajuan)
            ->assertTableColumnHasDescription('unitKerja.name', 'Diajukan oleh Budi Pengaju', $pengajuan)
            ->assertTableColumnDoesNotExist('aktifitas')
            ->assertTableColumnDoesNotExist('user.name');
    }
}
