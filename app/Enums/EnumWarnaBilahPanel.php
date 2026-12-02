<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Warna latar bilah panel — menu samping (sidebar) maupun navbar atas (topbar). Bawaan
 * mengikuti tema terang/gelap; pilihan lain berlaku sama di kedua mode, dan warna teks
 * di atasnya menyesuaikan otomatis agar tetap terbaca.
 */
enum EnumWarnaBilahPanel: string implements HasIcon, HasLabel
{
    /** Putih pada mode terang, abu gelap pada mode gelap. */
    case Bawaan = 'bawaan';

    /** Mengikuti warna primary panel (shade 600). */
    case Primary = 'primary';

    /** Abu sangat gelap di kedua mode. */
    case Gelap = 'gelap';

    /** Kode hex yang diisi sendiri. */
    case Kustom = 'kustom';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bawaan => 'Bawaan',
            self::Primary => 'Warna Primary',
            self::Gelap => 'Gelap',
            self::Kustom => 'Kustom',
        };
    }

    public function getIcon(): string|BackedEnum|Htmlable|null
    {
        return match ($this) {
            self::Bawaan => Heroicon::OutlinedSun,
            self::Primary => Heroicon::OutlinedSwatch,
            self::Gelap => Heroicon::OutlinedMoon,
            self::Kustom => Heroicon::OutlinedPaintBrush,
        };
    }
}
