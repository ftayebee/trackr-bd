<?php

namespace App\Filament\Resources\AuditLogs\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class AuditLogForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('workspace_id')
                    ->relationship('workspace', 'name'),
                Select::make('actor_id')
                    ->relationship('actor', 'name')
                    ->default(null),
                TextInput::make('action')
                    ->required(),
                TextInput::make('subject_type')
                    ->default(null),
                TextInput::make('subject_id')
                    ->default(null),
                TextInput::make('properties')
                    ->default(null),
                TextInput::make('ip_hash')
                    ->default(null),
            ]);
    }
}
