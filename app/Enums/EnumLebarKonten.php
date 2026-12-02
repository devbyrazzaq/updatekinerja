<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Filament\Support\Enums\Width;

/**
 * Lebar maksimum area konten panel (elemen `main.fi-main`). Bawaan Filament membatasi
 * konten di 80rem (7xl) dan menaruhnya di tengah, sehingga di layar lebar sisa ruangnya
 * menjadi celah kosong di kiri-kanan.
 */
enum EnumLebarKonten: string implements HasLabel
{
    /** Mengikuti bawaan panel (7xl, ±1280px, rata tengah). */
    case Bawaan = 'bawaan';

    /** Sampai 1536px (screen-2xl). */
    case Lebar = 'lebar';

    /** Selebar layar; tepi kiri-kanan hanya dibatasi Jarak Tepi Konten. */
    case Penuh = 'penuh';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bawaan => 'Bawaan',
            self::Lebar => 'Lebar',
            self::Penuh => 'Penuh',
        };
    }

    /**
     * Nilai untuk `Panel::maxContentWidth()`; `null` = biarkan bawaan panel.
     */
    public function width(): ?Width
    {
        return match ($this) {
            self::Bawaan => null,
            self::Lebar => Width::ScreenTwoExtraLarge,
            self::Penuh => Width::Full,
        };
    }
}
