<?php

namespace App\Filament\Resources\PengajuanProgramKerjas\Widgets;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Widgets\Concerns\MenampilkanKonteksTahunKerja;
use App\Models\PaguAnggaran;
use App\Models\PenawaranProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Models\RealisasiProgramKerja;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Services\KonteksProgramKerja;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;

/**
 * Ringkasan Pengajuan Program Kerja satu unit kerja (biro): konteks waktunya
 * (periode aktif dan tahun kerja), jumlah program kerja dan pengajuannya beserta
 * berapa yang sudah/belum diajukan, pagu anggaran, total anggaran yang diajukan, dan
 * selisih keduanya. Selama halaman belum menentukan unit kerjanya, kartu anggaran
 * menunggu pilihan unit.
 *
 * Total diajukan mencakup seluruh pengajuan selain yang ditolak — termasuk draf dan
 * yang masih diverifikasi — agar terlihat seberapa jauh usulan unit kerja dari
 * pagunya. Yang benar-benar membebani pagu tetap hanya pengajuan yang diterima,
 * sehingga pelampauan oleh pengajuan diterima diberi warna tersendiri.
 */
class PengajuanProgramKerjaOverview extends StatsOverviewWidget
{
    use MenampilkanKonteksTahunKerja;

    protected ?string $pollingInterval = null;

    /**
     * Enam kolom: baris atas dua kartu konteks waktu, baris kedua dua kartu jumlah
     * program kerja & pengajuan (masing-masing 3 kolom), baris bawah tiga kartu
     * anggaran (masing-masing 2 kolom).
     *
     * @var array<string, int>
     */
    protected array|int|null $columns = ['default' => 1, 'md' => 6];

    /**
     * Unit kerja yang ditampilkan halaman induk. Null berarti belum ada unit yang
     * ditentukan. Reaktif agar ringkasan ikut berubah saat pilihan unit diperbarui.
     */
    #[Reactive]
    public ?int $unitKerjaId = null;

    /**
     * Permission menu induk widget ini, diisi halaman induk lewat data widget. Turunan
     * yang merangkum lintas unit memakainya untuk menilai apakah akses seluruh unit
     * pengguna berlaku di menu tersebut (lihat User::canViewAllUnitData()). Terkunci
     * agar tidak bisa diganti dari peramban.
     */
    #[Locked]
    public ?string $permissionLingkup = null;

    /**
     * Angka anggaran yang sudah dihitung, sekali per request.
     *
     * @var array{pagu: float, penyesuaian: float, diajukan: float, diterima: float, jumlahPengajuan: int}|null
     */
    protected ?array $anggaran = null;

    /**
     * Jumlah program kerja dan pengajuan yang sudah dihitung, sekali per request.
     *
     * @var array{programKerja: int, programKerjaDiajukan: int, pengajuan: int, pengajuanDiajukan: int}|null
     */
    protected ?array $jumlah = null;

    /**
     * Slot tahun kerja yang diringkas. Turunannya di grup Perencanaan meringkas slot
     * Perencanaan sehingga angkanya sejalan dengan tabel di bawahnya.
     */
    protected function slotTahunKerja(): EnumStatusTahunKerja
    {
        return EnumStatusTahunKerja::Berjalan;
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $menungguUnit = $this->menungguUnit();

        return [
            $this->statPeriode(['md' => 3]),
            $this->statTahunKerja(['md' => 3]),
            $menungguUnit ? $this->statMenungguUnit('Total Program Kerja', ['md' => 3]) : $this->statProgramKerja(),
            $menungguUnit ? $this->statMenungguUnit('Total Pengajuan Program Kerja', ['md' => 3]) : $this->statPengajuan(),
            $menungguUnit ? $this->statMenungguUnit('Pagu Anggaran') : $this->statPagu(),
            $menungguUnit ? $this->statMenungguUnit('Total Anggaran Diajukan') : $this->statDiajukan(),
            $menungguUnit ? $this->statMenungguUnit('Selisih Pagu') : $this->statSelisih(),
        ];
    }

