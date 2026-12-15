<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Matricule;
use App\Models\OtpCode;
use App\Services\TwilioSmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MatriculeController extends Controller
{
    public function __construct(
        protected TwilioSmsService $smsService
    ) {}

    /**
     * Liste des matricules du référentiel avec recherche et filtres.
     */
    public function index(Request $request)
    {
        $query = Matricule::with(['user:id,name,email,role,matricule_id,is_active']);

        if ($request->filled('statut')) {
            $query->where('statut', strtoupper((string) $request->statut));
        }

        if ($request->boolean('available_only')) {
            $query->whereDoesntHave('user');
        }

        if ($request->filled('search')) {
            $search = strtolower(trim((string) $request->search));
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(matricule) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(nom_prenoms) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(telephone) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(COALESCE(service, \'\')) LIKE ?', ["%{$search}%"]);
            });
        }

        $query->orderBy('matricule');

        if ($request->boolean('all')) {
            return response()->json($query->get());
        }

        $perPage = min(100, max(5, (int) $request->input('per_page', 15)));

        return response()->json($query->paginate($perPage));
    }

    /**
     * Ajouter un nouveau matricule au référentiel.
     */
    public function store(Request $request)
    {
        if ($request->has('matricule')) {
            $request->merge([
                'matricule' => strtoupper(trim((string) $request->matricule)),
            ]);
        }

        $validated = $request->validate([
            'matricule' => ['required', 'string', 'max:50', 'unique:matricules,matricule'],
            'nom_prenoms' => ['required', 'string', 'max:255'],
            'telephone' => ['required', 'string', 'max:30'],
            'statut' => ['sometimes', 'in:ACTIF,INACTIF'],
            'service' => ['nullable', 'string', 'max:255'],
        ]);

        $formattedPhone = $this->smsService->formatPhoneNumber($validated['telephone']);
        if ($formattedPhone === '') {
            return response()->json([
                'message' => 'Numéro de téléphone invalide. Utilisez le format international (ex: +2250102030405).',
                'errors' => [
                    'telephone' => ['Format de numéro de téléphone invalide.'],
                ],
            ], 422);
        }

        $matricule = Matricule::create([
            'matricule' => $validated['matricule'],
            'nom_prenoms' => trim($validated['nom_prenoms']),
            'telephone' => $formattedPhone,
            'statut' => $validated['statut'] ?? 'ACTIF',
            'service' => isset($validated['service']) ? trim((string) $validated['service']) : null,
        ]);

        return response()->json([
            'message' => 'Matricule ajouté au référentiel avec succès',
            'matricule' => $matricule->load('user:id,name,email,role,matricule_id,is_active'),
        ], 201);
    }

    /**
     * Afficher les détails d'un matricule.
     */
    public function show(Matricule $matricule)
    {
        return response()->json(
            $matricule->load('user:id,name,email,role,matricule_id,is_active')
        );
    }

    /**
     * Modifier un matricule du référentiel.
     */
    public function update(Request $request, Matricule $matricule)
    {
        if ($request->has('matricule')) {
            $request->merge([
                'matricule' => strtoupper(trim((string) $request->matricule)),
            ]);
        }

        $validated = $request->validate([
            'matricule' => ['sometimes', 'string', 'max:50', Rule::unique('matricules', 'matricule')->ignore($matricule->id)],
            'nom_prenoms' => ['sometimes', 'string', 'max:255'],
            'telephone' => ['sometimes', 'string', 'max:30'],
            'statut' => ['sometimes', 'in:ACTIF,INACTIF'],
            'service' => ['nullable', 'string', 'max:255'],
        ]);

        if (isset($validated['telephone'])) {
            $formattedPhone = $this->smsService->formatPhoneNumber($validated['telephone']);
            if ($formattedPhone === '') {
                return response()->json([
                    'message' => 'Numéro de téléphone invalide. Utilisez le format international (ex: +2250102030405).',
                    'errors' => [
                        'telephone' => ['Format de numéro de téléphone invalide.'],
                    ],
                ], 422);
            }
            $validated['telephone'] = $formattedPhone;
        }

        DB::transaction(function () use ($matricule, $validated) {
            $matricule->update($validated);

            $user = $matricule->user;
            if ($user) {
                $user->update([
                    'matricule' => $matricule->matricule,
                    'telephone' => $matricule->telephone,
                ]);

                if (!$matricule->isActif()) {
                    OtpCode::where('user_id', $user->id)
                        ->whereNull('used_at')
                        ->whereNull('invalidated_at')
                        ->update(['invalidated_at' => now()]);
                }
            }
        });

        return response()->json([
            'message' => 'Matricule mis à jour avec succès',
            'matricule' => $matricule->fresh()->load('user:id,name,email,role,matricule_id,is_active'),
        ]);
    }

    /**
     * Activer ou désactiver un matricule.
     */
    public function toggleStatus(Matricule $matricule)
    {
        $newStatus = $matricule->isActif() ? 'INACTIF' : 'ACTIF';

        DB::transaction(function () use ($matricule, $newStatus) {
            $matricule->update(['statut' => $newStatus]);

            if ($newStatus === 'INACTIF' && $matricule->user) {
                OtpCode::where('user_id', $matricule->user->id)
                    ->whereNull('used_at')
                    ->whereNull('invalidated_at')
                    ->update(['invalidated_at' => now()]);
            }
        });

        return response()->json([
            'message' => $newStatus === 'ACTIF' ? 'Matricule activé' : 'Matricule désactivé',
            'matricule' => $matricule->fresh()->load('user:id,name,email,role,matricule_id,is_active'),
        ]);
    }

    /**
     * Supprimer un matricule non rattaché à un compte.
     */
    public function destroy(Matricule $matricule)
    {
        if ($matricule->hasAccount()) {
            return response()->json([
                'message' => 'Ce matricule est associé à un compte utilisateur. Désactivez-le plutôt.',
            ], 422);
        }

        $matricule->delete();

        return response()->json([
            'message' => 'Matricule supprimé du référentiel',
        ]);
    }

    /**
     * Importer des matricules en masse via un fichier CSV ou un tableau JSON.
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required_without:rows', 'file', 'mimes:csv,txt', 'max:5120'],
            'rows' => ['required_without:file', 'array', 'min:1'],
        ]);

        $rows = $request->hasFile('file')
            ? $this->parseCsvFile($request->file('file')->getRealPath())
            : $request->input('rows', []);

        if (empty($rows)) {
            return response()->json([
                'message' => 'Aucune ligne exploitable trouvée dans le fichier.',
            ], 422);
        }

        $created = 0;
        $updated = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $row['_line'] ?? ($index + 1);
            $code = strtoupper(trim((string) ($row['matricule'] ?? '')));
            $nomPrenoms = trim((string) ($row['nom_prenoms'] ?? $row['nom'] ?? $row['name'] ?? ''));
            $rawPhone = trim((string) ($row['telephone'] ?? $row['tel'] ?? ''));
            $service = isset($row['service']) ? trim((string) $row['service']) : null;
            $rawStatut = strtoupper(trim((string) ($row['statut'] ?? 'ACTIF')));
            $statut = in_array($rawStatut, ['INACTIF', '0', 'FALSE', 'NON'], true) ? 'INACTIF' : 'ACTIF';

            if ($code === '' || $nomPrenoms === '' || $rawPhone === '') {
                $errors[] = "Ligne {$lineNumber} : matricule, nom_prenoms et telephone sont obligatoires.";
                continue;
            }

            $formattedPhone = $this->smsService->formatPhoneNumber($rawPhone);
            if ($formattedPhone === '') {
                $errors[] = "Ligne {$lineNumber} ({$code}) : numéro de téléphone invalide ({$rawPhone}).";
                continue;
            }

            $existing = Matricule::where('matricule', $code)->first();

            if ($existing) {
                $existing->update([
                    'nom_prenoms' => $nomPrenoms,
                    'telephone' => $formattedPhone,
                    'service' => $service ?: $existing->service,
                    'statut' => $statut,
                ]);
                if ($existing->user) {
                    $existing->user->update(['telephone' => $formattedPhone]);
                }
                $updated++;
            } else {
                Matricule::create([
                    'matricule' => $code,
                    'nom_prenoms' => $nomPrenoms,
                    'telephone' => $formattedPhone,
                    'service' => $service ?: null,
                    'statut' => $statut,
                ]);
                $created++;
            }
        }

        return response()->json([
            'message' => "Importation terminée : {$created} ajouté(s), {$updated} mis à jour.",
            'summary' => [
                'created' => $created,
                'updated' => $updated,
                'errors_count' => count($errors),
                'errors' => $errors,
            ],
        ]);
    }

    /**
     * Parse un fichier CSV (délimiteur ';' ou ',').
     *
     * @return array<int, array<string, string|int>>
     */
    protected function parseCsvFile(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            return [];
        }

        // Retirer un éventuel BOM UTF-8
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split("/\r\n|\n|\r/", trim($content));
        if (!$lines || count($lines) < 2) {
            return [];
        }

        $headerLine = $lines[0];
        $delimiter = substr_count($headerLine, ';') >= substr_count($headerLine, ',') ? ';' : ',';
        $headers = array_map(
            fn ($h) => strtolower(trim((string) $h)),
            str_getcsv($headerLine, $delimiter)
        );

        $rows = [];
        for ($i = 1; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            $values = str_getcsv($line, $delimiter);
            $mapped = ['_line' => $i + 1];
            foreach ($headers as $colIndex => $headerName) {
                $mapped[$headerName] = $values[$colIndex] ?? '';
            }
            $rows[] = $mapped;
        }

        return $rows;
    }
}
