<?php

namespace Tests\Feature;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\CreatePengajuanProgramKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\EditPengajuanProgramKerja;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ListPengajuanProgramKerjas;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ViewPengajuanProgramKerja;
use App\Filament\Resources\PengajuanProgramKerjas\PengajuanProgramKerjaResource;
use App\Filament\Resources\PerencanaanPengajuanProgramKerjas\Pages\CreatePerencanaanPengajuanProgramKerja;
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
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PengajuanProgramKerjaFormTest extends TestCase
{
    use RefreshDatabase;

    protected UnitKerja $unit;

    protected TahunKerja $tahunKerja;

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

        $this->unit = UnitKerja::create(['name' => 'Fakultas Teknik']);

        $this->actingAs(User::factory()->create(['unit_kerja_id' => $this->unit->id]));
    }

    protected function seedPenawaran(): PenawaranProgramKerja
    {
        return PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B1', 'name' => 'Pendidikan'])->id,
            'kategori_id' => Kategori::create(['code' => 'K1', 'name' => 'Rutin'])->id,
            'program_id' => Program::create(['name' => 'Tridharma'])->id,
            'name' => 'Riset Unggulan',
            'target' => '10 judul',
            'is_active' => true,
        ]);
    }

    public function test_create_page_renders(): void
    {
        Livewire::test(CreatePengajuanProgramKerja::class)->assertOk();
    }

    public function test_ringkasan_anggaran_tampil_dari_awal_tanpa_memilih_program_kerja(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        // Hanya pengajuan diterima yang membebani pagu: 2jt. Draf dan ditolak diabaikan.
        foreach ([
            [2_000_000, EnumStatusPengajuan::Diterima],
            [1_000_000, EnumStatusPengajuan::Draft],
            [5_000_000, EnumStatusPengajuan::Ditolak],
        ] as [$alokasi, $status]) {
            PengajuanProgramKerja::create([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => $alokasi,
                'status' => $status->value,
            ]);
        }

        // Tanpa memilih program kerja, ringkasan sudah tampil mengikuti unit pengguna.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->assertSee('Ringkasan Anggaran')
            ->assertSee('Rp 10.000.000') // total anggaran (pagu)
            ->assertSee('Rp 2.000.000')  // dana disetujui (hanya yang diterima)
            ->assertSee('Rp 8.000.000'); // sisa anggaran
    }

    public function test_detail_program_kerja_tampil_setelah_memilih(): void
    {
        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm(['penawaran_program_kerja_id' => $penawaran->id])
            ->assertSee('Riset Unggulan')
            ->assertSee('10 judul')
            ->assertSee('Belum ada pengajuan untuk program kerja ini.');
    }

    public function test_menunggu_pilihan_menampilkan_program_kerja_yang_belum_dianggarkan(): void
    {
        $dianggarkan = $this->seedPenawaran();
        $ditolak = $dianggarkan->replicate()->fill(['name' => 'Seminar Ditolak']);
        $ditolak->save();
        $belum = $dianggarkan->replicate()->fill(['name' => 'Pengabdian Desa Binaan']);
        $belum->save();
        $dianggarkan->replicate()->fill(['name' => 'Program Nonaktif', 'is_active' => false])->save();
        $dianggarkan->replicate()->fill([
            'name' => 'Program Unit Lain',
            'unit_kerja_id' => UnitKerja::create(['name' => 'Fakultas Hukum'])->id,
        ])->save();

        foreach ([[$dianggarkan, EnumStatusPengajuan::Draft], [$ditolak, EnumStatusPengajuan::Ditolak]] as [$penawaran, $status]) {
            PengajuanProgramKerja::create([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => 1_000_000,
                'status' => $status->value,
            ]);
        }

        // Pengajuan yang ditolak tidak membuat program kerjanya dianggap sudah dianggarkan;
        // program nonaktif dan program unit lain tidak ikut tampil.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->assertSee('Sudah Dianggarkan')
            ->assertSee('Belum Dianggarkan (2)')
            ->assertSee('Pengabdian Desa Binaan')
            ->assertSee('Seminar Ditolak')
            ->assertDontSee('Program Nonaktif')
            ->assertDontSee('Program Unit Lain');
    }

    public function test_program_kerja_nonaktif_tidak_dapat_dipilih(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $nonaktif = $this->seedPenawaran();
        $nonaktif->update(['is_active' => false]);

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->assertDontSee('Riset Unggulan')
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $nonaktif->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasFormErrors(['penawaran_program_kerja_id']);

        $this->assertDatabaseCount('pengajuan_program_kerjas', 0);
    }

    public function test_pengajuan_lama_tetap_menampilkan_program_kerja_yang_kini_nonaktif(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 1_000_000,
            'aktifitas' => 'Aktivitas lama',
            'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            'status' => EnumStatusPengajuan::Draft->value,
        ]);

        $penawaran->update(['is_active' => false]);

        Livewire::test(EditPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertSee('Riset Unggulan')
            ->fillForm(['aktifitas' => 'Aktivitas baru'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($penawaran->id, $pengajuan->refresh()->penawaran_program_kerja_id);
    }

    public function test_detail_menampilkan_pengajuan_yang_sudah_ada(): void
    {
        $penawaran = $this->seedPenawaran();

        PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 2_000_000,
            'status' => EnumStatusPengajuan::Diterima->value,
        ]);

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm(['penawaran_program_kerja_id' => $penawaran->id])
            ->assertSee('Sudah ada 1 pengajuan untuk program kerja ini.')
            ->assertSee('Fakultas Teknik');
    }

    public function test_program_kerja_hanya_dari_unit_kerja_terpilih(): void
    {
        $penawaranUnitIni = $this->seedPenawaran();

        $unitLain = UnitKerja::create(['name' => 'Fakultas Ekonomi']);
        $penawaranUnitLain = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $unitLain->id,
            'bidang_id' => Bidang::create(['code' => 'B2', 'name' => 'Ekonomi'])->id,
            'kategori_id' => Kategori::create(['code' => 'K2', 'name' => 'Non Rutin'])->id,
            'program_id' => Program::create(['name' => 'Kewirausahaan'])->id,
            'name' => 'Program Unit Lain',
            'is_active' => true,
        ]);

        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        // Program kerja dari unit lain harus ditolak untuk unit yang dipilih.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaranUnitLain->id,
                'alokasi_anggaran' => 1_000_000,
            ])
            ->call('create')
            ->assertHasFormErrors(['penawaran_program_kerja_id']);

        // Program kerja dari unit yang sama harus lolos.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaranUnitIni->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_estimasi_kegiatan_opsional_dapat_disimpan(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
                'estimasi_mulai' => '2026-08-01 09:00:00',
                'estimasi_selesai' => '2026-08-02 17:00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengajuan_program_kerjas', [
            'penawaran_program_kerja_id' => $penawaran->id,
            'estimasi_mulai' => '2026-08-01 09:00:00',
            'estimasi_selesai' => '2026-08-02 17:00:00',
        ]);
    }

    public function test_estimasi_selesai_harus_setelah_mulai(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        $data = [
            'unit_kerja_id' => $this->unit->id,
            'penawaran_program_kerja_id' => $penawaran->id,
            'alokasi_anggaran' => 1_000_000,
            'aktifitas' => 'Penyusunan proposal riset.',
            'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
        ];

        // Selesai sebelum mulai harus gagal.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                ...$data,
                'estimasi_mulai' => '2026-08-02 09:00:00',
                'estimasi_selesai' => '2026-08-01 09:00:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['estimasi_selesai']);

        // Selesai setelah mulai harus lolos.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                ...$data,
                'estimasi_mulai' => '2026-08-01 09:00:00',
                'estimasi_selesai' => '2026-08-02 09:00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_deskripsi_kegiatan_wajib_diisi(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'deskripsi_kegiatan' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['deskripsi_kegiatan']);
    }

    public function test_tombol_utama_menyimpan_sebagai_diajukan(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengajuan_program_kerjas', [
            'penawaran_program_kerja_id' => $penawaran->id,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);
    }

    public function test_simpan_sebagai_draft(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('createAsDraft')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pengajuan_program_kerjas', [
            'penawaran_program_kerja_id' => $penawaran->id,
            'status' => EnumStatusPengajuan::Draft->value,
        ]);
    }

    /**
     * Pengajuan hanyalah usulan, sehingga nominalnya boleh melampaui sisa pagu.
     * Pagu baru mengikat saat realisasi diajukan.
     */
    public function test_alokasi_melebihi_sisa_pagu_tidak_dapat_diajukan_tetapi_bisa_disimpan_sebagai_draf(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        // Pengajuan diterima dan yang masih menunggu verifikasi sama-sama memakai pagu.
        foreach ([[3_000_000, EnumStatusPengajuan::Diterima], [1_000_000, EnumStatusPengajuan::Diajukan]] as [$alokasi, $status]) {
            PengajuanProgramKerja::create([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => $alokasi,
                'status' => $status->value,
            ]);
        }

        $isian = [
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 7_000_000,
            'aktifitas' => 'Penyusunan proposal riset.',
            'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
        ];

        // Sisa pagu yang dapat diajukan = 10jt - 4jt = 6jt; pengajuan 7jt lebih 1jt.
        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm($isian)
            ->assertSee('Anggaran Anda melebihi pagu sebesar Rp 1.000.000')
            ->call('create')
            ->assertNotified('Pengajuan belum dapat diajukan');

        $this->assertDatabaseMissing(PengajuanProgramKerja::class, ['alokasi_anggaran' => 7_000_000]);

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm($isian)
            ->call('createAsDraft')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(PengajuanProgramKerja::class, [
            'alokasi_anggaran' => 7_000_000,
            'status' => EnumStatusPengajuan::Draft->value,
        ]);
    }

    public function test_alokasi_dalam_sisa_pagu_dapat_diajukan(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => 6_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->assertSee('Sisa pagu yang dapat diajukan: Rp 10.000.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(PengajuanProgramKerja::class, [
            'alokasi_anggaran' => 6_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);
    }

    public function test_pengajuan_tanpa_pagu_hanya_dapat_disimpan_sebagai_draf(): void
    {
        $penawaran = $this->seedPenawaran();

        $isian = [
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 3_000_000,
            'aktifitas' => 'Penyusunan proposal riset.',
            'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
        ];

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->assertSee('Pengajuan hanya dapat disimpan sebagai draf.')
            ->fillForm($isian)
            ->call('create')
            ->assertNotified('Pengajuan belum dapat diajukan');

        $this->assertDatabaseCount(PengajuanProgramKerja::class, 0);

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm($isian)
            ->call('createAsDraft')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(PengajuanProgramKerja::class, [
            'penawaran_program_kerja_id' => $penawaran->id,
            'alokasi_anggaran' => 3_000_000,
            'status' => EnumStatusPengajuan::Draft->value,
        ]);
    }

    /**
     * Pengajuan tahun mendatang disusun lewat menu grup Perencanaan, dan perhitungan
     * anggarannya wajib mengikuti tahun kerja milik program yang dipilih — bukan tahun
     * kerja yang sedang berjalan. Tanpa itu, pengajuan tahun mendatang akan diukur
     * terhadap pagu tahun berjalan.
     */
    public function test_pengajuan_tahun_perencanaan_diukur_terhadap_pagu_tahunnya_sendiri(): void
    {
        $perencanaan = TahunKerja::create([
            'periode_id' => $this->tahunKerja->periode_id,
            'name' => 'TA 2027',
            'tahun' => 2027,
            'start_datetime' => now()->addYear(),
            'end_datetime' => now()->addYears(2),
            'status' => EnumStatusTahunKerja::Perencanaan,
        ]);

        // Pagu tahun berjalan besar, pagu tahun perencanaan kecil.
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 100_000_000,
        ]);
        PaguAnggaran::create([
            'tahun_kerja_id' => $perencanaan->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 5_000_000,
        ]);

        $penawaranPerencanaan = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $perencanaan->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => Bidang::create(['code' => 'B2', 'name' => 'Penelitian'])->id,
            'kategori_id' => Kategori::create(['code' => 'K2', 'name' => 'Pengembangan'])->id,
            'program_id' => Program::create(['name' => 'Tridharma 2027'])->id,
            'name' => 'Program 2027',
            'is_active' => true,
        ]);

        // Sisa anggaran yang ditampilkan mengikuti pagu 2027 (5jt), bukan pagu 2026 (100jt).
        Livewire::test(CreatePerencanaanPengajuanProgramKerja::class)
            ->fillForm([
                'penawaran_program_kerja_id' => $penawaranPerencanaan->id,
                'unit_kerja_id' => $this->unit->id,
            ])
            ->assertSee('Sisa pagu yang dapat diajukan: Rp 5.000.000')
            ->assertDontSee('Rp 100.000.000');

        Livewire::test(CreatePerencanaanPengajuanProgramKerja::class)
            ->fillForm([
                'penawaran_program_kerja_id' => $penawaranPerencanaan->id,
                'unit_kerja_id' => $this->unit->id,
                'alokasi_anggaran' => 5_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan 2027.</p>',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(PengajuanProgramKerja::class, [
            'penawaran_program_kerja_id' => $penawaranPerencanaan->id,
            'alokasi_anggaran' => 5_000_000,
        ]);
    }

    public function test_log_dibuat_saat_pengajuan_diajukan(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Penyusunan proposal riset.',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $log = PengajuanProgramKerja::firstOrFail()->logs()->firstOrFail();

        $this->assertEquals(EnumStatusPengajuan::Diajukan, $log->status);
        $this->assertStringContainsString('mengajukan', $log->description);
        $this->assertStringContainsString('Riset Unggulan', $log->description);
        $this->assertEquals(1_000_000.0, $log->properties['nominal']);
    }

    public function test_log_respon_dibuat_saat_verifikasi(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        $pengajuan->catatLog(EnumStatusPengajuan::Diterima, auth()->id(), 'Disetujui sepenuhnya.');

        $log = $pengajuan->logs()->firstOrFail();

        $this->assertEquals(EnumStatusPengajuan::Diterima, $log->status);
        $this->assertStringContainsString('menyetujui', $log->description);
        $this->assertStringContainsString('Disetujui sepenuhnya.', $log->description);
    }

    public function test_stepper_tahapan_tampil_di_halaman_view(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        $pengajuan->catatLog(EnumStatusPengajuan::Diajukan, auth()->id());

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertOk()
            ->assertSee('Tahapan Pengajuan')
            ->assertSee('Verifikasi Rektor')
            ->assertSee('Log')
            ->assertSee('mengajukan');
    }

    public function test_aksi_ajukan_muncul_dan_mengubah_draf_menjadi_diajukan(): void
    {
        $this->tetapkanPagu();
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Draft->value,
        ]);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionVisible('ajukan')
            ->callAction('ajukan')
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertEquals(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
        $this->assertStringContainsString('mengajukan', $pengajuan->logs()->latest('id')->first()->description);
    }

    public function test_aksi_ajukan_tersembunyi_jika_bukan_draf(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionHidden('ajukan');
    }

    public function test_stepper_tahapan_tampil_untuk_draf(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Draft->value,
        ]);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertOk()
            ->assertSee('Tahapan Pengajuan');
    }

    public function test_aktivitas_wajib_diisi(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => null,
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasFormErrors(['aktifitas' => 'required']);
    }

    public function test_aktivitas_tersimpan_dan_tampil_pada_daftar_dan_detail(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        Livewire::test(CreatePengajuanProgramKerja::class)
            ->fillForm([
                'unit_kerja_id' => $this->unit->id,
                'penawaran_program_kerja_id' => $penawaran->id,
                'alokasi_anggaran' => 1_000_000,
                'aktifitas' => 'Seminar hasil riset dosen',
                'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $pengajuan = PengajuanProgramKerja::firstOrFail();

        $this->assertSame('Seminar hasil riset dosen', $pengajuan->aktifitas);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertCanSeeTableRecords([$pengajuan])
            ->assertTableColumnStateSet('aktifitas', 'Seminar hasil riset dosen', $pengajuan)
            ->searchTable('Seminar hasil')
            ->assertCanSeeTableRecords([$pengajuan]);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertSee('Aktivitas')
            ->assertSee('Seminar hasil riset dosen');

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertCanSeeTableRecords([$pengajuan])
            ->assertTableColumnHasDescription('penawaranProgramKerja.name', 'Seminar hasil riset dosen', $pengajuan)
            ->searchTable('Seminar hasil')
            ->assertCanSeeTableRecords([$pengajuan]);

        Livewire::test(ViewVerifikasiPengajuan::class, ['record' => $pengajuan->getRouteKey()])
            ->assertSee('Seminar hasil riset dosen');
    }

    public function test_perubahan_aktivitas_dicatat_pada_log(): void
    {
        PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => 10_000_000,
        ]);

        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'aktifitas' => 'Aktivitas lama',
            'deskripsi_kegiatan' => '<p>Rencana kegiatan.</p>',
            'status' => EnumStatusPengajuan::Draft->value,
        ]);

        Livewire::test(EditPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->fillForm(['aktifitas' => 'Aktivitas baru'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Aktivitas baru', $pengajuan->refresh()->aktifitas);
        $this->assertStringContainsString('aktivitas', $pengajuan->logs()->latest('id')->first()->description);
    }

    public function test_aksi_kembalikan_ke_draf_mengubah_diajukan_menjadi_draf(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
            ->assertActionVisible('kembalikanKeDraf')
            ->callAction('kembalikanKeDraf')
            ->assertHasNoActionErrors()
            ->assertNotified('Pengajuan dikembalikan ke draf');

        $this->assertEquals(EnumStatusPengajuan::Draft, $pengajuan->refresh()->status);

        $log = $pengajuan->logs()->latest('id')->firstOrFail();

        $this->assertEquals(EnumStatusPengajuan::Draft, $log->status);
        $this->assertStringContainsString('mengembalikan pengajuan', $log->description);
        $this->assertStringContainsString('Riset Unggulan', $log->description);
    }

    public function test_aksi_kembalikan_ke_draf_tersedia_pada_tabel(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertActionVisible(TestAction::make('kembalikanKeDraf')->table($pengajuan))
            ->callAction(TestAction::make('kembalikanKeDraf')->table($pengajuan))
            ->assertNotified('Pengajuan dikembalikan ke draf');

        $this->assertEquals(EnumStatusPengajuan::Draft, $pengajuan->refresh()->status);
    }

    public function test_aksi_kembalikan_ke_draf_tersembunyi_jika_bukan_diajukan(): void
    {
        $penawaran = $this->seedPenawaran();

        foreach ([EnumStatusPengajuan::Draft, EnumStatusPengajuan::Revisi, EnumStatusPengajuan::Diterima, EnumStatusPengajuan::Ditolak] as $status) {
            $pengajuan = PengajuanProgramKerja::create([
                'penawaran_program_kerja_id' => $penawaran->id,
                'unit_kerja_id' => $this->unit->id,
                'user_id' => auth()->id(),
                'alokasi_anggaran' => 1_000_000,
                'status' => $status->value,
            ]);

            Livewire::test(ViewPengajuanProgramKerja::class, ['record' => $pengajuan->getRouteKey()])
                ->assertActionHidden('kembalikanKeDraf');
        }
    }

    public function test_kembalikan_ke_draf_gagal_jika_keburu_diverifikasi(): void
    {
        $penawaran = $this->seedPenawaran();

        $pengajuan = PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'status' => EnumStatusPengajuan::Diajukan->value,
        ]);

        // Verifikator menerima pengajuan sementara pengaju masih memegang data lama.
        PengajuanProgramKerja::whereKey($pengajuan->id)->update(['status' => EnumStatusPengajuan::Diterima->value]);

        $this->assertFalse($pengajuan->kembalikanKeDraf(auth()->id()));
        $this->assertEquals(EnumStatusPengajuan::Diterima, $pengajuan->refresh()->status);
        $this->assertSame(0, $pengajuan->logs()->count());
    }

    public function test_tabel_tanpa_kolom_tahun_kerja_unit_kerja_dan_status_pagu(): void
    {
        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertTableColumnDoesNotExist('penawaranProgramKerja.tahunKerja.name')
            ->assertTableColumnDoesNotExist('unitKerja.name')
            ->assertTableColumnDoesNotExist('status_pagu')
            ->assertTableColumnExists('penawaranProgramKerja.name')
            ->assertTableFilterExists('penawaran_program_kerja_id');
    }

    public function test_filter_program_kerja_menyaring_pengajuan(): void
    {
        $riset = $this->seedPenawaran();
        $pengabdian = PenawaranProgramKerja::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'bidang_id' => $riset->bidang_id,
            'kategori_id' => $riset->kategori_id,
            'program_id' => $riset->program_id,
            'name' => 'Pengabdian Desa',
            'is_active' => true,
        ]);

        $pengajuanRiset = $this->buatPengajuan($riset, EnumStatusPengajuan::Draft);
        $pengajuanPengabdian = $this->buatPengajuan($pengabdian, EnumStatusPengajuan::Draft);

        Livewire::test(ListPengajuanProgramKerjas::class)
            ->assertCanSeeTableRecords([$pengajuanRiset, $pengajuanPengabdian])
            ->filterTable('penawaran_program_kerja_id', $pengabdian->id)
            ->assertCanSeeTableRecords([$pengajuanPengabdian])
            ->assertCanNotSeeTableRecords([$pengajuanRiset]);
    }

    public function test_hanya_pengajuan_draf_revisi_dan_ditolak_yang_bisa_dihapus(): void
    {
        $penawaran = $this->seedPenawaran();

        $bisaDihapus = collect([EnumStatusPengajuan::Draft, EnumStatusPengajuan::Revisi, EnumStatusPengajuan::Ditolak])
            ->map(fn (EnumStatusPengajuan $status): PengajuanProgramKerja => $this->buatPengajuan($penawaran, $status));
        $tidakBisaDihapus = collect([EnumStatusPengajuan::Diajukan, EnumStatusPengajuan::Diterima])
            ->map(fn (EnumStatusPengajuan $status): PengajuanProgramKerja => $this->buatPengajuan($penawaran, $status));

        $list = Livewire::test(ListPengajuanProgramKerjas::class);

        foreach ($bisaDihapus as $pengajuan) {
            $list->assertActionVisible(TestAction::make('delete')->table($pengajuan));
            $this->assertTrue(PengajuanProgramKerjaResource::canDelete($pengajuan));
        }

        foreach ($tidakBisaDihapus as $pengajuan) {
            $list->assertActionHidden(TestAction::make('delete')->table($pengajuan));
            $this->assertFalse(PengajuanProgramKerjaResource::canDelete($pengajuan));
        }
    }

    public function test_hapus_massal_hanya_untuk_pengajuan_draf_revisi_dan_ditolak(): void
    {
        $penawaran = $this->seedPenawaran();

        $bisaDihapus = collect([EnumStatusPengajuan::Draft, EnumStatusPengajuan::Revisi, EnumStatusPengajuan::Ditolak])
            ->map(fn (EnumStatusPengajuan $status): PengajuanProgramKerja => $this->buatPengajuan($penawaran, $status));
        $tidakBisaDihapus = collect([EnumStatusPengajuan::Diajukan, EnumStatusPengajuan::Diterima])
            ->map(fn (EnumStatusPengajuan $status): PengajuanProgramKerja => $this->buatPengajuan($penawaran, $status));

        $list = Livewire::test(ListPengajuanProgramKerjas::class);
        $table = $list->instance()->getTable();

        foreach ($bisaDihapus as $pengajuan) {
            $this->assertTrue($table->isRecordSelectable($pengajuan));
        }

        foreach ($tidakBisaDihapus as $pengajuan) {
            $this->assertFalse($table->isRecordSelectable($pengajuan));
        }

        $list
            ->selectTableRecords([...$bisaDihapus, ...$tidakBisaDihapus])
            ->callAction(TestAction::make('delete')->table()->bulk(), ['captcha_answer' => 3, 'captcha_count' => 3]);

        $bisaDihapus->each(fn (PengajuanProgramKerja $pengajuan) => $this->assertModelMissing($pengajuan));
        $tidakBisaDihapus->each(fn (PengajuanProgramKerja $pengajuan) => $this->assertModelExists($pengajuan));
    }

    public function test_verifikasi_pengajuan_menampilkan_konteks_dan_status_menunggu_verifikasi(): void
    {
        $pengajuan = $this->buatPengajuan($this->seedPenawaran(), EnumStatusPengajuan::Diajukan);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->assertSeeLivewire(VerifikasiPengajuanOverview::class)
            ->assertTableColumnDoesNotExist('penawaranProgramKerja.tahunKerja.name')
            ->assertCanSeeTableRecords([$pengajuan])
            ->assertTableColumnFormattedStateSet('status', 'Menunggu Verifikasi', $pengajuan);

        Livewire::test(VerifikasiPengajuanOverview::class)
            ->assertSee('Periode Aktif')
            ->assertSee('Periode 2026')
            ->assertSee('Tahun Kerja')
            ->assertSee('TA 2026');
    }

    public function test_verifikasi_pengajuan_hanya_memakai_filter_unit_kerja(): void
    {
        $tabel = Livewire::test(ListVerifikasiPengajuans::class)->instance()->getTable();

        $this->assertSame(['unit_kerja_id'], array_keys($tabel->getFilters()));
    }

    public function test_verifikasi_massal_menyetujui_pengajuan_yang_menunggu(): void
    {
        $this->tetapkanPagu();
        $penawaran = $this->seedPenawaran();

        $menungguA = $this->buatPengajuan($penawaran, EnumStatusPengajuan::Diajukan);
        $menungguB = $this->buatPengajuan($penawaran, EnumStatusPengajuan::Diajukan);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->selectTableRecords([$menungguA, $menungguB])
            ->callAction(TestAction::make('verifikasiMassal')->table()->bulk(), ['hasil' => 'setuju'])
            ->assertHasNoFormErrors()
            ->assertNotified('2 pengajuan diverifikasi');

        $this->assertSame(EnumStatusPengajuan::Diterima, $menungguA->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diterima, $menungguB->refresh()->status);
        $this->assertSame(auth()->id(), $menungguA->verifikator_id);
    }

    public function test_verifikasi_massal_melewati_pengajuan_yang_sudah_diputuskan(): void
    {
        $this->tetapkanPagu();
        $penawaran = $this->seedPenawaran();

        $menunggu = $this->buatPengajuan($penawaran, EnumStatusPengajuan::Diajukan);
        $sudahDiterima = $this->buatPengajuan($penawaran, EnumStatusPengajuan::Diterima);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->set('activeTab', null)
            ->selectTableRecords([$menunggu, $sudahDiterima])
            ->callAction(TestAction::make('verifikasiMassal')->table()->bulk(), [
                'hasil' => 'tolak',
                'catatan' => 'Tidak sesuai prioritas.',
            ])
            ->assertNotified('1 pengajuan diverifikasi');

        $this->assertSame(EnumStatusPengajuan::Ditolak, $menunggu->refresh()->status);
        $this->assertSame(EnumStatusPengajuan::Diterima, $sudahDiterima->refresh()->status);
    }

    public function test_verifikasi_massal_selain_setuju_wajib_catatan(): void
    {
        $pengajuan = $this->buatPengajuan($this->seedPenawaran(), EnumStatusPengajuan::Diajukan);

        Livewire::test(ListVerifikasiPengajuans::class)
            ->selectTableRecords([$pengajuan])
            ->callAction(TestAction::make('verifikasiMassal')->table()->bulk(), ['hasil' => 'revisi'])
            ->assertHasFormErrors(['catatan']);

        $this->assertSame(EnumStatusPengajuan::Diajukan, $pengajuan->refresh()->status);
    }

    protected function tetapkanPagu(float $amount = 10_000_000): PaguAnggaran
    {
        return PaguAnggaran::create([
            'tahun_kerja_id' => $this->tahunKerja->id,
            'unit_kerja_id' => $this->unit->id,
            'amount' => $amount,
        ]);
    }

    protected function buatPengajuan(PenawaranProgramKerja $penawaran, EnumStatusPengajuan $status): PengajuanProgramKerja
    {
        return PengajuanProgramKerja::create([
            'penawaran_program_kerja_id' => $penawaran->id,
            'unit_kerja_id' => $this->unit->id,
            'user_id' => auth()->id(),
            'alokasi_anggaran' => 1_000_000,
            'aktifitas' => 'Pelaksanaan kegiatan.',
            'status' => $status->value,
        ]);
    }
}
