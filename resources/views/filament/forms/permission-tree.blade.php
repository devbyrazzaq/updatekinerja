{{--
    Pohon hak akses form role (PermissionRegistrar::getPermissionTreeRows()): grup menu bisa dibuka/tutup,
    baris menu berkolom CRUD + "Akses Lainnya", baris opsi (Pembatasan Data, Akses Jalur, Kustom) memakai
    kolom "Semua". State field = daftar nama permission yang dicentang.
--}}
@php
    $statePath = $getStatePath();

    $meta = collect($rows)
        ->reject(fn (array $row): bool => $row['type'] === 'option')
        ->mapWithKeys(fn (array $row): array => [$row['id'] => ['keys' => $row['keys'], 'columns' => $row['column_keys']]])
        ->all();
    $groupIds = collect($rows)->where('type', 'group')->pluck('id')->values()->all();
    $allKeys = collect($rows)->where('depth', 0)->flatMap(fn (array $row): array => $row['keys'])->values()->all();

    $tooltip = fn (string $text): string => '{ content: '.\Illuminate\Support\Js::from($text).', theme: $store.theme, delay: [80, 0], duration: [120, 80] }';
    $indent = fn (array $row): string => 'padding-inline-start: '.(1 + $row['depth'] * 1.5).'rem';
@endphp

<x-filament::section
    heading="Hak Akses"
    description="Buka grup menu untuk mengatur aksesnya. Baris = menu, kolom = jenis akses; centang di baris grup berlaku untuk semua menu di dalamnya. Akses halaman dan widget ada di kolom Lihat."
