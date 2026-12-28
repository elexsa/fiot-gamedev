<?php

namespace App\Services;

use App\Models\PageSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PageNavigationService
{
    public const CACHE_KEY = 'cms_navigation_tree_array';

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getTree(): Collection
    {
        $key = $this->cacheKey();
        $ttl = now()->addMinutes(max(1, (int) config('cms.cache.navigation_ttl_minutes', 30)));

        $raw = Cache::get($key);
        if (is_array($raw) && $this->isValidTreeArray($raw)) {
            return collect($raw);
        }

        $built = $this->buildTree();

        if ($this->isValidTreeArray($built)) {
            Cache::put($key, $built, $ttl);

            return collect($built);
        }

        Cache::forget($key);

        return collect();
    }

    public static function flushCache(): void
    {
        $keys = array_values(array_unique(array_filter([
            self::CACHE_KEY,
            (string) config('cms.cache.navigation_key', self::CACHE_KEY),
        ])));

        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }

    private function cacheKey(): string
    {
        $configured = (string) config('cms.cache.navigation_key', self::CACHE_KEY);

        return $configured !== '' ? $configured : self::CACHE_KEY;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildTree(): array
    {
        $sections = PageSection::query()
            ->select(['id', 'parent_id', 'key', 'slug', 'title', 'nav_label', 'is_published', 'show_in_nav', 'sort_order'])
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        $byId = $sections->keyBy('id');
        $childrenByParent = $sections
            ->whereNotNull('parent_id')
            ->groupBy(static fn (PageSection $item): int => (int) $item->parent_id);

        $roots = $sections->filter(
            static fn (PageSection $item): bool => $item->parent_id === null && (bool) $item->show_in_nav
        );

        return $roots->map(function (PageSection $root) use ($byId, $childrenByParent): array {
            $rootPath = $this->buildPath($root, $byId);

            $children = ($childrenByParent->get((int) $root->id) ?? collect())
                ->filter(static fn (PageSection $child): bool => (bool) $child->show_in_nav)
                ->map(function (PageSection $child) use ($rootPath): array {
                    $childSegment = trim((string) ($child->slug ?: $child->key), '/');
                    $childPath = trim($rootPath.'/'.$childSegment, '/');

                    return [
                        'id' => (int) $child->id,
                        'label' => (string) ($child->nav_label ?: $child->title),
                        'slug' => (string) $child->slug,
                        'path' => $childPath,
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
                'path' => $rootPath,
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

            $current = $knownSections->get($current->parent_id);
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