    /**
     * Program kerja aktif yang tersedia untuk unit kerja ini, dan berapa yang sudah
     * diajukan — punya pengajuan yang sedang diverifikasi atau sudah diterima.
     */
    protected function statProgramKerja(): Stat
    {
        $total = $this->jumlah()['programKerja'];
        $diajukan = $this->jumlah()['programKerjaDiajukan'];

        return Stat::make('Total Program Kerja', $this->angka($total))
            ->description($this->angka($diajukan).' sudah diajukan · '.$this->angka($total - $diajukan).' belum diajukan')
            ->descriptionIcon(Heroicon::OutlinedClipboardDocumentList)
            ->color($total > 0 && $diajukan < $total ? 'warning' : 'primary')
            ->columnSpan(['md' => 3]);
    }

    /**
     * Pengajuan selain yang ditolak, dan berapa yang sudah diajukan. Draf dan revisi
     * terhitung belum diajukan karena masih menunggu dikirim ke verifikasi.
     */
    protected function statPengajuan(): Stat
    {
        $total = $this->jumlah()['pengajuan'];
        $diajukan = $this->jumlah()['pengajuanDiajukan'];

        return Stat::make('Total Pengajuan Program Kerja', $this->angka($total))
            ->description($this->angka($diajukan).' sudah diajukan · '.$this->angka($total - $diajukan).' belum diajukan (draf/revisi)')
            ->descriptionIcon(Heroicon::OutlinedPaperAirplane)
            ->color($diajukan < $total ? 'warning' : 'info')
            ->columnSpan(['md' => 3]);
    }

    protected function statPagu(): Stat
    {
        $penyesuaian = $this->penyesuaian();

        return Stat::make('Pagu Anggaran', $this->rupiah($this->batasPagu()))
            ->description(round($penyesuaian, 2) !== 0.0
                ? 'Termasuk penyesuaian '.($penyesuaian > 0 ? '+' : '−').$this->rupiah(abs($penyesuaian))
                : $this->lingkupUnit())
            ->descriptionIcon(Heroicon::OutlinedBanknotes)
            ->color($this->paguDitetapkan() ? 'primary' : 'gray')
            ->columnSpan(['md' => 2]);
    }

    protected function statDiajukan(): Stat
    {
        $persen = $this->persenDariPagu($this->totalDiajukan());

        return Stat::make('Total Anggaran Diajukan', $this->rupiah($this->totalDiajukan()))
            ->description(($persen === null ? '' : $this->persen($persen).' dari pagu · ')
                .number_format($this->jumlahPengajuan(), 0, ',', '.').' pengajuan')
            ->descriptionIcon(Heroicon::OutlinedInboxArrowDown)
            ->color('info')
            ->columnSpan(['md' => 2]);
    }

    protected function statSelisih(): Stat
    {
        $warna = $this->warnaSelisih();
        $selisih = $this->selisih();

        $persen = $this->persenDariPagu($selisih);
        $lebih = $persen === null ? '' : ' '.$this->persen(abs($persen));

        return Stat::make($selisih < 0 ? 'Diajukan Melebihi Pagu' : 'Selisih Pagu', ($selisih < 0 ? '−' : '').$this->rupiah(abs($selisih)))
            ->description(match (true) {
                ! $this->paguDitetapkan() => 'Pagu belum ditetapkan, dihitung dari Rp 0',
                $warna === 'danger' => 'Lebih'.$lebih.' — pengajuan diterima melampaui pagu',
                $warna === 'warning' => 'Lebih'.$lebih.' dari pagu — sesuaikan sebelum diterima',
                default => $this->persen($persen).' pagu belum diajukan',
            })
            ->descriptionIcon(match ($warna) {
                'success' => Heroicon::OutlinedCheckCircle,
                'gray' => Heroicon::OutlinedScale,
                default => Heroicon::OutlinedExclamationTriangle,
            })
            ->color($warna)
            ->columnSpan(['md' => 2]);
    }

    /**
     * @param  array<string, int>  $lebar
     */
    protected function statMenungguUnit(string $label, array $lebar = ['md' => 2]): Stat
    {
        return Stat::make($label, '–')
            ->description('Pilih unit kerja terlebih dahulu')
            ->descriptionIcon(Heroicon::OutlinedBuildingOffice2)
            ->color('gray')
            ->columnSpan($lebar);
    }

    public function tahunKerja(): ?TahunKerja
    {
        return KonteksProgramKerja::tahunSlot($this->slotTahunKerja());
    }

