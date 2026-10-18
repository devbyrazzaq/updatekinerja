<?php

namespace App\Filament\Pages;

use App\Enums\EnumStatusPagu;
use App\Enums\EnumStatusPengajuan;
use App\Filament\Pages\Concerns\HasFilterAboveWidgets;
use App\Filament\Pages\Concerns\HasPageAuthorization;
use App\Filament\Pages\Widgets\MonitoringPengajuanOverview;
use App\Filament\Resources\PengajuanProgramKerjas\Schemas\PengajuanProgramKerjaInfolist;
use App\Models\PengajuanProgramKerja;
use App\Models\TahunKerja;
use App\Models\UnitKerja;
use App\Services\KonteksProgramKerja;
use App\Services\PaguUnitKerja;
use App\Services\PermissionRegistrar;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pemantauan pengajuan program kerja seluruh unit kerja pada satu tahun kerja.
 *
 * Menu Pengajuan Program Kerja khusus satu biro — tiap unit kerja hanya melihat
 * pengajuannya sendiri. Halaman inilah tempat pengajuan lintas unit dibaca
 * sekaligus: berapa anggaran yang diusulkan tiap unit, kedudukannya terhadap pagu,
 * dan sampai mana verifikasinya. Halaman ini hanya membaca; mengubah pengajuan
 * tetap lewat menu Pengajuan Program Kerja.
 *
 * Cakupan datanya mengikuti pembatasan data pengguna: pemegang akses seluruh unit
 * melihat semua unit, pengguna lain hanya unit kerja yang menjadi wewenangnya.
 *
 * @property-read Schema $form
 */
class MonitoringPengajuan extends Page implements HasTable
{
    use HasFilterAboveWidgets;
    use HasPageAuthorization;
    use InteractsWithTable;

    protected string $view = 'filament.pages.monitoring-pengajuan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $navigationLabel = 'Monitoring Pengajuan';

    protected static ?string $title = 'Monitoring Pengajuan Program Kerja';

    protected static ?string $slug = 'monitoring-pengajuan';

    protected static ?int $navigationSort = 5;

    /**
     * Metadata untuk form Role & Hak Akses (dibaca PermissionRegistrar).
     *
     * @var array<string, mixed>
     */
    public static array $permissions = [
        'heading' => 'Monitoring Pengajuan',
        'description' => 'Hak akses untuk memantau pengajuan program kerja dari seluruh unit kerja beserta kedudukannya terhadap pagu.',
        'permission_descriptions' => [
            'view_page_monitoring_pengajuan' => 'Membuka pemantauan pengajuan program kerja lintas unit kerja dan membaca rincian tiap pengajuan.',
        ],
    ];

    /**
     * Penyaring tampilan halaman.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Tahun kerja yang dipantau. Bawaannya tahun kerja berjalan.
     */
    public ?int $tahunKerjaId = null;

    /**
     * Unit kerja yang dipantau. Null berarti seluruh unit yang boleh diakses.
     */
    public ?int $unitKerjaId = null;

    /**
     * Kedudukan pagu per unit & tahun kerja, dihitung sekali per request untuk
     * kolom Status Pagu.
     *
     * @var array<string, PaguUnitKerja>
     */
    protected array $paguPerUnit = [];

