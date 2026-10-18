<x-filament-panels::page>
    {{-- Panel "Tampilkan Data" hanya tampil bagi pengguna berakses seluruh unit
         (lihat MenampilkanSatuUnitKerja). --}}
    {{ $this->penyaring }}

    {{ $this->table }}
</x-filament-panels::page>
