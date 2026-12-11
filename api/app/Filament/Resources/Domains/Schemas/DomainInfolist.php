<?php

namespace App\Filament\Resources\Domains\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class DomainInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('id')
                    ->label('ID'),
                TextEntry::make('container.name')
                    ->label('Container'),
                TextEntry::make('host'),
                TextEntry::make('kind'),
                TextEntry::make('record_type'),
                TextEntry::make('expected_target'),
                TextEntry::make('cdn_mode'),
                TextEntry::make('status')
                    ->badge(),
                TextEntry::make('status_reason')
                    ->placeholder('-'),
                TextEntry::make('check_attempts')
                    ->numeric(),
                TextEntry::make('checks_started_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('last_checked_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('next_check_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('verified_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('cert_expires_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }
}
