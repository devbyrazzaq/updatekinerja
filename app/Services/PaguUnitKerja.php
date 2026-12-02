<?php

namespace App\Services;

use App\Enums\EnumStatusPagu;
use App\Enums\EnumStatusPengajuan;
use App\Models\PaguAnggaran;
use App\Models\PengajuanProgramKerja;
use App\Models\RealisasiProgramKerja;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kedudukan anggaran satu unit kerja pada satu tahun kerja: pagunya, penyesuaian
 * dari selisih realisasi yang sudah dituntaskan, dan total pengajuan yang sudah
 * diterima.
 *
 * Hanya pengajuan yang diterima yang membebani pagu. Pengajuan yang masih draf atau
 * diajukan boleh melampaui sisa pagu karena sifatnya baru usulan — masih bisa ditarik
 * ke draf dan diubah. Begitu total pengajuan yang diterima melampaui pagu (mis. karena
 * pimpinan menurunkan pagu), realisasi baru unit kerja itu dikunci sampai alokasi
 * pengajuannya disesuaikan atau pagunya dinaikkan.
 */
class PaguUnitKerja
{
    private ?float $rencana = null;

    public function __construct(
        public readonly int $unitKerjaId,
        public readonly int $tahunKerjaId,
        public readonly float $pagu,
        public readonly float $penyesuaian,
        public readonly float $disetujui,
    ) {}

    public static function hitung(int $unitKerjaId, int $tahunKerjaId): self
    {
        return new self(
            unitKerjaId: $unitKerjaId,
            tahunKerjaId: $tahunKerjaId,
            pagu: (float) (PaguAnggaran::query()
                ->where('tahun_kerja_id', $tahunKerjaId)
                ->where('unit_kerja_id', $unitKerjaId)
                ->value('amount') ?? 0),
            penyesuaian: RealisasiProgramKerja::totalPenyesuaianAnggaran($unitKerjaId, $tahunKerjaId),
            disetujui: static::totalDisetujui($unitKerjaId, $tahunKerjaId),
        );
    }

    /**
     * Kedudukan pagu unit kerja & tahun kerja sebuah pengajuan. Null bila pengajuan
     * belum terhubung ke unit kerja atau tahun kerja.
     */
    public static function untukPengajuan(PengajuanProgramKerja $pengajuan): ?self
    {
        $tahunKerjaId = $pengajuan->penawaranProgramKerja?->tahun_kerja_id;

        if ($pengajuan->unit_kerja_id === null || $tahunKerjaId === null) {
            return null;
        }

        return static::hitung((int) $pengajuan->unit_kerja_id, (int) $tahunKerjaId);
    }

    /**
     * Total alokasi pengajuan yang sudah diterima pada unit & tahun kerja ini.
     * $kecualiPengajuanId mengeluarkan satu pengajuan dari hitungan, mis. pengajuan
     * yang alokasinya sedang diubah.
     */
    public static function totalDisetujui(int $unitKerjaId, int $tahunKerjaId, ?int $kecualiPengajuanId = null): float
    {
        return static::totalBerstatus($unitKerjaId, $tahunKerjaId, [EnumStatusPengajuan::Diterima], $kecualiPengajuanId);
    }

    /**
     * Total alokasi pengajuan yang sudah masuk alur verifikasi (diajukan atau
     * diterima). Inilah yang dibandingkan dengan pagu saat sebuah pengajuan hendak
     * diajukan, sehingga seluruh pengajuan yang beredar selalu muat di dalam pagu.
     */
    public static function totalTerajukan(int $unitKerjaId, int $tahunKerjaId, ?int $kecualiPengajuanId = null): float
    {
        return static::totalBerstatus(
            $unitKerjaId,
            $tahunKerjaId,
            [EnumStatusPengajuan::Diajukan, EnumStatusPengajuan::Diterima],
            $kecualiPengajuanId,
        );
    }

    /**
     * Total seluruh rencana anggaran unit kerja: semua pengajuan kecuali yang ditolak,
     * termasuk draf dan revisi yang belum diajukan.
     */
    public static function totalRencana(int $unitKerjaId, int $tahunKerjaId): float
    {
        return static::totalBerstatus($unitKerjaId, $tahunKerjaId, [
            EnumStatusPengajuan::Draft,
            EnumStatusPengajuan::Revisi,
            EnumStatusPengajuan::Diajukan,
            EnumStatusPengajuan::Diterima,
        ]);
    }

