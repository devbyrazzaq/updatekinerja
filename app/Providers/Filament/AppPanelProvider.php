<?php

namespace App\Providers\Filament;

use App\Http\Controllers\DokumenRealisasiController;
use App\Http\Controllers\KembaliDariImpersonasiController;
use App\Models\Setting;
use App\Services\Impersonasi;
use App\Services\KodeDokumenRealisasi;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->viteTheme('resources/css/filament/app/theme.css')
            // Gaya tampilan dari Pengaturan Tema. Dibaca saat panel di-boot (per request),
            // bukan saat provider didaftarkan, agar database sudah siap; viteTheme() tidak
            // menerima closure.
            ->bootUsing(fn (Panel $panel): Panel => $panel->viteTheme(Setting::gayaTampilan()->tema()))
            // Font isi dari Pengaturan Tema (Bunny Fonts); font judul dipasang oleh
            // view filament.tema-panel.
            ->font(fn (): string => Setting::fontIsi()->getLabel())
            // Lebar area konten; null = bawaan panel (7xl).
            ->maxContentWidth(fn (): ?Width => Setting::lebarKonten()->width())
            // Brand disusun sendiri agar nama aplikasi, logo, dan keterangan cakupan
            // unit kerja bisa diatur lewat Pengaturan Sistem tanpa mengubah kode.
            ->brandName(fn (): string => Setting::brandNama())
            ->brandLogo(fn (): View => view('filament.app-logo'))
            ->brandLogoHeight('auto')
            ->login(fn () => redirect('/'))
            ->databaseTransactions()
            ->databaseNotifications()
            // Selain warna utama, palet tambahan didaftarkan agar tiap status realisasi
            // punya warnanya sendiri tanpa ada yang kembar
            // (lihat App\Enums\EnumStatusRealisasi::getColor()).
            ->colors(fn (): array => [
                'primary' => Setting::warnaPrimaryPalet(),
                'indigo' => Color::Indigo,
                'violet' => Color::Violet,
                'cyan' => Color::Cyan,
                'teal' => Color::Teal,
                'orange' => Color::Orange,
                'rose' => Color::Rose,
                'slate' => Color::Slate,
            ])
            // Perilaku menu samping dari Pengaturan Tema. Saat "Jadi Ikon", hanya ikon grup
            // yang tampil ketika diciutkan dan anak menunya muncul sebagai dropdown; ikon
            // grup hanya dipasang pada mode itu (Setting::ikonGrupMenu()) karena Filament
            // menolak grup dan menunya sama-sama berikon. Kondisi awalnya dipasang oleh
            // view filament.tema-panel.
            ->sidebarCollapsibleOnDesktop(fn (): bool => Setting::menuSampingCiut()->jadiIkon())
            ->sidebarFullyCollapsibleOnDesktop(fn (): bool => Setting::menuSampingCiut()->sembunyiPenuh())
            ->collapsibleNavigationGroups(fn (): bool => Setting::grupMenuLipat()->bisaDilipat())
            ->navigationGroups([
                // Antrean verifikasi diletakkan tepat di bawah Dashboard agar menjadi
                // perhatian pertama para verifikator.
                NavigationGroup::make('Verifikasi Pengajuan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedShieldCheck)),
                NavigationGroup::make('Verifikasi Realisasi')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedClipboardDocumentCheck)),
                NavigationGroup::make('Master Data')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedCircleStack)),
                NavigationGroup::make('Anggaran')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedWallet)),
                NavigationGroup::make('Program Kerja')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedBriefcase)),
                NavigationGroup::make('Pelaksanaan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedPlayCircle)),
                NavigationGroup::make('Pemasukan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedArrowDownTray)),
                NavigationGroup::make('Verifikasi Pemasukan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedReceiptPercent)),
                NavigationGroup::make('Perencanaan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedCalendarDays)),
                NavigationGroup::make('Verifikasi Pengajuan Perencanaan')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedDocumentMagnifyingGlass)),
                NavigationGroup::make('Monitoring')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedChartBar)),
                NavigationGroup::make('Pengguna')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedUsers)),
                NavigationGroup::make('Manajemen Akses')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedKey)),
                NavigationGroup::make('Pengaturan Sistem')
                    ->icon(Setting::ikonGrupMenu(Heroicon::OutlinedCog6Tooth)),
            ])
            // Warna menu samping, navbar atas, latar konten, ukuran teks, dan font judul
            // dari Pengaturan Tema; dicetak sesudah theme.css agar menimpanya.
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): View => view('filament.tema-panel'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // Pengalih unit kerja untuk pengguna yang berwenang atas lebih dari satu
            // unit; komponennya sendiri yang menentukan perlu tampil atau tidak.
            // Diletakkan di atas menu navigasi sidebar agar tetap rapi di layar kecil,
            // karena sidebar berubah menjadi drawer pada tampilan mobile.
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): string => Blade::render('<livewire:unit-kerja-switcher />'),
            )
            // Penanda mode "Masuk Sebagai" tepat di bawah topbar, ikut menempel saat
            // halaman digulir, lengkap dengan tombol kembali ke akun asli.
            ->renderHook(
                PanelsRenderHook::TOPBAR_AFTER,
                fn (): string => Impersonasi::aktif() ? view('filament.impersonasi-banner')->render() : '',
            )
            // Penukar kode dokumen realisasi yang tertanam pada berkas ekspor.
            // Didaftarkan sebagai rute terautentikasi supaya tautan yang dibuka orang
            // yang belum masuk singgah dulu di halaman login.
            ->authenticatedRoutes(function (): void {
                Route::get(KodeDokumenRealisasi::NAMA_RUTE.'/{kode}', DokumenRealisasiController::class)
                    ->name(KodeDokumenRealisasi::NAMA_RUTE);
                Route::post('impersonasi/kembali', KembaliDariImpersonasiController::class)
                    ->name('impersonasi.kembali');
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
