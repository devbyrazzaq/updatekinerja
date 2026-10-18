<?php

namespace App\Filament\Resources\RekeningBanks;

use App\Filament\Resources\Concerns\HasResourceAuthorization;
use App\Filament\Resources\RekeningBanks\Pages\CreateRekeningBank;
use App\Filament\Resources\RekeningBanks\Pages\EditRekeningBank;
use App\Filament\Resources\RekeningBanks\Pages\ListRekeningBanks;
use App\Filament\Resources\RekeningBanks\Pages\ViewRekeningBank;
use App\Filament\Resources\RekeningBanks\Schemas\RekeningBankForm;
use App\Filament\Resources\RekeningBanks\Schemas\RekeningBankInfolist;
use App\Filament\Resources\RekeningBanks\Tables\RekeningBanksTable;
use App\Models\RekeningBank;
use App\Services\PermissionRegistrar;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class RekeningBankResource extends Resource
{
    use HasResourceAuthorization;

    protected static ?string $model = RekeningBank::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Rekening Bank';

    protected static ?string $pluralLabel = 'Data Rekening Bank';

    protected static ?string $recordTitleAttribute = 'nomor_rekening';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return 'Master Data';
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) self::getEloquentQuery()->count();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['bank', 'unitKerja']);

        $user = auth()->user();

        // Pengguna berlingkup unit hanya melihat rekening milik unitnya; rekening umum
        // (tanpa unit kerja) hanya tampil bagi pengguna berakses seluruh unit seperti
        // Super Admin dan Biro Keuangan.
        if ($user !== null && ! $user->canViewAllUnitData(static::getPermissionName('view_any'))) {
            $query->whereIn('unit_kerja_id', PermissionRegistrar::permittedUnitIds($user)->all());
        }

        return $query;
    }

    public static function canEdit(Model $record): bool
    {
        return static::dapatDikelola($record, 'update') && static::currentUserCan(static::getPermissionName('update'));
    }

    public static function canDelete(Model $record): bool
    {
        return static::dapatDikelola($record, 'delete') && static::currentUserCan(static::getPermissionName('delete'));
    }

    /**
     * Pengguna berlingkup unit hanya boleh mengubah rekening milik unitnya sendiri;
     * rekening umum yang dipakai bersama menjadi wewenang pengguna berakses penuh.
     *
     * Akses seluruh unit dinilai dari permission ability-nya sendiri, bukan dari
     * view_any: pengguna yang merangkap Biro Keuangan (melihat seluruh rekening) dan
     * Pimpinan Unit (mengelola rekening unitnya) tetap hanya mengelola rekening unitnya.
     */
    protected static function dapatDikelola(Model $record, string $ability): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($user->canViewAllUnitData(static::getPermissionName($ability))) {
            return true;
        }

        return $record->unit_kerja_id !== null
            && PermissionRegistrar::permittedUnitIds($user)->contains($record->unit_kerja_id);
    }

    public static function form(Schema $schema): Schema
    {
        return RekeningBankForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RekeningBankInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RekeningBanksTable::configure($table);
    }

    /**
     * @return array<int, class-string>
     */
    public static function getRelations(): array
    {
        return [];
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListRekeningBanks::route('/'),
            'create' => CreateRekeningBank::route('/create'),
            'view' => ViewRekeningBank::route('/{record}'),
            'edit' => EditRekeningBank::route('/{record}/edit'),
        ];
    }
}
