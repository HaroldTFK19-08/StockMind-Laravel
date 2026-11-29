<?php

use App\Modules\Notificaciones\Controllers\NotificacionesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'rol:Administrador,Instructor,Aprendiz,Cuenta-dante'])
    ->prefix('notificaciones')
    ->group(function () {
        // ASMR-34/37: notificaciones para usuarios autenticados
        Route::get('contador', [NotificacionesController::class, 'contador']);
        Route::patch('leer-todas', [NotificacionesController::class, 'marcarTodasLeidas']);
        Route::patch('{notificacion}/leida', [NotificacionesController::class, 'marcarLeida'])
            ->whereNumber('notificacion');
        Route::get('/', [NotificacionesController::class, 'index']);

        // Registro seguro de tokens FCM (mismo dominio de notificaciones)
        Route::prefix('push')->group(function () {
            Route::post('registrar', [NotificacionesController::class, 'registrarPush']);
            Route::get('dispositivos', [NotificacionesController::class, 'dispositivosPush']);
            Route::delete('eliminar', [NotificacionesController::class, 'eliminarPush']);
            Route::delete('dispositivos', [NotificacionesController::class, 'eliminarTodosPush']);

            // Envío: solo administradores y con límite de peticiones
            Route::middleware(['role:Administrador', 'throttle:20,1'])->group(function () {
                Route::get('configuracion', [NotificacionesController::class, 'estadoPush']);
                Route::post('enviar', [NotificacionesController::class, 'enviarPush']);
                Route::post('enviar-usuario', [NotificacionesController::class, 'enviarPushAUsuario']);
                Route::post('enviar-multiples', [NotificacionesController::class, 'enviarPushMultiples']);
            });
        });
    });
