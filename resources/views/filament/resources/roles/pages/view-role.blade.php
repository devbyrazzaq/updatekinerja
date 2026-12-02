<x-filament-panels::page>
    {{ $this->infolist }}

    @php
        $rows = $this->getPermissionTreeRows();
        $columns = \App\Services\PermissionRegistrar::MATRIX_COLUMNS;
        $groupIds = collect($rows)->where('type', 'group')->pluck('id')->values()->all();
        $grantedCount = collect($rows)->where('depth', 0)->sum(fn (array $row): int => count($row['granted_keys']));

        $tooltip = fn (string $text): string => '{ content: '.\Illuminate\Support\Js::from($text).', theme: $store.theme, delay: [80, 0], duration: [120, 80] }';
        $indent = fn (array $row): string => 'padding-inline-start: '.(1 + $row['depth'] * 1.5).'rem';
    @endphp

    @if ($rows)
        <x-filament::section
            heading="Hak Akses"
            :description="$grantedCount.' hak akses diberikan. Hanya menu yang memiliki akses yang ditampilkan.'"
        >
            <div
                x-data="{
                    storageKey: 'role-permission-tree-view-closed',
                    closed: {},
                    groupIds: {{ Js::from($groupIds) }},
                    init() {
                        try { this.closed = JSON.parse(localStorage.getItem(this.storageKey)) ?? {} } catch (error) { this.closed = {} }
                    },
                    isOpen(id) { return this.closed[id] !== true },
                    toggleOpen(id) {
                        this.closed[id] = this.isOpen(id)
                        localStorage.setItem(this.storageKey, JSON.stringify(this.closed))
                    },
                    setAllOpen(value) {
                        this.groupIds.forEach((id) => this.closed[id] = ! value)
                        localStorage.setItem(this.storageKey, JSON.stringify(this.closed))
                    },
                    visible(ancestors) { return ancestors.every((id) => this.isOpen(id)) },
                }"
                class="flex flex-col gap-3"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-double-down" x-on:click="setAllOpen(true)">
                        Buka Semua
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-double-up" x-on:click="setAllOpen(false)">
                        Tutup Semua
                    </x-filament::button>
                </div>

                <div class="overflow-hidden rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[56rem] table-fixed text-sm">
                            <thead class="bg-gray-50 text-xs font-medium text-gray-500 dark:bg-white/5 dark:text-gray-400">
                                <tr>
                                    <th class="sticky start-0 z-10 w-72 bg-gray-50 px-4 py-2.5 text-start font-medium dark:bg-gray-800">Menu</th>
                                    @foreach ($columns as $label)
                                        <th class="w-[4.5rem] px-1 py-2.5 text-center font-medium leading-tight">{{ $label }}</th>
                                    @endforeach
                                    <th class="px-4 py-2.5 text-start font-medium">Akses Lainnya</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($rows as $row)
                                    @php
                                        $id = $row['id'];
                                        $visibility = 'visible('.\Illuminate\Support\Js::from($row['ancestors']).')';
                                        $isTopGroup = $row['type'] === 'group' && $row['depth'] === 0;
                                        $cellBackground = $isTopGroup
                                            ? 'bg-gray-50 group-hover:bg-gray-100 dark:bg-gray-800 dark:group-hover:bg-gray-700'
                                            : 'bg-white group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-gray-800';
                                    @endphp

                                    @if ($row['type'] === 'group')
                                        <tr x-show="{{ $visibility }}" x-on:click="toggleOpen({{ Js::from($id) }})" class="group cursor-pointer select-none">
                                            <td class="sticky start-0 z-10 py-2.5 pe-4 {{ $cellBackground }}" style="{{ $indent($row) }}">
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
                                                    <span class="shrink-0 rounded-full bg-primary-50 px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">
                                                        {{ count($row['granted_keys']) }}/{{ count($row['keys']) }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td colspan="{{ count($columns) + 1 }}" class="{{ $cellBackground }}"></td>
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
                                                    @if ($cell === null)
                                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                                    @elseif (in_array($cell['name'], $row['granted_keys'], true))
                                                        <span class="inline-flex cursor-pointer" x-tooltip="{{ $tooltip($cell['label'].': diberikan') }}">
                                                            <x-filament::icon icon="heroicon-s-check-circle" class="size-5 text-primary-600 dark:text-primary-400" />
                                                        </span>
                                                    @else
                                                        <span class="inline-flex cursor-pointer" x-tooltip="{{ $tooltip($cell['label'].': tidak diberikan') }}">
                                                            <x-filament::icon icon="heroicon-m-x-mark" class="size-4 text-gray-300 dark:text-gray-600" />
                                                        </span>
                                                    @endif
                                                </td>
                                            @endforeach

                                            <td class="px-4 py-2 {{ $cellBackground }}">
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($row['others'] as $other)
                                                        @if (in_array($other['name'], $row['granted_keys'], true))
                                                            <span
                                                                class="inline-flex cursor-pointer items-center gap-1 whitespace-nowrap rounded-full bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 ring-1 ring-primary-600/30 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/40"
                                                                x-tooltip="{{ $tooltip($other['description'] !== '' ? $other['description'] : $other['label']) }}"
                                                            >
                                                                <x-filament::icon icon="heroicon-m-check" class="size-3.5" />
                                                                {{ $other['label'] }}
                                                            </span>
                                                        @else
                                                            <span
                                                                class="inline-flex cursor-pointer whitespace-nowrap rounded-full px-2.5 py-1 text-xs text-gray-400 line-through ring-1 ring-gray-950/5 dark:text-gray-500 dark:ring-white/10"
                                                                x-tooltip="{{ $tooltip('Tidak diberikan') }}"
                                                            >{{ $other['label'] }}</span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            </td>
                                        </tr>
                                    @else
                                        <tr x-show="{{ $visibility }}" class="group">
                                            <td class="sticky start-0 z-10 py-2.5 pe-4 {{ $cellBackground }}" style="{{ $indent($row) }}">
                                                <div class="flex items-center gap-2 ps-6">
                                                    <x-filament::icon icon="heroicon-s-check-circle" class="size-4 shrink-0 text-primary-600 dark:text-primary-400" />
                                                    <span class="text-gray-950 dark:text-white">{{ $row['label'] }}</span>
                                                </div>
                                            </td>
                                            <td colspan="{{ count($columns) + 1 }}" class="px-4 py-2.5 text-xs text-gray-500 dark:text-gray-400 {{ $cellBackground }}">
                                                {{ $row['description'] }}
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="flex flex-col items-center justify-center gap-2 py-6 text-center">
                <x-filament::icon icon="heroicon-o-lock-open" class="h-10 w-10 text-gray-400 dark:text-gray-500" />
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Belum ada hak akses yang diberikan</p>
                <p class="text-xs text-gray-400 dark:text-gray-500">Role ini belum memiliki permission apapun.</p>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
