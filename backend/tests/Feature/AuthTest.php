<?php

namespace Tests\Feature;

use App\Models\Matricule;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Helper : intercepte l'envoi SMS Twilio et capture le code OTP à 6 chiffres envoyé.
     */
    protected function fakeTwilioAndCaptureOtp(?string &$capturedCode = null, ?string &$capturedTo = null): void
    {
        config([
            'services.twilio.driver' => 'twilio',
            'services.twilio.account_sid' => 'ACtest1234567890',
            'services.twilio.auth_token' => 'test_auth_token_secret',
            'services.twilio.phone_number' => '+15005550006',
        ]);

        Http::fake([
            'https://api.twilio.com/*' => function ($request) use (&$capturedCode, &$capturedTo) {
                $data = $request->data();
                $capturedTo = $data['To'] ?? null;
                if (preg_match('/\b(\d{6})\b/', $data['Body'] ?? '', $matches)) {
                    $capturedCode = $matches[1];
                }

                return Http::response([
                    'sid' => 'SMtest123',
                    'status' => 'queued',
                ], 201);
            },
        ]);
    }

    /**
     * Inscription réussie avec un matricule valide du référentiel (sans accès immédiat avant OTP)
     */
    public function test_user_can_register_with_existing_matricule_without_bypassing_otp(): void
    {
        $matricule = Matricule::factory()->create([
            'matricule' => 'USR100',
            'nom_prenoms' => 'Awa Traoré',
            'telephone' => '+2250701020304',
            'service' => 'Comptabilité',
            'statut' => 'ACTIF',
        ]);

        $response = $this->postJson('/api/register', [
            'matricule' => 'usr100',
            'email' => 'awa.traore@dgtcp.ci',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'ADMIN', // Tentative de choix libre du rôle : doit être ignorée
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'requires_otp_login' => true,
            ])
            ->assertJsonMissingPath('token');

        $this->assertDatabaseHas('users', [
            'email' => 'awa.traore@dgtcp.ci',
            'matricule' => 'USR100',
            'matricule_id' => $matricule->id,
            'telephone' => '+2250701020304',
            'role' => 'UTILISATEUR',
        ]);
    }

    /**
     * Inscription impossible avec un matricule inexistant
     */
    public function test_registration_fails_with_non_existent_matricule(): void
    {
        $response = $this->postJson('/api/register', [
            'matricule' => 'INCONNU999',
            'email' => 'test@dgtcp.ci',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);
    }

    /**
     * Inscription impossible avec un matricule inactif
     */
    public function test_registration_fails_with_inactive_matricule(): void
    {
        Matricule::factory()->inactif()->create([
            'matricule' => 'USR998',
        ]);

        $response = $this->postJson('/api/register', [
            'matricule' => 'USR998',
            'email' => 'inactif@dgtcp.ci',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);
    }

    /**
     * Un matricule ne peut être associé qu'à un seul compte
     */
    public function test_registration_fails_when_matricule_already_used(): void
    {
        $matricule = Matricule::factory()->create(['matricule' => 'USR101']);
        User::factory()->create([
            'matricule' => 'USR101',
            'matricule_id' => $matricule->id,
        ]);

        $response = $this->postJson('/api/register', [
            'matricule' => 'USR101',
            'email' => 'autre@dgtcp.ci',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['matricule']);
    }

    /**
     * Inscription avec email invalide
     */
    public function test_registration_fails_with_invalid_email(): void
    {
        Matricule::factory()->create(['matricule' => 'USR102']);

        $response = $this->postJson('/api/register', [
            'matricule' => 'USR102',
            'email' => 'invalid-email',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Inscription avec mot de passe non confirmé
     */
    public function test_registration_fails_with_password_mismatch(): void
    {
        Matricule::factory()->create(['matricule' => 'USR103']);

        $response = $this->postJson('/api/register', [
            'matricule' => 'USR103',
            'email' => 'test@dgtcp.ci',
            'password' => 'Password123!',
            'password_confirmation' => 'DifferentPassword123!',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * Test obligatoire 1 : Matricule inexistant lors de la connexion
     */
    public function test_login_fails_with_non_existent_matricule(): void
    {
        $response = $this->postJson('/api/login', [
            'matricule' => 'NOEXIST01',
            'password' => 'Password123!',
        ]);

        $response->assertStatus(401)
            ->assertJson(['message' => 'Matricule ou mot de passe incorrect']);
        $this->assertDatabaseCount('otp_codes', 0);
    }

    /**
     * Test obligatoire 2 : Mot de passe incorrect
     */
    public function test_login_fails_with_wrong_password(): void
    {
        $matricule = Matricule::factory()->create(['matricule' => 'USR200']);
        User::factory()->create([
            'matricule' => 'USR200',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'matricule' => 'USR200',
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(401)
            ->assertJson(['message' => 'Matricule ou mot de passe incorrect']);
        $this->assertDatabaseCount('otp_codes', 0);
    }

    /**
     * Test obligatoire 3 : Compte inactif (utilisateur ou matricule désactivé)
     */
    public function test_login_fails_with_inactive_account_or_inactive_matricule(): void
    {
        $matriculeActif = Matricule::factory()->create(['matricule' => 'USR201', 'statut' => 'ACTIF']);
        User::factory()->inactive()->create([
            'matricule' => 'USR201',
            'matricule_id' => $matriculeActif->id,
            'password' => bcrypt('Password123!'),
        ]);

        $this->postJson('/api/login', [
            'matricule' => 'USR201',
            'password' => 'Password123!',
        ])->assertStatus(403)
            ->assertJson(['message' => 'Votre compte a été désactivé']);

        $matriculeInactif = Matricule::factory()->inactif()->create(['matricule' => 'USR202']);
        User::factory()->create([
            'matricule' => 'USR202',
            'matricule_id' => $matriculeInactif->id,
            'password' => bcrypt('Password123!'),
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'matricule' => 'USR202',
            'password' => 'Password123!',
        ])->assertStatus(403);

        $this->assertDatabaseCount('otp_codes', 0);
    }

    /**
     * Test obligatoire 4 & 5 : Matricule valide + mot de passe correct, envoi OTP via Twilio au numéro du référentiel et stockage haché
     */
    public function test_valid_credentials_send_hashed_otp_via_twilio_to_referentiel_phone_without_granting_access(): void
    {
        $capturedCode = null;
        $capturedTo = null;
        $this->fakeTwilioAndCaptureOtp($capturedCode, $capturedTo);

        $matricule = Matricule::factory()->create([
            'matricule' => 'USR300',
            'telephone' => '+2250700001111',
            'statut' => 'ACTIF',
        ]);
        // Même si le champ user.telephone différait, l'OTP doit partir vers le numéro du référentiel
        $user = User::factory()->create([
            'matricule' => 'USR300',
            'matricule_id' => $matricule->id,
            'telephone' => '+2250799999999',
            'password' => bcrypt('Password123!'),
        ]);
        $user->updateQuietly(['telephone' => '+2250799999999']);

        $loginResponse = $this->postJson('/api/login', [
            'matricule' => 'usr300',
            'password' => 'Password123!',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJson([
                'requires_otp' => true,
                'expires_in' => 300,
                'resend_cooldown' => 60,
            ])
            ->assertJsonStructure([
                'message',
                'requires_otp',
                'challenge_token',
                'masked_telephone',
                'expires_in',
                'resend_cooldown',
            ])
            ->assertJsonMissingPath('token');

        $this->assertNotNull($capturedCode);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $capturedCode);
        $this->assertSame('+2250700001111', $capturedTo);

        // Vérifier que le code stocké est haché (jamais en clair)
        $otpRecord = OtpCode::first();
        $this->assertNotNull($otpRecord);
        $this->assertNotSame($capturedCode, $otpRecord->code_hash);
        $this->assertTrue(Hash::check($capturedCode, $otpRecord->code_hash));

        // Aucun accès aux routes protégées avant validation OTP
        $this->getJson('/api/me')->assertStatus(401);

        // Validation de l'OTP
        $verifyResponse = $this->postJson('/api/verify-otp', [
            'challenge_token' => $loginResponse->json('challenge_token'),
            'otp' => $capturedCode,
        ]);

        $verifyResponse->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'user' => ['id', 'name', 'email', 'role', 'matricule'],
                'token',
                'redirect_to',
            ]);
    }

    /**
     * Aucun accès si l'envoi SMS Twilio échoue
     */
    public function test_login_fails_and_grants_no_access_when_twilio_fails(): void
    {
        config([
            'services.twilio.driver' => 'twilio',
            'services.twilio.account_sid' => 'ACtest123',
            'services.twilio.auth_token' => 'secret123',
            'services.twilio.phone_number' => '+15005550006',
        ]);

        Http::fake([
            'https://api.twilio.com/*' => Http::response(['message' => 'Twilio error'], 500),
        ]);

        $matricule = Matricule::factory()->create(['matricule' => 'USR301']);
        User::factory()->create([
            'matricule' => 'USR301',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'matricule' => 'USR301',
            'password' => 'Password123!',
        ]);

        $response->assertStatus(503)
            ->assertJsonMissingPath('challenge_token')
            ->assertJsonMissingPath('token');

        $otpRecord = OtpCode::first();
        $this->assertNotNull($otpRecord);
        $this->assertNotNull($otpRecord->invalidated_at);
    }

    /**
     * Test obligatoire 6 : OTP incorrect (limitation des tentatives) et OTP expiré (5 minutes)
     */
    public function test_otp_fails_when_incorrect_exceeds_attempts_or_expired(): void
    {
        $capturedCode = null;
        $this->fakeTwilioAndCaptureOtp($capturedCode);

        $matricule = Matricule::factory()->create(['matricule' => 'USR302']);
        User::factory()->create([
            'matricule' => 'USR302',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'matricule' => 'USR302',
            'password' => 'Password123!',
        ]);
        $challengeToken = $loginResponse->json('challenge_token');
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';

        // 4 tentatives erronées -> 422
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/verify-otp', [
                'challenge_token' => $challengeToken,
                'otp' => $wrongCode,
            ])->assertStatus(422)
                ->assertJson(['remaining_attempts' => 5 - $i]);
        }

        // 5ème tentative erronée -> blocage 429 et invalidation même pour le bon code
        $this->postJson('/api/verify-otp', [
            'challenge_token' => $challengeToken,
            'otp' => $wrongCode,
        ])->assertStatus(429);

        $this->postJson('/api/verify-otp', [
            'challenge_token' => $challengeToken,
            'otp' => $capturedCode,
        ])->assertStatus(422);

        // Nouveau login puis expiration après 5 minutes
        $loginResponse2 = $this->postJson('/api/login', [
            'matricule' => 'USR302',
            'password' => 'Password123!',
        ]);
        $challengeToken2 = $loginResponse2->json('challenge_token');

        $this->travel(6)->minutes();

        $this->postJson('/api/verify-otp', [
            'challenge_token' => $challengeToken2,
            'otp' => $capturedCode,
        ])->assertStatus(422)
            ->assertJson(['message' => 'Ce code OTP a expiré. Veuillez demander un nouveau code.']);
    }

    /**
     * Test obligatoire 7 : OTP déjà utilisé (invalidation après usage) et un seul code actif par tentative
     */
    public function test_otp_cannot_be_reused_and_new_login_invalidates_previous_otp(): void
    {
        $capturedCode = null;
        $this->fakeTwilioAndCaptureOtp($capturedCode);

        $matricule = Matricule::factory()->create(['matricule' => 'USR303']);
        User::factory()->create([
            'matricule' => 'USR303',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        // Première tentative
        $login1 = $this->postJson('/api/login', [
            'matricule' => 'USR303',
            'password' => 'Password123!',
        ]);
        $firstCode = $capturedCode;
        $firstChallenge = $login1->json('challenge_token');

        // Seconde tentative -> invalide automatiquement la première
        $login2 = $this->postJson('/api/login', [
            'matricule' => 'USR303',
            'password' => 'Password123!',
        ]);
        $secondCode = $capturedCode;
        $secondChallenge = $login2->json('challenge_token');

        $this->postJson('/api/verify-otp', [
            'challenge_token' => $firstChallenge,
            'otp' => $firstCode,
        ])->assertStatus(422);

        // Validation du code actif
        $this->postJson('/api/verify-otp', [
            'challenge_token' => $secondChallenge,
            'otp' => $secondCode,
        ])->assertStatus(200);

        // Réutilisation impossible
        $this->postJson('/api/verify-otp', [
            'challenge_token' => $secondChallenge,
            'otp' => $secondCode,
        ])->assertStatus(422)
            ->assertJson(['message' => 'Ce code OTP a déjà été utilisé.']);
    }

    /**
     * Test obligatoire 8 : Renvoi du code OTP (limitation de fréquence et plafond de renvois)
     */
    public function test_otp_resend_respects_cooldown_and_max_limit(): void
    {
        $capturedCode = null;
        $this->fakeTwilioAndCaptureOtp($capturedCode);

        $matricule = Matricule::factory()->create(['matricule' => 'USR304']);
        User::factory()->create([
            'matricule' => 'USR304',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        $login = $this->postJson('/api/login', [
            'matricule' => 'USR304',
            'password' => 'Password123!',
        ]);
        $challengeToken = $login->json('challenge_token');
        $initialCode = $capturedCode;

        // Renvoi immédiat bloqué par cooldown (60s)
        $this->postJson('/api/resend-otp', [
            'challenge_token' => $challengeToken,
        ])->assertStatus(429)
            ->assertJsonStructure(['message', 'retry_after']);

        // 3 renvois autorisés après 61 secondes chacun
        for ($i = 1; $i <= 3; $i++) {
            $this->travel(61)->seconds();
            $this->postJson('/api/resend-otp', [
                'challenge_token' => $challengeToken,
            ])->assertStatus(200)
                ->assertJson(['resends_remaining' => 3 - $i]);
        }
        $latestCode = $capturedCode;

        // 4ème renvoi refusé
        $this->travel(61)->seconds();
        $this->postJson('/api/resend-otp', [
            'challenge_token' => $challengeToken,
        ])->assertStatus(429);

        // Le challenge a été invalidé après dépassement du max de renvois :
        // testons un nouveau challenge où un renvoi valide remplace l'ancien code
        $login2 = $this->postJson('/api/login', [
            'matricule' => 'USR304',
            'password' => 'Password123!',
        ]);
        $challenge2 = $login2->json('challenge_token');
        $oldCode2 = $capturedCode;

        $this->travel(61)->seconds();
        $this->postJson('/api/resend-otp', [
            'challenge_token' => $challenge2,
        ])->assertStatus(200);
        $newCode2 = $capturedCode;

        // L'ancien code ne marche plus si différent du nouveau
        if ($oldCode2 !== $newCode2) {
            $this->postJson('/api/verify-otp', [
                'challenge_token' => $challenge2,
                'otp' => $oldCode2,
            ])->assertStatus(422);
        }

        $this->postJson('/api/verify-otp', [
            'challenge_token' => $challenge2,
            'otp' => $newCode2,
        ])->assertStatus(200);

        $this->assertNotNull($initialCode);
        $this->assertNotNull($latestCode);
    }

    /**
     * Test obligatoire 9 : Connexion complète avec OTP pour les 4 rôles
     */
    public function test_all_four_roles_authenticate_via_matricule_and_otp(): void
    {
        $roles = [
            'UTILISATEUR' => 'USR401',
            'MAINTENANCIER' => 'MTN401',
            'CHEF_SERVICE' => 'CSM401',
            'ADMIN' => 'ADM401',
        ];

        foreach ($roles as $role => $codeMatricule) {
            $capturedCode = null;
            $this->fakeTwilioAndCaptureOtp($capturedCode);

            $matricule = Matricule::factory()->create(['matricule' => $codeMatricule]);
            User::factory()->create([
                'matricule' => $codeMatricule,
                'matricule_id' => $matricule->id,
                'role' => $role,
                'password' => bcrypt('Password123!'),
            ]);

            $login = $this->postJson('/api/login', [
                'matricule' => $codeMatricule,
                'password' => 'Password123!',
            ]);
            $login->assertStatus(200)->assertJson(['requires_otp' => true]);

            $verify = $this->postJson('/api/verify-otp', [
                'challenge_token' => $login->json('challenge_token'),
                'otp' => $capturedCode,
            ]);

            $verify->assertStatus(200)
                ->assertJsonPath('user.role', $role)
                ->assertJsonStructure(['token', 'redirect_to']);

            $token = $verify->json('token');

            $this->app['auth']->forgetGuards();

            $this->withHeaders([
                'Authorization' => 'Bearer ' . $token,
            ])->getJson('/api/me')
                ->assertStatus(200)
                ->assertJson(['role' => $role]);
        }
    }

    /**
     * Test obligatoire 10 : Accès aux routes protégées selon le rôle et déconnexion
     */
    public function test_protected_routes_permissions_and_logout_revoke_token(): void
    {
        $capturedCode = null;
        $this->fakeTwilioAndCaptureOtp($capturedCode);

        $matricule = Matricule::factory()->create(['matricule' => 'USR500']);
        User::factory()->create([
            'matricule' => 'USR500',
            'matricule_id' => $matricule->id,
            'role' => 'UTILISATEUR',
            'password' => bcrypt('Password123!'),
        ]);

        // Accès sans token refusé
        $this->getJson('/api/me')->assertStatus(401);
        $this->getJson('/api/matricules')->assertStatus(401);

        // Connexion complète
        $login = $this->postJson('/api/login', [
            'matricule' => 'USR500',
            'password' => 'Password123!',
        ]);
        $verify = $this->postJson('/api/verify-otp', [
            'challenge_token' => $login->json('challenge_token'),
            'otp' => $capturedCode,
        ]);
        $token = $verify->json('token');

        // Un utilisateur standard accède à /api/me mais pas au référentiel Admin /api/matricules
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/me')
            ->assertStatus(200);

        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/matricules')
            ->assertStatus(403);

        // Déconnexion
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJson(['message' => 'Déconnexion réussie']);

        // Le token Sanctum est supprimé en base et ne permet plus l'accès
        $this->assertEquals(0, PersonalAccessToken::count());
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/me')
            ->assertStatus(401);
    }
}
