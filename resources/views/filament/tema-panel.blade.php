{{--
    Warna menu samping & navbar atas dari Pengaturan Tema. Dirender lewat render hook
    STYLES_AFTER, sesudah theme.css, dan selektornya sengaja lebih spesifik daripada
    file gaya tema (preline.css / apple.css) supaya selalu menang tanpa !important. Bilah berpilihan "Bawaan" tidak
    menghasilkan aturan apa pun, jadi tampilan tema tetap utuh.

    Selektor dicetak dengan {!! !!} karena isi <style> tidak di-decode browser: `>` yang
    di-escape menjadi `&gt;` membuat seluruh aturannya tidak berlaku. Nilainya statis dari
    view ini, bukan dari input pengguna.

    Mode gelap: setiap bilah dan latar punya pasangan `*ModeGelap` (Otomatis dari intensitas
    atau Manual) yang dipasang lewat aturan `html.dark ...` — cukup mengganti variabel
    warnanya, sisa aturan ikut karena memakai variabel yang sama.

    Latar konten: warna polos langsung di body; gambar dan overlay di dua lapisan fixed
    (::before = gambar ber-opacity, ::after = overlay) di belakang seluruh isi, di atas
    kanvas bawaan tema pada <html>, supaya opacity gambar memudar ke warna tema.
--}}
@php
    $penandaMenuSamping = \App\Models\Setting::penandaMenuSamping();
    $menuSampingTerbuka = \App\Models\Setting::menuSampingAwal() === \App\Enums\EnumKondisiAwalMenuSamping::Terbuka;
    $penandaGrupMenu = \App\Models\Setting::penandaGrupMenu();

    // Daftar label grup yang terlipat; null = biarkan Filament mengisinya dari ->collapsed()
    // tiap grup. Labelnya dibentuk sama persis dengan skrip sidebar Filament.
    $grupMenuTerlipat = match (\App\Models\Setting::grupMenuAwal()) {
        \App\Enums\EnumKondisiAwalGrupMenu::Bawaan => null,
        \App\Enums\EnumKondisiAwalGrupMenu::Terbuka => [],
        \App\Enums\EnumKondisiAwalGrupMenu::Terlipat => collect(filament()->getNavigation())
            ->filter(fn (\Filament\Navigation\NavigationGroup $grup): bool => filled($grup->getLabel()) && $grup->isCollapsible())
            ->map(fn (\Filament\Navigation\NavigationGroup $grup): string => ($label = $grup->getLabel()) instanceof \Illuminate\Contracts\Support\Htmlable ? $label->toHtml() : (string) $label)
            ->values()
            ->all(),
    };
    $cspNonce = \Illuminate\Support\Facades\Vite::cspNonce();
    $ukuranTeks = \App\Models\Setting::ukuranTeksCss();
    $fontJudul = \App\Models\Setting::fontJudul();
    $jarakKonten = \App\Models\Setting::jarakKonten()->css();
    $latar = \App\Models\Setting::gayaLatarPanel();
    $bilah = array_filter([
        '.fi-body .fi-main-sidebar.fi-sidebar' => \App\Models\Setting::gayaSidebar(),
        '.fi-body .fi-topbar-ctn > .fi-topbar' => \App\Models\Setting::gayaTopbar(),
    ]);

    $variabel = static fn (bool $gelap): string => $gelap
        ? '--bilah-teks: #ffffff; --bilah-redup: rgb(255 255 255 / 0.72); --bilah-sorot: rgb(255 255 255 / 0.1); --bilah-aktif: rgb(255 255 255 / 0.18); --bilah-garis: rgb(255 255 255 / 0.14); --bilah-badge: rgb(255 255 255 / 0.2); --bilah-badge-aktif: rgb(255 255 255 / 0.3);'
        : '--bilah-teks: var(--gray-900); --bilah-redup: rgb(0 0 0 / 0.58); --bilah-sorot: rgb(0 0 0 / 0.05); --bilah-aktif: rgb(0 0 0 / 0.09); --bilah-garis: rgb(0 0 0 / 0.1); --bilah-badge: rgb(0 0 0 / 0.08); --bilah-badge-aktif: rgb(0 0 0 / 0.14);';
@endphp

