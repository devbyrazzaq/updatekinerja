<?php

namespace App\Filament\Resources\PerencanaanVerifikasiPengajuans\Widgets;

use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\PerencanaanVerifikasiPengajuans\Pages\ListPerencanaanVerifikasiPengajuans;
use App\Filament\Resources\VerifikasiPengajuans\Widgets\VerifikasiPengajuanOverview;

/**
 * Ringkasan Verifikasi Pengajuan untuk slot tahun Perencanaan, mengikuti tabel
 * Verifikasi Pengajuan Perencanaan.
 */
class PerencanaanVerifikasiPengajuanOverview extends VerifikasiPengajuanOverview
{
    protected function slotTahunKerja(): EnumStatusTahunKerja
    {
        return EnumStatusTahunKerja::Perencanaan;
    }

    protected function getTablePage(): string
    {
        return ListPerencanaanVerifikasiPengajuans::class;
    }
}
