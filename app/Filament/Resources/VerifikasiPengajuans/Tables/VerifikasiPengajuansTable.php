<?php

namespace App\Filament\Resources\VerifikasiPengajuans\Tables;

use App\Enums\EnumHasilVerifikasi;
use App\Enums\EnumStatusPengajuan;
use App\Filament\Actions\BatalkanPersetujuanPengajuanAction;
use App\Filament\Actions\BatalkanPersetujuanPengajuanBulkAction;
use App\Filament\Resources\Concerns\HasVerificationTableFilters;
use App\Filament\Resources\VerifikasiPengajuans\VerifikasiPengajuanResource;
use App\Models\PengajuanProgramKerja;
use App\Services\Notifikasi\NotifikasiVerifikasi;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
                    // Aktivitas ditampilkan sebagai keterangan di bawah nama program
                    // kerjanya, dan ikut dicari lewat kolom yang sama.
                    ->description(fn (PengajuanProgramKerja $record): ?string => filled($record->aktifitas) ? $record->aktifitas : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                        ->whereHas('penawaranProgramKerja', fn (Builder $penawaran): Builder => $penawaran->where('name', 'like', "%{$search}%"))
                        ->orWhere('aktifitas', 'like', "%{$search}%")))
                    ->wrap(),
                TextColumn::make('unitKerja.name')
                    ->label('Unit Kerja')
                    ->description(fn (PengajuanProgramKerja $record): ?string => filled($record->user?->name) ? 'Diajukan oleh '.$record->user->name : null)
                    ->searchable(),
                TextColumn::make('alokasi_anggaran')
                    ->label('Pengajuan Anggaran')
                    ->money('IDR')
                    ->sortable(),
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
            ])
            // Form penyaring ditampilkan halaman di section tersendiri di bawah widget
            // (lihat ListVerifikasiPengajuans::content()), bukan di dalam tabel.
            ->filtersLayout(FiltersLayout::Hidden)
            ->filtersFormColumns(1)
            ->deferFilters(false)
            ->recordActions([
                Action::make('verifikasi')
                    ->label('Verifikasi')
                    ->icon('heroicon-o-check-badge')
                    ->color('primary')
                    ->visible(fn (PengajuanProgramKerja $record): bool => $resource::currentUserCanVerify() && $resource::isPendingAtStage($record))
                    ->disabled(fn (PengajuanProgramKerja $record): bool => $record->alasanVerifikasiTerkunciPagu() !== null)
                    ->tooltip(fn (PengajuanProgramKerja $record): ?string => $record->alasanVerifikasiTerkunciPagu())
                    ->schema(static::skemaVerifikasi())
                    ->action(function (array $data, PengajuanProgramKerja $record): void {
                        static::simpanVerifikasi($record, $data);

                        Notification::make()->title('Verifikasi tersimpan')->success()->send();
                    }),
                BatalkanPersetujuanPengajuanAction::make(),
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
                        // Hanya di tab "Perlu Diverifikasi": tab lain berisi pengajuan yang
                        // sudah diputuskan sehingga tidak ada lagi yang bisa diverifikasi.
                        ->visible(fn (Page $livewire): bool => ($livewire->activeTab ?? 'perlu') === 'perlu'
                            && $resource::currentUserCanVerify())
                        ->modalHeading('Verifikasi Pengajuan Terpilih')
                        ->modalDescription('Hasil dan catatan yang sama diterapkan ke setiap pengajuan terpilih yang masih menunggu verifikasi. Pengajuan yang sudah diverifikasi, belum memiliki pagu, atau melebihi sisa pagu dilewati.')
                        ->modalSubmitActionLabel('Simpan Verifikasi')
                        ->schema(static::skemaVerifikasi())
                        ->deselectRecordsAfterCompletion()
                        ->action(function (array $data, Collection $records) use ($resource): void {
                            $menunggu = $records->filter(fn (PengajuanProgramKerja $record): bool => $resource::isPendingAtStage($record));

                            // Pagu diperiksa satu per satu tepat sebelum disimpan, karena
                            // pengajuan yang baru diterima ikut mengurangi sisa pagu
                            // pengajuan berikutnya pada unit kerja yang sama.
                            $diverifikasi = $menunggu->filter(function (PengajuanProgramKerja $record) use ($data): bool {
                                if ($record->alasanVerifikasiTerkunciPagu() !== null) {
                                    return false;
                                }

                                static::simpanVerifikasi($record, $data);

                                return true;
                            });

                            $tidakMenunggu = $records->count() - $menunggu->count();
                            $terkunciPagu = $menunggu->count() - $diverifikasi->count();

                            $keterangan = array_filter([
                                $tidakMenunggu > 0 ? $tidakMenunggu.' pengajuan dilewati karena tidak lagi menunggu verifikasi.' : null,
                                $terkunciPagu > 0 ? $terkunciPagu.' pengajuan dilewati karena pagu belum ditetapkan atau melebihi sisa pagu.' : null,
                            ]);

                            Notification::make()
                                ->title($diverifikasi->count().' pengajuan diverifikasi')
                                ->body($keterangan !== [] ? implode(' ', $keterangan) : null)
                                ->color($diverifikasi->isEmpty() ? 'warning' : 'success')
                                ->icon($diverifikasi->isEmpty() ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                                ->send();
                        }),
                    BatalkanPersetujuanPengajuanBulkAction::make(),
                ])->label('Aksi Massal'),
            ]);
    }

    /**
     * Isian verifikasi: hasil beserta catatannya. Catatan wajib bila pengajuan tidak
     * disetujui, agar pengaju tahu apa yang perlu diperbaiki.
     *
     * @return array<int, ToggleButtons|RichEditor>
     */
    protected static function skemaVerifikasi(): array
    {
        $hasil = collect(EnumHasilVerifikasi::cases());

        return [
            // Opsi ditulis sebagai string (bukan kelas enum) agar state-nya tetap nilai
            // string yang dibaca simpanVerifikasi() dan aturan wajib catatan.
            ToggleButtons::make('hasil')
                ->label('Hasil Verifikasi')
                ->options($hasil->mapWithKeys(fn (EnumHasilVerifikasi $case): array => [$case->value => $case->getLabel()])->all())
                ->colors($hasil->mapWithKeys(fn (EnumHasilVerifikasi $case): array => [$case->value => $case->getColor()])->all())
                ->icons($hasil->mapWithKeys(fn (EnumHasilVerifikasi $case): array => [$case->value => $case->getIcon()])->all())
                ->columns(3)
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
