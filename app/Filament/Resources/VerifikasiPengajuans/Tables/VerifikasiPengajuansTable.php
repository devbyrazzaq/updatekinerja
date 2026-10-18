<?php

namespace App\Filament\Resources\VerifikasiPengajuans\Tables;

use App\Enums\EnumHasilVerifikasi;
use App\Enums\EnumStatusPengajuan;
use App\Filament\Resources\Concerns\HasVerificationTableFilters;
use App\Filament\Resources\VerifikasiPengajuans\VerifikasiPengajuanResource;
use App\Models\PengajuanProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class VerifikasiPengajuansTable
{
    use HasVerificationTableFilters;

    /**
     * @param  class-string<VerifikasiPengajuanResource>  $resource  Menu pemanggil. Menentukan slot
     *                                                               tahun kerja yang disaring sekaligus permission verifikasi yang diperiksa,
     *                                                               karena grup Verifikasi Pengajuan dan Verifikasi Pengajuan Perencanaan
     *                                                               memakai tabel ini bersama-sama.
     */
    public static function configure(Table $table, string $resource = VerifikasiPengajuanResource::class): Table
    {
        return $table
            ->description('Tabel ini memuat pengajuan seluruh unit kerja. Untuk melihat pengajuan per unit kerja, gunakan filter Unit Kerja.')
            ->emptyStateHeading('Tidak ada pengajuan yang menunggu verifikasi')
            ->emptyStateDescription('Pengajuan program kerja yang diajukan akan tampil di sini.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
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
                TextColumn::make('unitKerja.name')
                    ->label('Unit Kerja')
                    ->searchable(),
                TextColumn::make('alokasi_anggaran')
                    ->label('Pengajuan Anggaran')
                    ->money('IDR')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Pengaju')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    // Di antrean verifikasi, pengajuan berstatus Diajukan berarti menunggu verifikasi.
                    ->formatStateUsing(fn (EnumStatusPengajuan $state): string => $state === EnumStatusPengajuan::Diajukan
                        ? 'Menunggu Verifikasi'
                        : $state->getLabel())
                    ->color(fn (EnumStatusPengajuan $state): string => $state === EnumStatusPengajuan::Diajukan
                        ? 'warning'
                        : $state->getColor()),
                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d F Y H:i')
                    ->sortable(),
            ])
            ->filters([
                static::unitKerjaFilter(),
                static::waktuPengajuanFilter(native: true),
            ])
            ->recordActions([
                Action::make('verifikasi')
                    ->label('Verifikasi')
                    ->icon('heroicon-o-check-badge')
                    ->color('primary')
                    ->visible(fn (PengajuanProgramKerja $record): bool => $resource::currentUserCanVerify() && $resource::isPendingAtStage($record))
                    ->schema(static::skemaVerifikasi())
                    ->action(function (array $data, PengajuanProgramKerja $record): void {
                        static::simpanVerifikasi($record, $data);

                        Notification::make()->title('Verifikasi tersimpan')->success()->send();
                    }),
                ActionGroup::make([
                    ViewAction::make()->label('Detail'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('verifikasiMassal')
                        ->label('Verifikasi Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('primary')
                        ->visible(fn (): bool => $resource::currentUserCanVerify())
                        ->modalHeading('Verifikasi Pengajuan Terpilih')
                        ->modalDescription('Hasil dan catatan yang sama diterapkan ke setiap pengajuan terpilih yang masih menunggu verifikasi. Pengajuan yang sudah diverifikasi dilewati.')
                        ->modalSubmitActionLabel('Simpan Verifikasi')
                        ->schema(static::skemaVerifikasi())
                        ->deselectRecordsAfterCompletion()
                        ->action(function (array $data, Collection $records) use ($resource): void {
                            $menunggu = $records->filter(fn (PengajuanProgramKerja $record): bool => $resource::isPendingAtStage($record));

                            $menunggu->each(fn (PengajuanProgramKerja $record) => static::simpanVerifikasi($record, $data));

                            $dilewati = $records->count() - $menunggu->count();

                            Notification::make()
                                ->title($menunggu->count().' pengajuan diverifikasi')
                                ->body($dilewati > 0 ? $dilewati.' pengajuan dilewati karena tidak lagi menunggu verifikasi.' : null)
                                ->color($menunggu->isEmpty() ? 'warning' : 'success')
                                ->icon($menunggu->isEmpty() ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                                ->send();
                        }),
                ])->label('Aksi Massal'),
            ]);
    }

    /**
     * Isian verifikasi: hasil beserta catatannya. Catatan wajib bila pengajuan tidak
     * disetujui, agar pengaju tahu apa yang perlu diperbaiki.
     *
     * @return array<int, Radio|RichEditor>
     */
    protected static function skemaVerifikasi(): array
    {
        return [
            Radio::make('hasil')
                ->label('Hasil Verifikasi')
                ->options([
                    EnumHasilVerifikasi::Setuju->value => EnumHasilVerifikasi::Setuju->getLabel(),
                    EnumHasilVerifikasi::Revisi->value => EnumHasilVerifikasi::Revisi->getLabel(),
                    EnumHasilVerifikasi::Tolak->value => EnumHasilVerifikasi::Tolak->getLabel(),
                ])
                ->required()
                ->live(),
            RichEditor::make('catatan')
                ->label('Catatan')
                ->required(fn (Get $get): bool => $get('hasil') !== EnumHasilVerifikasi::Setuju->value),
        ];
    }

    /**
     * Simpan hasil verifikasi satu pengajuan, catat lognya, dan kabari pengaju bila
     * diminta revisi.
     *
     * @param  array{hasil: string, catatan?: string|null}  $data
     */
    protected static function simpanVerifikasi(PengajuanProgramKerja $record, array $data): void
    {
        $hasil = EnumHasilVerifikasi::from($data['hasil']);

        $status = match ($hasil) {
            EnumHasilVerifikasi::Setuju => EnumStatusPengajuan::Diterima,
            EnumHasilVerifikasi::Revisi => EnumStatusPengajuan::Revisi,
            EnumHasilVerifikasi::Tolak => EnumStatusPengajuan::Ditolak,
        };

        $record->update([
            'status' => $status,
            'catatan_verifikasi' => $data['catatan'] ?? null,
            'verifikator_id' => auth()->id(),
            'diverifikasi_at' => now(),
        ]);

        $record->catatLog($status, auth()->id(), $data['catatan'] ?? null);

        if ($hasil === EnumHasilVerifikasi::Revisi) {
            app(NotifikasiVerifikasi::class)->pengajuanRevisi($record, $data['catatan'] ?? null);
        }
    }
}
