<?php

namespace App\Services;

use App\Models\Matricule;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class OtpService
{
    public const TTL_MINUTES = 5;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;
    public const MAX_RESENDS = 3;

    public function __construct(
        protected TwilioSmsService $smsService
    ) {}

    /**
     * Crée une nouvelle tentative OTP, invalide les anciennes et envoie le code par SMS.
     *
     * @return array{challenge_token: string, masked_telephone: string, expires_in: int, resend_cooldown: int}
     */
    public function initiateChallenge(User $user, Matricule $matriculeRecord, Request $request): array
    {
        $telephone = $this->smsService->formatPhoneNumber((string) $matriculeRecord->telephone);
        if ($telephone === '') {
            throw new RuntimeException('Aucun numéro de téléphone valide enregistré dans le référentiel pour ce matricule.');
        }

        $plainCode = $this->generateSixDigitCode();
        $plainChallengeToken = Str::random(64);
        $hashedChallengeToken = hash('sha256', $plainChallengeToken);

        $otpRecord = DB::transaction(function () use ($user, $matriculeRecord, $hashedChallengeToken, $plainCode, $telephone, $request) {
            // Un seul code actif par utilisateur / tentative de connexion
            OtpCode::where('user_id', $user->id)
                ->whereNull('used_at')
                ->whereNull('invalidated_at')
                ->update(['invalidated_at' => now()]);

            return OtpCode::create([
                'user_id' => $user->id,
                'matricule' => $matriculeRecord->matricule,
                'challenge_token' => $hashedChallengeToken,
                'code_hash' => Hash::make($plainCode),
                'telephone' => $telephone,
                'attempts' => 0,
                'max_attempts' => self::MAX_ATTEMPTS,
                'resend_count' => 0,
                'last_sent_at' => now(),
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        try {
            $this->smsService->sendOtp($telephone, $plainCode, self::TTL_MINUTES);
        } catch (\Throwable $e) {
            // Aucun accès si l'envoi échoue : on invalide immédiatement le challenge créé
            $otpRecord->update(['invalidated_at' => now()]);
            throw $e;
        }

        return [
            'challenge_token' => $plainChallengeToken,
            'masked_telephone' => OtpCode::maskTelephone($telephone),
            'expires_in' => self::TTL_MINUTES * 60,
            'resend_cooldown' => self::RESEND_COOLDOWN_SECONDS,
        ];
    }

    /**
     * Vérifie le code OTP soumis par l'utilisateur.
     *
     * @return array{success: bool, status: int, message: string, user?: User, remaining_attempts?: int}
     */
    public function verifyChallenge(string $plainChallengeToken, string $code): array
    {
        $hashedToken = hash('sha256', $plainChallengeToken);

        return DB::transaction(function () use ($hashedToken, $code) {
            $otpRecord = OtpCode::where('challenge_token', $hashedToken)
                ->lockForUpdate()
                ->first();

            if (!$otpRecord) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Session de vérification OTP invalide ou expirée.',
                ];
            }

            if ($otpRecord->isUsed()) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Ce code OTP a déjà été utilisé.',
                ];
            }

            if ($otpRecord->isInvalidated()) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Ce code OTP n\'est plus valide. Veuillez vous reconnecter.',
                ];
            }

            if ($otpRecord->isExpired()) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => 'Ce code OTP a expiré. Veuillez demander un nouveau code.',
                ];
            }

            if ($otpRecord->hasReachedMaxAttempts()) {
                $otpRecord->update(['invalidated_at' => now()]);
                return [
                    'success' => false,
                    'status' => 429,
                    'message' => 'Nombre maximal de tentatives atteint. Veuillez vous reconnecter.',
                    'remaining_attempts' => 0,
                ];
            }

            $user = $otpRecord->user;
            $matriculeRecord = $user?->resolveMatriculeRecord();

            if (!$user || !$user->is_active || !$matriculeRecord || !$matriculeRecord->isActif()) {
                $otpRecord->update(['invalidated_at' => now()]);
                return [
                    'success' => false,
                    'status' => 403,
                    'message' => 'Votre compte ou matricule a été désactivé.',
                ];
            }

            if (!Hash::check($code, $otpRecord->code_hash)) {
                $otpRecord->attempts += 1;
                if ($otpRecord->attempts >= $otpRecord->max_attempts) {
                    $otpRecord->invalidated_at = now();
                }
                $otpRecord->save();

                $remaining = $otpRecord->remainingAttempts();
                $status = $remaining === 0 ? 429 : 422;
                $message = $remaining === 0
                    ? 'Nombre maximal de tentatives atteint. Veuillez vous reconnecter.'
                    : "Code OTP incorrect. Il vous reste {$remaining} tentative(s).";

                return [
                    'success' => false,
                    'status' => $status,
                    'message' => $message,
                    'remaining_attempts' => $remaining,
                ];
            }

            // Invalider le code immédiatement après utilisation
            $now = now();
            $otpRecord->update([
                'used_at' => $now,
                'invalidated_at' => $now,
            ]);

            return [
                'success' => true,
                'status' => 200,
                'message' => 'Connexion réussie',
                'user' => $user,
            ];
        });
    }

    /**
     * Renvoie un nouveau code OTP pour une session de challenge active.
     *
     * @return array{success: bool, status: int, message: string, masked_telephone?: string, expires_in?: int, resend_cooldown?: int, resends_remaining?: int, retry_after?: int}
     */
    public function resendChallenge(string $plainChallengeToken): array
    {
        $hashedToken = hash('sha256', $plainChallengeToken);

        $otpRecord = OtpCode::where('challenge_token', $hashedToken)->first();

        if (!$otpRecord) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Session de vérification OTP invalide.',
            ];
        }

        if ($otpRecord->isUsed()) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Ce code OTP a déjà été utilisé.',
            ];
        }

        if ($otpRecord->isInvalidated()) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Cette tentative de connexion a été invalidée. Veuillez vous reconnecter.',
            ];
        }

        $user = $otpRecord->user;
        $matriculeRecord = $user?->resolveMatriculeRecord();

        if (!$user || !$user->is_active || !$matriculeRecord || !$matriculeRecord->isActif()) {
            $otpRecord->update(['invalidated_at' => now()]);
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Votre compte ou matricule a été désactivé.',
            ];
        }

        $elapsedSeconds = (int) floor($otpRecord->last_sent_at->diffInSeconds(now(), false));
        if ($elapsedSeconds < self::RESEND_COOLDOWN_SECONDS) {
            $retryAfter = max(1, self::RESEND_COOLDOWN_SECONDS - $elapsedSeconds);
            return [
                'success' => false,
                'status' => 429,
                'message' => "Veuillez patienter {$retryAfter} seconde(s) avant de renvoyer un code.",
                'retry_after' => $retryAfter,
            ];
        }

        if ($otpRecord->resend_count >= self::MAX_RESENDS) {
            $otpRecord->update(['invalidated_at' => now()]);
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Nombre maximal de renvois atteint. Veuillez vous reconnecter.',
            ];
        }

        $telephone = $this->smsService->formatPhoneNumber((string) $matriculeRecord->telephone);
        if ($telephone === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Numéro de téléphone du référentiel invalide.',
            ];
        }

        $newCode = $this->generateSixDigitCode();

        try {
            $this->smsService->sendOtp($telephone, $newCode, self::TTL_MINUTES);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Impossible de renvoyer le code OTP par SMS. Veuillez réessayer.',
            ];
        }

        $otpRecord->update([
            'code_hash' => Hash::make($newCode),
            'telephone' => $telephone,
            'attempts' => 0,
            'resend_count' => $otpRecord->resend_count + 1,
            'last_sent_at' => now(),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Un nouveau code OTP a été envoyé par SMS.',
            'masked_telephone' => OtpCode::maskTelephone($telephone),
            'expires_in' => self::TTL_MINUTES * 60,
            'resend_cooldown' => self::RESEND_COOLDOWN_SECONDS,
            'resends_remaining' => max(0, self::MAX_RESENDS - $otpRecord->resend_count),
        ];
    }

    /**
     * Génère un code numérique aléatoire de 6 chiffres.
     */
    protected function generateSixDigitCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
