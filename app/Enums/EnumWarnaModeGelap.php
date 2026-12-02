<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Cara menentukan warna sebuah bagian panel (menu samping, navbar atas, latar konten)
 * ketika mode gelap aktif.
 */
enum EnumWarnaModeGelap: string implements HasIcon, HasLabel
{
    /** Diturunkan dari warna mode terang sesuai intensitas perbedaan mode gelap. */
    case Otomatis = 'otomatis';

    /** Kode hex yang dipilih sendiri. */
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Otomatis => 'Otomatis',
            self::Manual => 'Pilih Manual',
        };
    }

    public function getIcon(): string|BackedEnum|Htmlable|null
    {
        return match ($this) {
            self::Otomatis => Heroicon::OutlinedSparkles,
            self::Manual => Heroicon::OutlinedSwatch,
        };
    }
}
