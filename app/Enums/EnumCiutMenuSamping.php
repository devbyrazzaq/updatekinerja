<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Apakah menu samping (sidebar) bisa diciutkan di layar desktop (≥ breakpoint lg,
 * 1024px). Di ponsel menu samping selalu berupa laci yang dibuka lewat tombol menu,
 * apa pun pilihannya.
 */
enum EnumCiutMenuSamping: string implements HasLabel
{
    /** Bawaan Filament: menu samping selalu terbuka di desktop. */
    case Tidak = 'tidak';

    /** Diciutkan menjadi deretan ikon; label menu muncul sebagai tooltip. */
    case Ikon = 'ikon';

    /** Disembunyikan seluruhnya; dibuka lagi lewat tombol menu di navbar atas. */
    case Sembunyi = 'sembunyi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tidak => 'Tidak',
            self::Ikon => 'Jadi Ikon',
            self::Sembunyi => 'Sembunyikan Penuh',
        };
    }

    public function bisaDiciutkan(): bool
    {
        return $this !== self::Tidak;
    }

    /**
     * Nilai untuk `Panel::sidebarCollapsibleOnDesktop()`.
     */
    public function jadiIkon(): bool
    {
        return $this === self::Ikon;
    }

    /**
     * Nilai untuk `Panel::sidebarFullyCollapsibleOnDesktop()`.
     */
    public function sembunyiPenuh(): bool
    {
        return $this === self::Sembunyi;
    }
}
