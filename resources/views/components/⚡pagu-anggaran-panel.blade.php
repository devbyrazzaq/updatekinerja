<?php

use App\Filament\Resources\PaguAnggarans\PaguAnggaranResource;
use App\Filament\Resources\PaguAnggarans\Tables\PaguAnggaransTable;
use App\Filament\Resources\PaguAnggarans\Widgets\PaguAnggaranOverview;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;

/**
 * Halaman Pagu Anggaran versi ringkas yang bisa disematkan di modal mana pun:
 * widget ringkasan anggaran di atas, tabel pagu per unit kerja di bawahnya.
 *
 * Tabel memakai konfigurasi yang sama dengan resource Pagu Anggaran, tetapi
 * penyaring dan pencariannya tidak diikat ke URL, sehingga tidak bertabrakan
 * dengan penyaring halaman yang membuka modal ini.
 */
new class extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return PaguAnggaransTable::configure(
            $table->query(PaguAnggaranResource::getEloquentQuery()),
        );
    }

    public function widget(): string
    {
        return PaguAnggaranOverview::class;
    }
};
?>

<div class="space-y-6">
    @livewire($this->widget(), key('pagu-anggaran-panel-overview'))

    {{ $this->table }}

    <x-filament-actions::modals />
</div>
