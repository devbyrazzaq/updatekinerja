<?php

namespace App\Filament\Resources\VerifikasiPengajuans\Widgets;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Resources\VerifikasiPengajuans\Pages\ListVerifikasiPengajuans;
use App\Filament\Resources\VerifikasiPengajuans\VerifikasiPengajuanResource;
use App\Filament\Widgets\Concerns\MenampilkanKonteksTahunKerja;
use App\Models\PaguAnggaran;
use App\Models\RealisasiProgramKerja;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Services\KonteksProgramKerja;
use App\Services\ResetPengajuanMelebihiPagu;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Ringkasan Verifikasi Pengajuan: konteks waktunya (periode aktif dan tahun kerja
 * yang diverifikasi), lalu total pagu dan total pengajuan yang membebaninya.
 *
 * Total pengajuan menjumlahkan seluruh pengajuan yang sedang beredar — diajukan,
 * revisi, dan diterima ({@see ResetPengajuanMelebihiPagu::STATUS_BEREDAR}) — sehingga
 * sebanding dengan pagu. Kedua total tidak mengikuti tab maupun pencarian tabel,
 * hanya penyaring unit kerja: tanpa unit terpilih, pagu dan pengajuan seluruh unit
 * kerja yang dijumlahkan.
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
     * @var array{pagu: float, penyesuaian: float, pengajuan: float, jumlahPengajuan: int, jumlahDiterima: int}|null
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
        $unitKerja = $this->unitKerjaTersaring();
        $lingkup = $unitKerja === null ? 'Pagu seluruh unit kerja' : 'Pagu '.(UnitKerja::query()->whereKey($unitKerja)->value('name') ?? 'unit kerja');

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
            ->description($persen.number_format($this->anggaran()['jumlahPengajuan'], 0, ',', '.').' pengajuan, '
                .number_format($this->anggaran()['jumlahDiterima'], 0, ',', '.').' diterima')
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
     * @return array{pagu: float, penyesuaian: float, pengajuan: float, jumlahPengajuan: int, jumlahDiterima: int}
     */
    protected function anggaran(): array
    {
        if ($this->anggaran !== null) {
            return $this->anggaran;
        }

        $unitKerjaId = $this->unitKerjaTersaring();
        $tahunKerjaId = $this->tahunKerja()?->getKey();

        /** @var class-string<VerifikasiPengajuanResource> $resource */
        $resource = $this->getTablePage()::getResource();

        $pengajuan = $resource::getEloquentQuery()
            ->reorder()
            ->toBase()
            ->whereIn('status', array_map(fn (EnumStatusPengajuan $status): string => $status->value, ResetPengajuanMelebihiPagu::STATUS_BEREDAR))
            ->when($unitKerjaId !== null, fn (QueryBuilder $query): QueryBuilder => $query->where('unit_kerja_id', $unitKerjaId))
            ->selectRaw('count(*) as jumlah, coalesce(sum(alokasi_anggaran), 0) as total, coalesce(sum(case when status = ? then 1 else 0 end), 0) as diterima', [EnumStatusPengajuan::Diterima->value])
            ->first();

        return $this->anggaran = [
            'pagu' => $tahunKerjaId !== null ? (float) PaguAnggaran::query()
                ->where('tahun_kerja_id', $tahunKerjaId)
                ->when($unitKerjaId !== null, fn (Builder $query): Builder => $query->where('unit_kerja_id', $unitKerjaId))
                ->sum('amount') : 0.0,
            'penyesuaian' => $tahunKerjaId !== null ? RealisasiProgramKerja::totalPenyesuaianAnggaran($unitKerjaId, (int) $tahunKerjaId) : 0.0,
            'pengajuan' => (float) ($pengajuan->total ?? 0),
            'jumlahPengajuan' => (int) ($pengajuan->jumlah ?? 0),
            'jumlahDiterima' => (int) ($pengajuan->diterima ?? 0),
        ];
    }

    /**
     * Unit kerja yang dipilih di penyaring tabel; null berarti seluruh unit kerja.
     */
    protected function unitKerjaTersaring(): ?int
    {
        $unitKerjaId = $this->tableFilters['unit_kerja_id']['value'] ?? null;

        return blank($unitKerjaId) ? null : (int) $unitKerjaId;
    }
}
