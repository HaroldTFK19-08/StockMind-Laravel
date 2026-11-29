<?php

namespace App\Modules\Notificaciones\Facades;

use App\Modules\Notificaciones\Models\PushSubscription;
use App\Modules\Notificaciones\Services\FirebasePushService;
use App\Modules\Notificaciones\Services\NotificacionConsultaService;
use App\Modules\Notificaciones\Services\PushSubscriptionService;
use App\Modules\Shared\Models\Notification;
use App\Modules\Usuarios\Models\User;

class NotificacionFacade
{
    public function __construct(
        private NotificacionConsultaService $notificacionConsultaService,
        private PushSubscriptionService $pushSubscriptionService,
        private FirebasePushService $firebasePushService
    ) {}

    public function listar(int $usuarioId)
    {
        return $this->notificacionConsultaService->listar($usuarioId);
    }

    public function contador(int $usuarioId): array
    {
        return $this->notificacionConsultaService->contador($usuarioId);
    }

    public function marcarLeida(int $usuarioId, int $notificacionId): Notification
    {
        return $this->notificacionConsultaService->marcarLeida($usuarioId, $notificacionId);
    }

    public function marcarTodasLeidas(int $usuarioId): int
    {
        return $this->notificacionConsultaService->marcarTodasLeidas($usuarioId);
    }

    public function registrarPush(User $usuario, string $token): PushSubscription
    {
        return $this->pushSubscriptionService->registrar($usuario, $token);
    }

    /** @return array<int, array<string, mixed>> */
    public function dispositivosPush(int $usuarioId): array
    {
        return $this->pushSubscriptionService->dispositivos($usuarioId);
    }

    public function eliminarPush(int $usuarioId, string $token): int
    {
        return $this->pushSubscriptionService->eliminar($usuarioId, $token);
    }

    public function eliminarTodosPush(int $usuarioId): int
    {
        return $this->pushSubscriptionService->eliminarTodos($usuarioId);
    }

    /** @return array<int, string> */
    public function tokensPush(int $usuarioId): array
    {
        return $this->pushSubscriptionService->tokens($usuarioId);
    }

    /**
     * Envía un push a un token concreto usando el mismo contenido que ya
     * produce el subsistema de notificaciones internas.
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string|null}
     */
    public function enviarPush(
        string $token,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        return $this->firebasePushService->enviarNotificacion(
            $token,
            $titulo,
            $cuerpo,
            $url,
            $data
        );
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<string, mixed>  $data
     * @return array{enviados: int, fallidos: int, resultados: array<int, array<string, mixed>>}
     */
    public function enviarPushMultiples(
        array $tokens,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        return $this->firebasePushService->enviarNotificacionesMultiples(
            $tokens,
            $titulo,
            $cuerpo,
            $url,
            $data
        );
    }

    public function validarConfiguracionPush(): bool
    {
        return $this->firebasePushService->validarConfiguracion();
    }

    /**
     * Envía un push a todos los dispositivos registrados del usuario.
     *
     * @param  array<string, mixed>  $data
     * @return array{enviados: int, fallidos: int, resultados: array<int, array<string, mixed>>}
     */
    public function enviarPushAUsuario(
        int $usuarioId,
        string $titulo,
        string $cuerpo,
        ?string $url = null,
        array $data = []
    ): array {
        $tokens = $this->pushSubscriptionService->tokens($usuarioId);

        if ($tokens === []) {
            return ['enviados' => 0, 'fallidos' => 0, 'resultados' => []];
        }

        return $this->firebasePushService->enviarNotificacionesMultiples(
            $tokens,
            $titulo,
            $cuerpo,
            $url,
            $data
        );
    }
}
