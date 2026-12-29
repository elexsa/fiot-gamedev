@extends('layouts.app')

@section('title', $section->title)
@section('meta_description', $section->meta_description ?? ($section->subtitle ?? $section->title))

@section('content')
    @php
        $allowedSizes = (array) config('cms.text_sizes', []);
        $allowedColors = (array) config('cms.text_colors', []);
        $alignMap = [
            'center' => 'text-center',
            'right' => 'text-right',
            'left' => 'text-left',
        ];
        $toneClasses = [
            'accent' => 'border-l-fiot-accent',
            'warning' => 'border-l-amber-400',
            'info' => 'border-l-fiot-primary',
        ];
        $cmsStyle = static function (array $item, string $defaultSize, string $defaultColor) use ($allowedSizes, $allowedColors): string {
            $size = array_key_exists($item['size'] ?? '', $allowedSizes) ? $item['size'] : $defaultSize;
            $color = array_key_exists($item['color'] ?? '', $allowedColors) ? $item['color'] : $defaultColor;

            return 'cms-size-' . $size . ' cms-color-' . $color;
        };
        $blocks = is_array($section->blocks) ? $section->blocks : [];
    @endphp

    <x-ui.page>
        <x-ui.page-header :title="$section->title" :subtitle="$section->subtitle ?? ''" />

        @if($blocks !== [])
            <div class="space-y-8 mb-20">
                @foreach($blocks as $block)
                    @php
                        $type = $block['type'] ?? null;
                        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                    @endphp

                    @if($type === 'heading')
                        @php $level = in_array($data['level'] ?? 'h2', ['h2', 'h3', 'h4'], true) ? $data['level'] : 'h2'; @endphp
                        <div class="pt-4">
                            <{{ $level }} class="font-bold tracking-tight {{ $cmsStyle($data, '3xl', 'white') }}">
                                {{ $data['text'] ?? '' }}
                            </{{ $level }}>
                        </div>

                    @elseif($type === 'rich_text')
                        <x-ui.card class="p-6 md:p-8">
                            <div
                                class="max-w-none {{ $cmsStyle($data, 'base', 'gray') }} [&_a]:text-fiot-accent [&_a:hover]:underline [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6">
                                {!! \App\Support\CmsSanitizer::sanitizeHtml($data['content'] ?? '') !!}
                            </div>
                        </x-ui.card>

                    @elseif($type === 'callout')
                        @php $toneClass = $toneClasses[$data['tone'] ?? 'info'] ?? $toneClasses['info']; @endphp
                        <x-ui.card class="p-6 md:p-7 border-l-4 {{ $toneClass }}">
                            @if(!empty($data['title']))
                                <h3 class="text-lg font-bold text-white mb-2">{{ $data['title'] }}</h3>
                            @endif
                            <p class="{{ $cmsStyle($data, 'sm', 'gray') }}">{{ $data['text'] ?? '' }}</p>
                        </x-ui.card>

                    @elseif($type === 'image' && !empty($data['path']))
                        <x-ui.card class="p-4 md:p-6 overflow-hidden">
                            <figure>
                                <img src="{{ Storage::disk('public')->url($data['path']) }}" alt="{{ $data['alt'] ?? $section->title }}"
                                    class="w-full max-h-[540px] object-cover rounded-xl border border-white/10">
                                @if(!empty($data['caption']))
                                    <figcaption class="text-sm text-fiot-gray mt-3">{{ $data['caption'] }}</figcaption>
                                @endif
                            </figure>
                        </x-ui.card>

                    @elseif($type === 'gallery' && !empty($data['images']))
                        <x-ui.card class="p-4 md:p-6">
                            @if(!empty($data['title']))
                                <h3 class="text-xl font-bold text-white mb-4">{{ $data['title'] }}</h3>
                            @endif
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                @foreach((array) $data['images'] as $imgPath)
                                    <img src="{{ Storage::disk('public')->url($imgPath) }}" alt="{{ $section->title }}"
                                        class="w-full h-56 object-cover rounded-xl border border-white/10">
                                @endforeach
                            </div>
                        </x-ui.card>

                    @elseif($type === 'links' && !empty($data['items']))
                        <x-ui.card class="p-6 md:p-8">
                            @if(!empty($data['group_title']))
                                <h3 class="text-xl font-bold text-white mb-5">{{ $data['group_title'] }}</h3>
                            @endif
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                @foreach((array) $data['items'] as $link)
                                    @php
                                        $safeUrl = \App\Support\CmsSanitizer::sanitizeUrl($link['url'] ?? '#');
                                        $linkColorKey = array_key_exists($link['color'] ?? '', $allowedColors) ? $link['color'] : 'white';
                                    @endphp
                                    <a href="{{ $safeUrl }}" @if(!empty($link['external']) && $safeUrl !== '#') target="_blank"
                                    rel="noopener noreferrer" @endif
                                        class="group block rounded-xl border border-white/10 bg-fiot-black/50 p-4 hover:border-fiot-primary transition">
                                        <div class="flex items-center justify-between gap-3">
                                            <span
                                                class="font-bold cms-color-{{ $linkColorKey }} group-hover:text-fiot-accent transition">{{ $link['label'] ?? '' }}</span>
                                            <span class="text-xs text-fiot-gray">↗</span>
                                        </div>
                                        @if(!empty($link['description']))
                                            <p class="text-sm text-fiot-gray mt-1">{{ $link['description'] }}</p>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </x-ui.card>

                    @elseif($type === 'table' && !empty($data['columns']))
                        @php $columns = array_values((array) $data['columns']); @endphp
                        <x-ui.card class="p-6 md:p-8 overflow-hidden">
                            @if(!empty($data['caption']))
                                <h3 class="text-xl font-bold text-white mb-4">{{ $data['caption'] }}</h3>
                            @endif
                            <div class="max-h-[70vh] overflow-auto rounded-xl border border-white/15 custom-scrollbar">
                                <table class="w-max min-w-full border-separate border-spacing-0 text-sm">
                                    <thead>
                                        <tr class="text-white">
                                            @foreach($columns as $col)
                                                @php $align = $alignMap[$col['align'] ?? 'left'] ?? 'text-left'; @endphp
                                                <th
                                                    class="sticky top-0 z-10 border-b border-r last:border-r-0 border-white/15 py-3 px-4 font-bold uppercase tracking-wider text-xs bg-[#0b0c0f] whitespace-nowrap {{ $align }}">
                                                    {{ $col['label'] ?? '' }}
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach((array) ($data['rows'] ?? []) as $row)
                                            @php $cells = array_values((array) ($row['cells'] ?? [])); @endphp
                                            <tr class="hover:bg-white/[0.03] transition">
                                                @foreach($columns as $idx => $col)
                                                    @php
                                                        $cell = is_array($cells[$idx] ?? null) ? $cells[$idx] : [];
                                                        $align = $alignMap[$col['align'] ?? 'left'] ?? 'text-left';
                                                        $renderedCell = \App\Support\CmsSanitizer::renderTableCellHtml($cell);
                                                    @endphp
                                                    <td
                                                        class="border-b border-r last:border-r-0 border-white/10 py-3 px-4 align-top min-w-[220px] {{ $align }} {{ $cmsStyle($cell, 'sm', 'gray') }} [&_a]:text-fiot-accent [&_a]:underline [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5">
                                                        {!! $renderedCell !== '' ? $renderedCell : '—' !!}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </x-ui.card>
                    @endif
                @endforeach
            </div>
        @else
            <x-ui.card class="p-6 mb-20">
                <p class="text-fiot-gray text-sm">Контент ще не додано.</p>
            </x-ui.card>
        @endif
    </x-ui.page>
@endsection