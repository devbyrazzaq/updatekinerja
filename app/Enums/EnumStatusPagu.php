<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Kedudukan sebuah pengajuan terhadap pagu unit kerjanya. Yang dibandingkan dengan
 * pagu hanya pengajuan yang sudah diterima; pengajuan yang belum diputuskan diukur
 * terhadap sisa pagu setelah dikurangi pengajuan yang sudah diterima.
 */
enum EnumStatusPagu: string implements HasColor, HasDescription, HasLabel
{
    case BelumDitetapkan = 'belum_ditetapkan';
    case MelebihiPagu = 'melebihi_pagu';
    case MelebihiSisaPagu = 'melebihi_sisa_pagu';
    case SesuaiPagu = 'sesuai_pagu';

    public function getLabel(): string
    {
        return match ($this) {
            self::BelumDitetapkan => 'Pagu Belum Ditetapkan',
            self::MelebihiPagu => 'Melebihi Pagu',
            self::MelebihiSisaPagu => 'Melebihi Sisa Pagu',
            self::SesuaiPagu => 'Sesuai Pagu',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::BelumDitetapkan => 'Pagu unit kerja pada tahun kerja ini masih Rp 0, sehingga pengajuan belum dapat diverifikasi sampai pagu ditetapkan.',
            self::MelebihiPagu => 'Total pengajuan yang diterima melebihi pagu unit kerja, sehingga realisasi tidak bisa diajukan. Sesuaikan alokasi anggaran pengajuan atau minta pimpinan menyesuaikan pagu.',
            self::MelebihiSisaPagu => 'Bila diterima, total pengajuan yang diterima akan melebihi pagu unit kerja, sehingga pengajuan belum dapat diverifikasi. Sesuaikan alokasi anggaran pengajuan atau minta pimpinan menyesuaikan pagu.',
            self::SesuaiPagu => 'Pengajuan masih berada di dalam pagu unit kerja.',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::BelumDitetapkan, self::MelebihiSisaPagu => 'warning',
            self::MelebihiPagu => 'danger',
            self::SesuaiPagu => 'success',
        };
    }
}
