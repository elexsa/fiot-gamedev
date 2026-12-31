<?php

namespace App\Filament\Forms\Components\RichEditor\Plugins;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class FileAttachmentPlugin implements RichContentPlugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('attachDocument')
                ->label('Прикріпити файл (.xlsx, .pdf, .docx)')
                ->icon(Heroicon::PaperClip)
                ->action(),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make('attachDocument')
                ->modalHeading('Завантажити файл у текст')
                ->modalSubmitActionLabel('Вставити посилання')
                ->schema(function (array $arguments): array {
                    $hasSelection = $this->hasTextSelection($arguments);

                    return [
                        FileUpload::make('file')
                            ->label('Файл (Excel, PDF, Word)')
                            ->disk('public')
                            ->directory('news-attachments')
                            ->maxSize(10240) // Обмеження розміру до 10 МБ (захист від DoS)
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
                                'application/vnd.ms-excel', // .xls
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            ])
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                                $file = is_array($state) ? Arr::first($state) : $state;

                                if ($file instanceof TemporaryUploadedFile && blank($get('link_text'))) {
                                    $set('link_text', $file->getClientOriginalName());
                                }
                            })
                            ->required(),

                        TextInput::make('link_text')
                            ->label('Текст посилання')
                            ->maxLength(255) // Обмеження довжини тексту
                            ->helperText('Використовується, якщо в тексті не виділено слово')
                            ->hidden($hasSelection)
                            ->dehydrated()
                            ->required(fn (Get $get): bool => ! $hasSelection && blank($get('link_text'))),
                    ];
                })
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $filePath = is_array($data['file']) ? Arr::first($data['file']) : $data['file'];

                    if (! is_string($filePath) || $filePath === '') {
                        return;
                    }

                    // Додатковий захист від Path Traversal (перевіряємо, що файл лежить у потрібній папці)
                    if (! str_starts_with($filePath, 'news-attachments/')) {
                        return;
                    }

                    $url = asset('storage/' . ltrim($filePath, '/'));
                    $selection = $arguments['editorSelection'] ?? null;

                    if ($this->hasTextSelection($arguments)) {
                        $component->runCommands(
                            [
                                EditorCommand::make(
                                    'setLink',
                                    arguments: [[
                                        'href' => $url,
                                        'target' => '_blank',
                                        'rel' => 'noopener noreferrer',
                                    ]],
                                ),
                            ],
                            editorSelection: $selection,
                        );

                        return;
                    }

                    // Видаляємо будь-які HTML-теги з тексту посилання перед екрануванням
                    $rawText = strip_tags(trim((string) ($data['link_text'] ?: basename($filePath))));
                    $text = e($rawText);

                    $extension = pathinfo($filePath, PATHINFO_EXTENSION);
                    $baseName = pathinfo($rawText, PATHINFO_FILENAME) ?: 'document';
                    $downloadName = e(Str::slug($baseName) . ($extension ? ".{$extension}" : ''));

                    $html = "<a href=\"{$url}\" download=\"{$downloadName}\" target=\"_blank\" rel=\"noopener noreferrer\">{$text}</a>";

                    $component->runCommands(
                        [
                            EditorCommand::make(
                                'insertContent',
                                arguments: [$html],
                            ),
                        ],
                        editorSelection: $selection,
                    );
                }),
        ];
    }

    protected function hasTextSelection(array $arguments): bool
    {
        $selection = $arguments['editorSelection'] ?? null;

        if (! is_array($selection)) {
            return false;
        }

        if (isset($selection['from'], $selection['to'])) {
            return $selection['from'] !== $selection['to'];
        }

        if (isset($selection['anchor'], $selection['head'])) {
            return $selection['anchor'] !== $selection['head'];
        }

        return false;
    }
}
