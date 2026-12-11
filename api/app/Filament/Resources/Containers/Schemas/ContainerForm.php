<?php

namespace App\Filament\Resources\Containers\Schemas;

use App\Enums\ContainerStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ContainerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('public_id')
                    ->disabled()
                    ->dehydrated(false),
                Select::make('workspace_id')
                    ->relationship('workspace', 'name')
                    ->disabled()
                    ->dehydrated(false),
                Select::make('region_id')
                    ->relationship('region', 'name')
                    ->disabled()
                    ->dehydrated(false)
                    ->helperText('Region cannot be changed after creation.'),
                Select::make('plan_id')
                    ->relationship('plan', 'name')
                    ->required(),
                TextInput::make('name')
                    ->required(),
                TextInput::make('gtm_container_id')
                    ->default(null),
                Select::make('status')
                    ->options(ContainerStatus::class)
                    ->default('awaiting_config')
                    ->required(),
                TextInput::make('status_reason')
                    ->default(null),
                TextInput::make('limit_state')
                    ->required()
                    ->default('ok'),

                DateTimePicker::make('provisioned_at'),
            ]);
    }
}
