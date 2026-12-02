<?php

namespace App\Enums;

use Filament\Support\Colors\Color;
use Filament\Support\Contracts\HasLabel;

/**
 * Pilihan warna utama (primary) panel. Tiap warna memakai palet Tailwind bawaan Filament;
 * Kustom membangkitkan palet dari kode hex yang diisi sendiri.
 */
enum EnumWarnaPrimary: string implements HasLabel
{
    case Red = 'red';
    case Orange = 'orange';
    case Amber = 'amber';
    case Yellow = 'yellow';
    case Lime = 'lime';
    case Green = 'green';
    case Emerald = 'emerald';
    case Teal = 'teal';
    case Cyan = 'cyan';
    case Sky = 'sky';
    case Blue = 'blue';
    case Indigo = 'indigo';
    case Violet = 'violet';
    case Purple = 'purple';
    case Fuchsia = 'fuchsia';
    case Pink = 'pink';
    case Rose = 'rose';

    /** Palet dibangkitkan dari kode hex pada pengaturan warna kustom. */
    case Kustom = 'kustom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Red => 'Merah',
            self::Orange => 'Oranye',
            self::Amber => 'Amber',
            self::Yellow => 'Kuning',
            self::Lime => 'Hijau Limau',
            self::Green => 'Hijau',
            self::Emerald => 'Zamrud',
            self::Teal => 'Hijau Toska',
            self::Cyan => 'Sian',
            self::Sky => 'Biru Langit',
            self::Blue => 'Biru',
            self::Indigo => 'Nila',
            self::Violet => 'Violet',
            self::Purple => 'Ungu',
            self::Fuchsia => 'Fuksia',
            self::Pink => 'Merah Muda',
            self::Rose => 'Mawar',
            self::Kustom => 'Kustom (kode hex)',
        };
    }

    /**
     * Palet warna Filament (shade 50–950); `null` untuk Kustom karena paletnya bergantung
     * pada kode hex yang tersimpan.
     *
     * @return array<int, string>|null
     */
    public function palet(): ?array
    {
        return match ($this) {
            self::Red => Color::Red,
            self::Orange => Color::Orange,
            self::Amber => Color::Amber,
            self::Yellow => Color::Yellow,
            self::Lime => Color::Lime,
            self::Green => Color::Green,
            self::Emerald => Color::Emerald,
            self::Teal => Color::Teal,
            self::Cyan => Color::Cyan,
            self::Sky => Color::Sky,
            self::Blue => Color::Blue,
            self::Indigo => Color::Indigo,
            self::Violet => Color::Violet,
            self::Purple => Color::Purple,
            self::Fuchsia => Color::Fuchsia,
            self::Pink => Color::Pink,
            self::Rose => Color::Rose,
            self::Kustom => null,
        };
    }
}
