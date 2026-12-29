<?php

namespace App\Http\Controllers;

use App\Models\PageSection;
use Illuminate\View\View;

class DynamicPageController extends Controller
{
    private const MAX_DEPTH = 10;

    public function show(string $path): View
    {
        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            fn (string $segment): bool => $segment !== ''
        ));

        abort_if($segments === [] || count($segments) > self::MAX_DEPTH, 404);

        $parentId = null;
        $current = null;

        foreach ($segments as $segment) {
            $current = PageSection::query()
                ->select([
                    'id',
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
                ])
                ->where('is_published', true)
                ->where(function ($query) use ($segment): void {
                    $query->where('slug', $segment)
                        ->orWhere('key', $segment);
                })
                ->when(
                    $parentId === null,
                    fn ($query) => $query->whereNull('parent_id'),
                    fn ($query) => $query->where('parent_id', $parentId)
                )
                ->firstOrFail();

            $parentId = $current->id;
        }

        return view('pages.dynamic-section', [
            'section' => $current,
        ]);
    }
}
