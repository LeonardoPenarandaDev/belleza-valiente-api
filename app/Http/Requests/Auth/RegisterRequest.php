<?php

namespace App\Http\Requests\Auth;

use App\Support\Telefono;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Registro público: solo crea clientas. Las profesionales las crea el admin. */
class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'telefono' => ['required', 'string', 'regex:'.Telefono::PATRON],
            'password' => ['required', 'string', Password::min(8)],
            'acepta_terminos' => ['accepted'],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'telefono.regex' => 'El teléfono debe ser un celular colombiano de 10 dígitos.',
            'acepta_terminos.accepted' => 'Debes aceptar los términos y la política de datos.',
            'email.unique' => 'Ya existe una cuenta con ese correo.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'telefono' => Telefono::normalizar($this->input('telefono')),
        ]);
    }
}
