<?php

namespace App\Models;

use App\Enums\EnumCiutMenuSamping;
use App\Enums\EnumFontPanel;
use App\Enums\EnumGayaTampilan;
use App\Enums\EnumJarakKonten;
use App\Enums\EnumJenisLatarMasuk;
use App\Enums\EnumJenisLatarPanel;
use App\Enums\EnumKondisiAwalGrupMenu;
use App\Enums\EnumKondisiAwalMenuSamping;
use App\Enums\EnumLebarKonten;
use App\Enums\EnumLipatGrupMenu;
use App\Enums\EnumUkuranTeks;
use App\Enums\EnumWarnaBilahPanel;
use App\Enums\EnumWarnaModeGelap;
use App\Enums\EnumWarnaPrimary;
use App\Services\WarnaTema;
use BackedEnum;
use Closure;
use Filament\Support\Colors\Color;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan perilaku sistem. Disimpan sebagai pasangan key-value dan dibaca
 * melalui helper bertipe, mis. Setting::tahunPerPeriode().
 */
class Setting extends Model
{
    /**
     * Jumlah tahun dalam satu periode jabatan, dihitung inklusif: tahun selesai
     * kelompok acuan = tahun mulai + nilai ini - 1.
     */
    public const TAHUN_PER_PERIODE = 'tahun_per_periode';

    /**
     * Jumlah realisasi yang boleh berjalan bersamaan pada satu unit kerja.
     */
    public const MAKS_REALISASI_BERJALAN = 'maks_realisasi_berjalan';

    /**
     * Unit kerja yang masih menyisakan realisasi belum tuntas pada tahun kerja
     * sebelumnya tidak boleh mengajukan realisasi baru (1) atau tetap boleh dengan
     * peringatan (0).
     */
    public const BLOKIR_TUNGGAKAN_TAHUN_LALU = 'blokir_tunggakan_tahun_lalu';

    /**
     * Jumlah maksimum berkas proposal yang boleh diunggah pada satu realisasi.
     */
    public const MAKS_PROPOSAL_REALISASI = 'maks_proposal_realisasi';

    /**
     * Jumlah maksimum berkas laporan yang boleh diunggah pada satu realisasi.
     */
    public const MAKS_LAPORAN_REALISASI = 'maks_laporan_realisasi';

    /**
     * Ukuran maksimum (MB) tiap berkas proposal realisasi.
     */
    public const MAKS_UKURAN_PROPOSAL_MB = 'maks_ukuran_proposal_mb';

    /**
     * Ukuran maksimum (MB) tiap berkas laporan realisasi.
     */
    public const MAKS_UKURAN_LAPORAN_MB = 'maks_ukuran_laporan_mb';

    /**
     * Jumlah maksimum berkas bukti tanda terima pada satu pemasukan.
     */
    public const MAKS_BUKTI_PEMASUKAN = 'maks_bukti_pemasukan';

    /**
     * Ukuran maksimum (MB) tiap berkas bukti tanda terima.
     */
    public const MAKS_UKURAN_BUKTI_PEMASUKAN_MB = 'maks_ukuran_bukti_pemasukan_mb';

    /**
     * Nama aplikasi yang tampil sebagai baris pertama brand panel.
     */
    public const BRAND_NAMA = 'brand_nama';

    /**
     * Nama instansi, dipakai sebagai baris kedua brand ketika pengguna melihat
     * seluruh unit kerja sekaligus.
     */
    public const BRAND_INSTANSI = 'brand_instansi';

    /**
     * Path logo brand pada disk publik; kosong berarti brand tampil tanpa logo.
     */
    public const BRAND_LOGO = 'brand_logo';

    /**
     * Disk penyimpanan logo brand. Berbeda dari berkas lain yang privat, logo perlu
     * URL tetap karena ikut tampil pada halaman yang belum terautentikasi.
     */
    public const BRAND_LOGO_DISK = 'public';

    /**
     * Jenis latar panel brand halaman masuk; lihat EnumJenisLatarMasuk.
     */
    public const MASUK_LATAR_JENIS = 'masuk_latar_jenis';

    /**
     * Path gambar latar halaman masuk pada disk publik; kosong berarti memakai gambar
     * bawaan sistem.
     */
    public const MASUK_LATAR_GAMBAR = 'masuk_latar_gambar';

    /**
     * Path berkas video latar halaman masuk pada disk publik.
     */
    public const MASUK_LATAR_VIDEO = 'masuk_latar_video';

    /**
     * Tautan video YouTube yang diputar sebagai latar halaman masuk.
     */
    public const MASUK_LATAR_YOUTUBE = 'masuk_latar_youtube';

    /**
     * Judul besar pada panel brand halaman masuk.
     */
    public const MASUK_JUDUL = 'masuk_judul';

    /**
     * Kalimat penjelas di bawah judul halaman masuk.
     */
    public const MASUK_DESKRIPSI = 'masuk_deskripsi';

    /**
     * Judul blok catatan akses pada kartu formulir masuk.
     */
    public const MASUK_CATATAN_JUDUL = 'masuk_catatan_judul';

    /**
     * Butir catatan akses, disimpan sebagai daftar dipisah baris baru karena nilai
     * pengaturan selalu berupa string tunggal.
     */
    public const MASUK_CATATAN = 'masuk_catatan';

    /**
     * Batas jumlah butir catatan akses. Kartu formulir masuk sengaja pendek: lebih dari
     * ini butir catatannya mendorong tombol Masuk keluar layar di ponsel.
     */
    public const MASUK_CATATAN_MAKS_BUTIR = 4;

    /**
     * Batas panjang satu butir catatan akses.
     */
    public const MASUK_CATATAN_MAKS_PANJANG = 120;

    /**
     * Disk penyimpanan berkas latar halaman masuk. Sama seperti logo brand: perlu URL
     * tetap karena tampil sebelum pengguna terautentikasi.
     */
    public const MASUK_LATAR_DISK = 'public';

    /**
     * Gambar bawaan halaman masuk. Dilayani langsung dari `public/` dan tidak pernah
     * dihapus, sehingga aksi Kembalikan ke Bawaan selalu punya tujuan.
     */
    public const MASUK_LATAR_BAWAAN = 'images/campus.webp';

    /**
     * Jabatan penanda tangan yang tercetak di atas nama pada blok tanda tangan
     * laporan pencairan.
     */
    public const PENANDATANGAN_JABATAN = 'penandatangan_jabatan';

