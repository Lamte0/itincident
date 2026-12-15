<?php

namespace Database\Seeders;

use App\Models\Matricule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            MatriculeSeeder::class,
        ]);

        $users = [
            [
                'email' => 'admin@dgtcp.ci',
                'name' => 'Administrateur Système',
                'role' => 'ADMIN',
                'service' => 'Direction Informatique',
                'matricule' => 'ADM001',
            ],
            [
                'email' => 'chef.maintenance@dgtcp.ci',
                'name' => 'Chef Service Maintenance',
                'role' => 'CHEF_SERVICE',
                'service' => 'Service Maintenance',
                'matricule' => 'CSM001',
            ],
            [
                'email' => 'tech.reseau@dgtcp.ci',
                'name' => 'Technicien Réseau',
                'role' => 'MAINTENANCIER',
                'service' => 'Service Maintenance',
                'matricule' => 'MTN001',
            ],
            [
                'email' => 'tech.hardware@dgtcp.ci',
                'name' => 'Technicien Hardware',
                'role' => 'MAINTENANCIER',
                'service' => 'Service Maintenance',
                'matricule' => 'MTN002',
            ],
            [
                'email' => 'tech.logiciel@dgtcp.ci',
                'name' => 'Technicien Logiciel',
                'role' => 'MAINTENANCIER',
                'service' => 'Service Maintenance',
                'matricule' => 'MTN003',
            ],
            [
                'email' => 'jean.dupont@dgtcp.ci',
                'name' => 'Jean Dupont',
                'role' => 'UTILISATEUR',
                'service' => 'Service Comptabilité',
                'matricule' => 'USR001',
            ],
            [
                'email' => 'marie.kouassi@dgtcp.ci',
                'name' => 'Marie Kouassi',
                'role' => 'UTILISATEUR',
                'service' => 'Service Budget',
                'matricule' => 'USR002',
            ],
            [
                'email' => 'pierre.konan@dgtcp.ci',
                'name' => 'Pierre Konan',
                'role' => 'UTILISATEUR',
                'service' => 'Service Trésorerie',
                'matricule' => 'USR003',
            ],
        ];

        foreach ($users as $userData) {
            $matriculeRecord = Matricule::where('matricule', $userData['matricule'])->first();

            $existingUser = User::where('email', $userData['email'])
                ->orWhere('matricule', $userData['matricule'])
                ->first();

            if ($existingUser) {
                $updates = [];
                $matriculeTakenByAnother = User::where('matricule', $userData['matricule'])
                    ->where('id', '!=', $existingUser->id)
                    ->exists();

                if (!$existingUser->matricule && !$matriculeTakenByAnother) {
                    $updates['matricule'] = $userData['matricule'];
                }
                if (!$existingUser->matricule_id && $matriculeRecord && !$matriculeTakenByAnother) {
                    $updates['matricule_id'] = $matriculeRecord->id;
                }
                if (trim((string) $existingUser->telephone) === '' && $matriculeRecord?->telephone) {
                    $updates['telephone'] = $matriculeRecord->telephone;
                }

                if (!empty($updates)) {
                    $existingUser->update($updates);
                }
                continue;
            }

            User::create([
                'email' => $userData['email'],
                'name' => $userData['name'],
                'password' => Hash::make('password'),
                'role' => $userData['role'],
                'service' => $userData['service'],
                'matricule' => $userData['matricule'],
                'matricule_id' => $matriculeRecord?->id,
                'telephone' => $matriculeRecord?->telephone,
                'is_active' => true,
            ]);
        }
    }
}
