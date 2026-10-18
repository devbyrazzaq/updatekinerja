<?php

namespace App\Filament\Actions;

use App\Models\PengajuanProgramKerja;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;

/**
 * Aksi menarik kembali pengajuan program kerja yang baru diajukan ke tahap draf,
 * dipakai bersama oleh tabel pengajuan dan header halaman detail.
 *
 * Hanya pengajuan yang belum diputuskan verifikator yang bisa ditarik, dan hanya
 * selama tahun kerjanya masih membuka fase perencanaan — sama seperti syarat
 * menyunting draf yang dihasilkannya.
 */
class KembalikanPengajuanKeDrafAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'kembalikanKeDraf';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Kembalikan ke Draf')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Kembalikan ke Draf')
            ->modalDescription('Pengajuan akan ditarik dari antrean verifikasi dan kembali menjadi draf sehingga dapat diubah, lalu diajukan ulang.')
            ->modalSubmitActionLabel('Ya, Kembalikan')
            ->modalIcon('heroicon-o-arrow-uturn-left')
            // Resource diambil dari halaman aktif karena aksi ini dipakai bersama oleh
            // salinan Perencanaan yang permission-nya berbeda.
            ->visible(fn (PengajuanProgramKerja $record, Page $livewire): bool => $livewire::getResource()::currentUserCanAbility('update')
                && $record->dapatDikembalikanKeDraf()
                && ($record->penawaranProgramKerja?->tahunKerja?->status?->bolehPerencanaan() ?? false))
            ->action(function (PengajuanProgramKerja $record): void {
                if (! $record->kembalikanKeDraf(auth()->id())) {
                    Notification::make()
                        ->title('Pengajuan tidak dapat dikembalikan ke draf')
                        ->body('Pengajuan ini sudah diverifikasi sehingga tidak lagi berstatus diajukan.')
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()->title('Pengajuan dikembalikan ke draf')->success()->send();
            });
    }
}
