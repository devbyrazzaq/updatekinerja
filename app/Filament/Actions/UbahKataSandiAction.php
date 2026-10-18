<?php

namespace App\Filament\Actions;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Password;

/**
 * Mengganti kata sandi akun sendiri dengan menyertakan kata sandi lama. Pelengkap
 * {@see ResetKataSandiAction} yang tidak tersedia untuk akun sendiri, sehingga tidak
 * butuh permission: setiap pengguna boleh mengganti kata sandinya sendiri.
 */
class UbahKataSandiAction extends AuthorizedAction
{
    public static function getDefaultName(): ?string
    {
        return 'ubahKataSandi';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Ubah Kata Sandi');
        $this->icon(Heroicon::OutlinedLockClosed);
        $this->permission(fn (User $record): bool => $record->is(auth()->user()));
        $this->hidden(fn (User $record): bool => ! $record->is(auth()->user()));

        $this->modalIcon(Heroicon::OutlinedLockClosed);
        $this->modalHeading('Ubah Kata Sandi');
        $this->modalDescription('Kata sandi baru langsung berlaku untuk login berikutnya.');
        $this->modalSubmitActionLabel('Simpan Kata Sandi');
        $this->modalCancelActionLabel('Batal');
        $this->modalWidth(Width::Medium);

        $this->schema([
            TextInput::make('kata_sandi_lama')
                ->label('Kata Sandi Saat Ini')
                ->password()
                ->revealable()
                ->required()
                ->currentPassword()
                ->validationMessages(['current_password' => 'Kata sandi saat ini salah.']),
            TextInput::make('kata_sandi')
                ->label('Kata Sandi Baru')
                ->password()
                ->revealable()
                ->required()
                ->rule(Password::default())
                ->different('kata_sandi_lama')
                ->validationMessages(['different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.']),
            TextInput::make('kata_sandi_confirmation')
                ->label('Ulangi Kata Sandi Baru')
                ->password()
                ->revealable()
                ->required()
                ->same('kata_sandi')
                ->validationMessages(['same' => 'Kata sandi yang diulang tidak sama.']),
        ]);

        $this->action(function (array $data, User $record): void {
            $record->update(['password' => $data['kata_sandi']]);

            // Middleware AuthenticateSession mencocokkan hash kata sandi di sesi;
            // tanpa diperbarui, pengguna langsung terlempar keluar setelah menyimpan.
            session()->put('password_hash_'.Filament::getAuthGuard(), $record->getAuthPassword());

            Notification::make()
                ->title('Kata sandi berhasil diubah')
                ->success()
                ->send();
        });
    }
}
