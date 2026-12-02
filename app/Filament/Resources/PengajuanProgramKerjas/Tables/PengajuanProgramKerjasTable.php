<?php

namespace App\Filament\Resources\PengajuanProgramKerjas\Tables;

use App\Enums\EnumStatusPengajuan;
use App\Enums\EnumStatusTahunKerja;
use App\Filament\Actions\AjukanPengajuanBulkAction;
use App\Filament\Actions\AuthorizedEditAction;
use App\Filament\Actions\AuthorizedViewAction;
use App\Filament\Actions\CaptchaDeleteAction;
use App\Filament\Actions\CaptchaDeleteBulkAction;
use App\Filament\Actions\KembalikanPengajuanKeDrafAction;
use App\Filament\Actions\UbahAlokasiPengajuanAction;
use App\Filament\Resources\PengajuanProgramKerjas\Pages\ViewPengajuanProgramKerja;
use App\Models\PengajuanProgramKerja;
use App\Services\KonteksProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PengajuanProgramKerjasTable
{
    /**
     * @param  EnumStatusTahunKerja  $slot  Slot tahun kerja milik menu pemanggil; menentukan
     *                                      pilihan penyaring Program Kerja yang masuk akal ditawarkan.
     */
    public static function configure(Table $table, EnumStatusTahunKerja $slot = EnumStatusTahunKerja::Berjalan): Table
    {
        return $table
            ->emptyStateHeading(fn (): string => static::menungguUnit($table)
                ? 'Pilih unit kerja terlebih dahulu'
                : 'Belum ada pengajuan program kerja')
            ->emptyStateDescription(fn (): string => static::menungguUnit($table)
                ? 'Menu ini menampilkan pengajuan satu unit kerja. Pilih unit kerja di atas untuk melihat pengajuannya.'
                : 'Ajukan program kerja dari menu Daftar Program Kerja atau klik tambah.')
            ->emptyStateIcon(fn (): string => static::menungguUnit($table)
                ? 'heroicon-o-building-office-2'
                : 'heroicon-o-inbox-arrow-down')
            ->modifyQueryUsing(function (Builder $query) use ($table): void {
                $livewire = $table->getLivewire();

                // Menu pengajuan khusus satu unit kerja (lihat MenampilkanSatuUnitKerja).
                if (method_exists($livewire, 'batasiKeUnitTampil')) {
                    $livewire->batasiKeUnitTampil($query);
                }
            })
            ->columns([
                TextColumn::make('penawaranProgramKerja.name')
                    ->label('Program Kerja')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('aktifitas')
                    ->label('Aktivitas')
                    ->searchable()
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('alokasi_anggaran')
                    ->label('Anggaran')
                    ->money('IDR')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d F Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('penawaran_program_kerja_id')
                    ->label('Program Kerja')
                    ->relationship(
                        'penawaranProgramKerja',
                        'name',
                        fn (Builder $query): Builder => KonteksProgramKerja::applySlot($query, $slot)->orderBy('name'),
                    )
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(EnumStatusPengajuan::class),
            ])
            ->hiddenFilterIndicators()
            ->recordActions([
                Action::make('ajukan')
                    ->label('Ajukan')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading('Ajukan Program Kerja')
                    ->modalDescription('Pengajuan akan dikirim untuk verifikasi tahap 1 dan tidak dapat diubah sampai ada keputusan, kecuali dikembalikan ke draf sebelum diverifikasi.')
                    ->visible(fn (PengajuanProgramKerja $record, Page $livewire): bool => $livewire::getResource()::currentUserCanAbility('update')
                        && in_array($record->status, [EnumStatusPengajuan::Draft, EnumStatusPengajuan::Revisi], true))
                    ->disabled(fn (PengajuanProgramKerja $record): bool => $record->alasanTidakDapatDiajukan() !== null)
                    ->tooltip(fn (PengajuanProgramKerja $record): ?string => $record->alasanTidakDapatDiajukan())
                    ->action(function (PengajuanProgramKerja $record): void {
                        if (ViewPengajuanProgramKerja::tolakBilaMelebihiPagu($record)) {
                            return;
                        }

                        $diajukanKembali = $record->status === EnumStatusPengajuan::Revisi;

                        $record->update([
                            'status' => EnumStatusPengajuan::Diajukan,
                            'catatan_verifikasi' => null,
                        ]);

                        app(NotifikasiVerifikasi::class)->pengajuanDiajukan($record, $diajukanKembali);

                        Notification::make()->title('Pengajuan berhasil diajukan')->success()->send();
                    }),
                KembalikanPengajuanKeDrafAction::make(),
                UbahAlokasiPengajuanAction::make(),
                ActionGroup::make([
                    AuthorizedViewAction::make()->label('Lihat'),
                    AuthorizedEditAction::make()->label('Ubah'),
                    CaptchaDeleteAction::make(),
                ]),
            ])
            // Aksi massal hanya ajukan dan hapus, sehingga yang dapat dipilih hanyalah
            // pengajuan yang belum diajukan (Draf, Revisi) atau yang boleh dihapus.
            ->checkIfRecordIsSelectableUsing(function (PengajuanProgramKerja $record) use ($table): bool {
                $resource = $table->getLivewire()::getResource();

                return $resource::canDelete($record)
                    || (AjukanPengajuanBulkAction::belumDiajukan($record) && $resource::currentUserCanAbility('update'));
            })
            ->toolbarActions([
                BulkActionGroup::make([
                    AjukanPengajuanBulkAction::make(),
                    CaptchaDeleteBulkAction::make()
                        ->authorizeIndividualRecords(fn (PengajuanProgramKerja $record): bool => $table->getLivewire()::getResource()::canDelete($record)),
                ]),
            ]);
    }

    /**
     * Halaman pemanggil belum menentukan unit kerja yang ditampilkan.
     */
    protected static function menungguUnit(Table $table): bool
    {
        $livewire = $table->getLivewire();

        return method_exists($livewire, 'menungguPilihanUnit') && $livewire->menungguPilihanUnit();
    }
}
