<?php

namespace App\Modules\Notificaciones\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notificaciones\Facades\NotificacionFacade;
use App\Modules\Notificaciones\Requests\EliminarTokenPushRequest;
use App\Modules\Notificaciones\Requests\EnviarPushAUsuarioRequest;
use App\Modules\Notificaciones\Requests\EnviarPushMultiplesRequest;
use App\Modules\Notificaciones\Requests\EnviarPushRequest;
use App\Modules\Notificaciones\Requests\RegistrarTokenPushRequest;
use App\Modules\Shared\Controllers\Concerns\RespondeApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificacionesController extends Controller
{
    use RespondeApi;

    public function __construct(
        private NotificacionFacade $notificacionFacade
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $this->notificacionFacade->listar($request->user()->id)
        );
    }

    public function contador(Request $request): JsonResponse
    {
        return response()->json(
            $this->notificacionFacade->contador($request->user()->id)
        );
    }

    public function marcarLeida(Request $request, int $notificacion): JsonResponse
    {
        return response()->json([
            'message' => 'Notificación marcada como leída.',
            'data' => $this->notificacionFacade->marcarLeida(
                $request->user()->id,
                $notificacion
            ),
        ]);
    }

    public function marcarTodasLeidas(Request $request): JsonResponse
    {
        $cantidad = $this->notificacionFacade->marcarTodasLeidas($request->user()->id);

        return response()->json([
            'message' => "Se marcaron {$cantidad} notificaciones como leídas.",
            'cantidad' => $cantidad,
        ]);
    }

    public function registrarPush(RegistrarTokenPushRequest $request): JsonResponse
    {
        $suscripcion = $this->notificacionFacade->registrarPush(
            $request->user(),
            $request->validated('token')
        );

        return $this->creado('Dispositivo push', [
            'id' => $suscripcion->id,
            'token_preview' => $suscripcion->token_preview,
        ]);
    }

    public function dispositivosPush(Request $request): JsonResponse
    {
        return response()->json(
            $this->notificacionFacade->dispositivosPush($request->user()->id)
        );
    }

    public function eliminarPush(EliminarTokenPushRequest $request): JsonResponse
    {
        $eliminados = $this->notificacionFacade->eliminarPush(
            $request->user()->id,
            $request->validated('token')
        );

        if ($eliminados === 0) {
            throw ValidationException::withMessages([
                'token' => ['El dispositivo no está registrado para este usuario.'],
            ]);
        }

        return $this->eliminado('Dispositivo push');
    }

    public function eliminarTodosPush(Request $request): JsonResponse
    {
        $cantidad = $this->notificacionFacade->eliminarTodosPush($request->user()->id);

        return response()->json([
            'message' => "Se eliminaron {$cantidad} dispositivos push.",
            'cantidad' => $cantidad,
        ]);
    }

    /** Estado de la configuración de Firebase (solo administradores). */
    public function estadoPush(): JsonResponse
    {
        $this->notificacionFacade->validarConfiguracionPush();

        return response()->json([
            'valido' => true,
            'project_id' => config('services.firebase.project_id'),
        ]);
    }

    /** Envía un push a un token FCM concreto (solo administradores). */
    public function enviarPush(EnviarPushRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $resultado = $this->notificacionFacade->enviarPush(
            $datos['token'],
            $datos['titulo'],
            $datos['cuerpo'],
            $datos['url'] ?? null,
            $datos['data'] ?? []
        );

        return response()->json([
            'message' => 'Notificación push enviada.',
            'data' => $resultado,
        ]);
    }

    /** Envía un push a todos los dispositivos de un usuario (solo administradores). */
    public function enviarPushAUsuario(EnviarPushAUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $resultado = $this->notificacionFacade->enviarPushAUsuario(
            (int) $datos['user_id'],
            $datos['titulo'],
            $datos['cuerpo'],
            $datos['url'] ?? null,
            $datos['data'] ?? []
        );

        return response()->json([
            'message' => 'Notificaciones push procesadas.',
            'data' => $resultado,
        ]);
    }

    /** Envía el mismo push a varios tokens (solo administradores). */
    public function enviarPushMultiples(EnviarPushMultiplesRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $resultado = $this->notificacionFacade->enviarPushMultiples(
            $datos['tokens'],
            $datos['titulo'],
            $datos['cuerpo'],
            $datos['url'] ?? null,
            $datos['data'] ?? []
        );

        return response()->json([
            'message' => 'Notificaciones push procesadas.',
            'data' => $resultado,
        ]);
    }
}
