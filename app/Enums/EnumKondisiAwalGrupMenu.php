<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kondisi grup (induk) menu samping saat panel dibuka, bila grup bisa dilipat (lihat
 * EnumLipatGrupMenu). Pengguna tetap bisa melipat/membuka tiap grup sendiri.
 */
enum EnumKondisiAwalGrupMenu: string implements HasLabel
{
    /** Mengikuti `NavigationGroup::collapsed()` tiap grup di PanelProvider. */
    case Bawaan = 'bawaan';

    case Terbuka = 'terbuka';

    case Terlipat = 'terlipat';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bawaan => 'Sesuai Bawaan Menu',
            self::Terbuka => 'Semua Terbuka',
            self::Terlipat => 'Semua Terlipat',
        };
    }
}
