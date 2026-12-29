<?php

namespace App\Filament\Resources\PageSections\Tables;

use App\Models\PageSection;
use App\Services\PageNavigationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class PageSectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Заголовок')->searchable()->sortable(),
                TextColumn::make('nav_label')->label('Назва у меню')->searchable()->sortable(),
                TextColumn::make('parent.title')->label('Батьківський розділ')->placeholder('Корінь')->badge()->sortable(),
                TextColumn::make('slug')->label('Слаг')->toggleable(),
                TextColumn::make('children_count')->label('Підрозділів')->counts('children')->badge(),
                IconColumn::make('show_in_nav')->label('В меню')->boolean(),
                IconColumn::make('is_published')->label('Опубліковано')->boolean(),
                TextColumn::make('updated_at')->label('Оновлено')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('parent_id')->label('Розділ')->relationship('parent', 'title'),
                TernaryFilter::make('is_published')->label('Публікація'),
                TernaryFilter::make('show_in_nav')->label('В меню'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
                Action::make('togglePublish')
                    ->label(static fn (PageSection $record): string => $record->is_published ? 'Приховати' : 'Опублікувати')
                    ->action(static fn (PageSection $record) => $record->update(['is_published' => ! $record->is_published])),
                ReplicateAction::make()
                    ->mutateRecordDataUsing(static function (array $data): array {
                        $baseTitle = (string) ($data['title'] ?? 'Розділ');
                        $data['key'] = PageSection::generateUniqueKey((string) ($data['key'] ?? $baseTitle));
                        $data['slug'] = PageSection::generateUniqueSlug((string) ($data['slug'] ?? $baseTitle));
                        $data['title'] = $baseTitle.' (копія)';
                        $data['is_published'] = false;

                        return $data;
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publishSelected')
                        ->label('Опублікувати вибрані')
                        ->action(static function (Collection $records): void {
                            PageSection::query()->whereKey($records->modelKeys())->update(['is_published' => true]);
                            PageNavigationService::flushCache();
                        }),
                    BulkAction::make('unpublishSelected')
                        ->label('Приховати вибрані')
                        ->action(static function (Collection $records): void {
                            PageSection::query()->whereKey($records->modelKeys())->update(['is_published' => false]);
                            PageNavigationService::flushCache();
                        }),
                    DeleteBulkAction::make()
                        ->after(static fn () => PageNavigationService::flushCache()),
                ]),
            ]);
    }
}
