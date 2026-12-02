<?php

namespace App\Filament\Resources\PengajuanProgramKerjas\Pages;

use App\Enums\EnumStatusPengajuan;
use App\Exports\PengajuanProgramKerjasExport;
use App\Filament\Actions\AuthorizedCreateAction;
use App\Filament\Actions\ExcelExportAction;
use App\Filament\Actions\PdfReportAction;
use App\Filament\Resources\Concerns\MenampilkanSatuUnitKerja;
use App\Filament\Resources\PengajuanProgramKerjas\PengajuanProgramKerjaResource;
use App\Filament\Resources\PengajuanProgramKerjas\Widgets\PengajuanProgramKerjaOverview;
use App\Models\UnitKerja;
use App\Services\KonteksProgramKerja;
use App\Services\PaguUnitKerja;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListPengajuanProgramKerjas extends ListRecords
{
    use MenampilkanSatuUnitKerja;

    protected static string $resource = PengajuanProgramKerjaResource::class;

    /**
     * Kedudukan pagu unit kerja yang tampil, dihitung sekali per request.
     *
     * @var array<int, PaguUnitKerja>|null
     */
    protected ?array $paguUnitTampil = null;

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Data Pengajuan Program Kerja';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->subjudulSatuUnit('Pengajuan program kerja', 'pengajuan program kerja');
    }

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                ExcelExportAction::make()
                    ->exporter(PengajuanProgramKerjasExport::class)
                    ->permission(static::getResource()::getPermissionName('export')),
                PdfReportAction::make()
                    ->reporter(PengajuanProgramKerjasExport::class)
                    ->permission(static::getResource()::getPermissionName('report')),
            ])
                ->label('Ekspor')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
            AuthorizedCreateAction::make()->label('Tambah Pengajuan Program Kerja'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->penyaringSatuUnitSection('pengajuan program kerja', 'Monitoring Pengajuan'),
                View::make('filament.resources.pengajuan-program-kerjas.peringatan-pagu')
                    ->viewData(fn (): array => [
                        'judul' => 'Anggaran pengajuan melebihi pagu',
                        'deskripsi' => $this->deskripsiMelebihiPagu(),
                        'warna' => 'danger',
                        'icon' => 'heroicon-o-exclamation-triangle',
                        'unit' => $this->daftarUnit(fn (PaguUnitKerja $pagu): bool => $pagu->rencanaMelebihi()),
                    ])
                    ->visible(fn (): bool => $this->adaUnit(fn (PaguUnitKerja $pagu): bool => $pagu->rencanaMelebihi())),
                View::make('filament.resources.pengajuan-program-kerjas.peringatan-pagu')
                    ->viewData(fn (): array => [
                        'judul' => 'Pagu belum ditetapkan',
                        'deskripsi' => 'Pagu '.$this->sebutanUnit().' untuk '.$this->namaTahunKerja()
                            .' masih Rp 0. Pengajuan tetap dapat disimpan sebagai draf, tetapi belum dapat diajukan sampai pagu ditetapkan.',
                        'warna' => 'warning',
                        'icon' => 'heroicon-o-banknotes',
                        'unit' => $this->daftarUnit(fn (PaguUnitKerja $pagu): bool => $pagu->belumDitetapkan()),
                    ])
                    ->visible(fn (): bool => $this->adaUnit(fn (PaguUnitKerja $pagu): bool => $pagu->belumDitetapkan())),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    /**
     * @return array<int, class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            PengajuanProgramKerjaOverview::class,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'unitKerjaId' => $this->unitKerjaTampilId(),
            'permissionLingkup' => static::getResource()::getPermissionName('view_any'),
        ];
    }

    protected function permissionLingkupUnit(): string
    {
        return static::getResource()::getPermissionName('view_any');
    }

    /**
     * Sebutan unit kerja di kalimat peringatan: "unit kerja Anda" bagi pemilik biro,
     * atau nama unitnya bagi pengguna yang sedang meninjau unit lain.
     */
    protected function sebutanUnit(): string
    {
        return $this->bolehMemilihUnit()
            ? ($this->namaUnitTampil() ?? 'unit kerja ini')
            : 'unit kerja Anda';
    }

    /**
     * Penjelasan kartu "melebihi pagu". Kalimat tentang realisasi hanya ditambahkan
     * bila pengajuan yang sudah diterima pun telah melampaui pagu.
     */
    protected function deskripsiMelebihiPagu(): string
    {
        $deskripsi = 'Total pengajuan '.$this->sebutanUnit().' pada '.$this->namaTahunKerja()
            .', termasuk draf, melebihi pagu anggaran. Pengajuan yang melampaui sisa pagu tidak dapat diajukan dan hanya dapat disimpan sebagai draf. Turunkan nominal pengajuan atau ajukan kenaikan pagu.';

        if ($this->adaUnit(fn (PaguUnitKerja $pagu): bool => $pagu->melebihi())) {
            $deskripsi .= ' Pengajuan yang sudah diterima pun melampaui pagu, sehingga realisasi baru tertahan sampai alokasinya disesuaikan lewat aksi Ubah Anggaran.';
        }

        return $deskripsi;
    }

    protected function namaTahunKerja(): string
    {
        return KonteksProgramKerja::tahunSlot(static::getResource()::slotTahunKerja())?->name ?? 'tahun kerja ini';
    }

    /**
     * Kedudukan pagu unit kerja yang tampil bila punya pengajuan (selain ditolak)
     * pada tahun kerja menu ini.
     *
     * @return array<int, PaguUnitKerja>
     */
    protected function paguUnitTampil(): array
    {
        if ($this->paguUnitTampil !== null) {
            return $this->paguUnitTampil;
        }

        $tahunKerjaId = KonteksProgramKerja::tahunSlot(static::getResource()::slotTahunKerja())?->getKey();

        if ($tahunKerjaId === null || $this->unitKerjaTampilId() === null) {
            return $this->paguUnitTampil = [];
        }

        return $this->paguUnitTampil = static::getResource()::getEloquentQuery()
            ->where('status', '!=', EnumStatusPengajuan::Ditolak->value)
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query->where('tahun_kerja_id', $tahunKerjaId))
            ->where('unit_kerja_id', $this->unitKerjaTampilId())
            ->distinct()
            ->pluck('unit_kerja_id')
            ->mapWithKeys(fn (mixed $unitKerjaId): array => [(int) $unitKerjaId => PaguUnitKerja::hitung((int) $unitKerjaId, (int) $tahunKerjaId)])
            ->all();
    }

    /**
     * @param  Closure(PaguUnitKerja): bool  $kriteria
     */
    protected function adaUnit(Closure $kriteria): bool
    {
        return collect($this->paguUnitTampil())->contains($kriteria);
    }

    /**
     * Unit kerja yang memenuhi kriteria beserta angka pagunya, untuk kartu peringatan.
     *
     * @param  Closure(PaguUnitKerja): bool  $kriteria
     * @return array<int, array{nama: string, total: float, batas: float, kelebihan: float}>
     */
    protected function daftarUnit(Closure $kriteria): array
    {
        $pagu = collect($this->paguUnitTampil())->filter($kriteria);
        $nama = UnitKerja::query()->whereKey($pagu->keys())->pluck('name', 'id');

        return $pagu
            ->map(fn (PaguUnitKerja $item, int $unitKerjaId): array => [
                'nama' => $nama[$unitKerjaId] ?? 'Unit kerja',
                'total' => $item->rencana(),
                'batas' => $item->batas(),
                'kelebihan' => $item->kelebihanRencana(),
            ])
            ->sortBy('nama')
            ->values()
            ->all();
    }
}
