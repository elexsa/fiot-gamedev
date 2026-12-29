@php
    $winter = filter_var(
        \App\Models\SiteSetting::get('winter_theme.enabled', false),
        FILTER_VALIDATE_BOOLEAN
    );

    $normalizePath = static fn (?string $path): string => '/' . trim((string) $path, '/');
    $currentPath = $normalizePath(request()->path());

    $matchesPath = static function (?string $candidate) use ($currentPath, $normalizePath): bool {
        $target = $normalizePath($candidate);
        if ($target === '/') {
            return false;
        }

        return $currentPath === $target || str_starts_with($currentPath, $target . '/');
    };

    $cmsNavItems = collect($cmsNavSections ?? [])
        ->filter(
            static fn ($item): bool => is_array($item)
                && (bool) ($item['is_published'] ?? true)
                && (bool) ($item['show_in_nav'] ?? true)
        )
        ->map(static function (array $item) use ($matchesPath): array {
            $children = collect($item['children'] ?? [])
                ->filter(
                    static fn ($child): bool => is_array($child)
                        && (bool) ($child['is_published'] ?? true)
                        && (bool) ($child['show_in_nav'] ?? true)
                )
                ->map(static function (array $child) use ($matchesPath): array {
                    $childPath = (string) ($child['path'] ?? '');

                    return [
                        'label' => (string) ($child['label'] ?? ''),
                        'url' => (string) ($child['url'] ?? '#'),
                        'is_current' => $matchesPath($childPath),
                    ];
                })
                ->values()
                ->all();

            $itemPath = (string) ($item['path'] ?? '');
            $hasChildren = $children !== [];
            $isBranchActive = $hasChildren && collect($children)->contains('is_current', true);
            $isCurrent = ! $hasChildren && $matchesPath($itemPath);

            return [
                'label' => (string) ($item['label'] ?? ''),
                'url' => (string) ($item['url'] ?? '#'),
                'has_children' => $hasChildren,
                'is_branch_active' => $isBranchActive,
                'is_current' => $isCurrent,
                'children' => $children,
            ];
        })
        ->values();
@endphp

