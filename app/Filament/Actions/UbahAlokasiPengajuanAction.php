<?php

namespace App\Filament\Actions;

use App\Filament\Forms\Components\MoneyInput;
use App\Models\PengajuanProgramKerja;
use App\Services\PaguUnitKerja;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;

/**
 * Aksi mengubah alokasi anggaran (plotting) pengajuan yang sudah diterima, dipakai
 * bersama oleh tabel pengajuan dan header halaman detail.
 *
 * Dibutuhkan saat pimpinan mengubah pagu setelah pengajuan disetujui — mis. pagu
 * turun dari 100 jt menjadi 50 jt — sehingga total pengajuan yang diterima melampaui
 * pagu dan realisasi unit kerja terkunci. Unit kerja lalu menurunkan alokasi
 * pengajuannya tanpa perlu verifikasi ulang. Alokasi tidak boleh lebih kecil dari
 * anggaran yang sudah dipakai realisasinya.
 */
class UbahAlokasiPengajuanAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'ubahAlokasi';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Ubah Anggaran')
            ->icon('heroicon-o-banknotes')
            ->color('warning')
            ->modalHeading('Ubah Alokasi Anggaran')
            ->modalDescription(fn (PengajuanProgramKerja $record): string => static::keteranganPagu($record))
            ->modalSubmitActionLabel('Simpan Anggaran')
            // Resource diambil dari halaman aktif karena aksi ini dipakai bersama oleh
            // salinan Perencanaan yang permission-nya berbeda.
            ->visible(fn (PengajuanProgramKerja $record, Page $livewire): bool => $livewire::getResource()::currentUserCanAbility('update')
                && $record->alokasiDapatDiubah())
            ->fillForm(fn (PengajuanProgramKerja $record): array => [
                'alokasi_anggaran' => $record->alokasi_anggaran,
            ])
            ->schema(fn (PengajuanProgramKerja $record): array => [
                MoneyInput::make('alokasi_anggaran')
                    ->label('Pengajuan Anggaran')
                    ->required()
                    ->helperText(static::keteranganBatasBawah($record))
                    ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $terpakai = $record->anggaranTerpakaiRealisasi();

                        if ((float) $value < $terpakai) {
                            $fail('Alokasi anggaran tidak boleh kurang dari anggaran yang sudah dipakai realisasi ('.PaguUnitKerja::rupiah($terpakai).').');
                        }
                    }),
            ])
            ->action(function (array $data, PengajuanProgramKerja $record): void {
                $record->refresh();

                if (! $record->alokasiDapatDiubah()) {
                    Notification::make()
                        ->title('Alokasi anggaran tidak dapat diubah')
                        ->body('Pengajuan ini tidak lagi berstatus diterima atau tahun kerjanya sudah ditutup.')
                        ->danger()
                        ->send();

                    return;
                }

                $lama = $record->alokasi_anggaran;

                $record->update(['alokasi_anggaran' => $data['alokasi_anggaran']]);

                if ($record->wasChanged('alokasi_anggaran')) {
                    $record->catatPerubahan([
                        'alokasi_anggaran' => ['lama' => $lama, 'baru' => $record->alokasi_anggaran],
                    ], auth()->id());
                }

                $pagu = PaguUnitKerja::untukPengajuan($record);

                if ($pagu?->melebihi()) {
                    Notification::make()
                        ->title('Alokasi anggaran diperbarui')
                        ->body('Total pengajuan yang diterima masih melebihi pagu sebesar '.PaguUnitKerja::rupiah($pagu->kelebihan()).', sehingga realisasi belum bisa diajukan.')
                        ->warning()
                        ->send();

                    return;
                }

                Notification::make()->title('Alokasi anggaran diperbarui')->success()->send();
            });
    }

    /**
     * Ringkasan pagu unit kerja pengajuan ini beserta sisa yang bisa dipakai
     * pengajuan ini tanpa melampaui pagu.
     */
    protected static function keteranganPagu(PengajuanProgramKerja $record): string
    {
        $pagu = PaguUnitKerja::untukPengajuan($record);

        if ($pagu === null) {
            return 'Ubah plotting anggaran pengajuan yang sudah diterima.';
        }

        $lainnya = PaguUnitKerja::totalDisetujui($pagu->unitKerjaId, $pagu->tahunKerjaId, $record->getKey());
        $tersedia = $pagu->batas() - $lainnya;

        $keterangan = 'Pagu unit kerja '.PaguUnitKerja::rupiah($pagu->batas())
            .', pengajuan lain yang diterima '.PaguUnitKerja::rupiah($lainnya)
            .'. Agar realisasi bisa diajukan, alokasi pengajuan ini paling banyak '.PaguUnitKerja::rupiah(max(0.0, $tersedia)).'.';

        if ($tersedia < 0) {
            $keterangan .= ' Pengajuan lain yang diterima sudah melampaui pagu, sehingga alokasinya juga perlu disesuaikan.';
        }

        return $keterangan;
    }

    protected static function keteranganBatasBawah(PengajuanProgramKerja $record): string
    {
        $terpakai = $record->anggaranTerpakaiRealisasi();

        return $terpakai > 0
            ? 'Minimal '.PaguUnitKerja::rupiah($terpakai).', sesuai anggaran yang sudah dipakai realisasi.'
            : 'Belum ada anggaran yang dipakai realisasi.';
    }
}
