<?php

use App\Http\Controllers\DisciplinesController;
use App\Http\Controllers\DynamicPageController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

// Home page
Route::get('/', [PageController::class, 'home'])->name('home');

// About the department page
Route::get('/about', [StaffController::class, 'about'])->name('about');

// Info about staff
Route::get('/staff/{staff}/details', [StaffController::class, 'details'])->name('staff.details');

// Students: syllabuses
Route::get('/syllabuses', [DisciplinesController::class, 'syllabuses'])->name('syllabuses');
Route::get('/syllabuses/diagram', [DisciplinesController::class, 'diagram'])->name('syllabuses.diagram');

// Admission page
Route::get('/admission', [PageController::class, 'admission'])->name('admission');

// Educational programs page
Route::get('/programs', [PageController::class, 'programs'])->name('programs');

// News
Route::get('/news', [NewsController::class, 'index'])->name('news');
Route::get('/news/{article:slug}', [NewsController::class, 'show'])->name('news.article');

// Partners page
Route::get('/partners', [PageController::class, 'partners'])->name('partners');

// Universal hierarchical CMS pages (any depth: /p/section or /p/section/sub/leaf)
Route::get('/p/{path}', [DynamicPageController::class, 'show'])
    ->where('path', '.*')
    ->name('pages.show');
