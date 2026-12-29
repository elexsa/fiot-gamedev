<?php

namespace App\Models;

use App\Services\PageNavigationService;
use App\Support\CmsBlockNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PageSection extends Model
{
    protected $fillable = [
        'parent_id',
        'key',
        'slug',
        'title',
        'nav_label',
        'subtitle',
        'summary',
        'meta_description',
        'blocks',
        'is_published',
        'show_in_nav',
        'sort_order',
    ];

    protected $casts = [
        'blocks' => 'array',
        'is_published' => 'boolean',
        'show_in_nav' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $section): void {
            if ($section->isDirty('blocks')) {
                $section->blocks = CmsBlockNormalizer::normalizeBlocks($section->blocks);
            }

            if ($section->parent_id !== null && $section->exists && (int) $section->parent_id === (int) $section->id) {
                $section->parent_id = null;
            }

            if ($section->parent_id !== null && $section->exists && $section->wouldCreateCycle((int) $section->parent_id)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Неможливо обрати батьківський розділ: виявлено цикл у структурі.',
                ]);
            }

            $ignoreId = $section->exists ? (int) $section->id : null;

            if (blank($section->key)) {
                $section->key = self::generateUniqueKey((string) ($section->title ?: 'section'), $ignoreId);
            }

            if (blank($section->slug)) {
                $section->slug = self::generateUniqueSlug((string) ($section->title ?: $section->key), $ignoreId);
            }
        });

        $flush = static function (): void {
            PageNavigationService::flushCache();
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function getDisplayNavLabelAttribute(): string
    {
        return $this->nav_label ?: $this->title;
    }

    public function getPublicUrlAttribute(): string
    {
        $nodes = self::query()
            ->select(['id', 'parent_id', 'key', 'slug'])
            ->get()
            ->keyBy('id');

        $segments = [];
        $visited = [];
        $current = [
            'id' => (int) ($this->id ?? 0),
            'parent_id' => $this->parent_id !== null ? (int) $this->parent_id : null,
            'key' => $this->key,
            'slug' => $this->slug,
        ];

        while ($current !== null) {
            $id = $current['id'];
            if ($id !== 0 && in_array($id, $visited, true)) {
                break;
            }
            if ($id !== 0) {
                $visited[] = $id;
            }

            $segment = trim((string) ($current['slug'] ?: $current['key']), '/');
            if ($segment !== '') {
                array_unshift($segments, $segment);
            }

            $parentId = $current['parent_id'];
            if ($parentId === null || ! $nodes->has($parentId)) {
                break;
            }

            $parent = $nodes->get($parentId);
            $current = [
                'id' => (int) $parent->id,
                'parent_id' => $parent->parent_id !== null ? (int) $parent->parent_id : null,
                'key' => $parent->key,
                'slug' => $parent->slug,
            ];
        }

        return $segments === []
            ? '#'
            : route('pages.show', ['path' => implode('/', $segments)]);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('sort_order')
            ->orderBy('title');
    }

    public function publishedChildren(): HasMany
    {
        return $this->children()->where('is_published', true);
    }

    public function wouldCreateCycle(int $candidateParentId): bool
    {
        $visited = $this->exists ? [(int) $this->id] : [];
        $currentId = $candidateParentId;

        while ($currentId !== null) {
            if (in_array($currentId, $visited, true)) {
                return true;
            }

            $visited[] = $currentId;
            $nextParentId = self::query()
                ->whereKey($currentId)
                ->value('parent_id');

            $currentId = $nextParentId !== null ? (int) $nextParentId : null;
        }

        return false;
    }

    public function deleteBlockFiles(): void
    {
        $disk = Storage::disk('public');
        $filesToDelete = [];

        foreach ((array) $this->blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = $block['type'] ?? null;
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            if ($type === 'image' && is_string($data['path'] ?? null) && $data['path'] !== '') {
                $filesToDelete[] = $data['path'];
            }

            if ($type === 'gallery' && is_array($data['images'] ?? null)) {
                foreach ($data['images'] as $path) {
                    if (is_string($path) && $path !== '') {
                        $filesToDelete[] = $path;
                    }
                }
            }
        }

        if ($filesToDelete !== []) {
            $disk->delete(array_values(array_unique($filesToDelete)));
        }
    }

    public static function generateUniqueKey(string $source, ?int $ignoreId = null): string
    {
        return self::generateUniqueColumnValue('key', $source, 120, $ignoreId);
    }

    public static function generateUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        return self::generateUniqueColumnValue('slug', $source, 255, $ignoreId);
    }

    private static function generateUniqueColumnValue(
        string $column,
        string $source,
        int $maxLength,
        ?int $ignoreId = null
    ): string {
        $base = Str::slug($source) ?: 'section';
        $suffixLen = 6;
        $base = Str::limit($base, max(1, $maxLength - $suffixLen), '');

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $candidate = $base.'-'.Str::lower(Str::random(5));
            $query = static::query()->where($column, $candidate);

            if ($ignoreId !== null) {
                $query->whereKeyNot($ignoreId);
            }

            if (! $query->exists()) {
                return $candidate;
            }
        }

        $fallbackSuffix = substr(hash('sha256', uniqid('', true).microtime(true)), 0, 8);

        return Str::limit($base, max(1, $maxLength - 9), '').'-'.$fallbackSuffix;
    }
}