    /**
     * @param  array<int, EnumStatusPengajuan>  $statuses
     */
    public static function totalBerstatus(int $unitKerjaId, int $tahunKerjaId, array $statuses, ?int $kecualiPengajuanId = null): float
    {
        return (float) PengajuanProgramKerja::query()
            ->whereIn('status', array_map(fn (EnumStatusPengajuan $status): string => $status->value, $statuses))
            ->where('unit_kerja_id', $unitKerjaId)
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query
                ->where('tahun_kerja_id', $tahunKerjaId))
            ->when($kecualiPengajuanId !== null, fn (Builder $query): Builder => $query->whereKeyNot($kecualiPengajuanId))
            ->sum('alokasi_anggaran');
    }

    /**
     * Sisa pagu yang masih bisa diajukan: batas dikurangi pengajuan yang sudah
     * diajukan atau diterima. $kecualiPengajuanId mengeluarkan pengajuan yang sedang
     * hendak diajukan dari hitungan.
     */
    public function sisaDapatDiajukan(?int $kecualiPengajuanId = null): float
    {
        return $this->batas() - static::totalTerajukan($this->unitKerjaId, $this->tahunKerjaId, $kecualiPengajuanId);
    }

    /**
     * Besar pelampauan pagu bila pengajuan senilai $alokasi diajukan; 0 bila muat.
     */
    public function kelebihanBilaDiajukan(float $alokasi, ?int $kecualiPengajuanId = null): float
    {
        $kelebihan = round($alokasi - $this->sisaDapatDiajukan($kecualiPengajuanId), 2);

        return max(0.0, $kelebihan);
    }

    /**
     * Alasan sebuah pengajuan tidak boleh diajukan karena pagu unit kerjanya, atau
     * null bila boleh. Pengajuan yang tertahan tetap bisa disimpan sebagai draf.
     */
    public static function alasanTidakDapatDiajukan(?int $unitKerjaId, ?int $tahunKerjaId, float $alokasi, ?int $kecualiPengajuanId = null): ?string
    {
        if ($unitKerjaId === null || $tahunKerjaId === null) {
            return null;
        }

        $pagu = static::hitung($unitKerjaId, $tahunKerjaId);

        if ($pagu->belumDitetapkan()) {
            return 'Pagu anggaran unit kerja belum ditetapkan, sehingga pengajuan belum dapat diajukan. Pengajuan tetap dapat disimpan sebagai draf.';
        }

        $kelebihan = $pagu->kelebihanBilaDiajukan($alokasi, $kecualiPengajuanId);

        if ($kelebihan <= 0) {
            return null;
        }

        return 'Anggaran yang diajukan melebihi pagu sebesar '.static::rupiah($kelebihan)
            .' (sisa pagu yang dapat diajukan '.static::rupiah(max(0.0, $pagu->sisaDapatDiajukan($kecualiPengajuanId))).'). '
            .'Turunkan nominal pengajuan, atau simpan sebagai draf terlebih dahulu.';
    }

    /**
     * Anggaran yang boleh dibebani pengajuan yang diterima: pagu ditambah sisa
     * realisasi yang sudah dikembalikan, dikurangi kekurangan yang sudah dilunasi.
     */
    public function batas(): float
    {
        return $this->pagu + $this->penyesuaian;
    }

    public function sisa(): float
    {
        return $this->batas() - $this->disetujui;
    }

    /**
     * Total seluruh rencana anggaran unit ini (lihat totalRencana()), dihitung sekali.
     */
    public function rencana(): float
    {
        return $this->rencana ??= static::totalRencana($this->unitKerjaId, $this->tahunKerjaId);
    }

    /**
     * Seluruh rencana anggaran unit kerja — termasuk draf — melampaui pagunya.
     */
    public function rencanaMelebihi(): bool
    {
        return ! $this->belumDitetapkan()
            && round($this->rencana(), 2) > round($this->batas(), 2);
    }

    public function kelebihanRencana(): float
    {
        return max(0.0, $this->rencana() - $this->batas());
    }

    public function belumDitetapkan(): bool
    {
        return $this->pagu <= 0;
    }

    /**
     * Total pengajuan yang diterima melampaui pagu. Dibulatkan ke sen agar selisih
     * pembulatan desimal tidak terbaca sebagai pelampauan.
     */
    public function melebihi(): bool
    {
        return round($this->disetujui, 2) > round($this->batas(), 2);
    }

    public function kelebihan(): float
    {
        return max(0.0, $this->disetujui - $this->batas());
    }

    /**
     * Status pagu sebuah pengajuan milik unit & tahun kerja ini. Pengajuan yang
     * diterima ikut menanggung pelampauan unit kerjanya; pengajuan yang belum
     * diputuskan dinilai dari apakah ia akan melampaui pagu bila diterima. Pengajuan
     * yang ditolak tidak lagi punya kedudukan terhadap pagu.
     */
    public function statusUntuk(PengajuanProgramKerja $pengajuan): ?EnumStatusPagu
    {
        if ($pengajuan->status === EnumStatusPengajuan::Ditolak) {
            return null;
        }

        if ($this->belumDitetapkan()) {
            return EnumStatusPagu::BelumDitetapkan;
        }

        if ($pengajuan->status === EnumStatusPengajuan::Diterima) {
            return $this->melebihi() ? EnumStatusPagu::MelebihiPagu : EnumStatusPagu::SesuaiPagu;
        }

        $setelahDiterima = $this->disetujui + (float) $pengajuan->alokasi_anggaran;

        return round($setelahDiterima, 2) > round($this->batas(), 2)
            ? EnumStatusPagu::MelebihiSisaPagu
            : EnumStatusPagu::SesuaiPagu;
    }

    public static function rupiah(float $nominal): string
    {
        return 'Rp '.number_format($nominal, 0, ',', '.');
    }
}
