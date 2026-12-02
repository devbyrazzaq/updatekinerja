<?php

namespace App\Filament\Clusters\PengaturanSistem\Pages;

use App\Enums\EnumCiutMenuSamping;
use App\Enums\EnumFontPanel;
use App\Enums\EnumGayaTampilan;
use App\Enums\EnumJarakKonten;
use App\Enums\EnumJenisLatarPanel;
use App\Enums\EnumKondisiAwalGrupMenu;
use App\Enums\EnumKondisiAwalMenuSamping;
use App\Enums\EnumLebarKonten;
use App\Enums\EnumLipatGrupMenu;
use App\Enums\EnumUkuranTeks;
use App\Enums\EnumWarnaBilahPanel;
use App\Enums\EnumWarnaModeGelap;
use App\Enums\EnumWarnaPrimary;
use App\Filament\Actions\PulihkanTemaAction;
use App\Models\Setting;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class PengaturanTema extends HalamanPengaturan
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $navigationLabel = 'Pengaturan Tema';

    protected static ?string $title = 'Pengaturan Tema';

    protected static ?int $navigationSort = 15;

    /**
     * Pola kode hex yang diterima isian warna kustom (`#rgb` atau `#rrggbb`).
     */
    protected const POLA_HEX = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

    /**
     * @var array<string, mixed>
     */
    public static array $permissions = [
        'heading' => 'Pengaturan Tema',
        'description' => 'Hak akses untuk mengubah gaya tampilan, warna primary, menu samping, dan navbar atas panel.',
        'permission_descriptions' => [
            'view_page_pengaturan_tema' => 'Membuka pengaturan tema panel, menyimpan perubahannya, dan mengembalikan warnanya ke bawaan.',
        ],
    ];

    public function getSubheading(): string
    {
        return 'Gaya dan warna di sini berlaku untuk seluruh pengguna panel. Halaman dimuat ulang setelah disimpan agar tampilan baru langsung terpasang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            PulihkanTemaAction::make(),
        ];
    }

    /**
     * Warna baru dipasang saat halaman dirender, jadi halaman dimuat ulang setelah simpan.
     * Notifikasinya tetap tampil karena dikirim lewat sesi.
     */
    public function save(): void
    {
        parent::save();

        $this->redirect(static::getUrl());
    }

    /**
     * @return array<string, mixed>
     */
    protected function nilaiTersimpan(): array
    {
        return [
            Setting::GAYA_TAMPILAN => Setting::gayaTampilan()->value,
            Setting::UKURAN_TEKS => Setting::ukuranTeks()->value,
            Setting::FONT_ISI => Setting::fontIsi()->value,
            Setting::FONT_JUDUL => Setting::fontJudul()?->value,
            Setting::LEBAR_KONTEN => Setting::lebarKonten()->value,
            Setting::JARAK_KONTEN => Setting::jarakKonten()->value,
            Setting::MENU_SAMPING_CIUT => Setting::menuSampingCiut()->value,
            Setting::MENU_SAMPING_AWAL => EnumKondisiAwalMenuSamping::tryFrom((string) Setting::get(Setting::MENU_SAMPING_AWAL))?->value
                ?? EnumKondisiAwalMenuSamping::Terbuka->value,
            Setting::GRUP_MENU_LIPAT => Setting::grupMenuLipat()->value,
            Setting::GRUP_MENU_AWAL => EnumKondisiAwalGrupMenu::tryFrom((string) Setting::get(Setting::GRUP_MENU_AWAL))?->value
                ?? EnumKondisiAwalGrupMenu::Bawaan->value,
            Setting::WARNA_PRIMARY => Setting::warnaPrimary()->value,
            Setting::WARNA_PRIMARY_KUSTOM => Setting::warnaPrimaryKustom(),
            Setting::WARNA_SIDEBAR => Setting::warnaSidebar()->value,
            Setting::WARNA_SIDEBAR_KUSTOM => Setting::warnaSidebarKustom(),
            Setting::WARNA_TOPBAR => Setting::warnaTopbar()->value,
            Setting::WARNA_TOPBAR_KUSTOM => Setting::warnaTopbarKustom(),
            Setting::LATAR_PANEL_JENIS => Setting::latarPanelJenis()->value,
            Setting::LATAR_PANEL_WARNA => Setting::latarPanelWarna(),
            Setting::LATAR_PANEL_GAMBAR => Setting::latarPanelGambarPath(),
            Setting::LATAR_PANEL_GAMBAR_OPACITY => Setting::latarPanelGambarOpacity(),
            Setting::LATAR_PANEL_OVERLAY_WARNA => Setting::latarPanelOverlayWarna(),
            Setting::LATAR_PANEL_OVERLAY_OPACITY => Setting::latarPanelOverlayOpacity(),
            Setting::WARNA_SIDEBAR_GELAP_JENIS => Setting::modeGelapJenis(Setting::WARNA_SIDEBAR_GELAP_JENIS)->value,
            Setting::WARNA_SIDEBAR_GELAP_KUSTOM => Setting::hexSah(Setting::get(Setting::WARNA_SIDEBAR_GELAP_KUSTOM)),
            Setting::WARNA_TOPBAR_GELAP_JENIS => Setting::modeGelapJenis(Setting::WARNA_TOPBAR_GELAP_JENIS)->value,
            Setting::WARNA_TOPBAR_GELAP_KUSTOM => Setting::hexSah(Setting::get(Setting::WARNA_TOPBAR_GELAP_KUSTOM)),
            Setting::LATAR_PANEL_GELAP_JENIS => Setting::modeGelapJenis(Setting::LATAR_PANEL_GELAP_JENIS)->value,
            Setting::LATAR_PANEL_GELAP_WARNA => Setting::hexSah(Setting::get(Setting::LATAR_PANEL_GELAP_WARNA)),
            Setting::MODE_GELAP_INTENSITAS => Setting::modeGelapIntensitas(),
        ];
    }

    /**
     * @return array<int, Section>
     */
    protected function isian(): array
    {
        return [
            Section::make('Gaya Tampilan')
                ->description('Bentuk, border, bayangan, dan tipografi komponen panel. Warna tetap mengikuti pengaturan di bawah.')
                ->icon(Heroicon::OutlinedPaintBrush)
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make(Setting::GAYA_TAMPILAN)
                        ->label('Gaya')
                        ->options(EnumGayaTampilan::class)
                        ->inline()
                        ->required()
                        ->default(Setting::DEFAULTS[Setting::GAYA_TAMPILAN])
                        ->helperText('Preline: kartu bersudut tegas dengan border tipis. Apple: tombol pill, kartu lebih membulat, navbar atas frosted-glass. Shadcn: kanvas putih, border halus, radius kecil, badge kotak, menu samping abu muda.')
                        ->columnSpanFull(),
                    ToggleButtons::make(Setting::UKURAN_TEKS)
                        ->label('Ukuran Teks Dasar')
                        ->options(EnumUkuranTeks::class)
                        ->inline()
                        ->required()
                        ->default(Setting::DEFAULTS[Setting::UKURAN_TEKS])
                        ->helperText('Ukuran teks isi tabel, form, dan menu. Judul, ikon, dan jarak antar elemen ikut menyesuaikan secara proporsional. Ikuti Gaya: Preline 16px, Apple 15px, Shadcn 16px.')
                        ->columnSpanFull(),
                ]),
            Section::make('Font')
                ->description('Jenis huruf judul dan isi panel. Ketik nama font untuk mencari; setiap pilihan ditampilkan dengan hurufnya sendiri.')
                ->icon(Heroicon::OutlinedLanguage)
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)->schema([
                        Select::make(Setting::FONT_JUDUL)
                            ->label('Font Judul')
                            ->options(static::opsiFont())
                            ->allowHtml()
                            ->native(false)
                            ->searchable()
                            ->live()
                            ->placeholder('Sama dengan Font Isi')
                            ->helperText('Judul halaman, judul section & modal, angka statistik, dan nama aplikasi. Kosongkan agar sama dengan font isi.')
                            ->columnSpan(1),
                        Select::make(Setting::FONT_ISI)
                            ->label('Font Isi')
                            ->options(static::opsiFont())
                            ->allowHtml()
                            ->native(false)
                            ->searchable()
                            ->required()
                            ->live()
                            ->default(Setting::DEFAULTS[Setting::FONT_ISI])
                            ->helperText('Teks tabel, form, menu, tombol, dan isi lainnya.')
                            ->columnSpan(1),
                    ]),
                    View::make('filament.clusters.pengaturan-sistem.contoh-font')
                        ->viewData(fn (Get $get): array => [
                            'fonts' => EnumFontPanel::cases(),
                            'fontIsi' => static::fontTerpilih($get, Setting::FONT_ISI) ?? Setting::fontIsi(),
                            'fontJudul' => static::fontTerpilih($get, Setting::FONT_JUDUL),
                        ])
                        ->columnSpanFull(),
                ]),
            Section::make('Area Konten')
                ->description('Lebar dan jarak tepi area isi halaman (tabel, form, dan detail data).')
                ->icon(Heroicon::OutlinedArrowsPointingOut)
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make(Setting::LEBAR_KONTEN)
                        ->label('Lebar Konten')
                        ->options(EnumLebarKonten::class)
                        ->inline()
                        ->required()
                        ->default(EnumLebarKonten::Bawaan->value)
                        ->helperText('Bawaan: maksimal ±1280px di tengah layar. Lebar: sampai 1536px. Penuh: mengisi seluruh lebar layar.')
                        ->columnSpanFull(),
                    ToggleButtons::make(Setting::JARAK_KONTEN)
                        ->label('Jarak Tepi Konten')
                        ->options(EnumJarakKonten::class)
                        ->inline()
                        ->required()
                        ->default(EnumJarakKonten::Bawaan->value)
                        ->helperText('Selain Bawaan, jarak kiri, kanan, dan atas-bawah judul halaman disamakan. Di layar ponsel tetap memakai jarak bawaan.')
                        ->columnSpanFull(),
                ]),
            Section::make('Perilaku Menu Samping')
                ->description('Apakah menu samping bisa diciutkan di layar desktop (lebar 1024px ke atas) untuk memberi ruang lebih bagi konten, dan apakah grup menunya bisa dilipat. Di ponsel menu samping selalu dibuka lewat tombol menu.')
                ->icon(Heroicon::OutlinedChevronDoubleLeft)
                ->columnSpanFull()
                ->schema([
                    ToggleButtons::make(Setting::MENU_SAMPING_CIUT)
                        ->label('Bisa Diciutkan di Desktop')
                        ->options(EnumCiutMenuSamping::class)
                        ->inline()
                        ->required()
                        ->live()
                        ->default(Setting::DEFAULTS[Setting::MENU_SAMPING_CIUT])
                        ->helperText('Tidak: menu samping selalu terbuka. Jadi Ikon: diciutkan menjadi deretan ikon, label menu muncul saat ikon disorot. Sembunyikan Penuh: menu samping disembunyikan seluruhnya dan dibuka lagi lewat tombol menu di navbar atas.')
                        ->columnSpanFull(),
                    ToggleButtons::make(Setting::MENU_SAMPING_AWAL)
                        ->label('Kondisi Awal')
                        ->options(EnumKondisiAwalMenuSamping::class)
                        ->inline()
                        ->required()
                        ->default(EnumKondisiAwalMenuSamping::Terbuka->value)
                        ->visible(fn (Get $get): bool => static::ciutTerpilih($get)->bisaDiciutkan())
                        ->helperText('Kondisi menu samping saat panel dibuka. Pengguna tetap bisa membuka atau menciutkannya sendiri dan pilihannya diingat di peramban; setiap kali pengaturan ini diubah, semua pengguna dikembalikan sekali ke kondisi awal yang baru.')
                        ->columnSpanFull(),
                    ToggleButtons::make(Setting::GRUP_MENU_LIPAT)
                        ->label('Grup Menu Bisa Dilipat')
                        ->options(EnumLipatGrupMenu::class)
                        ->inline()
                        ->required()
                        ->live()
                        ->default(EnumLipatGrupMenu::Ya->value)
                        ->helperText('Grup menu adalah judul induk di menu samping, mis. "Master Data". Ya: isinya bisa dilipat dan dibuka lewat judulnya. Tidak: semua grup selalu terbuka.')
                        ->columnSpanFull(),
                    ToggleButtons::make(Setting::GRUP_MENU_AWAL)
                        ->label('Kondisi Awal Grup Menu')
                        ->options(EnumKondisiAwalGrupMenu::class)
                        ->inline()
                        ->required()
                        ->default(EnumKondisiAwalGrupMenu::Bawaan->value)
                        ->visible(fn (Get $get): bool => static::lipatGrupTerpilih($get)->bisaDilipat())
                        ->helperText('Sesuai Bawaan Menu: hanya grup yang ditandai terlipat di kode yang terlipat. Pengguna tetap bisa melipat atau membuka grup sendiri; setiap kali pengaturan ini diubah, semua pengguna dikembalikan sekali ke kondisi awal yang baru.')
                        ->columnSpanFull(),
                ]),
            Section::make('Warna Primary')
                ->description('Warna utama panel: tombol, tautan, penanda menu aktif, fokus isian, dan grafik.')
                ->icon(Heroicon::OutlinedSwatch)
                ->columnSpanFull()
                ->schema([
                    Grid::make(2)->schema([
                        Select::make(Setting::WARNA_PRIMARY)
                            ->label('Warna Primary')
                            ->options(static::opsiWarnaPrimary())
                            ->allowHtml()
                            ->native(false)
                            ->searchable()
                            ->required()
                            ->live()
                            ->default(Setting::DEFAULTS[Setting::WARNA_PRIMARY])
                            ->helperText('Pilih Kustom untuk memakai warna brand instansi sendiri.')
                            ->columnSpan(1),
                        static::isianHex(Setting::WARNA_PRIMARY_KUSTOM, 'Kode Warna Primary')
                            ->visible(fn (Get $get): bool => static::primaryTerpilih($get) === EnumWarnaPrimary::Kustom)
                            ->required(fn (Get $get): bool => static::primaryTerpilih($get) === EnumWarnaPrimary::Kustom)
                            ->helperText('Kecerahan palet diatur otomatis, jadi warna terang maupun gelap tetap menghasilkan tombol yang terbaca.')
                            ->columnSpan(1),
                    ]),
                ]),
            static::sectionBilah(
                judul: 'Menu Samping',
                deskripsi: 'Warna latar menu samping (sidebar). Warna teks dan ikon menyesuaikan otomatis agar tetap terbaca.',
                ikon: Heroicon::OutlinedBars3BottomLeft,
                kunciJenis: Setting::WARNA_SIDEBAR,
                kunciHex: Setting::WARNA_SIDEBAR_KUSTOM,
                kunciGelapJenis: Setting::WARNA_SIDEBAR_GELAP_JENIS,
                kunciGelapHex: Setting::WARNA_SIDEBAR_GELAP_KUSTOM,
            ),
            static::sectionBilah(
                judul: 'Navbar Atas',
                deskripsi: 'Warna latar navbar atas (topbar) tempat logo, pencarian, dan menu akun. Warna teks dan ikon menyesuaikan otomatis.',
                ikon: Heroicon::OutlinedWindow,
                kunciJenis: Setting::WARNA_TOPBAR,
                kunciHex: Setting::WARNA_TOPBAR_KUSTOM,
                kunciGelapJenis: Setting::WARNA_TOPBAR_GELAP_JENIS,
                kunciGelapHex: Setting::WARNA_TOPBAR_GELAP_KUSTOM,
            ),
            static::sectionLatarKonten(),
            Section::make('Mode Gelap')
                ->description('Menu samping, navbar atas, dan latar konten yang tidak memakai warna bawaan punya pasangan warna untuk mode gelap. Pilihan Otomatis diturunkan dari warna mode terang dengan intensitas di bawah.')
                ->icon(Heroicon::OutlinedMoon)
                ->columnSpanFull()
                ->schema([
                    static::isianPersen(Setting::MODE_GELAP_INTENSITAS, 'Intensitas Perbedaan')
                        ->live()
                        ->helperText('0% = sama persis dengan mode terang; makin besar makin gelap (100% = hitam). Rona warna tetap, hanya kecerahan yang turun dan kepekatan yang diredam. Disarankan 50–70%.')
                        ->columnSpanFull(),
                ]),
        ];
    }

    /**
     * Section latar area konten: warna polos, atau gambar dengan opacity dan overlay.
     */
    protected static function sectionLatarKonten(): Section
    {
        $jenisIs = fn (EnumJenisLatarPanel $jenis): \Closure => fn (Get $get): bool => static::latarTerpilih($get) === $jenis;

        return Section::make('Latar Konten')
            ->description('Latar area konten panel — kanvas di belakang kartu, tabel, dan form. Kartu tetap berlatar putih/gelap sehingga isinya selalu terbaca.')
            ->icon(Heroicon::OutlinedPhoto)
            ->columnSpanFull()
            ->schema([
                ToggleButtons::make(Setting::LATAR_PANEL_JENIS)
                    ->label('Jenis Latar')
                    ->options(EnumJenisLatarPanel::class)
                    ->inline()
                    ->required()
                    ->live()
                    ->default(EnumJenisLatarPanel::Bawaan->value)
                    ->helperText('Bawaan mengikuti mode terang/gelap; warna polos dan gambar berlaku sama di kedua mode. Warna judul halaman menyesuaikan otomatis.')
                    ->columnSpanFull(),
                static::isianHex(Setting::LATAR_PANEL_WARNA, 'Warna Latar')
                    ->visible($jenisIs(EnumJenisLatarPanel::Warna))
                    ->required($jenisIs(EnumJenisLatarPanel::Warna))
                    ->columnSpanFull(),
                FileUpload::make(Setting::LATAR_PANEL_GAMBAR)
                    ->label('Gambar Latar')
                    ->image()
                    ->disk(Setting::DISK)
                    ->visibility('public')
                    ->directory('latar-panel')
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(4096)
                    ->imagePreviewHeight('160')
                    ->visible($jenisIs(EnumJenisLatarPanel::Gambar))
                    ->required($jenisIs(EnumJenisLatarPanel::Gambar))
                    ->validationMessages(['required' => 'Unggah gambar latar saat memilih jenis Gambar.'])
                    ->helperText('Format PNG, JPG, atau WEBP maksimal 4MB. Gambar menutupi seluruh layar dan diam saat halaman digulir — pakai foto memanjang beresolusi tinggi.')
                    ->columnSpanFull(),
                Grid::make(2)
                    ->visible($jenisIs(EnumJenisLatarPanel::Gambar))
                    ->schema([
                        static::isianPersen(Setting::LATAR_PANEL_GAMBAR_OPACITY, 'Opacity Gambar')
                            ->helperText('100% = gambar tampil penuh; makin kecil makin pudar menyatu dengan latar bawaan.')
                            ->columnSpanFull(),
                        ColorPicker::make(Setting::LATAR_PANEL_OVERLAY_WARNA)
                            ->label('Warna Overlay')
                            ->hex()
                            ->live(onBlur: true)
                            ->required()
                            ->regex(self::POLA_HEX)
                            ->validationMessages(['regex' => 'Isi dengan kode hex, mis. #000000.'])
                            ->helperText('Lapisan warna di atas gambar, mis. hitam untuk meredupkan atau putih untuk mencerahkan.')
                            ->columnSpan(1),
                        static::isianPersen(Setting::LATAR_PANEL_OVERLAY_OPACITY, 'Opacity Overlay')
                            ->helperText('0% = tanpa overlay. Mulai '.Setting::LATAR_PANEL_OVERLAY_DOMINAN.'%, warna judul halaman menyesuaikan warna overlay.')
                            ->columnSpan(1),
                    ])
                    ->columnSpanFull(),
                ...static::isianModeGelap(
                    kunciJenis: Setting::LATAR_PANEL_GELAP_JENIS,
                    kunciHex: Setting::LATAR_PANEL_GELAP_WARNA,
                    terlihat: fn (Get $get): bool => static::latarTerpilih($get) !== EnumJenisLatarPanel::Bawaan,
                    pratinjau: fn (Get $get): array => static::pratinjauLatar($get),
                    keterangan: 'Berlaku untuk warna polos, atau warna overlay bila latarnya gambar.',
                ),
            ]);
    }

    protected static function isianPersen(string $kunci, string $label): Slider
    {
        return Slider::make($kunci)
            ->label($label)
            ->range(0, 100)
            ->step(5)
            ->tooltips(RawJs::make('`${$value}%`'))
            ->required();
    }

    /**
     * Section pilihan warna satu bilah panel (menu samping atau navbar atas).
     */
    protected static function sectionBilah(string $judul, string $deskripsi, Heroicon $ikon, string $kunciJenis, string $kunciHex, string $kunciGelapJenis, string $kunciGelapHex): Section
    {
        $kustom = fn (Get $get): bool => static::bilahTerpilih($get, $kunciJenis) === EnumWarnaBilahPanel::Kustom;

        return Section::make($judul)
            ->description($deskripsi)
            ->icon($ikon)
            ->columnSpanFull()
            ->schema([
                ToggleButtons::make($kunciJenis)
                    ->label('Warna Latar')
                    ->options(EnumWarnaBilahPanel::class)
                    ->inline()
                    ->required()
                    ->live()
                    ->default(EnumWarnaBilahPanel::Bawaan->value)
                    ->helperText('Bawaan mengikuti mode terang/gelap; pilihan lain berlaku sama di kedua mode.')
                    ->columnSpanFull(),
                static::isianHex($kunciHex, 'Kode Warna Latar')
                    ->visible($kustom)
                    ->required($kustom)
                    ->columnSpanFull(),
                ...static::isianModeGelap(
                    kunciJenis: $kunciGelapJenis,
                    kunciHex: $kunciGelapHex,
                    terlihat: fn (Get $get): bool => static::bilahTerpilih($get, $kunciJenis) !== EnumWarnaBilahPanel::Bawaan,
                    pratinjau: fn (Get $get): array => static::pratinjauBilah($get, $kunciJenis, $kunciHex, $kunciGelapJenis, $kunciGelapHex),
                    keterangan: 'Bawaan sudah menyesuaikan mode gelap sendiri, jadi pilihan ini hanya untuk warna selain Bawaan.',
                ),
            ]);
    }

    /**
     * Pilihan warna mode gelap sebuah bagian panel (Otomatis / Manual) beserta pratinjau
     * pasangan warna terang → gelap yang ikut berubah saat isian diubah.
     *
     * @param  \Closure(Get): bool  $terlihat
     * @param  \Closure(Get): array{0: ?string, 1: ?string}  $pratinjau  [warna terang, warna gelap]
     * @return array<int, Grid>
     */
    protected static function isianModeGelap(string $kunciJenis, string $kunciHex, \Closure $terlihat, \Closure $pratinjau, string $keterangan): array
    {
        $manual = fn (Get $get): bool => static::modeGelapTerpilih($get, $kunciJenis) === EnumWarnaModeGelap::Manual;

        return [
            Grid::make(2)
                ->visible($terlihat)
                ->schema([
                    ToggleButtons::make($kunciJenis)
                        ->label('Warna Mode Gelap')
                        ->options(EnumWarnaModeGelap::class)
                        ->inline()
                        ->required()
                        ->live()
                        ->default(EnumWarnaModeGelap::Otomatis->value)
                        ->helperText(fn (Get $get): HtmlString => static::keteranganPratinjau($keterangan, ...$pratinjau($get)))
                        ->columnSpan(1),
                    static::isianHex($kunciHex, 'Kode Warna Mode Gelap')
                        ->placeholder('#0f172a')
                        ->visible($manual)
                        ->required($manual)
                        ->columnSpan(1),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected static function pratinjauBilah(Get $get, string $kunciJenis, string $kunciHex, string $kunciGelapJenis, string $kunciGelapHex): array
    {
        $gaya = Setting::gayaBilah(
            static::bilahTerpilih($get, $kunciJenis),
            $get($kunciHex),
            static::modeGelapTerpilih($get, $kunciGelapJenis),
            $get($kunciGelapHex),
            static::intensitasTerisi($get),
            Setting::paletPrimary(static::primaryTerpilih($get), $get(Setting::WARNA_PRIMARY_KUSTOM)),
        );

        return [$gaya['latar'] ?? null, $gaya['latarModeGelap'] ?? null];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected static function pratinjauLatar(Get $get): array
    {
        $terang = Setting::hexSah(match (static::latarTerpilih($get)) {
            EnumJenisLatarPanel::Warna => $get(Setting::LATAR_PANEL_WARNA),
            EnumJenisLatarPanel::Gambar => $get(Setting::LATAR_PANEL_OVERLAY_WARNA),
            EnumJenisLatarPanel::Bawaan => null,
        });

        if ($terang === null) {
            return [null, null];
        }

        return [$terang, Setting::warnaModeGelap(
            $terang,
            static::modeGelapTerpilih($get, Setting::LATAR_PANEL_GELAP_JENIS),
            $get(Setting::LATAR_PANEL_GELAP_WARNA),
            static::intensitasTerisi($get),
        )];
    }

    /**
     * Keterangan isian mode gelap plus contoh warna terang → gelap. Nilai warna berasal dari
     * Setting::hexSah()/palet (bukan teks bebas), dan tetap di-escape.
     */
    protected static function keteranganPratinjau(string $keterangan, ?string $terang, ?string $gelap): HtmlString
    {
        if ($terang === null || $gelap === null) {
            return new HtmlString(e($keterangan));
        }

        $contoh = static fn (string $warna): string => sprintf(
            '<span style="display:inline-block;width:1.75rem;height:1rem;vertical-align:middle;border-radius:.25rem;box-shadow:inset 0 0 0 1px rgb(0 0 0 / .15);background:%s"></span>',
            e($warna),
        );

        return new HtmlString(sprintf(
            '%s<br>Pratinjau: terang %s → gelap %s <code>%s</code>',
            e($keterangan),
            $contoh($terang),
            $contoh($gelap),
            e($gelap),
        ));
    }

    protected static function modeGelapTerpilih(Get $get, string $kunci): EnumWarnaModeGelap
    {
        $jenis = $get($kunci);

        if ($jenis instanceof EnumWarnaModeGelap) {
            return $jenis;
        }

        return EnumWarnaModeGelap::tryFrom((string) $jenis) ?? EnumWarnaModeGelap::Otomatis;
    }

    protected static function intensitasTerisi(Get $get): int
    {
        $nilai = $get(Setting::MODE_GELAP_INTENSITAS);

        return is_numeric($nilai) ? max(0, min(100, (int) round((float) $nilai))) : Setting::modeGelapIntensitas();
    }

    protected static function isianHex(string $kunci, string $label): ColorPicker
    {
        return ColorPicker::make($kunci)
            ->label($label)
            ->hex()
            ->live(onBlur: true)
            ->placeholder('#2563eb')
            ->regex(self::POLA_HEX)
            ->validationMessages([
                'regex' => 'Isi dengan kode hex, mis. #2563eb.',
                'required' => 'Kode warna wajib diisi saat memilih Kustom.',
            ]);
    }

    /**
     * Opsi warna primary berikut contoh warnanya agar bisa dibandingkan sebelum disimpan.
     *
     * @return array<string, string>
     */
    protected static function opsiWarnaPrimary(): array
    {
        return collect(EnumWarnaPrimary::cases())
            ->mapWithKeys(function (EnumWarnaPrimary $warna): array {
                $contoh = $warna->palet()[500] ?? null;
                $latar = $contoh ?? 'conic-gradient(#ef4444, #eab308, #22c55e, #06b6d4, #3b82f6, #a855f7, #ef4444)';

                return [$warna->value => sprintf(
                    '<span style="display:inline-flex;align-items:center;gap:.5rem"><span style="display:inline-block;width:.875rem;height:.875rem;flex-shrink:0;border-radius:9999px;background:%s"></span>%s</span>',
                    e($latar),
                    e($warna->getLabel()),
                )];
            })
            ->all();
    }

    /**
     * Opsi font dikelompokkan per kategori; setiap nama ditampilkan dengan hurufnya sendiri
     * (aturan `[data-font]` dimuat view contoh-font) agar bisa dibandingkan sebelum dipilih.
     * Gaya ditaruh di CSS, bukan atribut style, karena pencarian mencocokkan HTML label.
     *
     * @return array<string, array<string, string>>
     */
    protected static function opsiFont(): array
    {
        return collect(EnumFontPanel::cases())
            ->groupBy(fn (EnumFontPanel $font): string => $font->kategori())
            ->map(fn ($fonts): array => $fonts
                ->mapWithKeys(fn (EnumFontPanel $font): array => [$font->value => sprintf(
                    '<span data-font="%s">%s<small>Aa Bb Cc 123</small></span>',
                    e($font->value),
                    e($font->getLabel()),
                )])
                ->all())
            ->all();
    }

    protected static function fontTerpilih(Get $get, string $kunci): ?EnumFontPanel
    {
        $font = $get($kunci);

        if ($font instanceof EnumFontPanel) {
            return $font;
        }

        return EnumFontPanel::tryFrom((string) $font);
    }

    protected static function primaryTerpilih(Get $get): EnumWarnaPrimary
    {
        $warna = $get(Setting::WARNA_PRIMARY);

        if ($warna instanceof EnumWarnaPrimary) {
            return $warna;
        }

        return EnumWarnaPrimary::tryFrom((string) $warna) ?? EnumWarnaPrimary::from(Setting::DEFAULTS[Setting::WARNA_PRIMARY]);
    }

    protected static function ciutTerpilih(Get $get): EnumCiutMenuSamping
    {
        $ciut = $get(Setting::MENU_SAMPING_CIUT);

        if ($ciut instanceof EnumCiutMenuSamping) {
            return $ciut;
        }

        return EnumCiutMenuSamping::tryFrom((string) $ciut) ?? EnumCiutMenuSamping::Tidak;
    }

    protected static function lipatGrupTerpilih(Get $get): EnumLipatGrupMenu
    {
        $lipat = $get(Setting::GRUP_MENU_LIPAT);

        if ($lipat instanceof EnumLipatGrupMenu) {
            return $lipat;
        }

        return EnumLipatGrupMenu::tryFrom((string) $lipat) ?? EnumLipatGrupMenu::Ya;
    }

    protected static function latarTerpilih(Get $get): EnumJenisLatarPanel
    {
        $jenis = $get(Setting::LATAR_PANEL_JENIS);

        if ($jenis instanceof EnumJenisLatarPanel) {
            return $jenis;
        }

        return EnumJenisLatarPanel::tryFrom((string) $jenis) ?? EnumJenisLatarPanel::Bawaan;
    }

    protected static function bilahTerpilih(Get $get, string $kunci): EnumWarnaBilahPanel
    {
        $jenis = $get($kunci);

        if ($jenis instanceof EnumWarnaBilahPanel) {
            return $jenis;
        }

        return EnumWarnaBilahPanel::tryFrom((string) $jenis) ?? EnumWarnaBilahPanel::Bawaan;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function simpan(array $data): void
    {
        $nilai = fn (string $kunci): string => ($data[$kunci] ?? null) instanceof BackedEnum
            ? (string) $data[$kunci]->value
            : (string) ($data[$kunci] ?? '');

        Setting::set(Setting::GAYA_TAMPILAN, $nilai(Setting::GAYA_TAMPILAN));
        Setting::set(Setting::UKURAN_TEKS, $nilai(Setting::UKURAN_TEKS));
        Setting::set(Setting::FONT_ISI, $nilai(Setting::FONT_ISI));
        Setting::set(Setting::FONT_JUDUL, $nilai(Setting::FONT_JUDUL));
        Setting::set(Setting::LEBAR_KONTEN, $nilai(Setting::LEBAR_KONTEN));
        Setting::set(Setting::JARAK_KONTEN, $nilai(Setting::JARAK_KONTEN));
        Setting::set(Setting::MENU_SAMPING_CIUT, $nilai(Setting::MENU_SAMPING_CIUT));
        Setting::set(Setting::GRUP_MENU_LIPAT, $nilai(Setting::GRUP_MENU_LIPAT));

        // Kondisi Awal tersembunyi saat menu samping tidak bisa diciutkan / grup tidak bisa
        // dilipat; pilihan lamanya dibiarkan agar kembali utuh saat diaktifkan lagi.
        foreach ([Setting::MENU_SAMPING_AWAL, Setting::GRUP_MENU_AWAL] as $kunci) {
            if (array_key_exists($kunci, $data)) {
                Setting::set($kunci, $nilai($kunci));
            }
        }

        Setting::set(Setting::WARNA_PRIMARY, $nilai(Setting::WARNA_PRIMARY));
        Setting::set(Setting::WARNA_SIDEBAR, $nilai(Setting::WARNA_SIDEBAR));
        Setting::set(Setting::WARNA_TOPBAR, $nilai(Setting::WARNA_TOPBAR));
        Setting::set(Setting::LATAR_PANEL_JENIS, $nilai(Setting::LATAR_PANEL_JENIS));

        // Pilihan mode gelap tersembunyi saat bagiannya memakai Bawaan; pilihan lamanya
        // dibiarkan agar kembali utuh saat warna non-bawaan dipilih lagi.
        foreach ([Setting::WARNA_SIDEBAR_GELAP_JENIS, Setting::WARNA_TOPBAR_GELAP_JENIS, Setting::LATAR_PANEL_GELAP_JENIS] as $kunci) {
            if (array_key_exists($kunci, $data)) {
                Setting::set($kunci, $nilai($kunci));
            }
        }

        // Isian hex yang disembunyikan (pilihan bukan Kustom) tidak ikut terkirim; kode
        // lamanya dibiarkan agar tidak hilang saat pengguna kembali memilih Kustom.
        foreach ([Setting::WARNA_PRIMARY_KUSTOM, Setting::WARNA_SIDEBAR_KUSTOM, Setting::WARNA_TOPBAR_KUSTOM, Setting::LATAR_PANEL_WARNA, Setting::LATAR_PANEL_OVERLAY_WARNA, Setting::WARNA_SIDEBAR_GELAP_KUSTOM, Setting::WARNA_TOPBAR_GELAP_KUSTOM, Setting::LATAR_PANEL_GELAP_WARNA] as $kunci) {
            if (array_key_exists($kunci, $data)) {
                Setting::set($kunci, Setting::hexSah($data[$kunci]) ?? '');
            }
        }

        foreach ([Setting::LATAR_PANEL_GAMBAR_OPACITY, Setting::LATAR_PANEL_OVERLAY_OPACITY, Setting::MODE_GELAP_INTENSITAS] as $kunci) {
            if (array_key_exists($kunci, $data)) {
                Setting::set($kunci, max(0, min(100, (int) round((float) $data[$kunci]))));
            }
        }

        if (array_key_exists(Setting::LATAR_PANEL_GAMBAR, $data)) {
            static::gantiGambarLatar((string) ($data[Setting::LATAR_PANEL_GAMBAR] ?? ''));
        }
    }

    /**
     * Menyimpan path gambar latar baru dan membuang berkas lama yang tidak dirujuk lagi.
     */
    protected static function gantiGambarLatar(string $pathBaru): void
    {
        $pathLama = Setting::latarPanelGambarPath();

        Setting::set(Setting::LATAR_PANEL_GAMBAR, $pathBaru);

        if ($pathLama !== null && $pathLama !== $pathBaru && Storage::disk(Setting::DISK)->exists($pathLama)) {
            Storage::disk(Setting::DISK)->delete($pathLama);
        }
    }

    protected function ringkasanDampak(): string
    {
        $primary = Setting::warnaPrimary() === EnumWarnaPrimary::Kustom
            ? (Setting::warnaPrimaryKustom() ?? 'bawaan')
            : Setting::warnaPrimary()->getLabel();

        $latar = match (Setting::gayaLatarPanel() === null ? EnumJenisLatarPanel::Bawaan : Setting::latarPanelJenis()) {
            EnumJenisLatarPanel::Bawaan => 'bawaan',
            EnumJenisLatarPanel::Warna => (string) Setting::latarPanelWarna(),
            EnumJenisLatarPanel::Gambar => 'gambar (opacity '.Setting::latarPanelGambarOpacity().'%, overlay '.Setting::latarPanelOverlayOpacity().'%)',
        };

        $perilakuMenuSamping = Setting::menuSampingCiut()->bisaDiciutkan()
            ? sprintf('bisa diciutkan %s (awal %s)', Str::lower(Setting::menuSampingCiut()->getLabel()), Str::lower(Setting::menuSampingAwal()->getLabel()))
            : 'selalu terbuka';

        $perilakuMenuSamping .= Setting::grupMenuLipat()->bisaDilipat()
            ? sprintf(' dengan grup bisa dilipat (awal %s)', Str::lower(Setting::grupMenuAwal()->getLabel()))
            : ' dengan grup selalu terbuka';

        return sprintf(
            'Gaya %s (teks %dpx, font judul %s, font isi %s), konten %s dengan jarak tepi %s, primary %s, menu samping %s berwarna %s, navbar atas %s, latar konten %s, intensitas mode gelap %d%%.',
            Setting::gayaTampilan()->getLabel(),
            Setting::ukuranTeksPx(),
            (Setting::fontJudul() ?? Setting::fontIsi())->getLabel(),
            Setting::fontIsi()->getLabel(),
            Str::lower(Setting::lebarKonten()->getLabel()),
            Str::lower(Setting::jarakKonten()->getLabel()),
            $primary,
            $perilakuMenuSamping,
            static::labelBilah(Setting::warnaSidebar(), Setting::warnaSidebarKustom()),
            static::labelBilah(Setting::warnaTopbar(), Setting::warnaTopbarKustom()),
            $latar,
            Setting::modeGelapIntensitas(),
        );
    }

    protected static function labelBilah(EnumWarnaBilahPanel $jenis, ?string $hex): string
    {
        return $jenis === EnumWarnaBilahPanel::Kustom && $hex !== null
            ? $hex
            : strtolower($jenis->getLabel());
    }
}