>
    <div
        x-data="{
            selected: $wire.entangle({{ Js::from($statePath) }}),
            search: '',
            storageKey: 'role-permission-tree-open',
            open: {},
            meta: {{ Js::from($meta) }},
            groupIds: {{ Js::from($groupIds) }},
            allKeys: {{ Js::from($allKeys) }},
            init() {
                try { this.open = JSON.parse(localStorage.getItem(this.storageKey)) ?? {} } catch (error) { this.open = {} }
            },
            isOpen(id) { return this.search !== '' || this.open[id] === true },
            toggleOpen(id) {
                this.open[id] = ! (this.open[id] === true)
                localStorage.setItem(this.storageKey, JSON.stringify(this.open))
            },
            setAllOpen(value) {
                this.groupIds.forEach((id) => this.open[id] = value)
                localStorage.setItem(this.storageKey, JSON.stringify(this.open))
            },
            visible(ancestors, text) {
                return this.search !== '' ? text.includes(this.search) : ancestors.every((id) => this.open[id] === true)
            },
            isOn(name) { return (this.selected ?? []).includes(name) },
            countOn(names) { return names.filter((name) => this.isOn(name)).length },
            allOn(names) { return names.length > 0 && names.every((name) => this.isOn(name)) },
            someOn(names) { return names.some((name) => this.isOn(name)) },
            setMany(names, on) {
                const selected = new Set(this.selected ?? [])
                names.forEach((name) => on ? selected.add(name) : selected.delete(name))
                this.selected = [...selected]
            },
            toggle(name) { this.setMany([name], ! this.isOn(name)) },
        }"
        class="flex flex-col gap-3"
    >
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-full sm:max-w-xs">
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input
                        type="search"
                        placeholder="Cari menu atau hak akses..."
                        x-on:input.debounce.150ms="search = $event.target.value.trim().toLowerCase()"
                    />
                </x-filament::input.wrapper>
            </div>

            <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-double-down" x-on:click="setAllOpen(true)">
                Buka Semua
            </x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-double-up" x-on:click="setAllOpen(false)">
                Tutup Semua
            </x-filament::button>

            <p class="text-xs text-gray-500 sm:ms-auto dark:text-gray-400">
                <span class="font-semibold text-gray-950 dark:text-white" x-text="countOn(allKeys)"></span>
                dari {{ count($allKeys) }} hak akses aktif
            </p>
        </div>

        <div class="overflow-hidden rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[60rem] table-fixed text-sm">
                    <thead class="bg-gray-50 text-xs font-medium text-gray-500 dark:bg-white/5 dark:text-gray-400">
                        <tr>
                            <th class="sticky start-0 z-10 w-72 bg-gray-50 px-4 py-2.5 text-start font-medium dark:bg-gray-800">Menu</th>
                            @foreach ($columns as $label)
                                <th class="w-[4.5rem] px-1 py-2.5 text-center font-medium leading-tight">{{ $label }}</th>
                            @endforeach
                            <th class="px-4 py-2.5 text-start font-medium">Akses Lainnya</th>
                            <th class="w-[4.5rem] border-s border-gray-200 px-1 py-2.5 text-center font-medium dark:border-white/10">Semua</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($rows as $row)
                            @php
                                $id = $row['id'];
                                $visibility = 'visible('.\Illuminate\Support\Js::from($row['ancestors']).', '.\Illuminate\Support\Js::from($row['search']).')';
                                $isTopGroup = $row['type'] === 'group' && $row['depth'] === 0;
                                $hasColumns = collect($row['column_keys'])->flatten()->isNotEmpty();
                                $cellBackground = match (true) {
                                    $isTopGroup => 'bg-gray-50 group-hover:bg-gray-100 dark:bg-gray-800 dark:group-hover:bg-gray-700',
                                    default => 'bg-white group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800',
                                };
                            @endphp

                            @if ($row['type'] === 'group')
                                <tr
                                    x-show="{{ $visibility }}"
                                    x-on:click="toggleOpen({{ Js::from($id) }})"
                                    class="group cursor-pointer select-none"
                                >
                                    <td
                                        @if (! $hasColumns) colspan="{{ count($columns) + 2 }}" @endif
                                        class="sticky start-0 z-10 py-2.5 pe-4 {{ $cellBackground }}"
                                        style="{{ $indent($row) }}"
                                    >
                                        <div class="flex items-center gap-2">
                                            <x-filament::icon
                                                icon="heroicon-m-chevron-right"
                                                class="size-4 shrink-0 text-gray-400 transition-transform duration-150"
                                                x-bind:class="isOpen({{ Js::from($id) }}) && 'rotate-90'"
                                            />
                                            <span
                                                @class([
                                                    'font-semibold text-gray-950 dark:text-white' => $isTopGroup,
                                                    'font-medium text-gray-700 dark:text-gray-200' => ! $isTopGroup,
                                                ])
                                                @if (filled($row['description'])) x-tooltip="{{ $tooltip($row['description']) }}" @endif
                                            >{{ $row['label'] }}</span>
                                            <span
                                                class="shrink-0 rounded-full px-1.5 py-0.5 text-[11px] font-medium tabular-nums"
                                                x-bind:class="someOn(meta[{{ Js::from($id) }}].keys)
                                                    ? 'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300'
                                                    : 'bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400'"
                                                x-text="countOn(meta[{{ Js::from($id) }}].keys) + '/' + {{ count($row['keys']) }}"
                                            ></span>
                                        </div>
                                    </td>

                                    @if ($hasColumns)
                                        @foreach ($columns as $column => $label)
                                            <td class="px-1 py-2.5 text-center {{ $cellBackground }}">
                                                @if ($row['column_keys'][$column] !== [])
                                                    <input
                                                        type="checkbox"
                                                        class="fi-checkbox-input cursor-pointer"
                                                        x-bind:checked="allOn(meta[{{ Js::from($id) }}].columns[{{ Js::from($column) }}])"
                                                        x-effect="$el.indeterminate = someOn(meta[{{ Js::from($id) }}].columns[{{ Js::from($column) }}]) && ! allOn(meta[{{ Js::from($id) }}].columns[{{ Js::from($column) }}])"
                                                        x-on:click.stop
                                                        x-on:change="setMany(meta[{{ Js::from($id) }}].columns[{{ Js::from($column) }}], $event.target.checked)"
                                                        x-tooltip="{{ $tooltip($label.' untuk semua menu di '.$row['label']) }}"
                                                    />
                                                @endif
                                            </td>
                                        @endforeach

                                        <td class="{{ $cellBackground }}"></td>
                                    @endif

                                    <td class="border-s border-gray-100 px-1 py-2.5 text-center dark:border-white/5 {{ $cellBackground }}">
                                        <input
                                            type="checkbox"
                                            class="fi-checkbox-input cursor-pointer"
                                            x-bind:checked="allOn(meta[{{ Js::from($id) }}].keys)"
                                            x-effect="$el.indeterminate = someOn(meta[{{ Js::from($id) }}].keys) && ! allOn(meta[{{ Js::from($id) }}].keys)"
                                            x-on:click.stop
                                            x-on:change="setMany(meta[{{ Js::from($id) }}].keys, $event.target.checked)"
                                            x-tooltip="{{ $tooltip('Semua hak akses di '.$row['label']) }}"
                                        />
                                    </td>
                                </tr>
                            @elseif ($row['type'] === 'menu')
                                <tr x-show="{{ $visibility }}" class="group">
                                    <td class="sticky start-0 z-10 py-2.5 pe-4 {{ $cellBackground }}" style="{{ $indent($row) }}">
                                        <div class="flex items-center gap-2 ps-6">
                                            <span
                                                class="text-gray-950 dark:text-white"
                                                @if (filled($row['description'])) x-tooltip="{{ $tooltip($row['description']) }}" @endif
                                            >{{ $row['label'] }}</span>
                                            @unless ($row['in_menu'])
                                                <span class="shrink-0 rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] text-gray-500 dark:bg-white/10 dark:text-gray-400">tidak tampil di menu</span>
                                            @endunless
                                        </div>
                                    </td>

                                    @foreach ($row['cells'] as $cell)
                                        <td class="px-1 py-2.5 text-center {{ $cellBackground }}">
                                            @if ($cell)
                                                <input
                                                    type="checkbox"
                                                    class="fi-checkbox-input cursor-pointer"
                                                    x-bind:checked="isOn({{ Js::from($cell['name']) }})"
                                                    x-on:change="toggle({{ Js::from($cell['name']) }})"
                                                    x-tooltip="{{ $tooltip($cell['label'].($cell['description'] !== '' ? ' — '.$cell['description'] : '')) }}"
                                                />
                                            @else
                                                <span class="cursor-default text-gray-300 dark:text-gray-600">—</span>
                                            @endif
                                        </td>
                                    @endforeach

                                    <td class="px-4 py-2 {{ $cellBackground }}">
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($row['others'] as $other)
                                                <button
                                                    type="button"
                                                    x-on:click="toggle({{ Js::from($other['name']) }})"
                                                    x-bind:aria-pressed="isOn({{ Js::from($other['name']) }})"
                                                    x-bind:class="isOn({{ Js::from($other['name']) }})
                                                        ? 'bg-primary-50 text-primary-700 ring-primary-600/30 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/40'
                                                        : 'bg-white text-gray-600 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-gray-300 dark:ring-white/15 dark:hover:bg-white/10'"
                                                    class="inline-flex cursor-pointer items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ring-1 transition"
                                                    x-tooltip="{{ $tooltip($other['description'] !== '' ? $other['description'] : $other['label']) }}"
                                                >
                                                    <x-filament::icon icon="heroicon-m-check" class="size-3.5" x-show="isOn({{ Js::from($other['name']) }})" />
                                                    <x-filament::icon icon="heroicon-m-plus" class="size-3.5 opacity-60" x-show="! isOn({{ Js::from($other['name']) }})" />
                                                    {{ $other['label'] }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </td>

                                    <td class="border-s border-gray-100 px-1 py-2.5 text-center dark:border-white/5 {{ $cellBackground }}">
                                        <input
                                            type="checkbox"
                                            class="fi-checkbox-input cursor-pointer"
                                            x-bind:checked="allOn(meta[{{ Js::from($id) }}].keys)"
                                            x-effect="$el.indeterminate = someOn(meta[{{ Js::from($id) }}].keys) && ! allOn(meta[{{ Js::from($id) }}].keys)"
                                            x-on:change="setMany(meta[{{ Js::from($id) }}].keys, $event.target.checked)"
                                            x-tooltip="{{ $tooltip('Semua hak akses '.$row['label']) }}"
                                        />
                                    </td>
                                </tr>
                            @else
                                <tr
                                    x-show="{{ $visibility }}"
                                    x-on:click="toggle({{ Js::from($row['name']) }})"
                                    class="group cursor-pointer"
                                >
                                    <td class="sticky start-0 z-10 py-2.5 pe-4 {{ $cellBackground }}" style="{{ $indent($row) }}">
                                        <span class="block ps-6 text-gray-950 dark:text-white">{{ $row['label'] }}</span>
                                    </td>
                                    <td colspan="{{ count($columns) + 1 }}" class="px-4 py-2.5 text-xs text-gray-500 dark:text-gray-400 {{ $cellBackground }}">
                                        {{ $row['description'] }}
                                    </td>
                                    <td class="border-s border-gray-100 px-1 py-2.5 text-center dark:border-white/5 {{ $cellBackground }}">
                                        <input
                                            type="checkbox"
                                            class="fi-checkbox-input cursor-pointer"
                                            x-bind:checked="isOn({{ Js::from($row['name']) }})"
                                            x-on:click.stop
                                            x-on:change="toggle({{ Js::from($row['name']) }})"
                                        />
                                    </td>
                                </tr>
                            @endif
                        @endforeach

                        <tr x-show="search !== '' && ! {{ Js::from(collect($rows)->pluck('search')->all()) }}.some((text) => text.includes(search))" x-cloak>
                            <td colspan="{{ count($columns) + 3 }}" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                Tidak ada menu atau hak akses yang cocok.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament::section>
