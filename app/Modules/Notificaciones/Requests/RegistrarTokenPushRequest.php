<?php

namespace App\Modules\Notificaciones\Requests;

use App\Modules\Shared\Requests\BaseFormRequest;

class RegistrarTokenPushRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => [
                'required',
                'string',
                'max:2048',
                'regex:/^\S+$/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'token.required' => 'El token FCM es obligatorio.',
            'token.string' => 'El token FCM debe ser texto.',
            'token.max' => 'El token FCM no puede superar los 2048 caracteres.',
            'token.regex' => 'El token FCM no puede contener espacios.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $token = $this->input('token');

        if (is_string($token)) {
            $this->merge(['token' => trim($token)]);
        }
    }
}