    /**
     * Nama pimpinan yang menandatangani laporan, ditulis lengkap beserta gelarnya.
     */
    public const PENANDATANGAN_NAMA = 'penandatangan_nama';

    /**
     * Nomor karyawan penanda tangan, tercetak di bawah namanya.
     */
    public const PENANDATANGAN_NOMOR = 'penandatangan_nomor';

    /**
     * Kota yang mendahului tanggal pada blok tanda tangan, mis. "Lamongan, 17
     * Agustus 2026".
     */
    public const PENANDATANGAN_KOTA = 'penandatangan_kota';

    /**
     * Disk penyimpanan berkas pengaturan. Logo dan latar perlu URL tetap karena ikut
     * tampil pada halaman yang belum terautentikasi.
     */
    public const DISK = 'public';

    /**
     * Gaya tampilan panel (bentuk & tipografi komponen); lihat EnumGayaTampilan.
     */
    public const GAYA_TAMPILAN = 'gaya_tampilan';

    /**
     * Ukuran teks dasar panel; lihat EnumUkuranTeks.
     */
    public const UKURAN_TEKS = 'ukuran_teks';

    /**
     * Font isi panel (teks tabel, form, menu); lihat EnumFontPanel.
     */
    public const FONT_ISI = 'font_isi';

    /**
     * Font judul halaman, section, modal, dan nama aplikasi; kosong = sama dengan font isi.
     */
    public const FONT_JUDUL = 'font_judul';

    /**
     * Lebar maksimum area konten; lihat EnumLebarKonten.
     */
    public const LEBAR_KONTEN = 'lebar_konten';

    /**
     * Jarak tepi (padding) area konten; lihat EnumJarakKonten.
     */
    public const JARAK_KONTEN = 'jarak_konten';

    /**
     * Apakah menu samping bisa diciutkan di desktop; lihat EnumCiutMenuSamping.
     */
    public const MENU_SAMPING_CIUT = 'menu_samping_ciut';

    /**
     * Kondisi awal menu samping di desktop saat bisa diciutkan; lihat
     * EnumKondisiAwalMenuSamping.
     */
    public const MENU_SAMPING_AWAL = 'menu_samping_awal';

    /**
     * Kunci localStorage peramban yang menyimpan penanda kondisi awal menu samping terakhir
     * yang sudah dipasang (lihat penandaMenuSamping()).
     */
    public const PENANDA_MENU_SAMPING_STORAGE = 'pengaturan-tema:menu-samping';

    /**
     * Apakah grup (induk) menu samping bisa dilipat; lihat EnumLipatGrupMenu.
     */
    public const GRUP_MENU_LIPAT = 'grup_menu_lipat';

    /**
     * Kondisi awal grup menu samping saat bisa dilipat; lihat EnumKondisiAwalGrupMenu.
     */
    public const GRUP_MENU_AWAL = 'grup_menu_awal';

    /**
     * Kunci localStorage peramban yang menyimpan penanda kondisi awal grup menu terakhir yang
     * sudah dipasang (lihat penandaGrupMenu()).
     */
    public const PENANDA_GRUP_MENU_STORAGE = 'pengaturan-tema:grup-menu';

    /**
     * Warna primary panel; lihat EnumWarnaPrimary.
     */
    public const WARNA_PRIMARY = 'warna_primary';

    /**
     * Kode hex warna primary saat pilihannya Kustom.
     */
    public const WARNA_PRIMARY_KUSTOM = 'warna_primary_kustom';

    /**
     * Warna latar menu samping (sidebar); lihat EnumWarnaBilahPanel.
     */
    public const WARNA_SIDEBAR = 'warna_sidebar';

    /**
     * Kode hex latar menu samping saat pilihannya Kustom.
     */
    public const WARNA_SIDEBAR_KUSTOM = 'warna_sidebar_kustom';

    /**
     * Warna latar navbar atas (topbar); lihat EnumWarnaBilahPanel.
     */
    public const WARNA_TOPBAR = 'warna_topbar';

    /**
     * Kode hex latar navbar atas saat pilihannya Kustom.
     */
    public const WARNA_TOPBAR_KUSTOM = 'warna_topbar_kustom';

    /**
     * Cara menentukan warna menu samping saat mode gelap; lihat EnumWarnaModeGelap.
     */
    public const WARNA_SIDEBAR_GELAP_JENIS = 'warna_sidebar_gelap_jenis';

    /**
     * Kode hex menu samping mode gelap saat pilihannya Manual.
     */
    public const WARNA_SIDEBAR_GELAP_KUSTOM = 'warna_sidebar_gelap_kustom';

    /**
     * Cara menentukan warna navbar atas saat mode gelap; lihat EnumWarnaModeGelap.
     */
    public const WARNA_TOPBAR_GELAP_JENIS = 'warna_topbar_gelap_jenis';

    /**
     * Kode hex navbar atas mode gelap saat pilihannya Manual.
     */
    public const WARNA_TOPBAR_GELAP_KUSTOM = 'warna_topbar_gelap_kustom';

    /**
     * Cara menentukan warna latar polos / overlay saat mode gelap; lihat EnumWarnaModeGelap.
     */
    public const LATAR_PANEL_GELAP_JENIS = 'latar_panel_gelap_jenis';

    /**
     * Kode hex latar polos / overlay mode gelap saat pilihannya Manual.
     */
    public const LATAR_PANEL_GELAP_WARNA = 'latar_panel_gelap_warna';

    /**
     * Seberapa jauh warna Otomatis mode gelap diturunkan dari warna mode terang (0–100):
     * 0 = sama persis, 100 = hitam.
     */
    public const MODE_GELAP_INTENSITAS = 'mode_gelap_intensitas';

    /**
     * Jenis latar area konten panel; lihat EnumJenisLatarPanel.
     */
    public const LATAR_PANEL_JENIS = 'latar_panel_jenis';

    /**
     * Kode hex latar area konten saat jenisnya Warna Polos.
     */
    public const LATAR_PANEL_WARNA = 'latar_panel_warna';

    /**
     * Path gambar latar area konten pada disk publik.
     */
    public const LATAR_PANEL_GAMBAR = 'latar_panel_gambar';

    /**
     * Opacity gambar latar dalam persen (0–100).
     */
    public const LATAR_PANEL_GAMBAR_OPACITY = 'latar_panel_gambar_opacity';

