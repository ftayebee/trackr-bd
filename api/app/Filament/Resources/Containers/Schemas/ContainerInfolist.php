<?php

namespace App\Filament\Resources\Containers\Schemas;

use App\Models\Container;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ContainerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('id')
                    ->label('ID'),
                TextEntry::make('public_id'),
                TextEntry::make('workspace.name')
                    ->label('Workspace'),
                TextEntry::make('region.name')
                    ->label('Region'),
                TextEntry::make('plan.name')
                    ->label('Plan'),
                TextEntry::make('name'),
                TextEntry::make('gtm_container_id')
                    ->placeholder('-'),
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('status_reason')
                    ->placeholder('-'),
                TextEntry::make('limit_state'),
                TextEntry::make('api_key_hint')
                    ->placeholder('-'),
                TextEntry::make('provisioned_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('deleted_at')
                    ->dateTime()
                    ->visible(fn (Container $record): bool => $record->trashed()),
            ]);
    }
}