<div x-data="{ open: false }"
     x-init="$watch('open', value => document.body.classList.toggle('overflow-hidden', value))"
     @keydown.escape.window="open = false">

    <header class="relative z-50 border-b border-fiot-dark bg-fiot-black/70 backdrop-blur-md w-full shadow-lg shadow-fiot-black/50">
        <div class="container mx-auto px-4 md:px-6 py-4 flex justify-between items-center">

            <div class="flex items-center gap-3 relative z-50 select-none">
                <a href="{{ route('home') }}" class="flex items-center gap-2 group {{ $winter ? 'snow-cap' : '' }}">
                    <div class="text-2xl font-bold tracking-tighter text-white">FICE</div>
                </a>
                <div class="hidden sm:block text-[9px] md:text-[10px] uppercase tracking-widest text-fiot-gray leading-tight border-l border-fiot-dark pl-3">
                    Кафедра ігрових та інтелектуальних систем
                </div>
            </div>

            <nav class="hidden lg:flex items-center gap-5 xl:gap-7">
                <a href="{{ route('home') }}"
                   class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('home') ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                    Головна
                </a>

                <a href="{{ route('about') }}"
                   class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('about', 'staff.*') ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                    Про кафедру
                </a>

                @foreach($cmsNavItems as $navItem)
                    @if($navItem['has_children'])
                        <div class="relative group">
                            <button type="button"
                                    class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ $navItem['is_branch_active'] ? 'text-fiot-accent' : 'group-hover:text-white transition' }} flex items-center gap-1 cursor-pointer select-none">
                                {{ $navItem['label'] }}
                                <svg class="w-3 h-3 transition-transform group-hover:rotate-180" viewBox="0 0 24 24" fill="none">
                                    <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                                </svg>
                            </button>

                            <div class="absolute left-0 top-full pt-3 hidden group-hover:block">
                                <div class="bg-[#0b0c0f] border border-white/10 rounded-xl py-2 min-w-64 shadow-xl">
                                    @foreach($navItem['children'] as $child)
                                        <a href="{{ $child['url'] }}"
                                           class="block px-4 py-2 text-xs uppercase tracking-widest font-bold {{ $child['is_current'] ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">
                                            {{ $child['label'] }}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                        <a href="{{ $navItem['url'] }}"
                           class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ $navItem['is_current'] ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                            {{ $navItem['label'] }}
                        </a>
                    @endif
                @endforeach

                <div class="relative group">
                    <button type="button"
                            class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('admission', 'programs') ? 'text-fiot-accent' : 'group-hover:text-white transition' }} flex items-center gap-1 cursor-pointer">
                        Вступникам
                        <svg class="w-3 h-3 transition-transform group-hover:rotate-180" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <div class="absolute left-0 top-full pt-3 hidden group-hover:block">
                        <div class="bg-[#0b0c0f] border border-white/10 rounded-xl py-2 min-w-52 shadow-xl">
                            <a href="{{ route('admission') }}" class="block px-4 py-2 text-xs uppercase tracking-widest font-bold {{ request()->routeIs('admission') ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">Етапи вступу</a>
                            <a href="{{ route('programs') }}" class="block px-4 py-2 text-xs uppercase tracking-widest font-bold {{ request()->routeIs('programs') ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">Освітні програми</a>
                        </div>
                    </div>
                </div>

                <div class="relative group">
                    <button type="button"
                            class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('syllabuses*') ? 'text-fiot-accent' : 'group-hover:text-white transition' }} flex items-center gap-1 cursor-pointer">
                        Студентам
                        <svg class="w-3 h-3 transition-transform group-hover:rotate-180" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <div class="absolute left-0 top-full pt-3 hidden group-hover:block">
                        <div class="bg-[#0b0c0f] border border-white/10 rounded-xl py-2 min-w-52 shadow-xl">
                            <a href="{{ route('syllabuses') }}" class="block px-4 py-2 text-xs uppercase tracking-widest font-bold {{ request()->routeIs('syllabuses') && ! request()->routeIs('syllabuses.diagram') ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">Силабуси</a>
                            <a href="{{ route('syllabuses.diagram') }}" class="block px-4 py-2 text-xs uppercase tracking-widest font-bold {{ request()->routeIs('syllabuses.diagram') ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">Діаграма дисциплін</a>
                        </div>
                    </div>
                </div>

                <a href="{{ route('news') }}"
                   class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('news*') ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                    Новини
                </a>

                <a href="{{ route('partners') }}"
                   class="text-[11px] uppercase tracking-widest font-bold {{ $winter ? 'snow-cap' : '' }} {{ request()->routeIs('partners') ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                    Партнери
                </a>
            </nav>

            <button @click="open = !open"
                    class="lg:hidden relative z-50 p-2 text-fiot-gray hover:text-white transition focus:outline-none cursor-pointer"
                    aria-label="Меню">
                <x-icons.menu x-cloak x-show="!open" class="w-6 h-6 transition-transform" />
                <x-icons.cross x-cloak x-show="open" class="w-6 h-6 transition-transform" />
            </button>
        </div>
    </header>

    <div x-show="open"
         x-transition.opacity.duration.300ms
         style="display: none;"
         class="fixed inset-0 bg-[#0b0c0f]/95 backdrop-blur-2xl z-40 flex flex-col justify-center items-center gap-6 px-6 overflow-y-auto">

        <a href="{{ route('home') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('home') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Головна</a>
        <a href="{{ route('about') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('about', 'staff.*') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Про кафедру</a>

        @foreach($cmsNavItems as $navItem)
            @if($navItem['has_children'])
                <div class="w-full max-w-sm text-center" x-data="{ subOpen: {{ $navItem['is_branch_active'] ? 'true' : 'false' }} }">
                    <button type="button"
                            @click="subOpen = !subOpen"
                            class="text-xl uppercase tracking-widest font-bold inline-flex items-center gap-2 {{ $navItem['is_branch_active'] ? 'text-fiot-accent' : 'hover:text-white transition' }} cursor-pointer">
                        {{ $navItem['label'] }}
                        <svg class="w-4 h-4 transition-transform" :class="{ 'rotate-180': subOpen }" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </button>
                    <div x-show="subOpen" x-collapse class="flex flex-col items-center gap-3 mt-3">
                        @foreach($navItem['children'] as $child)
                            <a href="{{ $child['url'] }}" @click="open = false"
                               class="text-sm uppercase tracking-widest {{ $child['is_current'] ? 'text-fiot-accent' : 'text-fiot-gray hover:text-white' }} transition">
                                {{ $child['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <a href="{{ $navItem['url'] }}" @click="open = false"
                   class="text-xl uppercase tracking-widest font-bold {{ $navItem['is_current'] ? 'text-fiot-accent' : 'hover:text-white transition' }}">
                    {{ $navItem['label'] }}
                </a>
            @endif
        @endforeach

        <a href="{{ route('admission') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('admission') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Вступникам</a>
        <a href="{{ route('programs') }}" @click="open = false" class="text-sm uppercase tracking-widest text-fiot-gray {{ request()->routeIs('programs') ? '!text-fiot-accent' : 'hover:text-white transition' }}">Освітні програми</a>
        <a href="{{ route('syllabuses') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('syllabuses') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Студентам</a>
        <a href="{{ route('news') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('news*') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Новини</a>
        <a href="{{ route('partners') }}" @click="open = false" class="text-xl uppercase tracking-widest font-bold {{ request()->routeIs('partners') ? 'text-fiot-accent' : 'hover:text-white transition' }}">Партнери</a>
    </div>
</div>
