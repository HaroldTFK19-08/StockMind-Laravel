<?php

namespace App\Modules\Shared\Contracts;

interface PushNotificadorInterface
{
    /**
     * Envía el mismo push a todos los dispositivos registrados del usuario.
     *
     * @param  array<string, mixed>  $data
     * @return array{enviados: int, fallidos: int, resultados: array<int, array<string, mixed>>}
     */
    public function enviarAUsuario(
        int $usuarioId,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array;
}
