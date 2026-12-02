<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Jenis latar area konten panel (kanvas di belakang kartu, tabel, dan form).
 */
enum EnumJenisLatarPanel: string implements HasIcon, HasLabel
{
    /** Abu terang pada mode terang, abu gelap pada mode gelap. */
    case Bawaan = 'bawaan';

    /** Satu warna polos dari kode hex. */
    case Warna = 'warna';

    /** Gambar unggahan dengan pengaturan opacity dan overlay warna. */
    case Gambar = 'gambar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bawaan => 'Bawaan',
            self::Warna => 'Warna Polos',
            self::Gambar => 'Gambar',
        };
    }

    public function getIcon(): string|BackedEnum|Htmlable|null
    {
        return match ($this) {
            self::Bawaan => Heroicon::OutlinedSun,
            self::Warna => Heroicon::OutlinedSwatch,
            self::Gambar => Heroicon::OutlinedPhoto,
        };
    }
}
