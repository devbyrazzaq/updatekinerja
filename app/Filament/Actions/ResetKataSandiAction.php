<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Password;

/**
 * Mengganti kata sandi akun, mis. saat pemilik akun lupa kata sandinya: kembali ke
 * kata sandi awal ({@see User::kataSandiAwal()}) atau ke kata sandi yang diketik
 * pengelola. Kata sandi lama tidak bisa dipulihkan, jadi memakai captcha, bukan
 * sekadar konfirmasi. Permission-nya `reset_password_<resource>`.
 *
 * Tidak tersedia untuk akun sendiri: kata sandi sendiri diganti lewat
 * {@see UbahKataSandiAction} yang meminta kata sandi lama.
 */
class ResetKataSandiAction extends AuthorizedAction
{
    use Concerns\HasArithmeticCaptcha;

    public const JENIS_AWAL = 'awal';

    public const JENIS_MANUAL = 'manual';

    public static function getDefaultName(): ?string
    {
        return 'resetKataSandi';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Reset Kata Sandi');
        $this->icon(Heroicon::OutlinedKey);
        $this->color('danger');
        $this->permission(fn (Page $livewire, User $record): bool => $this->resource($livewire)::currentUserCanKelolaAkun('reset_password', $record));
        $this->hidden(fn (User $record): bool => $record->is(auth()->user()));

        $this->modalIcon(Heroicon::OutlinedKey);
        $this->modalHeading('Reset Kata Sandi');
        $this->modalSubmitActionLabel('Ya, Reset');
        $this->modalCancelActionLabel('Batal');
        $this->setUpArithmeticCaptcha();
        $this->schema(fn (User $record): array => [
            Text::make("Kata sandi lama {$record->getFullName()} tidak berlaku lagi setelah di-reset."),
            Radio::make('jenis_kata_sandi')
                ->label('Kata Sandi Baru')
                ->options([
                    self::JENIS_AWAL => 'Kata sandi awal',
                    self::JENIS_MANUAL => 'Tentukan sendiri',
                ])
                ->descriptions([
                    self::JENIS_AWAL => 'Username ditambah dua digit tanggal lahir.',
                    self::JENIS_MANUAL => 'Ketik kata sandi baru untuk akun ini.',
                ])
                ->default(self::JENIS_AWAL)
                ->required()
                ->live(),
            TextInput::make('kata_sandi')
                ->label('Kata Sandi')
                ->password()
                ->revealable()
                ->required()
                ->rule(Password::default())
                ->visible(fn (Get $get): bool => $get('jenis_kata_sandi') === self::JENIS_MANUAL),
            TextInput::make('kata_sandi_confirmation')
                ->label('Ulangi Kata Sandi')
                ->password()
                ->revealable()
                ->required()
                ->same('kata_sandi')
                ->validationMessages(['same' => 'Kata sandi yang diulang tidak sama.'])
                ->visible(fn (Get $get): bool => $get('jenis_kata_sandi') === self::JENIS_MANUAL),
            ...$this->getCaptchaSchema(),
        ]);

        $this->action(function (array $data, User $record): void {
            if (! $this->captchaAnswerIsValid($data)) {
                $this->notifyWrongCaptchaAnswer();

                $this->halt();
            }

            $manual = ($data['jenis_kata_sandi'] ?? self::JENIS_AWAL) === self::JENIS_MANUAL;
            $kataSandi = $record->resetKataSandi($manual ? $data['kata_sandi'] : null);

            Notification::make()
                ->title('Kata sandi berhasil di-reset')
                ->body($manual
                    ? "Kata sandi {$record->username} telah diganti dengan kata sandi yang Anda tentukan."
                    : "Username: {$record->username} — Password: {$kataSandi}. Catat sekarang, kata sandi ini hanya ditampilkan sekali.")
                ->success()
                ->persistent()
                ->send();
        });
    }

    /**
     * @return class-string<UserResource>
     */
    protected function resource(Page $livewire): string
    {
        return $livewire::getResource();
    }

    protected function getCaptchaLabel(): string
    {
        return 'Konfirmasi Reset';
    }

    protected function getCaptchaHelperText(): string
    {
        return 'Ketik hasil operasi untuk me-reset kata sandi akun ini.';
    }
}
