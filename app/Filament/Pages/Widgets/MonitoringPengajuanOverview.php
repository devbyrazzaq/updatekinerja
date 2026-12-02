<?php

namespace App\Filament\Pages\Widgets;

use App\Filament\Pages\MonitoringPengajuan;
use App\Filament\Resources\PengajuanProgramKerjas\Widgets\PengajuanProgramKerjaOverview;
use App\Models\PenawaranProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Models\TahunKerja;
use App\Services\PermissionRegistrar;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Reactive;

/**
 * Ringkasan anggaran pengajuan lintas unit kerja untuk {@see MonitoringPengajuan}.
 * Kartunya sama dengan ringkasan menu Pengajuan Program Kerja, tetapi tahun kerja
 * dan unit kerjanya mengikuti penyaring halaman monitoring, dan tanpa unit terpilih
 * angkanya merangkum seluruh unit yang boleh diakses.
 */
class MonitoringPengajuanOverview extends PengajuanProgramKerjaOverview
{
    /**
     * Tahun kerja terpilih dari halaman induk.
     */
    #[Reactive]
    public ?int $tahunKerjaId = null;

    public function tahunKerja(): ?TahunKerja
    {
        return $this->tahunKerjaId === null ? null : TahunKerja::query()->find($this->tahunKerjaId);
    }

    /**
     * @return array<int, int>|null
     */
    protected function scopedUnitIds(): ?array
    {
        if ($this->unitKerjaId !== null) {
            return [$this->unitKerjaId];
        }

        $user = auth()->user();

        if ($user === null || $user->canViewAllUnitData($this->permissionLingkup)) {
            return null;
        }

        return PermissionRegistrar::permittedUnitIds($user)->all();
    }

    /**
     * @param  array<int, int>|null  $unitIds
     */
    protected function baseQuery(?array $unitIds): Builder
    {
        return PengajuanProgramKerja::query()
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query->where('tahun_kerja_id', $this->tahunKerjaId))
            ->when($unitIds !== null, fn (Builder $query): Builder => $query->whereIn('unit_kerja_id', $unitIds));
    }

    /**
     * @param  array<int, int>|null  $unitIds
     */
    protected function programKerjaQuery(?array $unitIds): Builder
    {
        return PenawaranProgramKerja::query()
            ->where('is_active', true)
            ->where('tahun_kerja_id', $this->tahunKerjaId)
            ->when($unitIds !== null, fn (Builder $query): Builder => $query->whereIn('unit_kerja_id', $unitIds));
    }
}
