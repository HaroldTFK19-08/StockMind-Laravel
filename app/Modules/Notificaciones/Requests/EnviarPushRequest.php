<?php

namespace App\Modules\Notificaciones\Requests;

use App\Modules\Shared\Requests\BaseFormRequest;

class EnviarPushRequest extends BaseFormRequest
{
    /** Reglas compartidas por todos los envíos push. */
    public static function reglasMensaje(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:150'],
            'cuerpo' => ['required', 'string', 'max:500'],
            'url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'data' => ['sometimes', 'array', 'max:20'],
        ];
    }

    public static function mensajesMensaje(): array
    {
        return [
            'titulo.required' => 'El título es obligatorio.',
            'titulo.max' => 'El título no puede superar los 150 caracteres.',
            'cuerpo.required' => 'El cuerpo es obligatorio.',
            'cuerpo.max' => 'El cuerpo no puede superar los 500 caracteres.',
            'url.url' => 'La URL de destino no es válida.',
            'data.array' => 'Los datos adicionales deben ser un objeto.',
            'data.max' => 'Los datos adicionales no pueden superar los 20 campos.',
        ];
    }

    public function rules(): array
    {
        return array_merge([
            'token' => [
                'required',
                'string',
                'max:2048',
                'regex:/^\S+$/',
            ],
        ], self::reglasMensaje());
    }

    public function messages(): array
    {
        return array_merge([
            'token.required' => 'El token FCM es obligatorio.',
            'token.regex' => 'El token FCM no puede contener espacios.',
        ], self::mensajesMensaje());
    }
}
