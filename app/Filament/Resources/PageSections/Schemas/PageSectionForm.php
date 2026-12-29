<?php

namespace App\Filament\Resources\PageSections\Schemas;

use App\Models\PageSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PageSectionForm
{
    public static function textSizeOptions(): array
    {
        return (array) config('cms.text_sizes', [
            'xs' => '12px',
            'sm' => '14px',
            'base' => '16px',
            'lg' => '18px',
            'xl' => '20px',
            '2xl' => '24px',
            '3xl' => '30px',
            '4xl' => '36px',
        ]);
    }

    public static function textColorOptions(): array
    {
        return (array) config('cms.text_colors', [
            'white' => 'Білий',
            'gray' => 'Сірий',
            'accent' => 'Неоновий зелений',
            'violet' => 'Фіолетовий',
            'sky' => 'Блакитний',
            'amber' => 'Бурштиновий',
            'rose' => 'Червоний',
        ]);
    }

    public static function configure(Schema $schema): Schema
    {
        $sizeOptions = self::textSizeOptions();
        $colorOptions = self::textColorOptions();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Структура та навігація')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('parent_id')
                            ->label('Батьківський розділ')
                            ->relationship('parent', 'title')
                            ->searchable()
                            ->preload()
                            ->placeholder('Кореневий розділ')
                            ->disableOptionWhen(
                                static fn (?string $value, ?PageSection $record): bool => $record !== null
                                    && filled($value)
                                    && (int) $value === (int) $record->id
                            ),

                        TextInput::make('title')
                            ->label('Заголовок')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(static function (?string $state, Set $set, ?PageSection $record): void {
                                if ($record !== null || blank($state)) {
                                    return;
                                }

                                $set('slug', PageSection::generateUniqueSlug($state));
                                $set('key', PageSection::generateUniqueKey($state));
                            }),

                        TextInput::make('slug')
                            ->label('URL-слаг')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        TextInput::make('key')
                            ->label('Ключ')
                            ->required()
                            ->maxLength(120)
                            ->unique(ignoreRecord: true),

                        TextInput::make('nav_label')
                            ->label('Назва у меню')
                            ->maxLength(120),

                        TextInput::make('sort_order')
                            ->label('Порядок')
                            ->numeric()
                            ->default(0),

                        Toggle::make('is_published')
                            ->label('Опубліковано')
                            ->default(true),

                        Toggle::make('show_in_nav')
                            ->label('Показувати в меню')
                            ->default(true),

                        Textarea::make('summary')
                            ->label('Короткий опис картки')
                            ->rows(2)
                            ->maxLength(500)
                            ->columnSpanFull(),

                        Textarea::make('subtitle')
                            ->label('Підзаголовок')
                            ->rows(2)
                            ->maxLength(500)
                            ->columnSpanFull(),

                        Textarea::make('meta_description')
                            ->label('Meta description')
                            ->rows(2)
                            ->maxLength(320)
                            ->columnSpanFull(),
                    ]),

                Section::make('Конструктор контенту')
                    ->columnSpanFull()
                    ->schema([
                        Builder::make('blocks')
                            ->label('Блоки')
                            ->collapsed()
                            ->cloneable()
                            ->reorderableWithButtons()
                            ->blockPickerColumns(2)
                            ->deleteAction(
                                static fn (Action $action) => $action->requiresConfirmation()
                            )
                            ->schema([
                                Block::make('heading')
                                    ->label('Заголовок')
                                    ->columns(3)
                                    ->schema([
                                        Select::make('level')
                                            ->label('Тег')
                                            ->options(['h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4'])
                                            ->default('h2')
                                            ->required(),
                                        Select::make('size')
                                            ->label('Розмір')
                                            ->options($sizeOptions)
                                            ->default('3xl'),
                                        Select::make('color')
                                            ->label('Колір')
                                            ->options($colorOptions)
                                            ->default('white'),
                                        TextInput::make('text')
                                            ->label('Текст')
                                            ->required()
                                            ->columnSpanFull(),
                                    ]),

                                Block::make('rich_text')
                                    ->label('Текст')
                                    ->schema([
                                        Group::make()
                                            ->columns(2)
                                            ->schema([
                                                Select::make('size')
                                                    ->label('Розмір')
                                                    ->options($sizeOptions)
                                                    ->default('base'),
                                                Select::make('color')
                                                    ->label('Колір')
                                                    ->options($colorOptions)
                                                    ->default('gray'),
                                            ]),
                                        RichEditor::make('content')
                                            ->label('Вміст')
                                            ->required(),
                                    ]),

                                Block::make('callout')
                                    ->label('Акцентний блок')
                                    ->columns(3)
                                    ->schema([
                                        Select::make('tone')
                                            ->label('Рамка')
                                            ->options([
                                                'info' => 'Фіолетова',
                                                'accent' => 'Неонова',
                                                'warning' => 'Попередження',
                                            ])
                                            ->default('info'),
                                        Select::make('size')
                                            ->label('Розмір')
                                            ->options($sizeOptions)
                                            ->default('sm'),
                                        Select::make('color')
                                            ->label('Колір')
                                            ->options($colorOptions)
                                            ->default('gray'),
                                        TextInput::make('title')
                                            ->label('Заголовок')
                                            ->columnSpanFull(),
                                        Textarea::make('text')
                                            ->label('Текст')
                                            ->rows(3)
                                            ->required()
                                            ->columnSpanFull(),
                                    ]),

                                Block::make('image')
                                    ->label('Картинка')
                                    ->columns(2)
                                    ->schema([
                                        FileUpload::make('path')
                                            ->label('Файл')
                                            ->disk('public')
                                            ->directory('page-sections')
                                            ->image()
                                            ->imageEditor()
                                            ->columnSpanFull()
                                            ->required(),
                                        TextInput::make('alt')->label('Alt'),
                                        TextInput::make('caption')->label('Підпис'),
                                    ]),

                                Block::make('gallery')
                                    ->label('Галерея')
                                    ->schema([
                                        TextInput::make('title')->label('Заголовок'),
                                        FileUpload::make('images')
                                            ->label('Зображення')
                                            ->disk('public')
                                            ->directory('page-sections/galleries')
                                            ->image()
                                            ->imageEditor()
                                            ->multiple()
                                            ->reorderable()
                                            ->required(),
                                    ]),

                                Block::make('links')
                                    ->label('Посилання')
                                    ->schema([
                                        TextInput::make('group_title')->label('Назва групи'),
                                        Repeater::make('items')
                                            ->label('Посилання')
                                            ->collapsed()
                                            ->cloneable()
                                            ->reorderableWithButtons()
                                            ->deleteAction(
                                                static fn (Action $action) => $action->requiresConfirmation()
                                            )
                                            ->schema([
                                                TextInput::make('label')->label('Назва')->required(),
                                                TextInput::make('url')->label('URL')->required(),
                                                Select::make('color')
                                                    ->label('Колір')
                                                    ->options($colorOptions)
                                                    ->default('white'),
                                                Toggle::make('external')->label('Нова вкладка')->default(true),
                                                TextInput::make('description')->label('Опис')->columnSpanFull(),
                                            ])
                                            ->columns(2),
                                    ]),

                                Block::make('table')
                                    ->label('Таблиця')
                                    ->schema([
                                        TextInput::make('caption')
                                            ->label('Заголовок таблиці')
                                            ->maxLength(255),

                                        Hidden::make('columns')->default([]),
                                        Hidden::make('rows')->default([]),

                                        ViewField::make('table_grid')
                                            ->label('Таблиця')
                                            ->view('filament.forms.components.cms-table-grid')
                                            ->dehydrated(false),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
