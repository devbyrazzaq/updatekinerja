<?php

namespace App\Filament\Resources\Concerns;

use App\Models\UnitKerja;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Penyaring bersama seluruh menu Verifikasi: unit kerja pengaju dan rentang waktu
 * pengajuan. Dipakai bersama karena setiap tahap verifikasi menampilkan antrian yang
 * sama-sama perlu dipersempit per unit kerja dan per periode pengajuan, walau
 * modelnya berbeda (Pengajuan menyimpan `unit_kerja_id` langsung, Realisasi
 * mewarisinya dari pengajuan induk).
 */
trait HasVerificationTableFilters
{
    /**
     * Penyaring unit kerja pengaju.
     *
     * @param  string|null  $relationship  Jalur relasi menuju model pemilik
     *                                     `unit_kerja_id`, mis. 'pengajuanProgramKerja'.
     *                                     Null bila kolomnya ada pada model itu sendiri.
     */
    protected static function unitKerjaFilter(?string $relationship = null): SelectFilter
    {
        return SelectFilter::make('unit_kerja_id')
            ->label('Unit Kerja')
            ->placeholder('Semua Unit Kerja')
            ->options(fn (): array => UnitKerja::query()->orderBy('name')->pluck('name', 'id')->all())
            ->searchable()
            ->query(function (Builder $query, array $data) use ($relationship): Builder {
                $unitKerjaId = $data['value'] ?? null;

                if (blank($unitKerjaId)) {
                    return $query;
                }

                if ($relationship === null) {
                    return $query->where('unit_kerja_id', $unitKerjaId);
                }

                return $query->whereHas(
                    $relationship,
                    fn (Builder $query): Builder => $query->where('unit_kerja_id', $unitKerjaId),
                );
            });
    }

    /**
     * Penyaring rentang waktu pengajuan: dari tanggal sampai dengan tanggal, keduanya
     * inklusif dan boleh diisi salah satu saja.
     *
     * Filter dikenali lewat namanya, sehingga satu tabel yang memasang lebih dari satu
     * penyaring rentang waktu (mis. waktu pencatatan dan periode pelaksanaan) wajib
     * memberi `$name` berbeda pada yang kedua — kalau tidak, yang belakangan menimpa
     * yang lebih dulu.
     *
     * @param  bool  $native  Pakai pemilih tanggal bawaan peramban alih-alih kalender Filament.
     */
    protected static function waktuPengajuanFilter(string $column = 'created_at', string $label = 'Waktu Pengajuan', string $name = 'waktu_pengajuan', bool $native = false): Filter
    {
        return Filter::make($name)
            ->label($label)
            ->schema([
                DatePicker::make('dari')
                    ->label('Dari Tanggal')
                    ->native($native)
                    ->maxDate(fn (Get $get): mixed => $get('sampai')),
                DatePicker::make('sampai')
                    ->label('Sampai Dengan')
                    ->native($native)
                    ->minDate(fn (Get $get): mixed => $get('dari')),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when(
                    $data['dari'] ?? null,
                    fn (Builder $query, string $tanggal): Builder => $query->whereDate($column, '>=', $tanggal),
                )
                ->when(
                    $data['sampai'] ?? null,
                    fn (Builder $query, string $tanggal): Builder => $query->whereDate($column, '<=', $tanggal),
                ))
            ->indicateUsing(function (array $data) use ($label): array {
                $indicators = [];

                if (filled($data['dari'] ?? null)) {
                    $indicators[] = Indicator::make($label.' dari '.static::formatTanggalIndikator($data['dari']))
                        ->removeField('dari');
                }

                if (filled($data['sampai'] ?? null)) {
                    $indicators[] = Indicator::make($label.' sampai '.static::formatTanggalIndikator($data['sampai']))
                        ->removeField('sampai');
                }

                return $indicators;
            });
    }

    protected static function formatTanggalIndikator(string $tanggal): string
    {
        return Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
    }
}
