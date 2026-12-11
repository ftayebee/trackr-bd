<?php

namespace App\Filament\Resources\Domains\Tables;

use App\Models\Domain;
use App\Services\DomainVerifier;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DomainsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('container.name')
                    ->searchable(),
                TextColumn::make('host')
                    ->searchable(),
                TextColumn::make('kind')
                    ->searchable(),
                TextColumn::make('record_type')
                    ->searchable(),
                TextColumn::make('expected_target')
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->searchable(),
                TextColumn::make('status_reason')
                    ->limit(50)
                    ->tooltip(fn (Domain $record) => $record->status_reason),
                TextColumn::make('check_attempts')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('checks_started_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('last_checked_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('next_check_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('verified_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('cert_expires_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('checkNow')
                    ->label('Check DNS')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (Domain $record) => ! $record->isBuiltin())
                    ->action(function (Domain $record) {
                        if (! $record->status->isChecking()) {
                            $record->restartChecks();
                        }
                        app(DomainVerifier::class)->verify($record->load('container.region'));
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