    /**
     * @var array<int, string>|null
     */
    protected ?array $unitKerjaOptions = null;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return 'Monitoring';
    }

    public function mount(): void
    {
        $this->tahunKerjaId = KonteksProgramKerja::tahunBerjalan()?->getKey()
            ?? TahunKerja::query()->orderByDesc('start_datetime')->value('id');

        $this->form->fill([
            'tahunKerjaId' => $this->tahunKerjaId,
            'unitKerjaId' => null,
        ]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $unitKerja = $this->unitKerjaId === null
            ? 'seluruh unit kerja'
            : ($this->unitKerjaOptions()[$this->unitKerjaId] ?? 'unit kerja terpilih');

        $tahunKerja = $this->tahunKerjaOptions()[$this->tahunKerjaId] ?? 'tahun kerja terpilih';

        return 'Pengajuan program kerja '.$unitKerja.' pada '.$tahunKerja.'.';
    }

    /**
     * @return array<int, class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            MonitoringPengajuanOverview::class,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'unitKerjaId' => $this->unitKerjaId,
            'tahunKerjaId' => $this->tahunKerjaId,
            'permissionLingkup' => static::getPagePermission(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tampilkan Data')
                    ->description('Pilih tahun kerja yang dipantau. Kosongkan unit kerja untuk merangkum seluruh unit yang boleh diakses.')
                    ->icon(Heroicon::OutlinedFunnel)
                    ->collapsible()
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('tahunKerjaId')
                                ->label('Tahun Kerja')
                                ->options($this->tahunKerjaOptions())
                                ->selectablePlaceholder(false)
                                ->searchable()
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(function (mixed $state): void {
                                    $this->tahunKerjaId = filled($state) ? (int) $state : null;
                                    $this->resetTable();
                                })
                                ->columnSpan(1),
                            Select::make('unitKerjaId')
                                ->label('Unit Kerja')
                                ->options($this->unitKerjaOptions())
                                ->placeholder('Seluruh Unit Kerja')
                                ->searchable()
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(function (mixed $state): void {
                                    $this->unitKerjaId = filled($state) ? (int) $state : null;
                                    $this->resetTable();
                                })
                                ->columnSpan(1),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->queryTabel())
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('unitKerja.name')
                    ->label('Unit Kerja')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('penawaranProgramKerja.name')
                    ->label('Program Kerja')
                    ->searchable()
                    ->wrap()
                    ->description(fn (PengajuanProgramKerja $record): ?string => $record->aktifitas),
                TextColumn::make('alokasi_anggaran')
                    ->label('Anggaran')
                    ->money('IDR')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('status_pagu')
                    ->label('Status Pagu')
                    ->badge()
                    ->state(fn (PengajuanProgramKerja $record): ?EnumStatusPagu => $this->statusPagu($record))
                    ->tooltip(fn (PengajuanProgramKerja $record): ?string => $this->statusPagu($record)?->getDescription())
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('user.name')
                    ->label('Diajukan Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d F Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(EnumStatusPengajuan::class),
                SelectFilter::make('penawaran_program_kerja_id')
                    ->label('Program Kerja')
                    ->relationship(
                        'penawaranProgramKerja',
                        'name',
                        fn (Builder $query): Builder => $query
                            ->where('tahun_kerja_id', $this->tahunKerjaId)
                            ->orderBy('name'),
                    )
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->slideOver()
                    ->modalAutofocus(false)
                    ->modalHeading('Rincian Pengajuan Program Kerja')
                    ->schema(fn (Schema $schema): Schema => PengajuanProgramKerjaInfolist::configure($schema)),
            ])
            ->defaultPaginationPageOption(25)
            ->paginated([10, 25, 50, 100])
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Pengajuan program kerja dari unit kerja pada tahun kerja terpilih akan tampil di sini.')
            ->emptyStateIcon('heroicon-o-inbox-stack');
    }

    /**
     * Pengajuan pada tahun kerja terpilih, dibatasi unit terpilih dan scope data pengguna.
     */
    protected function queryTabel(): Builder
    {
        return PengajuanProgramKerja::query()
            ->with(['penawaranProgramKerja', 'unitKerja', 'user'])
            ->whereHas('penawaranProgramKerja', fn (Builder $query): Builder => $query->where('tahun_kerja_id', $this->tahunKerjaId))
            ->whereIn('unit_kerja_id', $this->unitKerjaId !== null
                ? [$this->unitKerjaId]
                : array_keys($this->unitKerjaOptions()));
    }

    /**
     * Status pagu sebuah baris. Kedudukan pagu dihitung sekali per unit & tahun kerja,
     * karena seluruh baris milik unit & tahun yang sama berbagi angka yang sama.
     */
    protected function statusPagu(PengajuanProgramKerja $record): ?EnumStatusPagu
    {
        $tahunKerjaId = $record->penawaranProgramKerja?->tahun_kerja_id;

        if ($record->unit_kerja_id === null || $tahunKerjaId === null) {
            return null;
        }

        $kunci = $record->unit_kerja_id.'.'.$tahunKerjaId;

        $this->paguPerUnit[$kunci] ??= PaguUnitKerja::hitung((int) $record->unit_kerja_id, (int) $tahunKerjaId);

        return $this->paguPerUnit[$kunci]->statusUntuk($record);
    }

    /**
     * Tahun kerja yang boleh dipilih, terbaru lebih dahulu.
     *
     * @return array<int, string>
     */
    protected function tahunKerjaOptions(): array
    {
        return TahunKerja::query()
            ->orderByDesc('start_datetime')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Unit kerja yang boleh dibaca, mengikuti scope data yang dimiliki pengguna.
     *
     * @return array<int, string>
     */
    protected function unitKerjaOptions(): array
    {
        if ($this->unitKerjaOptions !== null) {
            return $this->unitKerjaOptions;
        }

        $query = UnitKerja::query()->orderBy('name');

        $user = auth()->user();

        if ($user !== null && ! $user->canViewAllUnitData(static::getPagePermission())) {
            $query->whereIn('id', PermissionRegistrar::permittedUnitIds($user)->all());
        }

        return $this->unitKerjaOptions = $query->pluck('name', 'id')->all();
    }
}
