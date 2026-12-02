<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Font yang bisa dipakai panel untuk judul dan isi. Semuanya tersedia di Bunny Fonts
 * (penyedia font bawaan Filament, cermin Google Fonts yang ramah privasi); nilai enum
 * adalah slug keluarga font di Bunny Fonts.
 */
enum EnumFontPanel: string implements HasLabel
{
    case Inter = 'inter';

    case Geist = 'geist';

    case PlusJakartaSans = 'plus-jakarta-sans';

    case Roboto = 'roboto';

    case OpenSans = 'open-sans';

    case NotoSans = 'noto-sans';

    case Lato = 'lato';

    case Poppins = 'poppins';

    case Montserrat = 'montserrat';

    case Nunito = 'nunito';

    case NunitoSans = 'nunito-sans';

    case Figtree = 'figtree';

    case DmSans = 'dm-sans';

    case Manrope = 'manrope';

    case Outfit = 'outfit';

    case WorkSans = 'work-sans';

    case SourceSans3 = 'source-sans-3';

    case IbmPlexSans = 'ibm-plex-sans';

    case Rubik = 'rubik';

    case Mulish = 'mulish';

    case Raleway = 'raleway';

    case Lexend = 'lexend';

    case PublicSans = 'public-sans';

    case Urbanist = 'urbanist';

    case Onest = 'onest';

    case BeVietnamPro = 'be-vietnam-pro';

    case AlbertSans = 'albert-sans';

    case InstrumentSans = 'instrument-sans';

    case Sora = 'sora';

    case SpaceGrotesk = 'space-grotesk';

    case BricolageGrotesque = 'bricolage-grotesque';

    case Oswald = 'oswald';

    case Merriweather = 'merriweather';

    case Lora = 'lora';

    case NotoSerif = 'noto-serif';

    case SourceSerif4 = 'source-serif-4';

    case PtSerif = 'pt-serif';

    case LibreBaskerville = 'libre-baskerville';

    case CrimsonPro = 'crimson-pro';

    case PlayfairDisplay = 'playfair-display';

    case Fraunces = 'fraunces';

    case DmSerifDisplay = 'dm-serif-display';

    /**
     * Nama keluarga font persis seperti di Bunny Fonts; dipakai juga sebagai nilai CSS
     * `font-family`.
     */
    public function getLabel(): string
    {
        return match ($this) {
            self::Inter => 'Inter',
            self::Geist => 'Geist',
            self::PlusJakartaSans => 'Plus Jakarta Sans',
            self::Roboto => 'Roboto',
            self::OpenSans => 'Open Sans',
            self::NotoSans => 'Noto Sans',
            self::Lato => 'Lato',
            self::Poppins => 'Poppins',
            self::Montserrat => 'Montserrat',
            self::Nunito => 'Nunito',
            self::NunitoSans => 'Nunito Sans',
            self::Figtree => 'Figtree',
            self::DmSans => 'DM Sans',
            self::Manrope => 'Manrope',
            self::Outfit => 'Outfit',
            self::WorkSans => 'Work Sans',
            self::SourceSans3 => 'Source Sans 3',
            self::IbmPlexSans => 'IBM Plex Sans',
            self::Rubik => 'Rubik',
            self::Mulish => 'Mulish',
            self::Raleway => 'Raleway',
            self::Lexend => 'Lexend',
            self::PublicSans => 'Public Sans',
            self::Urbanist => 'Urbanist',
            self::Onest => 'Onest',
            self::BeVietnamPro => 'Be Vietnam Pro',
            self::AlbertSans => 'Albert Sans',
            self::InstrumentSans => 'Instrument Sans',
            self::Sora => 'Sora',
            self::SpaceGrotesk => 'Space Grotesk',
            self::BricolageGrotesque => 'Bricolage Grotesque',
            self::Oswald => 'Oswald',
            self::Merriweather => 'Merriweather',
            self::Lora => 'Lora',
            self::NotoSerif => 'Noto Serif',
            self::SourceSerif4 => 'Source Serif 4',
            self::PtSerif => 'PT Serif',
            self::LibreBaskerville => 'Libre Baskerville',
            self::CrimsonPro => 'Crimson Pro',
            self::PlayfairDisplay => 'Playfair Display',
            self::Fraunces => 'Fraunces',
            self::DmSerifDisplay => 'DM Serif Display',
        };
    }

    /**
     * Kelompok font di daftar pilihan.
     */
    public function kategori(): string
    {
        return match ($this) {
            self::SpaceGrotesk, self::BricolageGrotesque, self::Oswald, self::Sora => 'Display',
            self::Merriweather, self::Lora, self::NotoSerif, self::SourceSerif4, self::PtSerif,
            self::LibreBaskerville, self::CrimsonPro, self::PlayfairDisplay, self::Fraunces,
            self::DmSerifDisplay => 'Serif',
            default => 'Sans Serif',
        };
    }

    /**
     * Nilai CSS `font-family` lengkap dengan cadangan generiknya.
     */
    public function css(): string
    {
        $cadangan = $this->kategori() === 'Serif'
            ? "ui-serif, Georgia, Cambria, 'Times New Roman', serif"
            : 'ui-sans-serif, system-ui, sans-serif';

        return "'{$this->getLabel()}', {$cadangan}";
    }

    /**
     * URL stylesheet Bunny Fonts untuk beberapa font sekaligus. Berkas font (woff2) baru
     * diunduh peramban saat hurufnya benar-benar dipakai, jadi memuat banyak keluarga di
     * halaman pengaturan tetap ringan.
     *
     * @param  iterable<self>  $fonts
     */
    public static function urlBunny(iterable $fonts, string $ketebalan = '400,500,600,700'): string
    {
        $keluarga = collect($fonts)
            ->map(fn (self $font): string => "{$font->value}:{$ketebalan}")
            ->unique()
            ->implode('|');

        return "https://fonts.bunny.net/css?family={$keluarga}&display=swap";
    }
}
