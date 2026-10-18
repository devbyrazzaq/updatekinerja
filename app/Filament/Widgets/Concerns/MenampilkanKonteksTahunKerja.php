<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\Periode;
use App\Models\TahunKerja;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/**
 * Kartu konteks waktu untuk ringkasan StatsOverviewWidget: periode aktif dan tahun
 * kerja yang sedang diringkas beserta rentang tanggalnya.
 */
trait MenampilkanKonteksTahunKerja
{
    /**
     * Tahun kerja yang diringkas widget ini.
     */
    abstract public function tahunKerja(): ?TahunKerja;

    public function periode(): ?Periode
    {
        return $this->tahunKerja()?->periode;
    }

    public function rentangPeriode(): ?string
    {
        $periode = $this->periode();

        return $this->rentangTanggal($periode?->start_datetime, $periode?->end_datetime);
    }

    public function rentangTahunKerja(): ?string
    {
        $tahunKerja = $this->tahunKerja();

        return $this->rentangTanggal($tahunKerja?->start_datetime, $tahunKerja?->end_datetime);
    }

    /**
     * @param  int|array<string, int>  $lebar  Lebar kolom kartu pada grid widget.
     */
    protected function statPeriode(int|array $lebar = 1): Stat
    {
        return Stat::make('Periode Aktif', $this->periode()?->name ?? 'Belum ada')
            ->description($this->rentangPeriode() ?? 'Rentang periode belum diisi')
            ->descriptionIcon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->columnSpan($lebar);
    }

    /**
     * @param  int|array<string, int>  $lebar  Lebar kolom kartu pada grid widget.
     */
    protected function statTahunKerja(int|array $lebar = 1): Stat
    {
        $tahunKerja = $this->tahunKerja();

        return Stat::make('Tahun Kerja', $tahunKerja?->name ?? 'Belum ditetapkan')
            ->description($tahunKerja === null
                ? 'Tetapkan pada Pengaturan Program Kerja'
                : collect([$tahunKerja->status?->getLabel(), $this->rentangTahunKerja()])->filter()->implode(' · '))
            ->descriptionIcon(Heroicon::OutlinedCalendar)
            ->color($tahunKerja?->status?->getColor() ?? 'gray')
            ->columnSpan($lebar);
    }

    private function rentangTanggal(?Carbon $mulai, ?Carbon $selesai): ?string
    {
        if ($mulai === null || $selesai === null) {
            return null;
        }

        return $mulai->locale('id')->translatedFormat('d M Y').' — '.$selesai->locale('id')->translatedFormat('d M Y');
    }
}
