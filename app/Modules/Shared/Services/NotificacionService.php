<?php

namespace App\Modules\Shared\Services;

use App\Modules\Ambientes\Models\Environment;
use App\Modules\Shared\Contracts\PushNotificadorInterface;
use App\Modules\Shared\Enums\EstadoUsuario;
use App\Modules\Shared\Enums\TipoNotificacion;
use App\Modules\Shared\Models\Notification;
use App\Modules\Usuarios\Models\Danteaccount;
use App\Modules\Usuarios\Models\User;
use Throwable;

/**
 * Subsistema compartido: crea notificaciones internas y resuelve destinatarios.
 */
class NotificacionService
{
    public function __construct(
        private PushNotificadorInterface $pushNotificador
    ) {}

    public function aUsuario(
        int $usuarioId,
        string $titulo,
        string $mensaje,
        TipoNotificacion|string $tipo = TipoNotificacion::General,
        array $data = []
    ): Notification {
        $tipoValor = $tipo instanceof TipoNotificacion ? $tipo->value : $tipo;

        $notificacion = Notification::create([
            'user_id' => $usuarioId,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'tipo' => $tipoValor,
            'leida' => false,
            'data' => $data === [] ? null : $data,
        ]);

        $this->enviarPushAutomatico(
            $usuarioId,
            $titulo,
            $mensaje,
            $tipoValor,
            $data,
            $notificacion->id
        );

        return $notificacion;
    }

    /**
     * Crea una notificación por cada usuario activo indicado, sin duplicados.
     *
     * @param  array<int, int|string|null>  $usuarioIds
     * @param  array<int, int|string|null>  $exceptuar
     * @return \Illuminate\Support\Collection<int, Notification>
     */
    public function aUsuarios(
        array $usuarioIds,
        string $titulo,
        string $mensaje,
        TipoNotificacion|string $tipo = TipoNotificacion::General,
        array $data = [],
        array $exceptuar = []
    ) {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => is_numeric($id) ? (int) $id : null,
            $usuarioIds
        ))));
        $excluidos = array_map('intval', array_filter($exceptuar, 'is_numeric'));
        $ids = array_diff($ids, $excluidos);

        if ($ids === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where('estado', EstadoUsuario::Activo->value)
            ->pluck('id')
            ->map(fn (int $id) => $this->aUsuario($id, $titulo, $mensaje, $tipo, $data));
    }

    /**
     * @param  string|array<int, string>  $roles
     */
    public function aRol(
        string|array $roles,
        string $titulo,
        string $mensaje,
        TipoNotificacion|string $tipo = TipoNotificacion::General,
        array $data = []
    ) {
        return $this->aUsuarios(
            $this->idsConRol($roles),
            $titulo,
            $mensaje,
            $tipo,
            $data
        );
    }

    /**
     * @return array<int, int>
     */
    public function idsConRol(string|array $roles): array
    {
        $roles = is_array($roles) ? $roles : [$roles];

        return User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('rol', $roles))
            ->where('estado', EstadoUsuario::Activo->value)
            ->pluck('id')
            ->all();
    }

    /**
     * Cuentadantes vigentes (y activos) a cargo de un ambiente.
     *
     * @return array<int, int>
     */
    public function idsCuentadantesDeAmbiente(int $ambienteId): array
    {
        return $this->idsCuentadantesDeAmbientes([$ambienteId]);
    }

    /**
     * Cuentadantes vigentes (y activos) a cargo de varios ambientes.
     *
     * @param  array<int, int>  $ambienteIds
     * @return array<int, int>
     */
    public function idsCuentadantesDeAmbientes(array $ambienteIds): array
    {
        $ambienteIds = array_values(array_unique(array_filter(array_map('intval', $ambienteIds))));
        if ($ambienteIds === []) {
            return [];
        }

        return Danteaccount::query()
            ->whereIn('environment_id', $ambienteIds)
            ->whereNull('fecha_fin')
            ->whereHas('user', function ($query) {
                $query->where('estado', EstadoUsuario::Activo->value)
                    ->whereHas('roles', fn ($roles) => $roles->where('rol', 'Cuenta-dante'));
            })
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Instructor responsable de un ambiente, si lo tiene y está activo.
     *
     * @return array<int, int>
     */
    public function idsInstructoresDeAmbiente(int $ambienteId): array
    {
        return $this->idsInstructoresDeAmbientes([$ambienteId]);
    }

    /**
     * Instructores responsables activos de varios ambientes.
     *
     * @param  array<int, int>  $ambienteIds
     * @return array<int, int>
     */
    public function idsInstructoresDeAmbientes(array $ambienteIds): array
    {
        $ambienteIds = array_values(array_unique(array_filter(array_map('intval', $ambienteIds))));
        if ($ambienteIds === []) {
            return [];
        }

        return Environment::query()
            ->whereIn('id', $ambienteIds)
            ->whereHas('teacher.user', fn ($query) => $query->where('estado', EstadoUsuario::Activo->value))
            ->with('teacher:id,user_id')
            ->get(['id', 'teacher_id'])
            ->pluck('teacher.user_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function marcarLeida(Notification $notificacion): void
    {
        $notificacion->update(['leida' => true]);
    }

    public function marcarTodasLeidas(int $usuarioId): int
    {
        return Notification::query()
            ->where('user_id', $usuarioId)
            ->where('leida', false)
            ->update(['leida' => true]);
    }

    /**
     * Toda notificación interna (cambio de roles, asignaciones, reportes, etc.)
     * se refleja también como push en los dispositivos del usuario.
     *
     * El envío es tolerante a fallos: Firebase caído o sin configurar nunca
     * debe impedir que se registre la notificación interna.
     *
     * @param  array<string, mixed>  $data
     */
    private function enviarPushAutomatico(
        int $usuarioId,
        string $titulo,
        string $mensaje,
        string $tipo,
        array $data,
        int $notificacionId
    ): void {
        if (! (bool) config('services.firebase.push_enabled', true)) {
            return;
        }

        if (! config('services.firebase.project_id')) {
            return;
        }

        try {
            $this->pushNotificador->enviarAUsuario(
                $usuarioId,
                $titulo,
                $mensaje,
                null,
                array_merge($data, [
                    'notificacion_id' => $notificacionId,
                    'tipo' => $tipo,
                ])
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
