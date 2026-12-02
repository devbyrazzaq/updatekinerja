<?php

namespace App\Filament\Actions;

use App\Models\PengajuanProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Versi massal {@see BatalkanPersetujuanPengajuanAction}. Alasan yang sama diterapkan
 * ke setiap pengajuan terpilih; pengajuan yang tidak berstatus diterima atau sudah
 * dibuatkan realisasi dilewati.
 */
class BatalkanPersetujuanPengajuanBulkAction extends BulkAction
{
    use Concerns\HasArithmeticCaptcha;

    public static function getDefaultName(): ?string
    {
        return 'batalkanPersetujuanMassal';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Batalkan Persetujuan Terpilih');
        $this->icon(Heroicon::OutlinedArrowUturnLeft);
        $this->color('danger');
        // Pengajuan yang diterima hanya ada di tab "Sudah Direspon", jadi aksinya
        // tidak perlu tampil di tab lain.
        $this->visible(fn (Page $livewire): bool => ($livewire->activeTab ?? null) === 'direspon'
            && $livewire::getResource()::currentUserCanVerify());
        $this->deselectRecordsAfterCompletion();

        $this->modalIcon(Heroicon::OutlinedArrowUturnLeft);
        $this->modalIconColor('danger');
        $this->modalHeading('Batalkan Persetujuan Pengajuan Terpilih');
        $this->modalSubmitActionLabel('Ya, Batalkan');
        $this->modalCancelActionLabel('Batal');
        $this->setUpArithmeticCaptcha();
        $this->schema(fn (): array => [
            Text::make('Pengajuan terpilih yang berstatus diterima kembali menunggu verifikasi. Pengajuan yang belum diterima atau sudah dibuatkan realisasi dilewati.'),
            Textarea::make('alasan')
                ->label('Alasan Pembatalan')
                ->required()
                ->rows(3)
                ->helperText('Tercatat pada riwayat setiap pengajuan.'),
            ...$this->getCaptchaSchema(),
        ]);

        $this->action(function (array $data, Collection $records): void {
            if (! $this->captchaAnswerIsValid($data)) {
                $this->notifyWrongCaptchaAnswer();

                $this->halt();
            }

            $notifikasi = app(NotifikasiVerifikasi::class);

            $dibatalkan = $records->filter(function (PengajuanProgramKerja $record) use ($data, $notifikasi): bool {
                if (! $record->batalkanPersetujuan(auth()->id(), $data['alasan'])) {
                    return false;
                }

                $notifikasi->pengajuanPersetujuanDibatalkan($record, $data['alasan']);

                return true;
            });

            $dilewati = $records->count() - $dibatalkan->count();

            Notification::make()
                ->title($dibatalkan->count().' persetujuan pengajuan dibatalkan')
                ->body($dilewati > 0 ? $dilewati.' pengajuan dilewati karena tidak berstatus diterima atau sudah dibuatkan realisasi.' : null)
                ->color($dibatalkan->isEmpty() ? 'warning' : 'success')
                ->icon($dibatalkan->isEmpty() ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                ->send();
        });
    }

    protected function getCaptchaLabel(): string
    {
        return 'Konfirmasi Pembatalan';
    }

    protected function getCaptchaHelperText(): string
    {
        return 'Ketik hasil operasi untuk membatalkan persetujuan pengajuan terpilih.';
    }
}
