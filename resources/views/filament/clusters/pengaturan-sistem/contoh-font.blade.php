{{--
    Contoh font di section Font halaman Pengaturan Tema.

    1. Memuat seluruh font pilihan dari Bunny Fonts (satu stylesheet) dan memasang aturan
       `[data-font]` supaya setiap opsi di dropdown tampil dengan hurufnya sendiri. Berkas
       font baru diunduh peramban saat opsinya terlihat.
    2. Pratinjau langsung (belum disimpan) font judul + font isi yang sedang dipilih.

    @var list<\App\Enums\EnumFontPanel> $fonts
    @var \App\Enums\EnumFontPanel $fontIsi
    @var \App\Enums\EnumFontPanel|null $fontJudul  null = sama dengan font isi
--}}
@php
    $judul = $fontJudul ?? $fontIsi;
@endphp

<div>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="{{ \App\Enums\EnumFontPanel::urlBunny($fonts, '400,600') }}" rel="stylesheet" />

    <style>
        [data-font] {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 1rem;
            width: 100%;
            font-size: 0.9375rem;
        }

        [data-font] > small {
            font-size: 0.75rem;
            opacity: 0.55;
            white-space: nowrap;
        }

        @foreach ($fonts as $font)
            [data-font="{{ $font->value }}"] {
                font-family: {!! $font->css() !!};
            }
        @endforeach
    </style>

    <div class="rounded-lg border border-dashed border-gray-300 p-5 dark:border-white/15">
        <p class="mb-3 text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">
            Contoh tampilan (belum disimpan)
        </p>

        <div style="font-family: {!! $judul->css() !!}">
            <p class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                Monitoring Realisasi Program Kerja
            </p>
            <p class="mt-1 text-base font-semibold text-gray-700 dark:text-gray-200">
                Pagu Anggaran Unit Kerja Tahun 2026
            </p>
        </div>

        <div class="mt-3 space-y-2" style="font-family: {!! $fontIsi->css() !!}">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Laporan realisasi wajib diunggah paling lambat 14 hari setelah kegiatan selesai. Revisi
                dapat diajukan kembali setelah catatan verifikator ditindaklanjuti.
            </p>
            <p class="text-sm text-gray-950 dark:text-white">
                <span class="font-semibold">Rp 125.750.000</span> · 12 program kerja · Biro Keuangan
                <span class="ms-2 text-gray-500 dark:text-gray-400">0123456789 — ABCDEFGHIJKLM abcdefghijklm</span>
            </p>
        </div>

        <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
            Judul: <span class="font-medium text-gray-700 dark:text-gray-200">{{ $judul->getLabel() }}</span>
            · Isi: <span class="font-medium text-gray-700 dark:text-gray-200">{{ $fontIsi->getLabel() }}</span>
        </p>
    </div>
</div>
