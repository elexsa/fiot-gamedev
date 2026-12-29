<?php

namespace App\Providers;

use App\Services\PageNavigationService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('components.navbar', function ($view): void {
            $view->with([
                'cmsNavSections' => app(PageNavigationService::class)->getTree(),
            ]);
        });
    }
}
