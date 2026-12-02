<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jarak tepi area konten (padding). Selain Bawaan, satu nilai dipakai untuk tepi kiri,
 * kanan, dan jarak atas-bawah judul halaman sekaligus, sehingga ruang di sekeliling
 * konten sama rata. Ditulis dalam rem agar ikut Ukuran Teks Dasar.
 */
enum EnumJarakKonten: string implements HasLabel
{
    /** Bawaan Filament: kiri-kanan 16/24/32px sesuai lebar layar, atas 32px. */
    case Bawaan = 'bawaan';

    case Rapat = 'rapat';

    case Sedang = 'sedang';

    case Lega = 'lega';

    case SangatLega = 'sangat_lega';

    public function getLabel(): string
    {
        return match ($this) {
            self::Bawaan => 'Bawaan',
            self::Rapat => 'Rapat (16px)',
            self::Sedang => 'Sedang (24px)',
            self::Lega => 'Lega (32px)',
            self::SangatLega => 'Sangat Lega (48px)',
        };
    }

    /**
     * Nilai CSS padding, atau `null` bila memakai bawaan Filament.
     */
    public function css(): ?string
    {
        return match ($this) {
            self::Bawaan => null,
            self::Rapat => '1rem',
            self::Sedang => '1.5rem',
            self::Lega => '2rem',
            self::SangatLega => '3rem',
        };
    }
}