{{--
    Kondisi awal menu samping di desktop dan grup (induk) menunya. Filament menyimpan status
    buka/ciut menu samping (`filament:sidebar:desktop_open`) dan daftar grup terlipat
    (`filament:sidebar:collapsed_groups`) di localStorage, dan langsung menulisnya begitu
    panel pertama dibuka, jadi bawaan dari pengaturan tidak bisa sekadar "dipakai bila belum
    ada". Peramban menyimpan penanda pengaturan terakhir yang sudah dipasang; bila berbeda
    (pertama kali dibuka, atau admin baru mengubah pengaturan) kondisi awal dipasang ulang
    SEKALI, setelah itu pilihan pengguna sendiri yang diingat. Skrip ini ada di <head>, jadi
    jalan sebelum Alpine dan skrip sidebar Filament membaca localStorage — tidak ada kedipan.
--}}
<script @if (filled($cspNonce)) nonce="{{ $cspNonce }}" @endif>
    {{-- Titik koma wajib: directive Blade (@js) menelan baris baru sesudahnya. --}}
    (() => {
        const pasangSekali = (kunciPenanda, penanda, pasang) => {
            try {
                if (localStorage.getItem(kunciPenanda) === penanda) {
                    return;
                }

                pasang();
                localStorage.setItem(kunciPenanda, penanda);
            } catch (error) {
                // localStorage tidak tersedia (mis. mode privat ketat): pakai bawaan Filament.
            }
        };

        pasangSekali(@js(\App\Models\Setting::PENANDA_MENU_SAMPING_STORAGE), @js($penandaMenuSamping), () => {
            localStorage.setItem('filament:sidebar:desktop_open', JSON.stringify(@js($menuSampingTerbuka)));
        });

        pasangSekali(@js(\App\Models\Setting::PENANDA_GRUP_MENU_STORAGE), @js($penandaGrupMenu), () => {
            const grupTerlipat = @js($grupMenuTerlipat);

            {{-- null: dikosongkan agar skrip sidebar Filament mengisinya lagi dari ->collapsed() tiap grup. --}}
            if (grupTerlipat === null) {
                localStorage.removeItem('filament:sidebar:collapsed_groups');
            } else {
                localStorage.setItem('filament:sidebar:collapsed_groups', JSON.stringify(grupTerlipat));
            }
        });
    })();
</script>

@if ($jarakKonten !== null)
    {{--
        Jarak tepi area konten: satu nilai untuk kiri, kanan, dan atas-bawah judul halaman
        supaya ruang di sekeliling konten sama rata. Hanya mulai layar md; di ponsel jarak
        bawaan Filament (16px) dipertahankan agar konten tidak terjepit.
    --}}
    <style>
        @media (min-width: 48rem) {
            .fi-body .fi-main {
                padding-inline: {{ $jarakKonten }};
            }

            .fi-body .fi-page-header-main-ctn {
                padding-block: {{ $jarakKonten }};
            }
        }
    </style>
@endif

@if ($ukuranTeks !== null)
    {{-- Ukuran teks dasar dari pengaturan; dicetak sesudah theme.css jadi menimpa bawaan gaya. --}}
    <style>
        html.fi {
            font-size: {{ $ukuranTeks }};
        }
    </style>
@endif

@if ($fontJudul !== null)
    {{--
        Font judul yang berbeda dari font isi. Font isi sudah dimuat Filament lewat ->font()
        panel; font judul dimuat sendiri di sini dan hanya dipasang pada elemen judul.
    --}}
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="{{ \App\Enums\EnumFontPanel::urlBunny([$fontJudul]) }}" rel="stylesheet" />
    <style>
        .fi-body .fi-header-heading,
        .fi-body .fi-simple-header-heading,
        .fi-body .fi-section-header-heading,
        .fi-body .fi-modal-heading,
        .fi-body .fi-wi-stats-overview-stat-value,
        .fi-body .fi-logo,
        .fi-body .app-brand-nama {
            font-family: {!! $fontJudul->css() !!};
        }
    </style>
@endif

