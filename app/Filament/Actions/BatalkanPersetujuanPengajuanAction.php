<?php

namespace App\Filament\Actions;

use App\Enums\EnumStatusPengajuan;
use App\Models\PengajuanProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/**
 * Membatalkan persetujuan satu pengajuan program kerja, mis. karena verifikator
 * salah menyetujui. Pengajuan kembali ke antrean "Perlu Diverifikasi" dan dapat
 * diverifikasi ulang. Ditolak selama pengajuan sudah dipakai realisasi yang masih
 * hidup.
 *
 * Keputusan verifikasi yang tercatat ikut dikosongkan, jadi memakai captcha, bukan
 * sekadar konfirmasi.
 */
class BatalkanPersetujuanPengajuanAction extends Action
{
    use Concerns\HasArithmeticCaptcha;

    public static function getDefaultName(): ?string
    {
        return 'batalkanPersetujuan';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Batalkan Persetujuan');
        $this->icon(Heroicon::OutlinedArrowUturnLeft);
        $this->color('danger');
        // Resource diambil dari halaman aktif karena tabelnya dipakai bersama oleh
        // salinan Perencanaan yang permission-nya berbeda.
        $this->visible(fn (PengajuanProgramKerja $record, Page $livewire): bool => $record->status === EnumStatusPengajuan::Diterima
            && $livewire::getResource()::currentUserCanVerify());

        $this->modalIcon(Heroicon::OutlinedArrowUturnLeft);
        $this->modalIconColor('danger');
        $this->modalHeading('Batalkan Persetujuan Pengajuan');
        $this->modalSubmitActionLabel('Ya, Batalkan');
        $this->modalCancelActionLabel('Batal');
        $this->setUpArithmeticCaptcha();
        $this->schema(fn (): array => [
            Text::make('Pengajuan kembali berstatus "Menunggu Verifikasi" dan dapat diverifikasi ulang. Pengaju akan diberi tahu.'),
            Textarea::make('alasan')
                ->label('Alasan Pembatalan')
                ->required()
                ->rows(3)
                ->helperText('Tercatat pada riwayat pengajuan.'),
            ...$this->getCaptchaSchema(),
        ]);

        $this->action(function (array $data, PengajuanProgramKerja $record): void {
            if (! $this->captchaAnswerIsValid($data)) {
                $this->notifyWrongCaptchaAnswer();

                $this->halt();
            }

            if (! $record->batalkanPersetujuan(auth()->id(), $data['alasan'])) {
                Notification::make()
                    ->title('Persetujuan tidak dapat dibatalkan')
                    ->body('Pengajuan ini sudah tidak berstatus diterima atau sudah dibuatkan realisasi.')
                    ->danger()
                    ->send();

                return;
            }

            app(NotifikasiVerifikasi::class)->pengajuanPersetujuanDibatalkan($record, $data['alasan']);

            Notification::make()
                ->title('Persetujuan dibatalkan')
                ->body('Pengajuan kembali menunggu verifikasi.')
                ->success()
                ->send();
        });
    }

    protected function getCaptchaLabel(): string
    {
        return 'Konfirmasi Pembatalan';
    }

    protected function getCaptchaHelperText(): string
    {
        return 'Ketik hasil operasi untuk membatalkan persetujuan.';
    }
}
