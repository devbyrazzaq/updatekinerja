<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kondisi menu samping di desktop saat panel dibuka, bila menu samping bisa diciutkan
 * (lihat EnumCiutMenuSamping). Pengguna tetap bisa membuka/menciutkannya sendiri.
 */
enum EnumKondisiAwalMenuSamping: string implements HasLabel
{
    case Terbuka = 'terbuka';

    case Diciutkan = 'diciutkan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Terbuka => 'Terbuka',
            self::Diciutkan => 'Diciutkan',
        };
    }
}