    /**
     * Kode hex warna overlay yang menutup gambar latar.
     */
    public const LATAR_PANEL_OVERLAY_WARNA = 'latar_panel_overlay_warna';

    /**
     * Opacity overlay dalam persen (0–100); 0 berarti tanpa overlay.
     */
    public const LATAR_PANEL_OVERLAY_OPACITY = 'latar_panel_overlay_opacity';

    /**
     * Batas opacity overlay mulai dianggap menentukan warna latar, sehingga warna teks judul
     * halaman menyesuaikan warna overlay.
     */
    public const LATAR_PANEL_OVERLAY_DOMINAN = 40;

    /**
     * Kunci pengaturan yang dikembalikan oleh tombol "Kembalikan ke Bawaan" di halaman
     * Pengaturan Tema.
     *
     * @var list<string>
     */
    public const KUNCI_TEMA = [
        self::WARNA_PRIMARY,
        self::WARNA_PRIMARY_KUSTOM,
        self::WARNA_SIDEBAR,
        self::WARNA_SIDEBAR_KUSTOM,
        self::WARNA_TOPBAR,
        self::WARNA_TOPBAR_KUSTOM,
        self::LATAR_PANEL_JENIS,
        self::LATAR_PANEL_WARNA,
        self::LATAR_PANEL_GAMBAR,
        self::LATAR_PANEL_GAMBAR_OPACITY,
        self::LATAR_PANEL_OVERLAY_WARNA,
        self::LATAR_PANEL_OVERLAY_OPACITY,
        self::WARNA_SIDEBAR_GELAP_JENIS,
        self::WARNA_SIDEBAR_GELAP_KUSTOM,
        self::WARNA_TOPBAR_GELAP_JENIS,
        self::WARNA_TOPBAR_GELAP_KUSTOM,
        self::LATAR_PANEL_GELAP_JENIS,
        self::LATAR_PANEL_GELAP_WARNA,
        self::MODE_GELAP_INTENSITAS,
    ];

    /**
     * Nilai bawaan yang dipakai selama pengaturan belum pernah disimpan.
     *
     * @var array<string, int|string>
     */
    public const DEFAULTS = [
        self::TAHUN_PER_PERIODE => 5,
        self::MAKS_REALISASI_BERJALAN => 2,
        self::BLOKIR_TUNGGAKAN_TAHUN_LALU => 1,
        self::MAKS_PROPOSAL_REALISASI => 3,
        self::MAKS_LAPORAN_REALISASI => 3,
        self::MAKS_UKURAN_PROPOSAL_MB => 10,
        self::MAKS_UKURAN_LAPORAN_MB => 10,
        self::MAKS_BUKTI_PEMASUKAN => 3,
        self::MAKS_UKURAN_BUKTI_PEMASUKAN_MB => 10,
        self::BRAND_NAMA => 'SIM KINERJA',
        self::BRAND_INSTANSI => 'Universitas Muhammadiyah Lamongan',
        self::BRAND_LOGO => '',
        self::MASUK_LATAR_JENIS => EnumJenisLatarMasuk::Gambar->value,
        self::MASUK_LATAR_GAMBAR => '',
        self::MASUK_LATAR_VIDEO => '',
        self::MASUK_LATAR_YOUTUBE => '',
        self::MASUK_JUDUL => 'Kelola kinerja unit kerja dalam satu ruang.',
        self::MASUK_DESKRIPSI => 'Satu akun untuk merencanakan program kerja, mengajukan anggaran, mencatat pemasukan, dan memantau realisasi hingga selesai.',
        self::MASUK_CATATAN_JUDUL => 'Catatan akses',
        self::MASUK_CATATAN => "Gunakan username dan password yang diberikan pengelola sistem.\nHubungi admin jika akun belum aktif atau lupa akses.",
        self::PENANDATANGAN_JABATAN => '',
        self::PENANDATANGAN_NAMA => '',
        self::PENANDATANGAN_NOMOR => '',
        self::PENANDATANGAN_KOTA => '',
        self::GAYA_TAMPILAN => EnumGayaTampilan::Apple->value,
        self::UKURAN_TEKS => EnumUkuranTeks::Px16->value,
        self::FONT_ISI => EnumFontPanel::PlusJakartaSans->value,
        self::FONT_JUDUL => '',
        self::LEBAR_KONTEN => EnumLebarKonten::Bawaan->value,
        self::JARAK_KONTEN => EnumJarakKonten::Bawaan->value,
        self::MENU_SAMPING_CIUT => EnumCiutMenuSamping::Ikon->value,
        self::MENU_SAMPING_AWAL => EnumKondisiAwalMenuSamping::Terbuka->value,
        self::GRUP_MENU_LIPAT => EnumLipatGrupMenu::Ya->value,
        self::GRUP_MENU_AWAL => EnumKondisiAwalGrupMenu::Bawaan->value,
        self::WARNA_PRIMARY => EnumWarnaPrimary::Amber->value,
        self::WARNA_PRIMARY_KUSTOM => '',
        self::WARNA_SIDEBAR => EnumWarnaBilahPanel::Bawaan->value,
        self::WARNA_SIDEBAR_KUSTOM => '',
        self::WARNA_TOPBAR => EnumWarnaBilahPanel::Bawaan->value,
        self::WARNA_TOPBAR_KUSTOM => '',
        self::LATAR_PANEL_JENIS => EnumJenisLatarPanel::Bawaan->value,
        self::LATAR_PANEL_WARNA => '',
        self::LATAR_PANEL_GAMBAR => '',
        self::LATAR_PANEL_GAMBAR_OPACITY => 100,
        self::LATAR_PANEL_OVERLAY_WARNA => '#000000',
        self::LATAR_PANEL_OVERLAY_OPACITY => 0,
        self::WARNA_SIDEBAR_GELAP_JENIS => EnumWarnaModeGelap::Otomatis->value,
        self::WARNA_SIDEBAR_GELAP_KUSTOM => '',
        self::WARNA_TOPBAR_GELAP_JENIS => EnumWarnaModeGelap::Otomatis->value,
        self::WARNA_TOPBAR_GELAP_KUSTOM => '',
        self::LATAR_PANEL_GELAP_JENIS => EnumWarnaModeGelap::Otomatis->value,
        self::LATAR_PANEL_GELAP_WARNA => '',
        self::MODE_GELAP_INTENSITAS => 60,
    ];

    protected const CACHE_KEY = 'settings.all';

