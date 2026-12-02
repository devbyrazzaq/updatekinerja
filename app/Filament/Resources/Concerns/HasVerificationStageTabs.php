<?php

namespace App\Filament\Resources\Concerns;

use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menyediakan tab "Perlu Diverifikasi", "Sudah Direspon", dan "Ditolak" pada halaman
 * List sebuah resource verifikasi. Resource-nya harus memakai
 * {@see HasVerificationStageScopes}.
 *
 * Badge tiap tab dihitung saat dirender dan mengikuti penyaring tabel.
 */
trait HasVerificationStageTabs
{
    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        /** @var class-string<\Filament\Resources\Resource>&class-string<HasVerificationStageScopes> $resource */
        $resource = static::getResource();

        $tabs = [
            'perlu' => Tab::make($this->getPendingTabLabel())
                ->icon('heroicon-o-inbox-arrow-down')
                ->badge(fn (): int => $this->hitungBadgeTab($resource::pendingStageQuery()))
                ->modifyQueryUsing(fn (Builder $query): Builder => $resource::applyPendingScope($query)),
            'direspon' => Tab::make($this->getRespondedTabLabel())
                ->icon('heroicon-o-check-circle')
                ->badgeColor('success')
                ->badge(fn (): int => $this->hitungBadgeTab($resource::respondedStageQuery()))
                ->modifyQueryUsing(fn (Builder $query): Builder => $resource::applyRespondedScope($query)),
        ];

        if ($this->hasRejectedTab()) {
            $tabs['ditolak'] = Tab::make($this->getRejectedTabLabel())
                ->icon('heroicon-o-x-circle')
                ->badgeColor('danger')
                ->badge(fn (): int => $this->hitungBadgeTab($resource::rejectedStageQuery()))
                ->modifyQueryUsing(fn (Builder $query): Builder => $resource::applyRejectedScope($query));
        }

        return $tabs;
    }

    /**
     * Jumlah record sebuah tab setelah penyaring tabel diterapkan, sehingga badge
     * tab selalu sejalan dengan isi tabel yang sedang disaring.
     */
    protected function hitungBadgeTab(Builder $query): int
    {
        return $this->applyFiltersToTableQuery($query)->count();
    }

    protected function getPendingTabLabel(): string
    {
        return 'Perlu Diverifikasi';
    }

    protected function getRespondedTabLabel(): string
    {
        return 'Sudah Direspon';
    }

    protected function getRejectedTabLabel(): string
    {
        return 'Ditolak';
    }

    protected function hasRejectedTab(): bool
    {
        return true;
    }
}
