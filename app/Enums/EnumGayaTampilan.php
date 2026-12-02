<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Gaya tampilan panel: bentuk, border, elevasi, dan tipografi komponen Filament. Warna
 * tetap dari Pengaturan Tema, jadi gaya apa pun ikut warna brand yang dipilih.
 */
enum EnumGayaTampilan: string implements HasIcon, HasLabel
{
    /** Kartu bersudut tegas dengan border abu tipis (DESIGN-preline.md). */
    case Preline = 'preline';

    /** Tombol pill, kartu membulat, navbar frosted-glass (apple.css). */
    case Apple = 'apple';

    /** Border tipis, radius kecil, kanvas putih, badge kotak (shadcn.css). */
    case Shadcn = 'shadcn';

    public function getLabel(): string
    {
        return match ($this) {
            self::Preline => 'Preline',
            self::Apple => 'Apple',
            self::Shadcn => 'Shadcn',
        };
    }

    public function getIcon(): string|BackedEnum|Htmlable|null
    {
        return match ($this) {
            self::Preline => Heroicon::OutlinedSquares2x2,
            self::Apple => Heroicon::OutlinedDevicePhoneMobile,
            self::Shadcn => Heroicon::OutlinedRectangleGroup,
        };
    }

    /**
     * Ukuran teks dasar (px) yang ditetapkan file gaya ini; lihat `html.fi` di CSS-nya.
     */
    public function ukuranTeksDasar(): int
    {
        return match ($this) {
            self::Preline, self::Shadcn => 16,
            self::Apple => 15,
        };
    }

    /**
     * Entri Vite tema panel untuk gaya ini; setiap entri sudah berisi CSS dasar Filament.
     */
    public function tema(): string
    {
        return match ($this) {
            self::Preline => 'resources/css/filament/app/theme.css',
            self::Apple => 'resources/css/filament/app/theme-apple.css',
            self::Shadcn => 'resources/css/filament/app/theme-shadcn.css',
        };
    }
}
