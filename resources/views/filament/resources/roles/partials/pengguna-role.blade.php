{{-- Daftar pemegang role pada slide over aksi "Lihat Pengguna", dirender ulang setiap kali
     kolom pencarian di atasnya berubah. --}}
@php
    // Dirakit di sini, bukan di tengah kalimat Blade: @if sebaris di dalam teks membuat
    // seluruh view gagal dikompilasi.
    $ringkasan = $cari === ''
        ? "Menampilkan {$pengguna->count()} dari {$jumlahTotal} pengguna."
        : "{$jumlahCocok} pengguna cocok dengan \"{$cari}\", {$pengguna->count()} ditampilkan.";
@endphp

<div class="space-y-3">
    @if ($jumlahTotal === 0)
        <x-filament::callout
            color="warning"
            icon="heroicon-o-user-minus"
            heading="Belum ada pengguna"
            description="Role ini belum diberikan kepada siapa pun, sehingga perubahan hak aksesnya belum berdampak pada akun mana pun."
        />
    @elseif ($pengguna->isEmpty())
        <x-filament::callout
            color="gray"
            icon="heroicon-o-magnifying-glass"
            heading="Tidak ada yang cocok"
            :description="'Tidak ada pemegang role ini yang nama, username, atau emailnya memuat \'' . $cari . '\'.'"
        />
    @else
        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ $ringkasan }}
        </p>

        <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($pengguna as $akun)
                <li class="flex items-start gap-3 p-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium text-gray-950 dark:text-white">
                                {{ $akun->getFullName() }}
                            </p>

                            @unless ($akun->is_active)
                                <x-filament::badge color="danger" size="xs">Nonaktif</x-filament::badge>
                            @endunless
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ collect([$akun->username, $akun->email, $akun->unitKerja?->name])->filter()->implode(' · ') }}
                        </p>

                        @php $roleLain = $akun->roles->pluck('name')->reject(fn (string $nama): bool => $nama === $role->name); @endphp

                        @if ($roleLain->isNotEmpty())
                            <div class="flex flex-wrap gap-1 pt-0.5">
                                @foreach ($roleLain as $nama)
                                    <x-filament::badge color="gray" size="xs">{{ $nama }}</x-filament::badge>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($jumlahCocok > $batas)
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Sisanya tidak ditampilkan; persempit dengan kolom pencarian di atas.
            </p>
        @endif
    @endif
</div>
