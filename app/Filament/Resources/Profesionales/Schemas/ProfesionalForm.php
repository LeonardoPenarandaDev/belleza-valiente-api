<?php

namespace App\Filament\Resources\Profesionales\Schemas;

use App\Models\Profesional;
use App\Models\User;
use App\Support\Telefono;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * Los campos de la cuenta (nombre, correo, teléfono, contraseña) son de `users`;
 * las páginas Create/Edit los guardan en la usuaria vinculada.
 */
class ProfesionalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cuenta')
                    ->description('Con estos datos la profesional inicia sesión en la app.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nombre')
                            ->label('Nombre completo')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Correo')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->dehydrateStateUsing(fn (?string $state) => mb_strtolower(trim((string) $state)))
                            ->unique(
                                table: User::class,
                                column: 'email',
                                ignorable: fn (?Profesional $record) => $record?->user,
                                modifyRuleUsing: fn (Unique $rule) => $rule,
                            ),
                        TextInput::make('telefono')
                            ->label('Celular (WhatsApp)')
                            ->tel()
                            ->required()
                            ->helperText('10 dígitos, p. ej. 300 123 4567.')
                            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                                if (! Telefono::esValido($value)) {
                                    $fail('El teléfono debe ser un celular colombiano de 10 dígitos.');
                                }
                            })
                            ->dehydrateStateUsing(fn (?string $state) => Telefono::normalizar($state)),
                        TextInput::make('password')
                            ->label('Contraseña')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (string $operation) => $operation === 'create')
                            ->helperText(fn (string $operation) => $operation === 'edit'
                                ? 'Déjala vacía para no cambiarla.'
                                : 'Mínimo 8 caracteres. Entrégasela a la profesional en persona.'),
                    ]),
                Section::make('Perfil')
                    ->columns(2)
                    ->schema([
                        Textarea::make('bio')
                            ->label('Descripción')
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull(),
                        TextInput::make('anios_experiencia')
                            ->label('Años de experiencia')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(60),
                        CheckboxList::make('zonas')
                            ->label('Zonas que atiende')
                            ->relationship('zonas', 'nombre', fn ($query) => $query->activas()->orderBy('nombre'))
                            ->columns(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Estado')
                    ->columns(2)
                    ->schema([
                        Toggle::make('verificada')
                            ->label('Verificada por la fundación')
                            ->helperText('Solo las verificadas y activas aparecen a las clientas.'),
                        Toggle::make('activa')
                            ->label('Activa')
                            ->default(true)
                            ->helperText('Desactívala para pausarla sin quitarle la verificación.'),
                    ]),
            ]);
    }
}
