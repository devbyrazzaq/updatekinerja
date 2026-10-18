{{-- Peringatan pagu pada daftar Pengajuan Program Kerja.
     Lihat App\Filament\Resources\PengajuanProgramKerjas\Pages\ListPengajuanProgramKerjas::content().

     Satu kartu berwarna per jenis peringatan: ikon, judul, penjelasan singkat, lalu
     angkanya. Menu pengajuan memandang satu unit kerja, sehingga angka unit itu
     tampil sebagai deretan nilai; bila lebih dari satu unit, tiap unit mendapat
     barisnya sendiri.

     @var string $judul
     @var string $deskripsi
     @var 'danger'|'warning' $warna
     @var string $icon
     @var array<int, array{nama: string, disetujui: float, batas: float, kelebihan: float}> $unit --}}
@php
    $gaya = match ($warna) {
        'danger' => [
            'kartu' => 'bg-danger-50/70 ring-danger-600/15 dark:bg-danger-500/10 dark:ring-danger-400/20',
            'ikon' => 'bg-danger-100 text-danger-600 dark:bg-danger-500/20 dark:text-danger-400',
            'judul' => 'text-danger-900 dark:text-danger-200',
            'teks' => 'text-danger-800/80 dark:text-danger-200/70',
            'baris' => 'ring-danger-600/10 dark:ring-danger-400/15',
            'bilah' => 'bg-danger-500',
        ],
        default => [
            'kartu' => 'bg-warning-50/70 ring-warning-600/15 dark:bg-warning-500/10 dark:ring-warning-400/20',
            'ikon' => 'bg-warning-100 text-warning-600 dark:bg-warning-500/20 dark:text-warning-400',
            'judul' => 'text-warning-900 dark:text-warning-200',
            'teks' => 'text-warning-800/80 dark:text-warning-200/70',
            'baris' => 'ring-warning-600/10 dark:ring-warning-400/15',
            'bilah' => 'bg-warning-500',
        ],
    };
    $rupiah = fn (float $nominal): string => 'Rp '.number_format($nominal, 0, ',', '.');
    $tunggal = count($unit) === 1;
@endphp

<div role="alert" class="rounded-[18px] p-4 ring-1 sm:p-5 {{ $gaya['kartu'] }}">
    <div class="flex gap-3.5">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $gaya['ikon'] }}">
            <x-filament::icon :icon="$icon" class="size-5" />
        </span>

        <div class="min-w-0 flex-1 space-y-3">
            <div class="space-y-0.5 pt-1">
                <p class="text-sm font-semibold {{ $gaya['judul'] }}">
                    {{ $judul }}
                    @unless ($tunggal)
                        <span class="font-normal opacity-70">· {{ count($unit) }} unit kerja</span>
                    @endunless
                </p>
                <p class="text-sm {{ $gaya['teks'] }}">{{ $deskripsi }}</p>
            </div>

            @if ($warna === 'danger' && $tunggal)
                @php($item = $unit[0])
                <dl class="grid grid-cols-3 divide-x rounded-xl bg-white/80 ring-1 dark:bg-gray-900/60 {{ $gaya['baris'] }} divide-danger-600/10 dark:divide-danger-400/15">
                    @foreach ([
                        'Diterima' => [$item['disetujui'], 'text-gray-950 dark:text-white'],
                        'Pagu' => [$item['batas'], 'text-gray-950 dark:text-white'],
                        'Kelebihan' => [$item['kelebihan'], 'text-danger-600 dark:text-danger-400'],
                    ] as $sebutan => [$nominal, $warnaNilai])
                        <div class="min-w-0 px-3.5 py-2.5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $sebutan }}</dt>
                            <dd class="truncate text-sm font-semibold {{ $warnaNilai }}">{{ $rupiah($nominal) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @elseif ($warna === 'danger')
                <ul class="grid gap-2 lg:grid-cols-2">
                    @foreach ($unit as $item)
                        <li class="flex flex-col gap-2 rounded-xl bg-white/80 px-3.5 py-3 ring-1 dark:bg-gray-900/60 {{ $gaya['baris'] }}">
                            <div class="flex items-start justify-between gap-3">
                                <span class="min-w-0 truncate text-sm font-medium text-gray-950 dark:text-white">{{ $item['nama'] }}</span>
                                <x-filament::badge color="danger" size="sm" class="shrink-0">
                                    Lebih {{ $rupiah($item['kelebihan']) }}
                                </x-filament::badge>
                            </div>

                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                <div
                                    class="h-full rounded-full {{ $gaya['bilah'] }}"
                                    style="width: {{ $item['disetujui'] > 0 ? number_format(min(100, max(0, $item['batas']) / $item['disetujui'] * 100), 2, '.', '') : 0 }}%"
                                ></div>
                            </div>

                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Diterima <span class="font-medium text-gray-950 dark:text-white">{{ $rupiah($item['disetujui']) }}</span>
                                dari pagu <span class="font-medium text-gray-950 dark:text-white">{{ $rupiah($item['batas']) }}</span>
                            </p>
                        </li>
                    @endforeach
                </ul>
            @elseif (! $tunggal)
                <ul class="flex flex-wrap gap-2">
                    @foreach ($unit as $item)
                        <li class="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-3 py-1 text-xs font-medium text-gray-950 ring-1 dark:bg-gray-900/60 dark:text-white {{ $gaya['baris'] }}">
                            <x-filament::icon icon="heroicon-m-building-office-2" class="size-3.5 text-gray-400" />
                            {{ $item['nama'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
