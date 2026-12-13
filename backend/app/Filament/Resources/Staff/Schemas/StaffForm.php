<?php

namespace App\Filament\Resources\Staff\Schemas;

use App\Domain\Identity\Enums\StaffRole;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class StaffForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('email')->email()->required()->maxLength(190)
                    ->unique(table: 'users', column: 'email', ignoreRecord: true),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->rule(Password::defaults())
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText('Leave empty to keep the current password.'),
                Toggle::make('is_active')->label('Active')->default(true)
                    ->helperText('Inactive staff cannot sign in. Staff are deactivated, never deleted, so the audit history stays.')
                    ->hiddenOn('create'),
            ])->columns(2),
            Section::make('Roles')->schema([
                CheckboxList::make('role_values')
                    ->label('Roles')
                    ->options(StaffRole::options())
                    ->descriptions([
                        StaffRole::Owner->value => 'Everything, including staff, settings and tracking code. Two-factor login required.',
                        StaffRole::Manager->value => 'Catalog, orders, content, appearance, delivery and reports. Two-factor login required.',
                        StaffRole::OrderSupport->value => 'Orders, customers and stock status.',
                        StaffRole::ContentEditor->value => 'Pages, SEO, menus, sections and banners.',
                    ])
                    ->required()
                    ->minItems(1),
            ]),
        ]);
    }
}
