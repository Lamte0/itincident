<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OtpCode extends Model
{
    protected $fillable = [
        'user_id',
        'matricule',
        'challenge_token',
        'code_hash',
        'telephone',
        'attempts',
        'max_attempts',
        'resend_count',
        'last_sent_at',
        'expires_at',
        'used_at',
        'invalidated_at',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = [
        'challenge_token',
        'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'resend_count' => 'integer',
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    public function isInvalidated(): bool
    {
        return $this->invalidated_at !== null;
    }

    public function hasReachedMaxAttempts(): bool
    {
        return $this->attempts >= $this->max_attempts;
    }

    public function remainingAttempts(): int
    {
        return max(0, $this->max_attempts - $this->attempts);
    }

    /**
     * Masquer le numéro de téléphone pour l'affichage frontend.
     */
    public static function maskTelephone(string $telephone): string
    {
        $length = strlen($telephone);
        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        $prefix = str_starts_with($telephone, '+') ? substr($telephone, 0, 4) . ' ' : '';
        $suffix = substr($telephone, -4);

        return $prefix . '•••• ' . $suffix;
    }
}
