<?php

namespace App\Filament\Actions;

use App\Filament\Clusters\PengaturanSistem\Pages\PengaturanTema;
use App\Models\Setting;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/**
 * Mengembalikan seluruh warna panel ke bawaan sistem: primary bawaan, menu samping dan
 * navbar atas bawaan tema, serta latar konten bawaan. Gambar latar yang pernah diunggah
 * ikut dibuang, jadi efeknya sama seperti menghapus — karena itu memakai captcha, bukan
 * sekadar konfirmasi.
 */
class PulihkanTemaAction extends AuthorizedAction
{
    use Concerns\HasArithmeticCaptcha;

    public static function getDefaultName(): ?string
    {
        return 'pulihkanTema';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Kembalikan ke Bawaan');
        $this->icon(Heroicon::OutlinedArrowUturnLeft);
        $this->color('danger');
        // Ikut hak akses halamannya: yang boleh mengubah warna panel boleh pula
        // mengembalikannya, tanpa permission tersendiri.
        $this->permission(fn (): bool => PengaturanTema::canAccess());
        $this->modalHeading('Kembalikan Pengaturan Tema');
        $this->modalDescription('Warna primary, menu samping, navbar atas, dan latar konten dikembalikan ke bawaan sistem.');
        $this->modalSubmitActionLabel('Ya, Kembalikan');
        $this->modalCancelActionLabel('Batal');
        $this->modalIcon(Heroicon::OutlinedArrowUturnLeft);
        $this->setUpArithmeticCaptcha();
        $this->schema(fn (): array => [
            Text::make($this->ringkasan()),
            ...$this->getCaptchaSchema(),
        ]);
        $this->action(function (array $data): void {
            if (! $this->captchaAnswerIsValid($data)) {
                $this->notifyWrongCaptchaAnswer();

                $this->halt();
            }

            Setting::pulihkanBawaanTema();

            Notification::make()
                ->title('Warna panel dikembalikan')
                ->body('Panel kini memakai warna primary, menu samping, navbar atas, dan latar konten bawaan.')
                ->success()
                ->send();

            // Warna dipasang saat halaman dirender, jadi halaman dimuat ulang agar warna
            // bawaan langsung terlihat dan isian form ikut segar.
            $this->redirect(PengaturanTema::getUrl());
        });
    }

    /**
     * Menyebut apa saja yang akan hilang, karena berkas unggahan tidak bisa dipulihkan
     * dari dalam aplikasi.
     */
    protected function ringkasan(): string
    {
        $ringkasan = 'Primary kembali ke warna bawaan; menu samping, navbar atas, dan latar konten kembali mengikuti tema terang/gelap.';
        $gambar = Setting::latarPanelGambarPath();

        if ($gambar !== null) {
            return $ringkasan.' Gambar latar yang pernah diunggah ('.$gambar.') ikut dihapus dan tidak bisa dipulihkan.';
        }

        return $ringkasan;
    }

    protected function getCaptchaLabel(): string
    {
        return 'Konfirmasi Pemulihan';
    }

    protected function getCaptchaHelperText(): string
    {
        return 'Ketik hasil operasi untuk mengembalikan warna panel ke bawaan.';
    }
}
