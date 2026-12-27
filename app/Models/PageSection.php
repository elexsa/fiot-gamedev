<?php

namespace App\Models;

use App\Services\PageNavigationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\CmsBlockNormalizer;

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
        });
    }


    public function getDisplayNavLabelAttribute(): string
    {
        return $this->nav_label ?: $this->title;
    }

    public function getPublicUrlAttribute(): string
    {
        $segments = [];
        $visited = [];
        $currentId = $this->id;
        $currentSegment = trim((string) ($this->slug ?: $this->key), '/');
        $parentId = $this->parent_id;

        if ($currentId !== null) {
            $visited[] = $currentId;
        }

        if ($currentSegment !== '') {
            array_unshift($segments, $currentSegment);
        }

        while ($parentId !== null && ! in_array($parentId, $visited, true)) {
            $visited[] = $parentId;

            $parent = self::query()
                ->select(['id', 'parent_id', 'key', 'slug'])
                ->find($parentId);

            if ($parent === null) {
                break;
            }

            $segment = trim((string) ($parent->slug ?: $parent->key), '/');
            if ($segment !== '') {
                array_unshift($segments, $segment);
            }

            $parentId = $parent->parent_id;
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

    private function wouldCreateCycle(int $candidateParentId): bool
    {
        $visited = [(int) $this->id];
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

    /**
     * @return array<int, int>
     */
    private function collectSubtreeIds(): array
    {
        $ids = [(int) $this->id];
        $frontier = [(int) $this->id];

        while ($frontier !== []) {
            $childrenIds = self::query()
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->map(static fn($id): int => (int) $id)
                ->all();

            $newIds = array_values(array_diff($childrenIds, $ids));
            if ($newIds === []) {
                break;
            }

            array_push($ids, ...$newIds);
            $frontier = $newIds;
        }

        return $ids;
    }

    private function deleteBlockFiles(): void
    {
        $disk = Storage::disk('public');
        $filesToDelete = [];

        foreach ((array) $this->blocks as $block) {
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
}
