<?php

namespace App\Services;

use App\Models\Matricule;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TwilioSmsService
{
    /**
     * Envoie un code OTP à 6 chiffres par SMS au numéro fourni.
     */
    public function sendOtp(string $telephone, string $code, int $ttlMinutes = 5): bool
    {
        $formattedPhone = $this->formatPhoneNumber($telephone);
        if ($formattedPhone === '') {
            throw new RuntimeException('Numéro de téléphone invalide pour l\'envoi du code OTP.');
        }

        $body = sprintf(
            'DGTCP - Votre code de verification OTP est : %s. Valable %d minutes. Ne le partagez avec personne.',
            $code,
            $ttlMinutes
        );

        $driver = strtolower((string) config('services.twilio.driver', 'log'));

        if (in_array($driver, ['log', 'simulate', 'array'], true)) {
            if (app()->environment('local', 'testing')) {
                Log::info('Simulation SMS OTP DGTCP', [
                    'destinataire' => OtpCode::maskTelephone($formattedPhone),
                    'code' => $code,
                    'expire_dans_minutes' => $ttlMinutes,
                ]);
            }

            return true;
        }

        return $this->sendViaTwilio($formattedPhone, $body);
    }

    /**
     * Envoie un SMS via l'API REST officielle de Twilio (Messages Resource).
     */
    protected function sendViaTwilio(string $to, string $body): bool
    {
        $accountSid = trim((string) config('services.twilio.account_sid'));
        $authToken = trim((string) config('services.twilio.auth_token'));
        $fromNumber = trim((string) config('services.twilio.phone_number'));

        if ($accountSid === '' || $authToken === '' || $fromNumber === '') {
            Log::error('Envoi SMS Twilio impossible : configuration manquante.');
            throw new RuntimeException('Service SMS non configuré.');
        }

        $endpoint = sprintf(
            'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json',
            rawurlencode($accountSid)
        );

        $response = Http::withBasicAuth($accountSid, $authToken)
            ->asForm()
            ->timeout(15)
            ->post($endpoint, [
                'To' => $to,
                'From' => $fromNumber,
                'Body' => $body,
            ]);

        if (!$response->successful()) {
            $twilioErrorCode = $response->json('code');
            Log::error('Échec de l\'envoi SMS via Twilio.', [
                'http_status' => $response->status(),
                'twilio_code' => $twilioErrorCode,
            ]);

            throw new RuntimeException('Impossible d\'envoyer le code OTP par SMS.');
        }

        return true;
    }

    /**
     * Normalise un numéro au format international E.164 si nécessaire.
     */
    public function formatPhoneNumber(string $telephone): string
    {
        $normalized = Matricule::normalizeTelephone($telephone);
        if ($normalized === '') {
            return '';
        }

        if (!str_starts_with($normalized, '+')) {
            $countryCode = trim((string) config('services.twilio.default_country_code', '+225'));
            if ($countryCode !== '') {
                $normalized = $countryCode . $normalized;
            }
        }

        if (!preg_match('/^\+[1-9]\d{7,14}$/', $normalized)) {
            return '';
        }

        return $normalized;
    }
}
