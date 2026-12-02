<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Ukuran teks dasar panel (nilai `1rem`). Seluruh ukuran Filament — teks, ikon, jarak —
 * ditulis dalam rem, jadi mengubah ukuran dasar menskalakan semuanya secara proporsional.
 */
enum EnumUkuranTeks: string implements HasLabel
{
    /** Mengikuti ukuran dasar gaya tampilan yang dipilih (Preline 16px, Apple 15px, Shadcn 16px). */
    case IkutiGaya = 'ikuti_gaya';

    case Px14 = '14';

    case Px15 = '15';

    case Px16 = '16';

    case Px17 = '17';

    public function getLabel(): string
    {
        return match ($this) {
            self::IkutiGaya => 'Ikuti Gaya',
            default => $this->value.'px',
        };
    }

    /**
     * Ukuran dalam piksel, atau `null` bila mengikuti gaya tampilan.
     */
    public function px(): ?int
    {
        return $this === self::IkutiGaya ? null : (int) $this->value;
    }
}
