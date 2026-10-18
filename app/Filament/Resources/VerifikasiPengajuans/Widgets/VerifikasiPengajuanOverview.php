<?php

namespace App\Filament\Resources\VerifikasiPengajuans\Widgets;

use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Filament\Widgets\Concerns\MenampilkanKonteksTahunKerja;
use App\Models\PaguAnggaran;
use App\Models\RealisasiProgramKerja;
use App\Models\TahunKerja;
use App\Services\KonteksProgramKerja;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan antrean Verifikasi Pengajuan: konteks waktunya (periode aktif dan tahun
 * kerja yang diverifikasi), lalu total pagu dan total pengajuan dari isi tabel di
 * bawahnya.
 *
 * Kedua total mengikuti tabel — tab aktif (Perlu Diverifikasi, Sudah Direspon,
 * Ditolak), penyaring, dan pencarian. Total pagu dihitung dari unit kerja yang
 * pengajuannya tampil di tabel, sehingga selalu sebanding dengan total pengajuannya.
 */
class VerifikasiPengajuanOverview extends StatsOverviewWidget
{
    use InteractsWithPageTable;
    use MenampilkanKonteksTahunKerja;

    protected ?string $pollingInterval = null;

    protected array|int|null $columns = ['default' => 1, 'md' => 2];

    /**
     * Angka anggaran yang sudah dihitung, sekali per request.
     *
     * @var array{pagu: float, penyesuaian: float, jumlahUnit: int, pengajuan: float, jumlahPengajuan: int}|null
     */
    protected ?array $anggaran = null;

    /**
     * Slot tahun kerja yang diverifikasi. Turunannya di grup Perencanaan memakai slot
     * Perencanaan sehingga sejalan dengan tabel di bawahnya.
     */
    protected function slotTahunKerja(): EnumStatusTahunKerja
    {
        return EnumStatusTahunKerja::Berjalan;
    }

    protected function getTablePage(): string
    {
        return ListVerifikasiPengajuans::class;
    }

    public function tahunKerja(): ?TahunKerja
    {
        return KonteksProgramKerja::tahunSlot($this->slotTahunKerja());
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        return [
            $this->statPeriode(),
            $this->statTahunKerja(),
            $this->statPagu(),
            $this->statPengajuan(),
        ];
    }

    protected function statPagu(): Stat
    {
        $penyesuaian = $this->anggaran()['penyesuaian'];
        $lingkup = 'Pagu '.number_format($this->anggaran()['jumlahUnit'], 0, ',', '.').' unit kerja pada tabel';

        return Stat::make('Total Pagu', $this->rupiah($this->totalPagu()))
            ->description(round($penyesuaian, 2) !== 0.0
                ? $lingkup.' · penyesuaian '.($penyesuaian > 0 ? '+' : '−').$this->rupiah(abs($penyesuaian))
                : $lingkup)
            ->descriptionIcon(Heroicon::OutlinedBanknotes)
            ->color('primary');
    }

    protected function statPengajuan(): Stat
    {
        $persen = round($this->totalPagu(), 2) > 0
            ? number_format($this->totalPengajuan() / $this->totalPagu() * 100, 1, ',', '.').'% dari pagu · '
            : '';

        return Stat::make('Total Pengajuan', $this->rupiah($this->totalPengajuan()))
            ->description($persen.number_format($this->anggaran()['jumlahPengajuan'], 0, ',', '.').' pengajuan')
            ->descriptionIcon(Heroicon::OutlinedInboxArrowDown)
            ->color('info');
    }

    /**
     * Pagu ditambah penyesuaian dari selisih realisasi yang sudah dituntaskan —
     * batas yang sama dengan ringkasan Pengajuan Program Kerja.
     */
    public function totalPagu(): float
    {
        return $this->anggaran()['pagu'] + $this->anggaran()['penyesuaian'];
    }

    public function totalPengajuan(): float
    {
        return $this->anggaran()['pengajuan'];
    }

    public function rupiah(float $nominal): string
    {
        return 'Rp '.number_format($nominal, 0, ',', '.');
    }

    /**
     * @return array{pagu: float, penyesuaian: float, jumlahUnit: int, pengajuan: float, jumlahPengajuan: int}
     */
    protected function anggaran(): array
    {
        if ($this->anggaran !== null) {
            return $this->anggaran;
        }

        // Urutan tabel dibuang: kueri agregat tidak boleh diurutkan per kolom baris.
        $query = $this->getPageTableQuery()->reorder();

        $pengajuan = (clone $query)
            ->toBase()
            ->selectRaw('count(*) as jumlah, coalesce(sum(alokasi_anggaran), 0) as total')
            ->first();

        $unitIds = (clone $query)
            ->toBase()
            ->whereNotNull('unit_kerja_id')
            ->distinct()
            ->pluck('unit_kerja_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $tahunKerjaId = $this->tahunKerja()?->getKey();
        $adaPagu = $tahunKerjaId !== null && $unitIds !== [];

        return $this->anggaran = [
            'pagu' => $adaPagu ? (float) PaguAnggaran::query()
                ->where('tahun_kerja_id', $tahunKerjaId)
                ->whereIn('unit_kerja_id', $unitIds)
                ->sum('amount') : 0.0,
            'penyesuaian' => $adaPagu ? RealisasiProgramKerja::totalPenyesuaianAnggaran($unitIds, (int) $tahunKerjaId) : 0.0,
            'jumlahUnit' => count($unitIds),
            'pengajuan' => (float) ($pengajuan->total ?? 0),
            'jumlahPengajuan' => (int) ($pengajuan->jumlah ?? 0),
        ];
    }
}
