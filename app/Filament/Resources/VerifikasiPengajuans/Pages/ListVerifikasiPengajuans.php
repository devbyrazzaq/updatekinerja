<?php

namespace App\Filament\Resources\VerifikasiPengajuans\Pages;

use App\Filament\Actions\LihatPaguAnggaranAction;
use App\Filament\Actions\ResetPengajuanMelebihiPaguAction;
use App\Filament\Resources\Concerns\HasVerificationStageTabs;
use App\Filament\Resources\VerifikasiPengajuans\VerifikasiPengajuanResource;
use App\Filament\Resources\VerifikasiPengajuans\Widgets\VerifikasiPengajuanOverview;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListVerifikasiPengajuans extends ListRecords
{
    use ExposesTableToWidgets;
    use HasVerificationStageTabs {
        getTabs as getVerificationStageTabs;
    }

    protected static string $resource = VerifikasiPengajuanResource::class;

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return 'Verifikasi Pengajuan';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Pengajuan program kerja yang menunggu verifikasi tahap 1.';
    }

    /**
     * Tab tahap verifikasi ditambah "Rancangan Biro": draf pengajuan seluruh biro yang
     * belum diajukan, hanya untuk dipantau.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        /** @var class-string<VerifikasiPengajuanResource> $resource */
        $resource = static::getResource();

        return [
            ...$this->getVerificationStageTabs(),
            'rancangan' => Tab::make('Rancangan Biro')
                ->icon('heroicon-o-pencil-square')
                ->badgeColor('gray')
                ->badge(fn (): int => $this->hitungBadgeTab($resource::draftStageQuery()))
                ->modifyQueryUsing(fn (Builder $query): Builder => $resource::applyDraftScope($query)),
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            LihatPaguAnggaranAction::make(),
            ResetPengajuanMelebihiPaguAction::make(),
        ];
    }

    /**
     * Penyaring tabel dipindah ke section tepat di bawah widget, di atas tab. Isinya
     * tetap form penyaring milik tabel, sehingga widget ringkasan ikut menyesuaikan.
     */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Penyaring')
                    ->description('Secara bawaan pengajuan seluruh biro ditampilkan. Pilih unit kerja untuk menampilkan pengajuan satu biro; ringkasan di atas ikut menyesuaikan.')
                    ->icon(Heroicon::OutlinedFunnel)
                    ->compact()
                    ->headerActions([
                        Action::make('aturUlangPenyaring')
                            ->label('Atur Ulang')
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->color('gray')
                            ->link()
                            ->action(fn (): mixed => $this->resetTableFiltersForm()),
                    ])
                    ->schema([
                        EmbeddedSchema::make('tableFiltersForm'),
                    ]),
                $this->getTabsContentComponent(),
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
            VerifikasiPengajuanOverview::class,
        ];
    }
}
