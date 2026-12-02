<?php

namespace App\Services;

use App\Enums\EnumStatusPengajuan;
use App\Models\PengajuanProgramKerja;
use App\Models\UnitKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Memundurkan seluruh pengajuan biro yang anggarannya melampaui pagu — termasuk biro
 * yang pagunya belum ditetapkan — kembali ke draf, pada satu tahun kerja.
 *
 * Sebuah biro dianggap melampaui bila pagunya masih Rp 0, atau total pengajuan yang
 * sedang beredar (diajukan, revisi, dan diterima) lebih besar dari pagunya. Semua
 * pengajuan beredar biro itu dikembalikan ke draf; pengajuan yang ditolak tidak
 * disentuh, dan pengajuan yang sudah dipakai realisasi yang masih hidup dilewati.
 */
class ResetPengajuanMelebihiPagu
{
    /**
     * Status pengajuan yang ikut dimundurkan.
     *
     * @var array<int, EnumStatusPengajuan>
     */
    public const STATUS_BEREDAR = [
        EnumStatusPengajuan::Diajukan,
        EnumStatusPengajuan::Revisi,
        EnumStatusPengajuan::Diterima,
    ];

    public function __construct(private NotifikasiVerifikasi $notifikasi = new NotifikasiVerifikasi) {}

    /**
     * Biro yang melampaui pagu beserta angkanya, urut nama.
     *
     * @return array<int, array{unit_kerja_id: int, nama: string, pagu_belum_ditetapkan: bool, total: float, batas: float, kelebihan: float, jumlah: int}>
     */
    public function pratinjau(int $tahunKerjaId): array
    {
        $unitIds = $this->pengajuanBeredar($tahunKerjaId)
            ->whereNotNull('unit_kerja_id')
            ->distinct()
            ->pluck('unit_kerja_id')
            ->map(fn (mixed $id): int => (int) $id);

        $nama = UnitKerja::query()->whereKey($unitIds)->pluck('name', 'id');

        return $unitIds
            ->map(function (int $unitKerjaId) use ($tahunKerjaId, $nama): ?array {
                $pagu = PaguUnitKerja::hitung($unitKerjaId, $tahunKerjaId);
                $total = PaguUnitKerja::totalBerstatus($unitKerjaId, $tahunKerjaId, self::STATUS_BEREDAR);

                if (! $pagu->belumDitetapkan() && round($total, 2) <= round($pagu->batas(), 2)) {
                    return null;
                }

                return [
                    'unit_kerja_id' => $unitKerjaId,
                    'nama' => $nama[$unitKerjaId] ?? 'Unit kerja',
                    'pagu_belum_ditetapkan' => $pagu->belumDitetapkan(),
                    'total' => $total,
                    'batas' => $pagu->batas(),
                    'kelebihan' => max(0.0, $total - $pagu->batas()),
                    'jumlah' => $this->pengajuanBeredar($tahunKerjaId)->where('unit_kerja_id', $unitKerjaId)->count(),
                ];
            })
            ->filter()
            ->sortBy('nama')
            ->values()
            ->all();
    }

    /**
     * Jalankan pengembalian ke draf dan kabari setiap pengajunya.
     *
     * @return array{dikembalikan: int, dilewati: int, unit: int}
     */
    public function jalankan(int $tahunKerjaId, ?int $userId, ?string $catatan = null): array
    {
        $unitIds = array_column($this->pratinjau($tahunKerjaId), 'unit_kerja_id');

        if ($unitIds === []) {
            return ['dikembalikan' => 0, 'dilewati' => 0, 'unit' => 0];
        }

        /** @var Collection<int, PengajuanProgramKerja> $pengajuan */
        $pengajuan = $this->pengajuanBeredar($tahunKerjaId)
            ->whereIn('unit_kerja_id', $unitIds)
            ->with(['penawaranProgramKerja', 'unitKerja'])
            ->get();

        $dikembalikan = $pengajuan->filter(function (PengajuanProgramKerja $record) use ($userId, $catatan): bool {
            if (! $record->kembalikanKeDrafKarenaPagu($userId, $catatan)) {
                return false;
            }

            $this->notifikasi->pengajuanDikembalikanKarenaPagu($record, $catatan);

            return true;
        });

        return [
            'dikembalikan' => $dikembalikan->count(),
            'dilewati' => $pengajuan->count() - $dikembalikan->count(),
            'unit' => count($unitIds),
        ];
    }

    /**
     * @return Builder<PengajuanProgramKerja>
     */
    protected function pengajuanBeredar(int $tahunKerjaId): Builder
    {
        return PengajuanProgramKerja::query()
            ->whereIn('status', array_map(fn (EnumStatusPengajuan $status): string => $status->value, self::STATUS_BEREDAR))
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query->where('tahun_kerja_id', $tahunKerjaId));
    }
}
