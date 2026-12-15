<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Matricule;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        protected OtpService $otpService
    ) {}

    /**
     * Inscription d'un nouvel utilisateur rattaché à un matricule du référentiel.
     * Aucun token n'est délivré avant la connexion avec validation OTP.
     */
    public function register(Request $request)
    {
        $request->validate([
            'matricule' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'name' => ['nullable', 'string', 'max:255'],
            'service' => ['nullable', 'string', 'max:255'],
        ]);

        $normalizedMatricule = strtoupper(trim((string) $request->matricule));
        $matriculeRecord = Matricule::where('matricule', $normalizedMatricule)->first();

        if (!$matriculeRecord) {
            return response()->json([
                'message' => 'Ce matricule n\'existe pas dans le référentiel DGTCP.',
                'errors' => [
                    'matricule' => ['Ce matricule n\'existe pas dans le référentiel DGTCP.'],
                ],
            ], 422);
        }

        if (!$matriculeRecord->isActif()) {
            return response()->json([
                'message' => 'Ce matricule est actuellement inactif. Contactez un administrateur.',
                'errors' => [
                    'matricule' => ['Ce matricule est actuellement inactif.'],
                ],
            ], 422);
        }

        if ($matriculeRecord->hasAccount()) {
            return response()->json([
                'message' => 'Ce matricule est déjà associé à un compte utilisateur.',
                'errors' => [
                    'matricule' => ['Ce matricule est déjà associé à un compte utilisateur.'],
                ],
            ], 422);
        }

        $user = User::create([
            'name' => $request->filled('name') ? trim((string) $request->name) : $matriculeRecord->nom_prenoms,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'service' => $request->filled('service') ? trim((string) $request->service) : $matriculeRecord->service,
            'telephone' => $matriculeRecord->telephone,
            'matricule' => $matriculeRecord->matricule,
            'matricule_id' => $matriculeRecord->id,
            'role' => 'UTILISATEUR', // L'utilisateur ne peut jamais choisir son rôle
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Inscription réussie. Veuillez vous connecter et valider le code OTP envoyé par SMS.',
            'user' => $user,
            'requires_otp_login' => true,
        ], 201);
    }

    /**
     * Étape 1 de connexion : vérification du matricule + mot de passe et envoi de l'OTP par SMS.
     */
    public function login(Request $request)
    {
        $request->validate([
            'matricule' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        $normalizedMatricule = strtoupper(trim((string) $request->matricule));
        $user = User::where('matricule', $normalizedMatricule)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Matricule ou mot de passe incorrect',
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'message' => 'Votre compte a été désactivé',
            ], 403);
        }

        $matriculeRecord = $user->resolveMatriculeRecord();

        if (!$matriculeRecord || !$matriculeRecord->isActif()) {
            return response()->json([
                'message' => 'Ce matricule est inexistant ou désactivé dans le référentiel',
            ], 403);
        }

        try {
            $challenge = $this->otpService->initiateChallenge($user, $matriculeRecord, $request);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Impossible d\'envoyer le code OTP par SMS. Veuillez réessayer.',
            ], 503);
        }

        return response()->json([
            'message' => 'Un code de vérification à 6 chiffres a été envoyé par SMS.',
            'requires_otp' => true,
            'challenge_token' => $challenge['challenge_token'],
            'masked_telephone' => $challenge['masked_telephone'],
            'expires_in' => $challenge['expires_in'],
            'resend_cooldown' => $challenge['resend_cooldown'],
        ]);
    }

    /**
     * Étape 2 de connexion : validation du code OTP et création de la session authentifiée.
     */
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'otp.regex' => 'Le code OTP doit contenir exactement 6 chiffres.',
        ]);

        $result = $this->otpService->verifyChallenge(
            (string) $request->challenge_token,
            (string) $request->otp
        );

        if (!$result['success']) {
            $payload = ['message' => $result['message']];
            if (array_key_exists('remaining_attempts', $result)) {
                $payload['remaining_attempts'] = $result['remaining_attempts'];
            }

            return response()->json($payload, $result['status']);
        }

        /** @var User $user */
        $user = $result['user'];

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Connexion réussie',
            'user' => $user,
            'token' => $token,
            'redirect_to' => $this->getDashboardPathForRole($user->role),
        ]);
    }

    /**
     * Renvoi d'un nouveau code OTP pour une tentative en cours.
     */
    public function resendOtp(Request $request)
    {
        $request->validate([
            'challenge_token' => ['required', 'string'],
        ]);

        $result = $this->otpService->resendChallenge((string) $request->challenge_token);

        if (!$result['success']) {
            $payload = ['message' => $result['message']];
            if (array_key_exists('retry_after', $result)) {
                $payload['retry_after'] = $result['retry_after'];
            }

            return response()->json($payload, $result['status']);
        }

        return response()->json([
            'message' => $result['message'],
            'masked_telephone' => $result['masked_telephone'],
            'expires_in' => $result['expires_in'],
            'resend_cooldown' => $result['resend_cooldown'],
            'resends_remaining' => $result['resends_remaining'],
        ]);
    }

    /**
     * Déconnexion de l'utilisateur
     */
    public function logout(Request $request)
    {
        $accessToken = $request->user()?->currentAccessToken();
        if ($accessToken && method_exists($accessToken, 'delete')) {
            $accessToken->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => 'Déconnexion réussie',
        ]);
    }

    /**
     * Récupérer l'utilisateur connecté
     */
    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    /**
     * Mettre à jour le profil (sans permettre de modifier le matricule, le rôle ou le téléphone référentiel)
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'service' => ['nullable', 'string', 'max:255'],
        ]);

        $user->update($request->only(['name', 'service']));

        return response()->json([
            'message' => 'Profil mis à jour',
            'user' => $user,
        ]);
    }

    /**
     * Changer le mot de passe
     */
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Le mot de passe actuel est incorrect',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'message' => 'Mot de passe modifié avec succès',
        ]);
    }

    /**
     * Retourne le chemin de redirection du tableau de bord selon le rôle.
     */
    protected function getDashboardPathForRole(string $role): string
    {
        return match ($role) {
            'ADMIN', 'CHEF_SERVICE', 'MAINTENANCIER', 'UTILISATEUR' => '/',
            default => '/',
        };
    }
}