    protected $fillable = [
        'key',
        'value',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCache());
        static::deleted(fn () => static::forgetCache());
    }

    /**
     * Seluruh pengaturan (key => value) digabung dengan nilai bawaan.
     *
     * @return array<string, mixed>
     */
    public static function values(): array
    {
        return Cache::rememberForever(
            static::CACHE_KEY,
            fn (): array => [
                ...static::DEFAULTS,
                ...static::query()->pluck('value', 'key')->all(),
            ],
        );
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::values()[$key] ?? $default ?? static::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    public static function forgetCache(): void
    {
        Cache::forget(static::CACHE_KEY);
    }

    public static function tahunPerPeriode(): int
    {
        return max(1, (int) static::get(self::TAHUN_PER_PERIODE));
    }

    public static function maksRealisasiBerjalan(): int
    {
        return max(1, (int) static::get(self::MAKS_REALISASI_BERJALAN));
    }

    /**
     * Tunggakan realisasi tahun kerja sebelumnya menahan pengajuan realisasi baru
     * unit kerja yang bersangkutan.
     */
    public static function blokirTunggakanTahunLalu(): bool
    {
        return (bool) (int) static::get(self::BLOKIR_TUNGGAKAN_TAHUN_LALU);
    }

    public static function maksProposalRealisasi(): int
    {
        return max(1, (int) static::get(self::MAKS_PROPOSAL_REALISASI));
    }

    public static function maksLaporanRealisasi(): int
    {
        return max(1, (int) static::get(self::MAKS_LAPORAN_REALISASI));
    }

    /**
     * Ukuran maksimum berkas proposal dalam kilobyte (dipakai FileUpload::maxSize).
     */
    public static function maksUkuranProposalKb(): int
    {
        return max(1, (int) static::get(self::MAKS_UKURAN_PROPOSAL_MB)) * 1024;
    }

    /**
     * Ukuran maksimum berkas laporan dalam kilobyte (dipakai FileUpload::maxSize).
     */
    public static function maksUkuranLaporanKb(): int
    {
        return max(1, (int) static::get(self::MAKS_UKURAN_LAPORAN_MB)) * 1024;
    }

    public static function maksBuktiPemasukan(): int
    {
        return max(1, (int) static::get(self::MAKS_BUKTI_PEMASUKAN));
    }

    /**
     * Ukuran maksimum berkas bukti dalam kilobyte (dipakai FileUpload::maxSize).
     */
    public static function maksUkuranBuktiPemasukanKb(): int
    {
        return max(1, (int) static::get(self::MAKS_UKURAN_BUKTI_PEMASUKAN_MB)) * 1024;
    }

    /**
     * Nama aplikasi pada brand panel; kembali ke bawaan bila dikosongkan.
     */
    public static function brandNama(): string
    {
        $nama = trim((string) static::get(self::BRAND_NAMA));

        return $nama !== '' ? $nama : (string) self::DEFAULTS[self::BRAND_NAMA];
    }

    /**
     * Nama instansi pada brand panel; kembali ke bawaan bila dikosongkan.
     */
    public static function brandInstansi(): string
    {
        $instansi = trim((string) static::get(self::BRAND_INSTANSI));

        return $instansi !== '' ? $instansi : (string) self::DEFAULTS[self::BRAND_INSTANSI];
    }

    /**
     * Jabatan penanda tangan laporan; kosong berarti barisnya tidak dicetak.
     */
    public static function penandatanganJabatan(): string
    {
        return trim((string) static::get(self::PENANDATANGAN_JABATAN));
    }

    /**
     * Nama pimpinan penanda tangan laporan lengkap dengan gelarnya; kosong berarti
     * laporan memakai nama pengguna yang mengunduhnya.
     */
    public static function penandatanganNama(): string
    {
        return trim((string) static::get(self::PENANDATANGAN_NAMA));
    }

    /**
     * Nomor karyawan penanda tangan laporan; kosong berarti barisnya tidak dicetak.
     */
    public static function penandatanganNomor(): string
    {
        return trim((string) static::get(self::PENANDATANGAN_NOMOR));
    }

    /**
     * Kota pada baris tanggal blok tanda tangan; kosong berarti hanya tanggalnya
     * yang dicetak.
     */
    public static function penandatanganKota(): string
    {
        return trim((string) static::get(self::PENANDATANGAN_KOTA));
    }

    /**
     * Path logo brand pada disk publik, `null` bila belum diunggah.
     */
    public static function brandLogoPath(): ?string
    {
        $path = trim((string) static::get(self::BRAND_LOGO));

        return $path !== '' ? $path : null;
    }

    /**
     * URL logo brand, `null` bila belum diunggah atau berkasnya sudah tidak ada.
     */
    public static function brandLogoUrl(): ?string
    {
        $path = static::brandLogoPath();

        if ($path === null) {
            return null;
        }

        $disk = Storage::disk(self::BRAND_LOGO_DISK);

        return $disk->exists($path) ? $disk->url($path) : null;
    }

    /**
     * Judul besar halaman masuk; kembali ke bawaan bila dikosongkan.
     */
    public static function masukJudul(): string
    {
        $judul = trim((string) static::get(self::MASUK_JUDUL));

        return $judul !== '' ? $judul : (string) self::DEFAULTS[self::MASUK_JUDUL];
    }

    /**
     * Kalimat penjelas halaman masuk; kembali ke bawaan bila dikosongkan.
     */
    public static function masukDeskripsi(): string
    {
        $deskripsi = trim((string) static::get(self::MASUK_DESKRIPSI));

        return $deskripsi !== '' ? $deskripsi : (string) self::DEFAULTS[self::MASUK_DESKRIPSI];
    }

    /**
     * Judul blok catatan akses; kembali ke bawaan bila dikosongkan.
     */
    public static function masukCatatanJudul(): string
    {
        $judul = trim((string) static::get(self::MASUK_CATATAN_JUDUL));

        return $judul !== '' ? $judul : (string) self::DEFAULTS[self::MASUK_CATATAN_JUDUL];
    }

    /**
     * Butir catatan akses halaman masuk. Daftar kosong berarti bloknya tidak ditampilkan
     * sama sekali, bukan tampil tanpa isi.
     *
     * @return list<string>
     */
    public static function masukCatatan(): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) static::get(self::MASUK_CATATAN)) ?: [])
            ->map(fn (string $butir): string => trim($butir))
            ->filter(fn (string $butir): bool => $butir !== '')
            ->map(fn (string $butir): string => mb_substr($butir, 0, self::MASUK_CATATAN_MAKS_PANJANG))
            ->take(self::MASUK_CATATAN_MAKS_BUTIR)
            ->values()
            ->all();
    }

    /**
     * Butir catatan dalam bentuk baris repeater.
     *
     * @return list<array{butir: string}>
     */
    public static function barisCatatanMasuk(): array
    {
        return array_map(
            static fn (string $butir): array => ['butir' => $butir],
            static::masukCatatan(),
        );
    }

    /**
     * Kebalikan barisCatatanMasuk(): merangkai baris repeater menjadi nilai pengaturan.
     *
     * @param  array<int, array{butir?: string|null}>  $baris
     */
    public static function rangkaiCatatanMasuk(array $baris): string
    {
        return collect($baris)
            ->map(fn (mixed $satu): string => trim((string) (is_array($satu) ? ($satu['butir'] ?? '') : $satu)))
            ->filter(fn (string $satu): bool => $satu !== '')
            ->take(self::MASUK_CATATAN_MAKS_BUTIR)
            ->implode("\n");
    }

    /**
     * Jenis latar yang dipilih di pengaturan, belum tentu sama dengan yang benar-benar
     * bisa ditampilkan — lihat masukLatarJenisTerpasang().
     */
    public static function masukLatarJenis(): EnumJenisLatarMasuk
    {
        return EnumJenisLatarMasuk::tryFrom((string) static::get(self::MASUK_LATAR_JENIS))
            ?? EnumJenisLatarMasuk::Gambar;
    }

    /**
     * Jenis latar yang benar-benar dipasang halaman masuk. Video atau YouTube yang
     * berkasnya hilang atau tautannya tidak sah turun ke gambar, supaya halaman masuk
     * tidak pernah tampil berlatar kosong.
     */
    public static function masukLatarJenisTerpasang(): EnumJenisLatarMasuk
    {
        return match (static::masukLatarJenis()) {
            EnumJenisLatarMasuk::Video => static::masukLatarVideoUrl() !== null
                ? EnumJenisLatarMasuk::Video
                : EnumJenisLatarMasuk::Gambar,
            EnumJenisLatarMasuk::Youtube => static::masukLatarYoutubeId() !== null
                ? EnumJenisLatarMasuk::Youtube
                : EnumJenisLatarMasuk::Gambar,
            EnumJenisLatarMasuk::Gambar => EnumJenisLatarMasuk::Gambar,
        };
    }

    /**
     * Path gambar latar halaman masuk pada disk publik, `null` bila belum diunggah.
     */
    public static function masukLatarGambarPath(): ?string
    {
        $path = trim((string) static::get(self::MASUK_LATAR_GAMBAR));

        return $path !== '' ? $path : null;
    }

    /**
     * URL gambar latar halaman masuk; selalu terisi — jatuh ke gambar bawaan bila belum
     * ada unggahan atau berkasnya sudah tidak ada.
     */
    public static function masukLatarGambarUrl(): string
    {
        return static::urlBerkasMasuk(static::masukLatarGambarPath())
            ?? asset(self::MASUK_LATAR_BAWAAN);
    }

    /**
     * Path berkas video latar pada disk publik, `null` bila belum diunggah.
     */
    public static function masukLatarVideoPath(): ?string
    {
        $path = trim((string) static::get(self::MASUK_LATAR_VIDEO));

        return $path !== '' ? $path : null;
    }

    /**
     * URL berkas video latar, `null` bila belum diunggah atau berkasnya sudah tidak ada.
     */
    public static function masukLatarVideoUrl(): ?string
    {
        return static::urlBerkasMasuk(static::masukLatarVideoPath());
    }

    /**
     * Tautan YouTube yang tersimpan apa adanya, `null` bila kosong.
     */
    public static function masukLatarYoutube(): ?string
    {
        $tautan = trim((string) static::get(self::MASUK_LATAR_YOUTUBE));

        return $tautan !== '' ? $tautan : null;
    }

    /**
     * Id video YouTube hasil penguraian tautan tersimpan, `null` bila tautannya tidak
     * dikenali.
     */
    public static function masukLatarYoutubeId(): ?string
    {
        return static::uraiYoutubeId(static::masukLatarYoutube());
    }

    /**
     * Id video dari berbagai bentuk tautan YouTube (watch, youtu.be, embed, shorts,
     * live) maupun id yang diketik langsung. `null` berarti tautannya tidak dikenali —
     * dipakai juga sebagai aturan validasi isian.
     */
    public static function uraiYoutubeId(?string $tautan): ?string
    {
        $tautan = trim((string) $tautan);

        if ($tautan === '') {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $tautan) === 1) {
            return $tautan;
        }

        $pola = [
            '#youtu\.be/([A-Za-z0-9_-]{11})#',
            '#youtube\.com/watch\?(?:[^\s]*&)?v=([A-Za-z0-9_-]{11})#',
            '#youtube\.com/(?:embed|v|shorts|live)/([A-Za-z0-9_-]{11})#',
        ];

        foreach ($pola as $satu) {
            if (preg_match($satu, $tautan, $cocok) === 1) {
                return $cocok[1];
            }
        }

        return null;
    }

    /**
     * Mengembalikan seluruh setelan halaman masuk ke bawaan sekaligus membuang berkas
     * yang pernah diunggah, karena setelah ini tidak ada lagi yang merujuknya.
     */
    public static function pulihkanBawaanHalamanMasuk(): void
    {
        $disk = Storage::disk(self::MASUK_LATAR_DISK);

        foreach ([static::masukLatarGambarPath(), static::masukLatarVideoPath()] as $path) {
            if ($path !== null && $disk->exists($path)) {
                $disk->delete($path);
            }
        }

        $bawaan = [
            self::MASUK_LATAR_JENIS,
            self::MASUK_LATAR_GAMBAR,
            self::MASUK_LATAR_VIDEO,
            self::MASUK_LATAR_YOUTUBE,
            self::MASUK_JUDUL,
            self::MASUK_DESKRIPSI,
            self::MASUK_CATATAN_JUDUL,
            self::MASUK_CATATAN,
        ];

        foreach ($bawaan as $kunci) {
            static::set($kunci, self::DEFAULTS[$kunci]);
        }
    }

    /**
     * URL berkas halaman masuk pada disk publik, `null` bila path kosong atau berkasnya
     * sudah tidak ada.
     */
    protected static function urlBerkasMasuk(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $disk = Storage::disk(self::MASUK_LATAR_DISK);

        return $disk->exists($path) ? $disk->url($path) : null;
    }

    /**
     * Teks pengaturan opsional, `null` bila kosong.
     */
    protected static function teksOpsional(string $key): ?string
    {
        $teks = trim((string) static::get($key));

        return $teks !== '' ? $teks : null;
    }

    /**
     * URL berkas pada disk publik, `null` bila path kosong atau berkasnya sudah tidak ada.
     */
    protected static function urlBerkas(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $disk = Storage::disk(self::DISK);

        return $disk->exists($path) ? $disk->url($path) : null;
    }

    public static function gayaTampilan(): EnumGayaTampilan
    {
        return EnumGayaTampilan::tryFrom((string) static::get(self::GAYA_TAMPILAN))
            ?? EnumGayaTampilan::from(self::DEFAULTS[self::GAYA_TAMPILAN]);
    }

    public static function ukuranTeks(): EnumUkuranTeks
    {
        return EnumUkuranTeks::tryFrom((string) static::get(self::UKURAN_TEKS))
            ?? EnumUkuranTeks::from(self::DEFAULTS[self::UKURAN_TEKS]);
    }

    /**
     * Ukuran teks dasar yang benar-benar berlaku (px): pilihan pengguna, atau bawaan gaya.
     */
    public static function ukuranTeksPx(): int
    {
        return static::ukuranTeks()->px() ?? static::gayaTampilan()->ukuranTeksDasar();
    }

    /**
     * Nilai `font-size` untuk `html.fi` bila ukuran teks menimpa bawaan gaya, dalam persen
     * dari 16px agar tetap ikut setelan ukuran font peramban; `null` = biarkan file gaya.
     */
    public static function ukuranTeksCss(): ?string
    {
        $px = static::ukuranTeks()->px();

        return $px === null ? null : rtrim(rtrim(number_format($px / 16 * 100, 4, '.', ''), '0'), '.').'%';
    }

    public static function fontIsi(): EnumFontPanel
    {
        return EnumFontPanel::tryFrom((string) static::get(self::FONT_ISI))
            ?? EnumFontPanel::from(self::DEFAULTS[self::FONT_ISI]);
    }

    /**
     * Font judul yang berbeda dari font isi; `null` berarti judul memakai font isi.
     */
    public static function fontJudul(): ?EnumFontPanel
    {
        $font = EnumFontPanel::tryFrom((string) static::get(self::FONT_JUDUL));

        return $font === static::fontIsi() ? null : $font;
    }

    public static function lebarKonten(): EnumLebarKonten
    {
        return EnumLebarKonten::tryFrom((string) static::get(self::LEBAR_KONTEN))
            ?? EnumLebarKonten::Bawaan;
    }

    public static function jarakKonten(): EnumJarakKonten
    {
        return EnumJarakKonten::tryFrom((string) static::get(self::JARAK_KONTEN))
            ?? EnumJarakKonten::Bawaan;
    }

    public static function menuSampingCiut(): EnumCiutMenuSamping
    {
        return EnumCiutMenuSamping::tryFrom((string) static::get(self::MENU_SAMPING_CIUT))
            ?? EnumCiutMenuSamping::from(self::DEFAULTS[self::MENU_SAMPING_CIUT]);
    }

    /**
     * Kondisi awal menu samping yang benar-benar berlaku: selalu Terbuka bila menu samping
     * tidak bisa diciutkan.
     */
    public static function menuSampingAwal(): EnumKondisiAwalMenuSamping
    {
        if (! static::menuSampingCiut()->bisaDiciutkan()) {
            return EnumKondisiAwalMenuSamping::Terbuka;
        }

        return EnumKondisiAwalMenuSamping::tryFrom((string) static::get(self::MENU_SAMPING_AWAL))
            ?? EnumKondisiAwalMenuSamping::Terbuka;
    }

    /**
     * Penanda kombinasi pengaturan menu samping yang sedang berlaku, mis. `ikon:diciutkan`.
     * Peramban menyimpan penanda terakhir yang sudah dipasang; bila berbeda (pertama kali
     * dibuka atau admin mengubah pengaturan), kondisi awal dipasang ulang sekali.
     */
    public static function penandaMenuSamping(): string
    {
        return static::menuSampingCiut()->value.':'.static::menuSampingAwal()->value;
    }

    /**
     * Ikon grup (induk) menu untuk `NavigationGroup::icon()`, hanya dipasang saat menu samping
     * "Jadi Ikon": saat diciutkan hanya ikon grup yang tampil dan diklik memunculkan daftar
     * menunya; saat terbuka menu tampil menjorok di bawah judul grup. Di mode lain ikon tetap
     * di tiap menu, karena Filament menolak grup dan menunya sama-sama berikon.
     *
     * @return Closure(): (string|BackedEnum|null)
     */
    public static function ikonGrupMenu(string|BackedEnum $ikon): Closure
    {
        return fn (): string|BackedEnum|null => static::menuSampingCiut()->jadiIkon() ? $ikon : null;
    }

    public static function grupMenuLipat(): EnumLipatGrupMenu
    {
        return EnumLipatGrupMenu::tryFrom((string) static::get(self::GRUP_MENU_LIPAT))
            ?? EnumLipatGrupMenu::Ya;
    }

    /**
     * Kondisi awal grup menu yang benar-benar berlaku: selalu Semua Terbuka bila grup tidak
     * bisa dilipat — Filament tetap menyembunyikan isi grup yang tercatat terlipat walau
     * grupnya tidak bisa dilipat, jadi catatan itu harus dikosongkan.
     */
    public static function grupMenuAwal(): EnumKondisiAwalGrupMenu
    {
        if (! static::grupMenuLipat()->bisaDilipat()) {
            return EnumKondisiAwalGrupMenu::Terbuka;
        }

        return EnumKondisiAwalGrupMenu::tryFrom((string) static::get(self::GRUP_MENU_AWAL))
            ?? EnumKondisiAwalGrupMenu::Bawaan;
    }

    /**
     * Penanda kombinasi pengaturan grup menu yang sedang berlaku, mis. `ya:terlipat`; cara
     * kerjanya sama dengan penandaMenuSamping().
     */
    public static function penandaGrupMenu(): string
    {
        return static::grupMenuLipat()->value.':'.static::grupMenuAwal()->value;
    }

    public static function warnaPrimary(): EnumWarnaPrimary
    {
        return EnumWarnaPrimary::tryFrom((string) static::get(self::WARNA_PRIMARY))
            ?? EnumWarnaPrimary::from(self::DEFAULTS[self::WARNA_PRIMARY]);
    }

    public static function warnaPrimaryKustom(): ?string
    {
        return static::hexSah(static::get(self::WARNA_PRIMARY_KUSTOM));
    }

    /**
     * Palet primary yang dipasang di panel. Kustom dengan kode hex kosong atau tidak sah
     * turun ke warna primary bawaan, supaya panel tidak pernah tampil tanpa warna utama.
     *
     * @return array<int, string>
     */
    public static function warnaPrimaryPalet(): array
    {
        return static::paletPrimary(static::warnaPrimary(), static::warnaPrimaryKustom());
    }

    /**
     * Palet primary dari pilihan dan kode hex kustom tertentu — dipakai juga oleh pratinjau
     * form yang belum disimpan.
     *
     * @return array<int, string>
     */
    public static function paletPrimary(EnumWarnaPrimary $warna, ?string $kustom): array
    {
        $kustom = static::hexSah($kustom);

        return match (true) {
            $warna !== EnumWarnaPrimary::Kustom => $warna->palet(),
            $kustom !== null => Color::hex($kustom),
            default => Color::Amber,
        };
    }

    public static function modeGelapIntensitas(): int
    {
        return static::persen(self::MODE_GELAP_INTENSITAS);
    }

    public static function modeGelapJenis(string $kunci): EnumWarnaModeGelap
    {
        return EnumWarnaModeGelap::tryFrom((string) static::get($kunci))
            ?? EnumWarnaModeGelap::Otomatis;
    }

    /**
     * Warna mode gelap sebuah bagian panel: kode hex Manual bila sah, selain itu diturunkan
     * dari warna mode terang sesuai intensitas.
     */
    public static function warnaModeGelap(string $warnaTerang, EnumWarnaModeGelap $jenis, mixed $manual, int $intensitas): string
    {
        $manual = static::hexSah($manual);

        if ($jenis === EnumWarnaModeGelap::Manual && $manual !== null) {
            return $manual;
        }

        return WarnaTema::modeGelap($warnaTerang, $intensitas) ?? $warnaTerang;
    }

    public static function warnaSidebar(): EnumWarnaBilahPanel
    {
        return EnumWarnaBilahPanel::tryFrom((string) static::get(self::WARNA_SIDEBAR))
            ?? EnumWarnaBilahPanel::Bawaan;
    }

    public static function warnaSidebarKustom(): ?string
    {
        return static::hexSah(static::get(self::WARNA_SIDEBAR_KUSTOM));
    }

    public static function warnaTopbar(): EnumWarnaBilahPanel
    {
        return EnumWarnaBilahPanel::tryFrom((string) static::get(self::WARNA_TOPBAR))
            ?? EnumWarnaBilahPanel::Bawaan;
    }

    public static function warnaTopbarKustom(): ?string
    {
        return static::hexSah(static::get(self::WARNA_TOPBAR_KUSTOM));
    }

    public static function latarPanelJenis(): EnumJenisLatarPanel
    {
        return EnumJenisLatarPanel::tryFrom((string) static::get(self::LATAR_PANEL_JENIS))
            ?? EnumJenisLatarPanel::Bawaan;
    }

    public static function latarPanelWarna(): ?string
    {
        return static::hexSah(static::get(self::LATAR_PANEL_WARNA));
    }

    public static function latarPanelGambarPath(): ?string
    {
        return static::teksOpsional(self::LATAR_PANEL_GAMBAR);
    }

    public static function latarPanelGambarUrl(): ?string
    {
        return static::urlBerkas(static::latarPanelGambarPath());
    }

    public static function latarPanelGambarOpacity(): int
    {
        return static::persen(self::LATAR_PANEL_GAMBAR_OPACITY);
    }

    public static function latarPanelOverlayWarna(): string
    {
        return static::hexSah(static::get(self::LATAR_PANEL_OVERLAY_WARNA)) ?? '#000000';
    }

    public static function latarPanelOverlayOpacity(): int
    {
        return static::persen(self::LATAR_PANEL_OVERLAY_OPACITY);
    }

    /**
     * Gaya latar area konten yang benar-benar dipasang; `null` berarti memakai latar
     * bawaan tema. Warna Polos tanpa kode hex sah atau Gambar yang berkasnya hilang turun ke
     * bawaan, supaya panel tidak pernah tampil berlatar rusak.
     *
     * `teksTerang` menandai latar yang gelap sehingga judul halaman perlu berwarna terang;
     * `null` berarti warna judul mengikuti tema.
     *
     * Kunci `*ModeGelap` adalah pasangannya saat mode gelap aktif.
     *
     * @return array{warna: ?string, warnaModeGelap: ?string, gambar: ?string, opacityGambar: float, overlay: ?string, overlayModeGelap: ?string, opacityOverlay: float, teksTerang: ?bool, teksTerangModeGelap: ?bool}|null
     */
    public static function gayaLatarPanel(): ?array
    {
        switch (static::latarPanelJenis()) {
            case EnumJenisLatarPanel::Warna:
                $warna = static::latarPanelWarna();

                if ($warna === null) {
                    return null;
                }

                $warnaGelap = static::latarModeGelap($warna);

                return [
                    'warna' => $warna,
                    'warnaModeGelap' => $warnaGelap,
                    'gambar' => null,
                    'opacityGambar' => 1.0,
                    'overlay' => null,
                    'overlayModeGelap' => null,
                    'opacityOverlay' => 0.0,
                    'teksTerang' => static::hexGelap($warna),
                    'teksTerangModeGelap' => static::hexGelap($warnaGelap),
                ];

            case EnumJenisLatarPanel::Gambar:
                $gambar = static::latarPanelGambarUrl();

                if ($gambar === null) {
                    return null;
                }

                $overlay = static::latarPanelOverlayWarna();
                $overlayGelap = static::latarModeGelap($overlay);
                $opacityOverlay = static::latarPanelOverlayOpacity();
                $dominan = $opacityOverlay >= self::LATAR_PANEL_OVERLAY_DOMINAN;

                return [
                    'warna' => null,
                    'warnaModeGelap' => null,
                    'gambar' => $gambar,
                    'opacityGambar' => static::latarPanelGambarOpacity() / 100,
                    'overlay' => $opacityOverlay > 0 ? $overlay : null,
                    'overlayModeGelap' => $opacityOverlay > 0 ? $overlayGelap : null,
                    'opacityOverlay' => $opacityOverlay / 100,
                    'teksTerang' => $dominan ? static::hexGelap($overlay) : null,
                    'teksTerangModeGelap' => $dominan ? static::hexGelap($overlayGelap) : null,
                ];

            default:
                return null;
        }
    }

    /**
     * Warna latar polos / overlay versi mode gelap.
     */
    protected static function latarModeGelap(string $warnaTerang): string
    {
        return static::warnaModeGelap(
            $warnaTerang,
            static::modeGelapJenis(self::LATAR_PANEL_GELAP_JENIS),
            static::get(self::LATAR_PANEL_GELAP_WARNA),
            static::modeGelapIntensitas(),
        );
    }

    /**
     * Nilai persen pengaturan, dibatasi ke 0–100.
     */
    protected static function persen(string $key): int
    {
        return max(0, min(100, (int) static::get($key)));
    }

    /**
     * Mengembalikan seluruh warna Pengaturan Tema (primary, menu samping, navbar atas, dan
     * latar konten) ke bawaan sekaligus membuang gambar latar yang pernah diunggah, karena
     * setelah ini tidak ada lagi yang merujuknya.
     */
    public static function pulihkanBawaanTema(): void
    {
        $gambar = static::latarPanelGambarPath();
        $disk = Storage::disk(self::DISK);

        if ($gambar !== null && $disk->exists($gambar)) {
            $disk->delete($gambar);
        }

        foreach (self::KUNCI_TEMA as $kunci) {
            static::set($kunci, self::DEFAULTS[$kunci]);
        }
    }

    /**
     * Gaya warna menu samping yang benar-benar dipasang; `null` berarti memakai tampilan
     * bawaan tema.
     *
     * @return array{latar: string, gelap: bool}|null
     */
    public static function gayaSidebar(): ?array
    {
        return static::gayaBilah(
            static::warnaSidebar(),
            static::warnaSidebarKustom(),
            static::modeGelapJenis(self::WARNA_SIDEBAR_GELAP_JENIS),
            static::get(self::WARNA_SIDEBAR_GELAP_KUSTOM),
            static::modeGelapIntensitas(),
            static::warnaPrimaryPalet(),
        );
    }

    /**
     * Gaya warna navbar atas yang benar-benar dipasang; `null` berarti memakai tampilan
     * bawaan tema.
     *
     * @return array{latar: string, gelap: bool}|null
     */
    public static function gayaTopbar(): ?array
    {
        return static::gayaBilah(
            static::warnaTopbar(),
            static::warnaTopbarKustom(),
            static::modeGelapJenis(self::WARNA_TOPBAR_GELAP_JENIS),
            static::get(self::WARNA_TOPBAR_GELAP_KUSTOM),
            static::modeGelapIntensitas(),
            static::warnaPrimaryPalet(),
        );
    }

    /**
     * Warna latar CSS sebuah bilah beserta penanda apakah latarnya gelap (teks di atasnya
     * putih), untuk mode terang dan pasangannya di mode gelap. Kustom tanpa kode hex yang
     * sah diperlakukan sebagai bawaan. Pilihan Gelap sudah gelap, jadi versi Otomatisnya
     * tetap abu tergelap. Publik karena dipakai juga oleh pratinjau form.
     *
     * @param  array<int, string>  $paletPrimary
     * @return array{latar: string, gelap: bool, latarModeGelap: string, gelapModeGelap: bool}|null
     */
    public static function gayaBilah(
        EnumWarnaBilahPanel $jenis,
        ?string $hex,
        EnumWarnaModeGelap $jenisModeGelap,
        mixed $hexModeGelap,
        int $intensitas,
        array $paletPrimary,
    ): ?array {
        $hex = static::hexSah($hex);

        [$latar, $gelap, $sumber] = match ($jenis) {
            EnumWarnaBilahPanel::Bawaan => [null, false, null],
            EnumWarnaBilahPanel::Primary => ['var(--primary-600)', true, $paletPrimary[600] ?? null],
            EnumWarnaBilahPanel::Gelap => ['var(--gray-950)', true, null],
            EnumWarnaBilahPanel::Kustom => [$hex, $hex !== null && static::hexGelap($hex), $hex],
        };

        if ($latar === null) {
            return null;
        }

        $latarModeGelap = match (true) {
            $jenisModeGelap === EnumWarnaModeGelap::Manual && static::hexSah($hexModeGelap) !== null => static::hexSah($hexModeGelap),
            $sumber === null => $latar,
            default => static::warnaModeGelap($sumber, EnumWarnaModeGelap::Otomatis, null, $intensitas),
        };

        return [
            'latar' => $latar,
            'gelap' => $gelap,
            'latarModeGelap' => $latarModeGelap,
            'gelapModeGelap' => str_starts_with($latarModeGelap, '#') ? static::hexGelap($latarModeGelap) : true,
        ];
    }

    /**
     * Kode hex yang dinormalkan ke bentuk `#rrggbb` huruf kecil, `null` bila kosong atau
     * bukan kode hex — dipakai juga sebagai aturan validasi isian.
     */
    public static function hexSah(mixed $hex): ?string
    {
        $hex = strtolower(trim((string) $hex));

        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/', $hex, $cocok) !== 1) {
            return null;
        }

        $digit = $cocok[1];

        if (strlen($digit) === 3) {
            $digit = $digit[0].$digit[0].$digit[1].$digit[1].$digit[2].$digit[2];
        }

        return '#'.$digit;
    }

    /**
     * Apakah teks putih lebih terbaca daripada teks hitam di atas warna ini (perbandingan
     * kontras WCAG terhadap luminans relatif).
     */
    public static function hexGelap(string $hex): bool
    {
        $hex = static::hexSah($hex) ?? '#ffffff';

        $kanal = array_map(
            static function (string $pasangan): float {
                $nilai = hexdec($pasangan) / 255;

                return $nilai <= 0.03928 ? $nilai / 12.92 : (($nilai + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($hex, 1), 2),
        );

        $luminans = 0.2126 * $kanal[0] + 0.7152 * $kanal[1] + 0.0722 * $kanal[2];

        return (1.05 / ($luminans + 0.05)) > (($luminans + 0.05) / 0.05);
    }
}
