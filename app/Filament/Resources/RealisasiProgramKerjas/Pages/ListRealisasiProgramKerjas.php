<?php

namespace App\Filament\Resources\RealisasiProgramKerjas\Pages;

use App\Exports\RealisasiProgramKerjasExport;
use App\Filament\Actions\AuthorizedCreateAction;
use App\Filament\Actions\ExcelExportAction;
use App\Filament\Actions\PdfReportAction;
use App\Filament\Resources\Concerns\MenampilkanSatuUnitKerja;
use App\Filament\Resources\RealisasiProgramKerjas\RealisasiProgramKerjaResource;
use App\Filament\Resources\RealisasiProgramKerjas\Widgets\PenggunaanAnggaranChart;
use App\Filament\Resources\RealisasiProgramKerjas\Widgets\RealisasiProgramKerjaOverview;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;

class ListRealisasiProgramKerjas extends ListRecords
{
    use MenampilkanSatuUnitKerja;

    protected static string $resource = RealisasiProgramKerjaResource::class;

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Data Realisasi Program Kerja';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->subjudulSatuUnit('Realisasi program kerja', 'realisasi program kerja');
    }

    /**
     * @return array<int, mixed>
     */
    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                ExcelExportAction::make()->exporter(RealisasiProgramKerjasExport::class)->permission('export_realisasi_program_kerja'),
                PdfReportAction::make()->reporter(RealisasiProgramKerjasExport::class)->permission('report_realisasi_program_kerja'),
            ])
                ->label('Ekspor')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
            AuthorizedCreateAction::make()->label('Tambah Realisasi Program Kerja'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->penyaringSatuUnitSection('realisasi program kerja', 'Monitoring Realisasi'),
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
            RealisasiProgramKerjaOverview::class,
            PenggunaanAnggaranChart::class,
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
}