    /**
     * Nama lingkup unit kerja yang diringkas, mis. "Fakultas Teknik" atau "12 unit kerja".
     */
    public function lingkupUnit(): string
    {
        if ($this->unitKerjaId !== null) {
            return UnitKerja::query()->whereKey($this->unitKerjaId)->value('name') ?? 'Unit tidak ditemukan';
        }

        $unitIds = $this->scopedUnitIds();
        $jumlahUnit = $unitIds === null ? UnitKerja::query()->count() : count($unitIds);

        return 'Seluruh unit ('.number_format($jumlahUnit, 0, ',', '.').' unit kerja)';
    }

    /**
     * Belum ada unit kerja yang bisa diringkas, mis. pengguna berakses seluruh unit
     * yang belum memilih unit di halaman.
     */
    public function menungguUnit(): bool
    {
        return $this->scopedUnitIds() === [];
    }

    /**
     * Pagu ditambah penyesuaian dari selisih realisasi yang sudah dituntaskan —
     * batas yang sama dengan yang dipakai untuk mengunci realisasi.
     */
    public function batasPagu(): float
    {
        return $this->anggaran()['pagu'] + $this->anggaran()['penyesuaian'];
    }

    public function pagu(): float
    {
        return $this->anggaran()['pagu'];
    }

    public function penyesuaian(): float
    {
        return $this->anggaran()['penyesuaian'];
    }

    public function totalDiajukan(): float
    {
        return $this->anggaran()['diajukan'];
    }

    public function totalDiterima(): float
    {
        return $this->anggaran()['diterima'];
    }

    public function jumlahPengajuan(): int
    {
        return $this->anggaran()['jumlahPengajuan'];
    }

    /**
     * Pagu dikurangi total diajukan. Negatif berarti usulan melampaui pagu.
     */
    public function selisih(): float
    {
        return $this->batasPagu() - $this->totalDiajukan();
    }

    public function paguDitetapkan(): bool
    {
        return round($this->batasPagu(), 2) > 0;
    }

    /**
     * Porsi pagu yang dipakai sebuah nominal, dalam persen. Null bila pagu belum ditetapkan.
     */
    public function persenDariPagu(float $nominal): ?float
    {
        return $this->paguDitetapkan() ? $nominal / $this->batasPagu() * 100 : null;
    }

    /**
     * Warna kedudukan selisih: merah bila yang diterima saja sudah melampaui pagu,
     * kuning bila usulan melampaui pagu, hijau bila masih di dalam pagu. Pagu yang
     * belum ditetapkan dihitung Rp 0, sehingga pengajuan apa pun terbaca melampauinya;
     * tanpa pengajuan sama sekali kartunya netral.
     */
    public function warnaSelisih(): string
    {
        return match (true) {
            ! $this->paguDitetapkan() && round($this->totalDiajukan(), 2) <= 0 => 'gray',
            round($this->totalDiterima(), 2) > round($this->batasPagu(), 2) => 'danger',
            round($this->selisih(), 2) < 0 => 'warning',
            default => 'success',
        };
    }

    public function jumlahProgramKerja(): int
    {
        return $this->jumlah()['programKerja'];
    }

    public function jumlahProgramKerjaDiajukan(): int
    {
        return $this->jumlah()['programKerjaDiajukan'];
    }

    public function jumlahPengajuanDiajukan(): int
    {
        return $this->jumlah()['pengajuanDiajukan'];
    }

    public function angka(int $nilai): string
    {
        return number_format($nilai, 0, ',', '.');
    }

    public function rupiah(float $nominal): string
    {
        return 'Rp '.number_format($nominal, 0, ',', '.');
    }

    public function persen(?float $nilai): string
    {
        return $nilai === null ? '–' : number_format($nilai, 1, ',', '.').'%';
    }

