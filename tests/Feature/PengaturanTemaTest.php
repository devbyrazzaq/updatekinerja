<?php

namespace Tests\Feature;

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
use App\Filament\Clusters\PengaturanSistem\Pages\PengaturanTema;
use App\Models\Setting;
use App\Models\User;
use App\Services\WarnaTema;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pengaturan Tema: gaya tampilan, font, ukuran teks, area konten, perilaku menu samping,
 * warna, mode gelap, dan latar konten panel — disimpan di Setting dan dipasang saat panel
 * dirender.
 */
class PengaturanTemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function pulihkanTema(bool $jawabanBenar = true): Testable
    {
        return $this->jalankanAksiCaptcha(
            Livewire::test(PengaturanTema::class),
            TestAction::make(PulihkanTemaAction::getDefaultName()),
            jawabanBenar: $jawabanBenar,
        );
    }

    protected function grupNavigasi(string $label): NavigationGroup
    {
        $panel = Filament::getPanel('app');
        Filament::setCurrentPanel($panel);

        $grup = collect($panel->getNavigationGroups())
            ->first(fn (mixed $grup): bool => $grup instanceof NavigationGroup && $grup->getLabel() === $label);

        $this->assertInstanceOf(NavigationGroup::class, $grup);

        return $grup;
    }

    public function test_bawaan_mempertahankan_tampilan_panel_sebelumnya(): void
    {
        $this->get(PengaturanTema::getUrl())->assertSuccessful();

        $panel = Filament::getPanel('app');

        $this->assertSame(EnumGayaTampilan::Apple, Setting::gayaTampilan());
        $this->assertSame('resources/css/filament/app/theme-apple.css', $panel->getViteTheme());
        $this->assertSame(EnumFontPanel::PlusJakartaSans, Setting::fontIsi());
        $this->assertNull(Setting::fontJudul());
        $this->assertSame('Plus Jakarta Sans', $panel->getFontFamily());
        $this->assertSame(16, Setting::ukuranTeksPx());
        $this->assertSame(EnumWarnaPrimary::Amber, Setting::warnaPrimary());
        $this->assertSame(Color::Amber, Setting::warnaPrimaryPalet());
        $this->assertSame(EnumCiutMenuSamping::Ikon, Setting::menuSampingCiut());
    }

    public function test_dapat_menyimpan_warna_primary_menu_samping_dan_navbar_atas(): void
    {
        Livewire::test(PengaturanTema::class)
            ->assertSuccessful()
            ->fillForm([
                Setting::WARNA_PRIMARY => EnumWarnaPrimary::Kustom->value,
                Setting::WARNA_PRIMARY_KUSTOM => '#0F766E',
                Setting::WARNA_SIDEBAR => EnumWarnaBilahPanel::Primary->value,
                Setting::WARNA_TOPBAR => EnumWarnaBilahPanel::Kustom->value,
                Setting::WARNA_TOPBAR_KUSTOM => '#fde68a',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumWarnaPrimary::Kustom, Setting::warnaPrimary());
        $this->assertSame('#0f766e', Setting::warnaPrimaryKustom());
        $this->assertSame(Color::hex('#0f766e'), Setting::warnaPrimaryPalet());
        $this->assertSame(['latar' => 'var(--primary-600)', 'gelap' => true, 'latarModeGelap' => '#002522', 'gelapModeGelap' => true], Setting::gayaSidebar());
        $this->assertSame(['latar' => '#fde68a', 'gelap' => false, 'latarModeGelap' => '#4c3f00', 'gelapModeGelap' => true], Setting::gayaTopbar());
    }

    public function test_dapat_beralih_ke_gaya_tampilan_preline(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([Setting::GAYA_TAMPILAN => EnumGayaTampilan::Preline->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumGayaTampilan::Preline, Setting::gayaTampilan());

        $this->get(PengaturanTema::getUrl())->assertSuccessful();

        $this->assertSame('resources/css/filament/app/theme.css', Filament::getPanel('app')->getViteTheme());
    }

    public function test_dapat_beralih_ke_gaya_tampilan_shadcn(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::GAYA_TAMPILAN => EnumGayaTampilan::Shadcn->value,
                Setting::UKURAN_TEKS => EnumUkuranTeks::IkutiGaya->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(EnumGayaTampilan::Shadcn, Setting::gayaTampilan());
        $this->assertSame(16, Setting::ukuranTeksPx());

        $this->get(PengaturanTema::getUrl())->assertSuccessful();

        $this->assertSame('resources/css/filament/app/theme-shadcn.css', Filament::getPanel('app')->getViteTheme());
    }

    public function test_dapat_memilih_font_judul_dan_font_isi(): void
    {
        Livewire::test(PengaturanTema::class)
            ->assertSee('data-font="plus-jakarta-sans"', false)
            ->fillForm([
                Setting::FONT_JUDUL => EnumFontPanel::PlayfairDisplay->value,
                Setting::FONT_ISI => EnumFontPanel::Inter->value,
            ])
            ->assertSee('Judul: <span class="font-medium text-gray-700 dark:text-gray-200">Playfair Display</span>', false)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumFontPanel::Inter, Setting::fontIsi());
        $this->assertSame(EnumFontPanel::PlayfairDisplay, Setting::fontJudul());

        $this->get(PengaturanTema::getUrl())
            ->assertSuccessful()
            ->assertSee('fonts.bunny.net/css?family=playfair-display:400,500,600,700', false)
            ->assertSee("font-family: 'Playfair Display', ui-serif", false);

        $this->assertSame('Inter', Filament::getPanel('app')->getFontFamily());
    }

    public function test_font_judul_mengikuti_font_isi_bila_kosong_atau_sama(): void
    {
        Setting::set(Setting::FONT_ISI, EnumFontPanel::Roboto->value);
        Setting::set(Setting::FONT_JUDUL, '');

        $this->assertNull(Setting::fontJudul());

        Setting::set(Setting::FONT_JUDUL, EnumFontPanel::Roboto->value);

        $this->assertNull(Setting::fontJudul());

        $this->get(PengaturanTema::getUrl())
            ->assertSuccessful()
            ->assertDontSee('.fi-body .fi-header-heading', false);
    }

    public function test_font_isi_wajib_diisi_dari_daftar(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([Setting::FONT_ISI => null])
            ->call('save')
            ->assertHasFormErrors([Setting::FONT_ISI => 'required']);

        Livewire::test(PengaturanTema::class)
            ->fillForm([Setting::FONT_ISI => 'comic-sans'])
            ->call('save')
            ->assertHasFormErrors([Setting::FONT_ISI]);
    }

    public function test_ukuran_teks_ikuti_gaya_memakai_ukuran_dasar_gaya(): void
    {
        Setting::set(Setting::UKURAN_TEKS, EnumUkuranTeks::IkutiGaya->value);
        Setting::set(Setting::GAYA_TAMPILAN, EnumGayaTampilan::Preline->value);

        $this->assertSame(16, Setting::ukuranTeksPx());
        $this->assertNull(Setting::ukuranTeksCss());

        Setting::set(Setting::GAYA_TAMPILAN, EnumGayaTampilan::Apple->value);

        $this->assertSame(15, Setting::ukuranTeksPx());
        $this->assertNull(Setting::ukuranTeksCss());
    }

    public function test_dapat_menimpa_ukuran_teks_dasar(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::GAYA_TAMPILAN => EnumGayaTampilan::Apple->value,
                Setting::UKURAN_TEKS => EnumUkuranTeks::Px17->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(EnumUkuranTeks::Px17, Setting::ukuranTeks());
        $this->assertSame(17, Setting::ukuranTeksPx());
        $this->assertSame('106.25%', Setting::ukuranTeksCss());

        $this->get(PengaturanTema::getUrl())
            ->assertSuccessful()
            ->assertSee('font-size: 106.25%;', false);
    }

    public function test_warna_kustom_wajib_berupa_kode_hex_yang_sah(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::WARNA_PRIMARY => EnumWarnaPrimary::Kustom->value,
                Setting::WARNA_PRIMARY_KUSTOM => null,
                Setting::WARNA_SIDEBAR => EnumWarnaBilahPanel::Kustom->value,
                Setting::WARNA_SIDEBAR_KUSTOM => 'merah',
            ])
            ->call('save')
            ->assertHasFormErrors([
                Setting::WARNA_PRIMARY_KUSTOM => 'required',
                Setting::WARNA_SIDEBAR_KUSTOM => 'regex',
            ]);

        $this->assertSame(EnumWarnaPrimary::Amber, Setting::warnaPrimary());
    }

    public function test_warna_bilah_hanya_dipasang_bila_bukan_bawaan(): void
    {
        $this->get('/app')->assertSuccessful()->assertDontSee('--bilah-latar', false);

        Setting::set(Setting::WARNA_SIDEBAR, EnumWarnaBilahPanel::Gelap->value);
        Setting::set(Setting::WARNA_TOPBAR, EnumWarnaBilahPanel::Primary->value);

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('.fi-body .fi-main-sidebar.fi-sidebar .fi-sidebar-item-badge-ctn .fi-badge', false)
            ->assertSee('.fi-body .fi-topbar-ctn > .fi-topbar,', false)
            ->assertDontSee('.fi-topbar-ctn &gt; .fi-topbar', false)
            ->assertSee('--bilah-latar: var(--gray-950);', false)
            ->assertSee('--bilah-latar: var(--primary-600);', false);
    }

    public function test_warna_mode_gelap_otomatis_diturunkan_sesuai_intensitas(): void
    {
        Setting::set(Setting::WARNA_TOPBAR, EnumWarnaBilahPanel::Kustom->value);
        Setting::set(Setting::WARNA_TOPBAR_KUSTOM, '#fde68a');

        Setting::set(Setting::MODE_GELAP_INTENSITAS, 0);
        $this->assertSame('#fde68a', Setting::gayaTopbar()['latarModeGelap']);
        $this->assertFalse(Setting::gayaTopbar()['gelapModeGelap']);

        Setting::set(Setting::MODE_GELAP_INTENSITAS, 100);
        $this->assertSame('#000000', Setting::gayaTopbar()['latarModeGelap']);
        $this->assertTrue(Setting::gayaTopbar()['gelapModeGelap']);
    }

    public function test_rona_warna_tetap_saat_diturunkan_ke_mode_gelap(): void
    {
        [$merah, $hijau, $biru] = sscanf((string) WarnaTema::modeGelap('#2563eb', 60), '#%02x%02x%02x');

        $this->assertSame('#155dfc', WarnaTema::keHex('oklch(0.546 0.245 262.881)'));
        $this->assertSame('#2563eb', WarnaTema::modeGelap('#2563eb', 0));
        $this->assertGreaterThan($merah, $biru);
        $this->assertGreaterThan($hijau, $biru);
        $this->assertNull(WarnaTema::modeGelap('bukan warna', 60));
    }

    public function test_dapat_memilih_warna_mode_gelap_manual(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::WARNA_SIDEBAR => EnumWarnaBilahPanel::Kustom->value,
                Setting::WARNA_SIDEBAR_KUSTOM => '#e0f2fe',
                Setting::WARNA_SIDEBAR_GELAP_JENIS => EnumWarnaModeGelap::Manual->value,
                Setting::WARNA_SIDEBAR_GELAP_KUSTOM => '#0C4A6E',
                Setting::LATAR_PANEL_JENIS => EnumJenisLatarPanel::Warna->value,
                Setting::LATAR_PANEL_WARNA => '#f8fafc',
                Setting::MODE_GELAP_INTENSITAS => 80,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['latar' => '#e0f2fe', 'gelap' => false, 'latarModeGelap' => '#0c4a6e', 'gelapModeGelap' => true], Setting::gayaSidebar());

        $latar = Setting::gayaLatarPanel();

        $this->assertSame('#f8fafc', $latar['warna']);
        $this->assertFalse($latar['teksTerang']);
        $this->assertSame(WarnaTema::modeGelap('#f8fafc', 80), $latar['warnaModeGelap']);
        $this->assertTrue($latar['teksTerangModeGelap']);

        $this->get(PengaturanTema::getUrl())
            ->assertSuccessful()
            ->assertSee('html.dark .fi-body .fi-main-sidebar.fi-sidebar,', false)
            ->assertSee('--bilah-latar: #0c4a6e;', false)
            ->assertSee('html.fi.dark body.fi-body {', false);
    }

    public function test_warna_mode_gelap_manual_wajib_berisi_kode_hex(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::WARNA_TOPBAR => EnumWarnaBilahPanel::Primary->value,
                Setting::WARNA_TOPBAR_GELAP_JENIS => EnumWarnaModeGelap::Manual->value,
                Setting::WARNA_TOPBAR_GELAP_KUSTOM => null,
            ])
            ->call('save')
            ->assertHasFormErrors([Setting::WARNA_TOPBAR_GELAP_KUSTOM => 'required']);
    }

    public function test_primary_kustom_tanpa_kode_hex_memakai_warna_bawaan(): void
    {
        Setting::set(Setting::WARNA_PRIMARY, EnumWarnaPrimary::Kustom->value);
        Setting::set(Setting::WARNA_PRIMARY_KUSTOM, '');

        $this->assertSame(Color::Amber, Setting::warnaPrimaryPalet());
    }

    public function test_dapat_menyimpan_latar_konten_berupa_gambar(): void
    {
        Storage::fake(Setting::DISK);

        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::LATAR_PANEL_JENIS => EnumJenisLatarPanel::Gambar->value,
                Setting::LATAR_PANEL_GAMBAR => UploadedFile::fake()->image('latar.jpg', 1600, 900),
                Setting::LATAR_PANEL_GAMBAR_OPACITY => 60,
                Setting::LATAR_PANEL_OVERLAY_WARNA => '#000000',
                Setting::LATAR_PANEL_OVERLAY_OPACITY => 50,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $gaya = Setting::gayaLatarPanel();

        $this->assertSame(EnumJenisLatarPanel::Gambar, Setting::latarPanelJenis());
        $this->assertStringStartsWith('latar-panel/', (string) Setting::latarPanelGambarPath());
        $this->assertSame(0.6, $gaya['opacityGambar']);
        $this->assertSame('#000000', $gaya['overlay']);
        $this->assertSame(0.5, $gaya['opacityOverlay']);
        $this->assertTrue($gaya['teksTerang']);

        Storage::disk(Setting::DISK)->assertExists((string) Setting::latarPanelGambarPath());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('html.fi body.fi-body::before', false)
            ->assertSee('opacity: 0.6;', false);
    }

    public function test_latar_gambar_wajib_mengunggah_gambar(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::LATAR_PANEL_JENIS => EnumJenisLatarPanel::Gambar->value,
                Setting::LATAR_PANEL_GAMBAR => null,
            ])
            ->call('save')
            ->assertHasFormErrors([Setting::LATAR_PANEL_GAMBAR => 'required']);
    }

    public function test_latar_konten_warna_polos_dipasang_di_panel(): void
    {
        Setting::set(Setting::LATAR_PANEL_JENIS, EnumJenisLatarPanel::Warna->value);
        Setting::set(Setting::LATAR_PANEL_WARNA, '#1e293b');

        $latar = Setting::gayaLatarPanel();

        $this->assertSame('#1e293b', $latar['warna']);
        $this->assertNull($latar['gambar']);
        $this->assertTrue($latar['teksTerang']);

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('background-color: #1e293b;', false);
    }

    public function test_kembalikan_ke_bawaan_memulihkan_warna_dan_membuang_gambar_latar(): void
    {
        Storage::fake(Setting::DISK);
        Storage::disk(Setting::DISK)->put('latar-panel/lama.jpg', 'isi');

        Setting::set(Setting::WARNA_PRIMARY, EnumWarnaPrimary::Rose->value);
        Setting::set(Setting::WARNA_SIDEBAR, EnumWarnaBilahPanel::Gelap->value);
        Setting::set(Setting::WARNA_TOPBAR, EnumWarnaBilahPanel::Primary->value);
        Setting::set(Setting::LATAR_PANEL_JENIS, EnumJenisLatarPanel::Gambar->value);
        Setting::set(Setting::LATAR_PANEL_GAMBAR, 'latar-panel/lama.jpg');

        $this->pulihkanTema()
            ->assertHasNoActionErrors()
            ->assertNotified('Warna panel dikembalikan')
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumWarnaPrimary::Amber, Setting::warnaPrimary());
        $this->assertNull(Setting::gayaSidebar());
        $this->assertNull(Setting::gayaTopbar());
        $this->assertNull(Setting::gayaLatarPanel());
        $this->assertNull(Setting::latarPanelGambarPath());

        Storage::disk(Setting::DISK)->assertMissing('latar-panel/lama.jpg');
    }

    public function test_kembalikan_ke_bawaan_ditolak_saat_jawaban_captcha_salah(): void
    {
        Setting::set(Setting::WARNA_PRIMARY, EnumWarnaPrimary::Rose->value);

        $this->pulihkanTema(jawabanBenar: false);

        $this->assertSame(EnumWarnaPrimary::Rose, Setting::warnaPrimary());
    }

    public function test_area_konten_memakai_lebar_dan_jarak_bawaan(): void
    {
        $this->assertSame(EnumLebarKonten::Bawaan, Setting::lebarKonten());
        $this->assertSame(EnumJarakKonten::Bawaan, Setting::jarakKonten());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('fi-width-7xl', false)
            ->assertDontSee('padding-inline:', false);

        $this->assertNull(Filament::getPanel('app')->getMaxContentWidth());
    }

    public function test_dapat_melebarkan_area_konten_dengan_jarak_tepi_sama_rata(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::LEBAR_KONTEN => EnumLebarKonten::Penuh->value,
                Setting::JARAK_KONTEN => EnumJarakKonten::SangatLega->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumLebarKonten::Penuh, Setting::lebarKonten());
        $this->assertSame(EnumJarakKonten::SangatLega, Setting::jarakKonten());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('fi-width-full', false)
            ->assertSee('padding-inline: 3rem;', false)
            ->assertSee('padding-block: 3rem;', false);

        $this->assertSame(Width::Full, Filament::getPanel('app')->getMaxContentWidth());
    }

    public function test_kembalikan_ke_bawaan_tidak_mengubah_tata_letak(): void
    {
        Setting::set(Setting::GAYA_TAMPILAN, EnumGayaTampilan::Shadcn->value);
        Setting::set(Setting::FONT_ISI, EnumFontPanel::Inter->value);
        Setting::set(Setting::LEBAR_KONTEN, EnumLebarKonten::Lebar->value);
        Setting::set(Setting::JARAK_KONTEN, EnumJarakKonten::Lega->value);
        Setting::set(Setting::MENU_SAMPING_CIUT, EnumCiutMenuSamping::Ikon->value);
        Setting::set(Setting::MENU_SAMPING_AWAL, EnumKondisiAwalMenuSamping::Diciutkan->value);
        Setting::set(Setting::GRUP_MENU_AWAL, EnumKondisiAwalGrupMenu::Terlipat->value);

        $this->pulihkanTema();

        $this->assertSame(EnumGayaTampilan::Shadcn, Setting::gayaTampilan());
        $this->assertSame(EnumFontPanel::Inter, Setting::fontIsi());
        $this->assertSame(EnumLebarKonten::Lebar, Setting::lebarKonten());
        $this->assertSame(EnumJarakKonten::Lega, Setting::jarakKonten());
        $this->assertSame(EnumCiutMenuSamping::Ikon, Setting::menuSampingCiut());
        $this->assertSame(EnumKondisiAwalMenuSamping::Diciutkan, Setting::menuSampingAwal());
        $this->assertSame(EnumKondisiAwalGrupMenu::Terlipat, Setting::grupMenuAwal());
    }

    public function test_menu_samping_bawaan_bisa_diciutkan_jadi_ikon_dengan_kondisi_awal_terbuka(): void
    {
        $this->assertSame(EnumKondisiAwalMenuSamping::Terbuka, Setting::menuSampingAwal());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('fi-body-has-sidebar-collapsible-on-desktop', false)
            ->assertSee('fi-sidebar-group-dropdown-trigger-btn', false)
            ->assertSee("pasangSekali('pengaturan-tema:menu-samping', 'ikon:terbuka'", false)
            ->assertSee('JSON.stringify(true)', false);

        $this->assertTrue(Filament::getPanel('app')->isSidebarCollapsibleOnDesktop());
        $this->assertFalse(Filament::getPanel('app')->isSidebarFullyCollapsibleOnDesktop());
    }

    public function test_dapat_membuat_menu_samping_selalu_terbuka(): void
    {
        Livewire::test(PengaturanTema::class)
            ->assertFormFieldVisible(Setting::MENU_SAMPING_AWAL)
            ->fillForm([
                Setting::MENU_SAMPING_CIUT => EnumCiutMenuSamping::Tidak->value,
            ])
            ->assertFormFieldHidden(Setting::MENU_SAMPING_AWAL)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->get('/app')
            ->assertSuccessful()
            ->assertDontSee('fi-body-has-sidebar-collapsible-on-desktop', false)
            ->assertDontSee('fi-body-has-sidebar-fully-collapsible-on-desktop', false)
            ->assertDontSee('fi-sidebar-group-dropdown-trigger-btn', false)
            ->assertSee("pasangSekali('pengaturan-tema:menu-samping', 'tidak:terbuka'", false);

        $this->assertFalse(Filament::getPanel('app')->isSidebarCollapsibleOnDesktop());
        $this->assertFalse(Filament::getPanel('app')->isSidebarFullyCollapsibleOnDesktop());
    }

    public function test_dapat_membuat_menu_samping_diciutkan_sebagai_kondisi_awal(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::MENU_SAMPING_CIUT => EnumCiutMenuSamping::Ikon->value,
                Setting::MENU_SAMPING_AWAL => EnumKondisiAwalMenuSamping::Diciutkan->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(EnumKondisiAwalMenuSamping::Diciutkan, Setting::menuSampingAwal());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee("pasangSekali('pengaturan-tema:menu-samping', 'ikon:diciutkan'", false)
            ->assertSee('JSON.stringify(false)', false);
    }

    public function test_dapat_menyembunyikan_menu_samping_sepenuhnya(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::MENU_SAMPING_CIUT => EnumCiutMenuSamping::Sembunyi->value,
                Setting::MENU_SAMPING_AWAL => EnumKondisiAwalMenuSamping::Terbuka->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee('fi-body-has-sidebar-fully-collapsible-on-desktop', false)
            ->assertSee("pasangSekali('pengaturan-tema:menu-samping', 'sembunyi:terbuka'", false);

        $this->assertFalse(Filament::getPanel('app')->isSidebarCollapsibleOnDesktop());
        $this->assertTrue(Filament::getPanel('app')->isSidebarFullyCollapsibleOnDesktop());
    }

    public function test_kondisi_awal_diabaikan_tanpa_dihapus_saat_menu_samping_tidak_bisa_diciutkan(): void
    {
        Setting::set(Setting::MENU_SAMPING_AWAL, EnumKondisiAwalMenuSamping::Diciutkan->value);

        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::MENU_SAMPING_CIUT => EnumCiutMenuSamping::Tidak->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(EnumKondisiAwalMenuSamping::Terbuka, Setting::menuSampingAwal());
        $this->assertSame('tidak:terbuka', Setting::penandaMenuSamping());
        $this->assertSame(EnumKondisiAwalMenuSamping::Diciutkan->value, Setting::get(Setting::MENU_SAMPING_AWAL));
    }

    public function test_ikon_grup_menu_hanya_dipasang_saat_menu_samping_jadi_ikon(): void
    {
        $grup = $this->grupNavigasi('Pengaturan Sistem');

        $this->assertSame(Heroicon::OutlinedCog6Tooth, $grup->getIcon());

        Setting::set(Setting::MENU_SAMPING_CIUT, EnumCiutMenuSamping::Sembunyi->value);

        $this->get('/app')
            ->assertSuccessful()
            ->assertDontSee('fi-sidebar-group-dropdown-trigger-btn', false);

        $this->assertNull($grup->getIcon());
    }

    public function test_grup_menu_bawaan_bisa_dilipat_dan_mengikuti_bawaan_tiap_grup(): void
    {
        $this->assertSame(EnumLipatGrupMenu::Ya, Setting::grupMenuLipat());
        $this->assertSame(EnumKondisiAwalGrupMenu::Bawaan, Setting::grupMenuAwal());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee("pasangSekali('pengaturan-tema:grup-menu', 'ya:bawaan'", false)
            ->assertSee('const grupTerlipat = null;', false)
            ->assertSee('fi-sidebar-group-collapse-btn', false);

        $this->assertTrue(Filament::getPanel('app')->hasCollapsibleNavigationGroups());
    }

    public function test_dapat_melipat_semua_grup_menu_sebagai_kondisi_awal(): void
    {
        Livewire::test(PengaturanTema::class)
            ->fillForm([
                Setting::GRUP_MENU_LIPAT => EnumLipatGrupMenu::Ya->value,
                Setting::GRUP_MENU_AWAL => EnumKondisiAwalGrupMenu::Terlipat->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(PengaturanTema::getUrl());

        $this->assertSame(EnumKondisiAwalGrupMenu::Terlipat, Setting::grupMenuAwal());

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee("pasangSekali('pengaturan-tema:grup-menu', 'ya:terlipat'", false)
            ->assertSee('"Pengaturan Sistem"', false);
    }

    public function test_grup_menu_selalu_terbuka_saat_tidak_bisa_dilipat(): void
    {
        Setting::set(Setting::GRUP_MENU_AWAL, EnumKondisiAwalGrupMenu::Terlipat->value);

        Livewire::test(PengaturanTema::class)
            ->assertFormFieldVisible(Setting::GRUP_MENU_AWAL)
            ->fillForm([
                Setting::GRUP_MENU_LIPAT => EnumLipatGrupMenu::Tidak->value,
            ])
            ->assertFormFieldHidden(Setting::GRUP_MENU_AWAL)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(EnumKondisiAwalGrupMenu::Terbuka, Setting::grupMenuAwal());
        $this->assertSame(EnumKondisiAwalGrupMenu::Terlipat->value, Setting::get(Setting::GRUP_MENU_AWAL));

        $this->get('/app')
            ->assertSuccessful()
            ->assertSee("pasangSekali('pengaturan-tema:grup-menu', 'tidak:terbuka'", false)
            ->assertDontSee('fi-sidebar-group-collapse-btn', false);

        $panel = Filament::getPanel('app');
        Filament::setCurrentPanel($panel);

        $this->assertFalse($panel->hasCollapsibleNavigationGroups());

        collect($panel->getNavigationGroups())
            ->filter(fn (mixed $grup): bool => $grup instanceof NavigationGroup)
            ->each(fn (NavigationGroup $grup) => $this->assertFalse($grup->isCollapsible()));
    }
}
