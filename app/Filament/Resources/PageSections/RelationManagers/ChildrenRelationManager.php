<?php

namespace App\Filament\Resources\PageSections\RelationManagers;

use App\Filament\Resources\PageSections\Schemas\PageSectionForm;
use App\Filament\Resources\PageSections\Tables\PageSectionsTable;
use App\Models\PageSection;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $title = 'Підрозділи';

    public function form(Schema $schema): Schema
    {
        return PageSectionForm::configure($schema);
    }

    public function table(Table $table): Table
    {
        return PageSectionsTable::configure($table)
            ->headerActions([
                CreateAction::make()
                    ->mutateFormDataUsing(static function (array $data): array {
                        if (blank($data['key'] ?? null)) {
                            $data['key'] = PageSection::generateUniqueKey((string) ($data['title'] ?? 'subsection'));
                        }

                        return $data;
                    }),
            ]);
    }
}
