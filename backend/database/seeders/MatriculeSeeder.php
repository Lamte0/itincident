<?php

namespace Database\Seeders;

use App\Models\Matricule;
use Illuminate\Database\Seeder;

class MatriculeSeeder extends Seeder
{
    /**
     * Alimente le référentiel initial des matricules DGTCP sans écraser les données existantes.
     */
    public function run(): void
    {
        $entries = [
            [
                'matricule' => 'ADM001',
                'nom_prenoms' => 'Administrateur Système',
                'telephone' => '+2250700000001',
                'statut' => 'ACTIF',
                'service' => 'Direction Informatique',
            ],
            [
                'matricule' => 'CSM001',
                'nom_prenoms' => 'Chef Service Maintenance',
                'telephone' => '+2250700000002',
                'statut' => 'ACTIF',
                'service' => 'Service Maintenance',
            ],
            [
                'matricule' => 'MTN001',
                'nom_prenoms' => 'Technicien Réseau',
                'telephone' => '+2250700000003',
                'statut' => 'ACTIF',
                'service' => 'Service Maintenance',
            ],
            [
                'matricule' => 'MTN002',
                'nom_prenoms' => 'Technicien Hardware',
                'telephone' => '+2250700000004',
                'statut' => 'ACTIF',
                'service' => 'Service Maintenance',
            ],
            [
                'matricule' => 'MTN003',
                'nom_prenoms' => 'Technicien Logiciel',
                'telephone' => '+2250700000005',
                'statut' => 'ACTIF',
                'service' => 'Service Maintenance',
            ],
            [
                'matricule' => 'USR001',
                'nom_prenoms' => 'Jean Dupont',
                'telephone' => '+2250700000006',
                'statut' => 'ACTIF',
                'service' => 'Service Comptabilité',
            ],
            [
                'matricule' => 'USR002',
                'nom_prenoms' => 'Marie Kouassi',
                'telephone' => '+2250700000007',
                'statut' => 'ACTIF',
                'service' => 'Service Budget',
            ],
            [
                'matricule' => 'USR003',
                'nom_prenoms' => 'Pierre Konan',
                'telephone' => '+2250700000008',
                'statut' => 'ACTIF',
                'service' => 'Service Trésorerie',
            ],
            // Matricules disponibles pour tester l'inscription
            [
                'matricule' => 'USR004',
                'nom_prenoms' => 'Awa Traoré',
                'telephone' => '+2250700000009',
                'statut' => 'ACTIF',
                'service' => 'Direction des Ressources Humaines',
            ],
            [
                'matricule' => 'USR999',
                'nom_prenoms' => 'Agent Inactif Test',
                'telephone' => '+2250700000099',
                'statut' => 'INACTIF',
                'service' => 'Service Archives',
            ],
        ];

        foreach ($entries as $entry) {
            $existing = Matricule::where('matricule', $entry['matricule'])->first();

            if (!$existing) {
                Matricule::create($entry);
                continue;
            }

            // Compléter uniquement les champs vides (ex. téléphone absent avant la migration)
            $updates = [];
            if (trim((string) $existing->telephone) === '') {
                $updates['telephone'] = $entry['telephone'];
            }
            if (trim((string) $existing->service) === '' && !empty($entry['service'])) {
                $updates['service'] = $entry['service'];
            }

            if (!empty($updates)) {
                $existing->update($updates);
            }
        }
    }
}
