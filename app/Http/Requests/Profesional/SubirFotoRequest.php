<?php

namespace App\Http\Requests\Profesional;

use Illuminate\Foundation\Http\FormRequest;

class SubirFotoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // La app ya las reduce antes de subirlas; 5 MB es el máximo absoluto.
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
