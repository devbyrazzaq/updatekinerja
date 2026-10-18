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
        return (float) PengajuanProgramKerja::query()
            ->where('status', EnumStatusPengajuan::Diterima->value)
            ->where('unit_kerja_id', $unitKerjaId)
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query
                ->where('tahun_kerja_id', $tahunKerjaId))
            ->when($kecualiPengajuanId !== null, fn (Builder $query): Builder => $query->whereKeyNot($kecualiPengajuanId))
            ->sum('alokasi_anggaran');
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
