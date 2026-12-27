<?php

namespace App\Filament\Resources\PageSections\Tables;

use App\Models\PageSection;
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
use Illuminate\Support\Str;

class PageSectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Назва')->searchable()->sortable(),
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
                    ->label(fn (PageSection $record): string => $record->is_published ? 'Приховати' : 'Опублікувати')
                    ->action(fn (PageSection $record) => $record->update(['is_published' => ! $record->is_published])),
                ReplicateAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $suffix = Str::lower(Str::random(4));
                        $data['key'] = ($data['key'] ?? 'section') . '-' . $suffix;
                        $data['slug'] = ($data['slug'] ?? 'section') . '-' . $suffix;
                        $data['title'] = ($data['title'] ?? 'Розділ') . ' (копія)';
                        $data['is_published'] = false;

                        return $data;
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publishSelected')
                        ->label('Опублікувати вибрані')
                        ->action(fn (Collection $records) => $records->each->update(['is_published' => true])),
                    BulkAction::make('unpublishSelected')
                        ->label('Приховати вибрані')
                        ->action(fn (Collection $records) => $records->each->update(['is_published' => false])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