    /**
     * @return array{pagu: float, penyesuaian: float, diajukan: float, diterima: float, jumlahPengajuan: int}
     */
    protected function anggaran(): array
    {
        if ($this->anggaran !== null) {
            return $this->anggaran;
        }

        $unitIds = $this->scopedUnitIds();
        $tahunKerjaId = $this->tahunKerja()?->getKey();

        $pengajuan = $this->baseQuery($unitIds)
            ->where('status', '!=', EnumStatusPengajuan::Ditolak->value)
            ->toBase()
            ->selectRaw('count(*) as jumlah, coalesce(sum(alokasi_anggaran), 0) as diajukan')
            ->selectRaw('coalesce(sum(case when status = ? then alokasi_anggaran else 0 end), 0) as diterima', [EnumStatusPengajuan::Diterima->value])
            ->first();

        return $this->anggaran = [
            'pagu' => $tahunKerjaId === null ? 0.0 : (float) PaguAnggaran::query()
                ->where('tahun_kerja_id', $tahunKerjaId)
                ->when($unitIds !== null, fn (Builder $query): Builder => $query->whereIn('unit_kerja_id', $unitIds))
                ->sum('amount'),
            'penyesuaian' => $tahunKerjaId === null ? 0.0 : RealisasiProgramKerja::totalPenyesuaianAnggaran($unitIds, (int) $tahunKerjaId),
            'diajukan' => (float) ($pengajuan->diajukan ?? 0),
            'diterima' => (float) ($pengajuan->diterima ?? 0),
            'jumlahPengajuan' => (int) ($pengajuan->jumlah ?? 0),
        ];
    }

    /**
     * Status pengajuan yang terhitung "sudah diajukan": sedang diverifikasi atau sudah
     * diterima. Draf dan revisi masih menunggu dikirim, yang ditolak tidak dihitung.
     *
     * @return array<int, string>
     */
    protected static function statusSudahDiajukan(): array
    {
        return [EnumStatusPengajuan::Diajukan->value, EnumStatusPengajuan::Diterima->value];
    }

    /**
     * @return array{programKerja: int, programKerjaDiajukan: int, pengajuan: int, pengajuanDiajukan: int}
     */
    protected function jumlah(): array
    {
        if ($this->jumlah !== null) {
            return $this->jumlah;
        }

        $unitIds = $this->scopedUnitIds();

        $pengajuan = $this->baseQuery($unitIds)
            ->where('status', '!=', EnumStatusPengajuan::Ditolak->value)
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('coalesce(sum(case when status in (?, ?) then 1 else 0 end), 0) as diajukan', static::statusSudahDiajukan())
            ->first();

        $programKerja = $this->programKerjaQuery($unitIds);

        return $this->jumlah = [
            'programKerja' => (clone $programKerja)->count(),
            'programKerjaDiajukan' => $programKerja
                ->whereHas('pengajuanProgramKerjas', fn (Builder $query): Builder => $query->whereIn('status', static::statusSudahDiajukan()))
                ->count(),
            'pengajuan' => (int) ($pengajuan->total ?? 0),
            'pengajuanDiajukan' => (int) ($pengajuan->diajukan ?? 0),
        ];
    }

    /**
     * Program kerja aktif (Daftar Program Kerja) pada slot tahun kerja dan unit terpilih.
     *
     * @param  array<int, int>|null  $unitIds
     * @return Builder<PenawaranProgramKerja>
     */
    protected function programKerjaQuery(?array $unitIds): Builder
    {
        return KonteksProgramKerja::applySlot(
            PenawaranProgramKerja::query()->where('is_active', true),
            $this->slotTahunKerja(),
        )->when($unitIds !== null, fn (Builder $query): Builder => $query->whereIn('unit_kerja_id', $unitIds));
    }

    /**
     * Id unit kerja yang menjadi dasar perhitungan. Menu pengajuan khusus satu unit,
     * jadi tanpa unit terpilih hasilnya kosong. Null berarti tanpa batasan (seluruh
     * unit) — dipakai turunan yang merangkum lintas unit.
     *
     * @return array<int, int>|null
     */
    protected function scopedUnitIds(): ?array
    {
        return $this->unitKerjaId !== null ? [$this->unitKerjaId] : [];
    }

    /**
     * Kueri dasar pengajuan yang sudah dibatasi slot tahun kerja dan unit terpilih.
     *
     * @param  array<int, int>|null  $unitIds
     */
    protected function baseQuery(?array $unitIds): Builder
    {
        $query = KonteksProgramKerja::applySlotVia(
            PengajuanProgramKerja::query(),
            $this->slotTahunKerja(),
            'penawaranProgramKerja',
        );

        if ($unitIds !== null) {
            $query->whereIn('unit_kerja_id', $unitIds);
        }

        return $query;
    }
}
