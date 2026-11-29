<?php

namespace App\Modules\Notificaciones\Models;

use App\Modules\Usuarios\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushSubscription extends Model
{
    use HasFactory;

    protected $table = 'push_subscriptions';

    protected $fillable = [
        'user_id',
        'token',
        'token_hash',
    ];

    protected $hidden = [
        'token',
        'token_hash',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Vista segura del token para listados y respuestas. */
    public function getTokenPreviewAttribute(): string
    {
        $token = (string) $this->token;

        return strlen($token) <= 12
            ? substr($token, 0, 3) . '...' . substr($token, -3)
            : substr($token, 0, 6) . '...' . substr($token, -6);
    }
}
