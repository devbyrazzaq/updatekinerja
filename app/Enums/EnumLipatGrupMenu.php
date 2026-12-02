<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Apakah grup (induk) menu samping, mis. "Master Data Akademik", bisa dilipat/dibuka lewat
 * judulnya. Bawaan Filament: bisa dilipat.
 */
enum EnumLipatGrupMenu: string implements HasLabel
{
    case Ya = 'ya';

    /** Grup selalu terbuka; judulnya tidak bisa diklik. */
    case Tidak = 'tidak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ya => 'Ya',
            self::Tidak => 'Tidak',
        };
    }

    /**
     * Nilai untuk `Panel::collapsibleNavigationGroups()`.
     */
    public function bisaDilipat(): bool
    {
        return $this === self::Ya;
    }
}
