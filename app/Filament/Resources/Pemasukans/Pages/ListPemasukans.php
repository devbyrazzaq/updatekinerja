<?php

namespace App\Filament\Resources\Pemasukans\Pages;

use App\Exports\PemasukansExport;
use App\Filament\Actions\AuthorizedCreateAction;
use App\Filament\Actions\ExcelExportAction;
use App\Filament\Actions\PdfReportAction;
use App\Filament\Resources\Concerns\HasUnitKerjaPageFilter;
use App\Filament\Resources\Pemasukans\PemasukanResource;
use App\Filament\Resources\Pemasukans\Widgets\PemasukanHarianChart;
use App\Filament\Resources\Pemasukans\Widgets\PemasukanOverview;
use App\Models\TahunKerja;
use App\Services\KonteksProgramKerja;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;

class ListPemasukans extends ListRecords
{
    use HasUnitKerjaPageFilter;

    protected static string $resource = PemasukanResource::class;

    /**
     * Tahun kerja yang dipilih untuk penyaringan tampilan, bawaannya tahun kerja yang
     * sedang berjalan. Null berarti pemasukan seluruh tahun kerja ditampilkan.
     */
    public ?int $tahunKerjaId = null;

    public function mount(): void
    {
        parent::mount();

        $this->unitKerjaId ??= $this->unitKerjaBawaan();
        $this->tahunKerjaId ??= KonteksProgramKerja::tahunBerjalan()?->getKey();
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Data Pemasukan Unit';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Catatan pemasukan/pendapatan dari masing-masing unit kerja beserta program kerja sumbernya.';
    }

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                ExcelExportAction::make()->exporter(PemasukansExport::class)->permission('export_pemasukan'),
                PdfReportAction::make()->reporter(PemasukansExport::class)->permission('report_pemasukan'),
            ])
                ->label('Ekspor')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
            AuthorizedCreateAction::make()->label('Tambah Pemasukan'),
        ];
    }

    /**
     * Urutan tampilan: penyaring di paling atas, ringkasan yang mengikuti penyaring,
     * lalu tabel. Ringkasan sengaja tidak dipasang sebagai header widget agar tidak
     * mendahului penyaring yang menentukan angkanya.
     */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->penyaringUnitKerjaSection([
                    Select::make('tahunKerjaId')
                        ->label('Tahun Kerja')
                        ->placeholder('Semua Tahun Kerja')
                        ->options(fn (): array => TahunKerja::query()->orderByDesc('tahun')->pluck('name', 'id')->all())
                        ->searchable()
                        ->native(false)
                        ->live(),
                ])->description('Pilih tahun kerja dan unit kerja untuk menyaring data yang tampil. Kosongkan untuk menampilkan seluruhnya.'),
                ...$this->getWidgetsSchemaComponents($this->ringkasanWidgets()),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'unitKerjaId' => $this->unitKerjaId,
            'tahunKerjaId' => $this->tahunKerjaId,
            'permissionLingkup' => static::getResource()::getPermissionName('view_any'),
        ];
    }

    /**
     * Ringkasan yang dirender di antara penyaring dan tabel.
     *
     * @return array<int, class-string>
     */
    protected function ringkasanWidgets(): array
    {
        return [
            PemasukanOverview::class,
            PemasukanHarianChart::class,
        ];
    }
}
