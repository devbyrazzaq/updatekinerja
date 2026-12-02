<?php

namespace App\Filament\Actions;

use App\Services\KonteksProgramKerja;
use App\Services\PaguUnitKerja;
use App\Services\ResetPengajuanMelebihiPagu;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/**
 * Mengembalikan ke draf seluruh pengajuan biro yang melampaui pagu atau belum punya
 * pagu, pada tahun kerja menu verifikasi yang sedang dibuka. Lihat
 * {@see ResetPengajuanMelebihiPagu} untuk aturannya.
 *
 * Keputusan verifikasi yang sudah ada ikut dikosongkan, jadi memakai captcha, bukan
 * sekadar konfirmasi.
 */
class ResetPengajuanMelebihiPaguAction extends Action
{
    use Concerns\HasArithmeticCaptcha;

    public static function getDefaultName(): ?string
    {
        return 'resetPengajuanMelebihiPagu';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Reset Pengajuan Melebihi Pagu');
        $this->icon(Heroicon::OutlinedArrowUturnLeft);
        $this->color('danger');
        // Resource diambil dari halaman aktif karena dipakai juga oleh salinan
        // Perencanaan yang slot tahun kerja dan permission-nya berbeda.
        $this->visible(fn (Page $livewire): bool => $livewire::getResource()::currentUserCanReset()
            && $this->tahunKerjaId($livewire) !== null);

        $this->modalIcon(Heroicon::OutlinedArrowUturnLeft);
        $this->modalIconColor('danger');
        $this->modalHeading('Reset Pengajuan Melebihi Pagu');
        $this->modalSubmitActionLabel('Ya, Reset');
        $this->modalCancelActionLabel('Batal');
        $this->setUpArithmeticCaptcha();
        $this->schema(fn (Page $livewire): array => [
            Text::make($this->ringkasan($livewire)),
            Textarea::make('catatan')
                ->label('Catatan')
                ->rows(3)
                ->helperText('Opsional. Tercatat pada riwayat dan notifikasi setiap pengajuan.'),
            ...$this->getCaptchaSchema(),
        ]);

        $this->action(function (array $data, Page $livewire): void {
            if (! $this->captchaAnswerIsValid($data)) {
                $this->notifyWrongCaptchaAnswer();

                $this->halt();
            }

            $tahunKerjaId = $this->tahunKerjaId($livewire);

            $hasil = $tahunKerjaId === null
                ? ['dikembalikan' => 0, 'dilewati' => 0, 'unit' => 0]
                : app(ResetPengajuanMelebihiPagu::class)->jalankan($tahunKerjaId, auth()->id(), filled($data['catatan'] ?? null) ? $data['catatan'] : null);

            if ($hasil['unit'] === 0) {
                Notification::make()
                    ->title('Tidak ada pengajuan yang perlu di-reset')
                    ->body('Seluruh biro sudah memiliki pagu dan pengajuannya masih di dalam pagu.')
                    ->warning()
                    ->send();

                return;
            }

            Notification::make()
                ->title($hasil['dikembalikan'].' pengajuan dikembalikan ke draf')
                ->body('Dari '.$hasil['unit'].' biro yang melebihi pagu atau belum memiliki pagu.'
                    .($hasil['dilewati'] > 0 ? ' '.$hasil['dilewati'].' pengajuan dilewati karena sudah dibuatkan realisasi.' : ''))
                ->success()
                ->send();
        });
    }

    protected function tahunKerjaId(Page $livewire): ?int
    {
        $tahunKerja = KonteksProgramKerja::tahunSlot($livewire::getResource()::slotTahunKerja());

        return $tahunKerja?->getKey();
    }

    /**
     * Penjelasan isi modal: apa yang terjadi, lalu biro mana saja yang terdampak.
     */
    protected function ringkasan(Page $livewire): string
    {
        $tahunKerjaId = $this->tahunKerjaId($livewire);
        $unit = $tahunKerjaId === null ? [] : app(ResetPengajuanMelebihiPagu::class)->pratinjau($tahunKerjaId);

        if ($unit === []) {
            return 'Tidak ada biro yang melebihi pagu atau belum memiliki pagu. Tidak ada pengajuan yang akan dikembalikan.';
        }

        $rincian = collect($unit)
            ->map(fn (array $item): string => $item['nama'].' ('.($item['pagu_belum_ditetapkan']
                ? 'pagu belum ditetapkan'
                : 'lebih '.PaguUnitKerja::rupiah($item['kelebihan'])).', '.$item['jumlah'].' pengajuan)')
            ->implode('; ');

        return 'Seluruh pengajuan yang menunggu verifikasi, diminta revisi, maupun sudah diterima dari biro berikut akan dikembalikan ke draf. Pengajuan yang ditolak tidak ikut, dan pengajuan yang sudah dibuatkan realisasi dilewati. '
            .count($unit).' biro: '.$rincian.'.';
    }

    protected function getCaptchaLabel(): string
    {
        return 'Konfirmasi Reset';
    }

    protected function getCaptchaHelperText(): string
    {
        return 'Ketik hasil operasi untuk mengembalikan pengajuan ke draf.';
    }
}
