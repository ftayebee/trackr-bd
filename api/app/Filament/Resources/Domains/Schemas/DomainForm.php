<?php

namespace App\Filament\Resources\Domains\Schemas;

use App\Enums\DomainStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/** Ops override form: only status fields are editable; DNS facts come from the verifier. */
class DomainForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('host')->disabled()->dehydrated(false),
                TextInput::make('kind')->disabled()->dehydrated(false),
                TextInput::make('expected_target')->disabled()->dehydrated(false),
                Select::make('status')
                    ->options(DomainStatus::class)
                    ->required(),
                Textarea::make('status_reason')
                    ->rows(3)
                    ->default(null),
                DateTimePicker::make('next_check_at')
                    ->helperText('Set to now to make the scheduler re-check on its next run.'),
            ]);
    }
}
