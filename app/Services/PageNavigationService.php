<?php

namespace App\Services;

use App\Models\PageSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PageNavigationService
{
    public const CACHE_KEY = 'cms_navigation_tree_array_v2';

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getTree(): Collection
    {
        $key = (string) config('cms.cache.navigation_key', self::CACHE_KEY);
        $ttl = now()->addMinutes(max(1, (int) config('cms.cache.navigation_ttl_minutes', 30)));

        $raw = Cache::get($key);

        if (is_array($raw) && $this->isValidTreeArray($raw)) {
            return collect($raw);
        }

        Cache::forget($key);

        $built = Cache::remember($key, $ttl, fn (): array => $this->buildTree());

        if (! is_array($built) || ! $this->isValidTreeArray($built)) {
            Cache::forget($key);

            return collect();
        }

        return collect($built);
    }

    public static function flushCache(): void
    {
        $keys = array_unique([
            self::CACHE_KEY,
            (string) config('cms.cache.navigation_key', self::CACHE_KEY),
            'cms_navigation_tree_array_v1',
            'cms_navigation_tree_v1',
            'cms_navigation_tree_v2',
        ]);

        foreach ($keys as $key) {
            if ($key !== '') {
                Cache::forget($key);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildTree(): array
    {
        $roots = PageSection::query()
            ->select(['id', 'parent_id', 'key', 'slug', 'title', 'nav_label', 'is_published', 'show_in_nav', 'sort_order'])
            ->whereNull('parent_id')
            ->where('is_published', true)
            ->where('show_in_nav', true)
            ->with([
                'publishedChildren' => fn ($q) => $q
                    ->select(['id', 'parent_id', 'key', 'slug', 'title', 'nav_label', 'is_published', 'show_in_nav', 'sort_order'])
                    ->where('show_in_nav', true),
            ])
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        $rootsById = $roots->keyBy('id');

        return $roots->map(function (PageSection $root) use ($rootsById): array {
            $rootPath = $this->buildPath($root, $rootsById);

            $children = ($root->publishedChildren ?? collect())
                ->filter(fn (PageSection $child): bool => (bool) $child->show_in_nav)
                ->map(function (PageSection $child) use ($rootPath): array {
                    $childSegment = trim((string) ($child->slug ?: $child->key), '/');
                    $childPath = trim($rootPath . '/' . $childSegment, '/');

                    return [
                        'id' => (int) $child->id,
                        'label' => (string) ($child->nav_label ?: $child->title),
                        'slug' => (string) $child->slug,
                        'path' => '/p/' . $childPath,
                        'url' => $childPath !== '' ? route('pages.show', ['path' => $childPath]) : '#',
                        'is_published' => (bool) $child->is_published,
                        'show_in_nav' => (bool) $child->show_in_nav,
                    ];
                })
                ->values()
                ->all();

            return [
                'id' => (int) $root->id,
                'label' => (string) ($root->nav_label ?: $root->title),
                'slug' => (string) $root->slug,
                'path' => '/p/' . $rootPath,
                'url' => $rootPath !== '' ? route('pages.show', ['path' => $rootPath]) : '#',
                'is_published' => (bool) $root->is_published,
                'show_in_nav' => (bool) $root->show_in_nav,
                'children' => $children,
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, PageSection>  $knownSections
     */
    private function buildPath(PageSection $section, Collection $knownSections): string
    {
        $segments = [];
        $current = $section;
        $visited = [];

        while ($current !== null && ! in_array($current->id, $visited, true)) {
            $visited[] = $current->id;
            $segment = trim((string) ($current->slug ?: $current->key), '/');

            if ($segment !== '') {
                array_unshift($segments, $segment);
            }

            if ($current->parent_id === null) {
                break;
            }

            $current = $knownSections->get($current->parent_id)
                ?? ($current->relationLoaded('parent') ? $current->parent : $current->parent()->first());
        }

        return implode('/', $segments);
    }

    /**
     * @param  array<mixed>  $items
     */
    private function isValidTreeArray(array $items): bool
    {
        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['label'], $item['url'], $item['children']) || ! is_array($item['children'])) {
                return false;
            }
        }

        return true;
    }
}
