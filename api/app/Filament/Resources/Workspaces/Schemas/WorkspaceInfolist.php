<?php

namespace App\Filament\Resources\Workspaces\Schemas;

use App\Models\Workspace;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class WorkspaceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('id')
                    ->label('ID'),
                TextEntry::make('name'),
                TextEntry::make('owner.name')
                    ->label('Owner'),
                TextEntry::make('region_scope'),
                TextEntry::make('billing_country')
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('deleted_at')
                    ->dateTime()
                    ->visible(fn (Workspace $record): bool => $record->trashed()),
            ]);
    }
}
