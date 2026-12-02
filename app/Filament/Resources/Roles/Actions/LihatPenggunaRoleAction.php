<?php

namespace App\Filament\Resources\Roles\Actions;

use App\Filament\Actions\AuthorizedAction;
use App\Filament\Resources\Roles\RoleResource;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * Menampilkan siapa saja pemegang sebuah role. Kolom "Pengguna" pada tabel role hanya
 * memuat jumlahnya, padahal pertanyaan yang muncul saat meninjau hak akses adalah siapa
 * yang terkena dampak bila permission role tersebut diubah atau rolenya dihapus.
 */
class LihatPenggunaRoleAction extends AuthorizedAction
{
    /**
     * Batas baris yang dirender sekali tampil. Role persona (mis. Mahasiswa) bisa melekat
     * pada ribuan akun; merender semuanya membuat panel berat tanpa menambah manfaat —
     * sisanya dijangkau lewat pencarian, bukan dengan menggulir.
     */
    public const BATAS_TAMPIL = 50;

    public static function getDefaultName(): ?string
    {
        return 'lihatPenggunaRole';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Lihat Pengguna');
        $this->icon(Heroicon::OutlinedUsers);
        $this->color('gray');
        $this->permission(RoleResource::getPermissionName('view'));
        $this->slideOver();
        $this->modalHeading(fn (Role $record): string => 'Pengguna Role '.$record->name);
        $this->modalDescription('Pemegang role ini beserta role lain yang melekat pada akun yang sama.');
        $this->modalSubmitAction(false);
        $this->modalCancelActionLabel('Tutup');
        $this->schema(fn (Role $record): array => [
            TextInput::make('cari')
                ->label('Cari Pengguna')
                ->placeholder('Nama, username, atau email')
                ->prefixIcon(Heroicon::MagnifyingGlass)
                ->live(debounce: 400)
                ->columnSpanFull(),
            View::make('filament.resources.roles.partials.pengguna-role')
                ->viewData(fn (Get $get): array => static::dataDaftar($record, $get('cari')))
                ->columnSpanFull(),
        ]);
    }

    /**
     * @return array{role: Role, pengguna: Collection<int, Model>, jumlahTotal: int, jumlahCocok: int, batas: int, cari: string}
     */
    protected static function dataDaftar(Role $record, mixed $cari): array
    {
        $cari = trim((string) $cari);

        return [
            'role' => $record,
            'pengguna' => static::kueri($record, $cari)
                ->with(['roles', 'unitKerja'])
                ->orderBy('name')
                ->limit(static::BATAS_TAMPIL)
                ->get(),
            // `users_count` datang dari withCount() di RoleResource::getEloquentQuery(),
            // jadi baris tabel role tidak menembak query hitung kedua.
            'jumlahTotal' => (int) ($record->users_count ?? $record->users()->count()),
            'jumlahCocok' => static::kueri($record, $cari)->count(),
            'batas' => static::BATAS_TAMPIL,
            'cari' => $cari,
        ];
    }

    protected static function kueri(Role $record, string $cari): Relation|Builder
    {
        return $record->users()->when(
            filled($cari),
            fn (Relation|Builder $kueri): Relation|Builder => $kueri->where(
                fn (Builder $kelompok): Builder => $kelompok
                    ->where('name', 'like', "%{$cari}%")
                    ->orWhere('username', 'like', "%{$cari}%")
                    ->orWhere('email', 'like', "%{$cari}%"),
            ),
        );
    }
}
