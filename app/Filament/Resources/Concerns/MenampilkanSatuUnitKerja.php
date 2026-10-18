<?php

namespace App\Filament\Resources\Concerns;

use App\Models\UnitKerja;
use App\Services\PermissionRegistrar;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Halaman yang khusus menampilkan data satu unit kerja (satu biro).
 *
 * Pengguna unit selalu melihat unit kerja aktifnya sendiri — tanpa penyaring, karena
 * memang tidak ada yang perlu dipilih. Pengguna berakses seluruh unit pada menu itu
 * (mis. Super Admin) tidak punya satu biro tetap, sehingga panel "Tampilkan Data"
 * hanya muncul untuk mereka dan datanya baru tampil setelah satu unit dipilih.
 * Pemantauan lintas unit sekaligus tersedia di menu Monitoring.
 *
 * Tabel menyaring datanya lewat {@see batasiKeUnitTampil()}, dan widget menerima
 * {@see unitKerjaTampilId()} sebagai unit kerjanya — null berarti masih menunggu
 * pilihan unit.
 */
trait MenampilkanSatuUnitKerja
{
    /**
     * Unit kerja yang dipilih pengguna berakses seluruh unit. Pengguna lain selalu
     * melihat unit kerja aktifnya sendiri dan tidak memakai properti ini.
     */
    public ?int $unitKerjaId = null;

    /**
     * Unit kerja yang bisa dipilih, dihitung sekali per request.
     *
     * @var array<int, string>|null
     */
    protected ?array $opsiUnitKerjaSatuBiro = null;

    /**
     * Permission menu ini, dasar penilaian apakah akses seluruh unit pengguna
     * berlaku di sini (lihat User::canViewAllUnitData()).
     */
    abstract protected function permissionLingkupUnit(): string;

    /**
     * Pengguna berakses seluruh unit pada menu ini. Hanya mereka yang melihat panel
     * "Tampilkan Data" dan wajib memilih unit lebih dulu.
     */
    public function bolehMemilihUnit(): bool
    {
        return auth()->user()?->canViewAllUnitData($this->permissionLingkupUnit()) ?? false;
    }

    /**
     * Unit kerja yang datanya tampil: pilihan pada halaman bagi pengguna berakses
     * seluruh unit, atau unit kerja aktif pengguna. Null berarti belum ada unit
     * yang bisa ditampilkan.
     */
    public function unitKerjaTampilId(): ?int
    {
        if ($this->bolehMemilihUnit()) {
            return $this->unitKerjaId !== null && array_key_exists($this->unitKerjaId, $this->opsiUnitKerja())
                ? $this->unitKerjaId
                : null;
        }

        $unitIds = PermissionRegistrar::permittedUnitIds(auth()->user());

        return $unitIds->count() === 1 ? (int) $unitIds->first() : null;
    }

    public function menungguPilihanUnit(): bool
    {
        return $this->unitKerjaTampilId() === null;
    }

    public function namaUnitTampil(): ?string
    {
        $unitKerjaId = $this->unitKerjaTampilId();

        return $unitKerjaId === null ? null : UnitKerja::query()->whereKey($unitKerjaId)->value('name');
    }

    /**
     * Batasi kueri tabel ke unit kerja yang tampil; tanpa unit, tidak ada yang tampil.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  string|null  $relasi  Relasi pemilik kolom `unit_kerja_id`, bila bukan model tabel itu sendiri.
     */
    public function batasiKeUnitTampil(Builder $query, ?string $relasi = null): void
    {
        $unitKerjaId = $this->unitKerjaTampilId();

        if ($unitKerjaId === null) {
            $query->whereRaw('0 = 1');

            return;
        }

        $relasi === null
            ? $query->where('unit_kerja_id', $unitKerjaId)
            : $query->whereHas($relasi, fn (Builder $pemilik): Builder => $pemilik->where('unit_kerja_id', $unitKerjaId));
    }

    /**
     * Panel pemilihan unit, hanya untuk pengguna berakses seluruh unit.
     *
     * @param  string  $dataMenu  Sebutan data menu ini, mis. "pengajuan program kerja".
     * @param  string|null  $menuLintasUnit  Menu tempat data seluruh unit dipantau sekaligus.
     */
    protected function penyaringSatuUnitSection(string $dataMenu, ?string $menuLintasUnit = null): Section
    {
        return Section::make('Tampilkan Data')
            ->description('Menu ini menampilkan '.$dataMenu.' satu unit kerja. Pilih unit kerja yang ingin dilihat'
                .($menuLintasUnit !== null ? '; data seluruh unit sekaligus tersedia di menu '.$menuLintasUnit : '').'.')
            ->icon(Heroicon::OutlinedFunnel)
            ->visible(fn (): bool => $this->bolehMemilihUnit())
            ->schema([
                Select::make('unitKerjaId')
                    ->label('Unit Kerja')
                    ->placeholder('Pilih unit kerja')
                    ->options(fn (): array => $this->opsiUnitKerja())
                    ->searchable()
                    ->native(false)
                    ->live(),
            ]);
    }

    /**
     * Subjudul halaman: nama unit yang tampil, atau ajakan memilih unit.
     *
     * @param  string  $awalan  Mis. "Pengajuan program kerja" — disambung nama unit.
     */
    protected function subjudulSatuUnit(string $awalan, string $dataMenu): string
    {
        $namaUnit = $this->namaUnitTampil();

        if ($namaUnit !== null) {
            return $awalan.' '.$namaUnit.'.';
        }

        return $this->bolehMemilihUnit()
            ? 'Pilih unit kerja untuk menampilkan '.$dataMenu.'.'
            : 'Akun Anda belum terhubung ke unit kerja mana pun.';
    }

    /**
     * @return array<int, string>
     */
    protected function opsiUnitKerja(): array
    {
        return $this->opsiUnitKerjaSatuBiro ??= UnitKerja::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