@if ($bilah !== [])
    <style>
        @foreach ($bilah as $s => $gaya)
            {!! $s !!},
            {!! $s !!}.fi-sidebar-open {
                --bilah-latar: {{ $gaya['latar'] }};
                {{ $variabel($gaya['gelap']) }}
                background-color: var(--bilah-latar);
                border-color: var(--bilah-garis);
                box-shadow: none;
                --tw-ring-color: var(--bilah-garis);
            }

            html.dark {!! $s !!},
            html.dark {!! $s !!}.fi-sidebar-open {
                --bilah-latar: {{ $gaya['latarModeGelap'] }};
                {{ $variabel($gaya['gelapModeGelap']) }}
            }

            {!! $s !!} .fi-sidebar-header {
                background-color: var(--bilah-latar);
                --tw-ring-color: var(--bilah-garis);
            }

            {!! $s !!} .fi-sidebar-header-controls::after,
            {!! $s !!} .fi-sidebar-footer {
                border-color: var(--bilah-garis);
            }

            {!! $s !!} .app-brand-nama,
            {!! $s !!} .fi-sidebar-item-label,
            {!! $s !!} .fi-topbar-item-label,
            {!! $s !!} .fi-sidebar-database-notifications-btn > span {
                color: var(--bilah-teks);
            }

            {!! $s !!} .app-brand-instansi,
            {!! $s !!} .fi-sidebar-group-label,
            {!! $s !!} .fi-sidebar-group-btn .fi-icon,
            {!! $s !!} .fi-sidebar-item-btn > .fi-icon,
            {!! $s !!} .fi-sidebar-group-dropdown-trigger-btn > .fi-icon,
            {!! $s !!} .fi-sidebar-database-notifications-btn > .fi-icon,
            {!! $s !!} .fi-topbar-item-btn > .fi-icon,
            {!! $s !!} .fi-icon-btn {
                color: var(--bilah-redup);
            }

            {!! $s !!} .fi-icon-btn:not(.fi-disabled):not([disabled]):hover {
                color: var(--bilah-teks);
            }

            {!! $s !!} .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:hover,
            {!! $s !!} .fi-sidebar-item.fi-sidebar-item-has-url > .fi-sidebar-item-btn:focus-visible,
            {!! $s !!} .fi-sidebar-group-dropdown-trigger-btn:hover,
            {!! $s !!} .fi-sidebar-database-notifications-btn:hover,
            {!! $s !!} .fi-topbar-item-btn:hover,
            {!! $s !!} .fi-topbar-item-btn:focus-visible {
                background-color: var(--bilah-sorot);
            }

            {!! $s !!} .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
            {!! $s !!} .fi-topbar-item.fi-active .fi-topbar-item-btn {
                background-color: var(--bilah-aktif);
            }

            {!! $s !!} .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label,
            {!! $s !!} .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-icon,
            {!! $s !!} .fi-topbar-item.fi-active .fi-topbar-item-btn > .fi-icon,
            {!! $s !!} .fi-topbar-item.fi-active .fi-topbar-item-label {
                color: var(--bilah-teks);
            }

            {!! $s !!} .fi-sidebar-item-grouped-border-part,
            {!! $s !!} .fi-sidebar-item-grouped-border-part-not-first,
            {!! $s !!} .fi-sidebar-item-grouped-border-part-not-last {
                background-color: var(--bilah-garis);
            }

            {!! $s !!} .fi-sidebar-item.fi-active .fi-sidebar-item-grouped-border-part {
                background-color: var(--bilah-teks);
            }

            {{-- Badge menu (jumlah data) memakai warna bilah, bukan primary yang bisa tenggelam di latar sewarna. --}}
            {!! $s !!} .fi-sidebar-item-badge-ctn .fi-badge,
            {!! $s !!} .fi-topbar-item .fi-badge,
            {!! $s !!} .fi-sidebar-database-notifications-btn .fi-badge {
                background-color: var(--bilah-badge);
                color: var(--bilah-teks);
                --tw-ring-color: transparent;
            }

            {!! $s !!} .fi-sidebar-item.fi-active .fi-sidebar-item-badge-ctn .fi-badge,
            {!! $s !!} .fi-topbar-item.fi-active .fi-badge {
                background-color: var(--bilah-badge-aktif);
            }

            {!! $s !!} .fi-icon-btn-badge-ctn {
                background-color: var(--bilah-latar);
            }

            {!! $s !!} .fi-global-search-field .fi-input-wrp {
                background-color: var(--bilah-sorot);
                --tw-ring-color: var(--bilah-garis);
            }

            {!! $s !!} .fi-global-search-field .fi-input,
            {!! $s !!} .fi-global-search-field .fi-input-wrp .fi-icon {
                color: var(--bilah-teks);
            }

            {!! $s !!} .fi-global-search-field .fi-input::placeholder {
                color: var(--bilah-redup);
            }
        @endforeach
    </style>
@endif

@if ($latar !== null)
    <style>
        html.fi {
            background-color: var(--gray-50);
        }

        html.fi.dark {
            background-color: var(--gray-900);
        }

        html.fi body.fi-body {
            background-color: {{ $latar['warna'] ?? 'transparent' }};
        }

        html.fi.dark body.fi-body {
            background-color: {{ $latar['warnaModeGelap'] ?? 'transparent' }};
        }

        @if ($latar['gambar'] !== null)
            html.fi body.fi-body::before,
            html.fi body.fi-body::after {
                content: '';
                position: fixed;
                inset: 0;
                z-index: -1;
                pointer-events: none;
            }

            html.fi body.fi-body::before {
                background-image: url({!! json_encode($latar['gambar']) !!});
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                opacity: {{ $latar['opacityGambar'] }};
            }

            @if ($latar['overlay'] !== null)
                html.fi body.fi-body::after {
                    background-color: {{ $latar['overlay'] }};
                    opacity: {{ $latar['opacityOverlay'] }};
                }

                html.fi.dark body.fi-body::after {
                    background-color: {{ $latar['overlayModeGelap'] }};
                }
            @endif
        @endif

        @foreach (['html.fi' => $latar['teksTerang'], 'html.fi.dark' => $latar['teksTerangModeGelap']] as $akar => $teksTerang)
            @if ($teksTerang !== null)
                @php
                    $teks = $teksTerang ? '#ffffff' : 'var(--gray-900)';
                    $redup = $teksTerang ? 'rgb(255 255 255 / 0.75)' : 'rgb(0 0 0 / 0.6)';
                @endphp

                {{ $akar }} body.fi-body .fi-header-heading,
                {{ $akar }} body.fi-body .fi-page-sub-navigation-sidebar .fi-sidebar-item-label {
                    color: {{ $teks }};
                }

                {{ $akar }} body.fi-body .fi-header-subheading,
                {{ $akar }} body.fi-body .fi-breadcrumbs-item-label,
                {{ $akar }} body.fi-body .fi-breadcrumbs-item-separator,
                {{ $akar }} body.fi-body .fi-page-sub-navigation-sidebar .fi-sidebar-item-btn > .fi-icon {
                    color: {{ $redup }};
                }
            @endif
        @endforeach
    </style>
@endif

