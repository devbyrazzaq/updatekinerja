<?php

namespace App\Filament\Actions;

use App\Enums\EnumStatusPengajuan;
use App\Models\PengajuanProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Versi massal aksi "Ajukan" pada tabel pengajuan program kerja. Hanya pengajuan
 * berstatus draf atau revisi yang diproses; sisanya dilewati.
 *
 * Kelayakan pagu diperiksa satu per satu secara berurutan: setiap pengajuan yang
 * berhasil diajukan langsung ikut membebani pagu, sehingga pengajuan berikutnya
 * yang membuat totalnya terlampaui ikut dilewati alih-alih lolos bersama-sama.
 */
class AjukanPengajuanBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'ajukanMassal';
    }

    /**
     * Pengajuan yang belum diajukan: draf, atau revisi yang menunggu diajukan kembali.
     */
    public static function belumDiajukan(PengajuanProgramKerja $record): bool
    {
        return in_array($record->status, [EnumStatusPengajuan::Draft, EnumStatusPengajuan::Revisi], true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Ajukan Terpilih');
        $this->icon(Heroicon::OutlinedPaperAirplane);
        $this->color('info');
        $this->visible(fn (Page $livewire): bool => $livewire::getResource()::currentUserCanAbility('update'));
        $this->deselectRecordsAfterCompletion();

        $this->requiresConfirmation();
        $this->modalIcon(Heroicon::OutlinedPaperAirplane);
        $this->modalIconColor('info');
        $this->modalHeading('Ajukan Pengajuan Terpilih');
        $this->modalDescription('Pengajuan terpilih yang berstatus draf atau revisi dikirim untuk verifikasi. Pengajuan yang sudah diajukan, atau yang membuat pagu unit kerja terlampaui, dilewati.');
        $this->modalSubmitActionLabel('Ya, Ajukan');
        $this->modalCancelActionLabel('Batal');

        $this->action(function (Collection $records): void {
            $notifikasi = app(NotifikasiVerifikasi::class);

            $diajukan = $records->filter(function (PengajuanProgramKerja $record) use ($notifikasi): bool {
                if (! static::belumDiajukan($record) || $record->alasanTidakDapatDiajukan() !== null) {
                    return false;
                }

                $diajukanKembali = $record->status === EnumStatusPengajuan::Revisi;

                $record->update([
                    'status' => EnumStatusPengajuan::Diajukan,
                    'catatan_verifikasi' => null,
                ]);

                $record->catatLog(EnumStatusPengajuan::Diajukan, auth()->id());

                $notifikasi->pengajuanDiajukan($record, $diajukanKembali);

                return true;
            });

            $dilewati = $records->count() - $diajukan->count();

            Notification::make()
                ->title($diajukan->count().' pengajuan berhasil diajukan')
                ->body($dilewati > 0 ? $dilewati.' pengajuan dilewati karena sudah diajukan, pagu belum ditetapkan, atau melebihi sisa pagu.' : null)
                ->color($diajukan->isEmpty() ? 'warning' : 'success')
                ->icon($diajukan->isEmpty() ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                ->send();
        });
    }
}
