<?php

namespace App\Filament\Actions;

use App\Filament\Resources\PaguAnggarans\PaguAnggaranResource;
use App\Models\TahunKerja;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

/**
 * Membuka halaman Pagu Anggaran (widget ringkasan + tabel pagu per unit kerja) di
 * slide-over, supaya pagu bisa dipantau tanpa meninggalkan halaman yang sedang
 * dibuka. Hanya tampil bagi pengguna yang boleh melihat Pagu Anggaran.
 */
class LihatPaguAnggaranAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'lihatPaguAnggaran';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Pagu Anggaran');
        $this->icon(Heroicon::OutlinedCurrencyDollar);
        $this->color('gray');
        $this->visible(fn (): bool => PaguAnggaranResource::canViewAny());

        $this->slideOver();
        $this->modalWidth(Width::FiveExtraLarge);
        $this->modalAutofocus(false);
        $this->modalIcon(Heroicon::OutlinedCurrencyDollar);
        $this->modalHeading(fn (): string => ($tahunKerja = TahunKerja::berjalan()) instanceof TahunKerja
            ? "Data Pagu Anggaran {$tahunKerja->name}"
            : 'Data Pagu Anggaran');
        $this->modalDescription('Pagu anggaran tiap unit kerja beserta pengajuan yang disetujui dan penggunaannya.');
        $this->modalContent(fn (): View => view('filament.actions.pagu-anggaran'));
        $this->modalSubmitAction(false);
        $this->modalCancelActionLabel('Tutup');
    }
}
