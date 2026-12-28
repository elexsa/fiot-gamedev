<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_sections', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('page_sections')
                ->cascadeOnDelete();

            $table->string('key')->unique();
            $table->string('slug')->nullable();
            $table->string('title');
            $table->string('nav_label', 120)->nullable();
            $table->string('subtitle', 500)->nullable();
            $table->string('summary', 500)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->json('blocks')->nullable();

            $table->boolean('is_published')->default(true);
            $table->boolean('show_in_nav')->default(true);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index(['parent_id', 'is_published', 'show_in_nav', 'sort_order'], 'page_sections_tree_nav_idx');
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_sections');
    }
};
