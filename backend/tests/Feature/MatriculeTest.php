<?php

namespace Tests\Feature;

use App\Models\Matricule;
use App\Models\OtpCode;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MatriculeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_matricules_crud_and_status(): void
    {
        $admin = User::factory()->admin()->create();

        // Création
        $createResponse = $this->actingAs($admin)->postJson('/api/matricules', [
            'matricule' => 'dgt900',
            'nom_prenoms' => 'Kouadio Serge',
            'telephone' => '+225 07 12 34 56 78',
            'service' => 'Trésorerie Générale',
            'statut' => 'ACTIF',
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('matricule.matricule', 'DGT900')
            ->assertJsonPath('matricule.telephone', '+2250712345678');

        $matriculeId = $createResponse->json('matricule.id');

        // Consultation et recherche
        $this->actingAs($admin)->getJson('/api/matricules?search=Kouadio')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Modification
        $this->actingAs($admin)->putJson("/api/matricules/{$matriculeId}", [
            'telephone' => '+2250500000000',
            'service' => 'Direction Informatique',
        ])->assertStatus(200)
            ->assertJsonPath('matricule.telephone', '+2250500000000');

        // Désactivation via toggle-status
        $this->actingAs($admin)->patchJson("/api/matricules/{$matriculeId}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('matricule.statut', 'INACTIF');

        // Suppression si non rattaché à un compte
        $this->actingAs($admin)->deleteJson("/api/matricules/{$matriculeId}")
            ->assertStatus(200);
    }

    public function test_deactivating_matricule_invalidates_active_otp(): void
    {
        $admin = User::factory()->admin()->create();
        $matricule = Matricule::factory()->create([
            'matricule' => 'USR888',
            'telephone' => '+2250700008888',
            'statut' => 'ACTIF',
        ]);
        $user = User::factory()->create([
            'matricule' => 'USR888',
            'matricule_id' => $matricule->id,
            'password' => bcrypt('Password123!'),
        ]);

        $this->postJson('/api/login', [
            'matricule' => 'USR888',
            'password' => 'Password123!',
        ])->assertStatus(200);

        $this->assertDatabaseHas('otp_codes', [
            'user_id' => $user->id,
            'invalidated_at' => null,
        ]);

        $this->actingAs($admin)->patchJson("/api/matricules/{$matricule->id}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('matricule.statut', 'INACTIF');

        $otp = OtpCode::where('user_id', $user->id)->first();
        $this->assertNotNull($otp->invalidated_at);
    }

    public function test_admin_can_import_matricules_via_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $csv = "matricule;nom_prenoms;telephone;service;statut\n"
            . "IMP001;Koffi Yao;+2250700000101;Comptabilité;ACTIF\n"
            . "IMP002;Aminata Diallo;+2250700000102;Budget;INACTIF\n";

        $file = UploadedFile::fake()->createWithContent('matricules.csv', $csv);

        $response = $this->actingAs($admin)->post('/api/matricules/import', [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200)
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.errors_count', 0);

        $this->assertDatabaseHas('matricules', [
            'matricule' => 'IMP001',
            'nom_prenoms' => 'Koffi Yao',
            'telephone' => '+2250700000101',
            'statut' => 'ACTIF',
        ]);

        $this->assertDatabaseHas('matricules', [
            'matricule' => 'IMP002',
            'statut' => 'INACTIF',
        ]);
    }

    public function test_non_admin_cannot_manage_matricules(): void
    {
        $user = User::factory()->create(['role' => 'UTILISATEUR']);
        $chef = User::factory()->chefService()->create();

        $this->actingAs($user)->getJson('/api/matricules')->assertStatus(403);
        $this->actingAs($chef)->postJson('/api/matricules', [
            'matricule' => 'TEST01',
            'nom_prenoms' => 'Test',
            'telephone' => '+2250700000001',
        ])->assertStatus(403);
    }

    public function test_user_seeder_is_idempotent_with_existing_users(): void
    {
        $existing = User::factory()->create([
            'name' => 'Utilisateur Existant',
            'email' => 'custom.email@dgtcp.ci',
            'matricule' => 'USR001',
            'telephone' => '+2250799887766',
        ]);

        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);

        $existing->refresh();
        $this->assertSame('custom.email@dgtcp.ci', $existing->email);
        $this->assertSame('+2250799887766', $existing->telephone);
        $this->assertDatabaseHas('matricules', [
            'matricule' => 'USR001',
            'telephone' => '+2250799887766',
        ]);
    }
}
