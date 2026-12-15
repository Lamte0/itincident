<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Matricule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    /**
     * Liste des utilisateurs
     */
    public function index(Request $request)
    {
        $query = User::query();

        // Filtrer par rôle
        if ($request->has('role') && $request->role) {
            $query->where('role', $request->role);
        }

        // Recherche
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('matricule', 'like', "%{$search}%");
            });
        }

        return response()->json($query->orderBy('name')->paginate(15));
    }

    /**
     * Liste des maintenanciers
     */
    public function maintenanciers()
    {
        $maintenanciers = User::where('role', 'MAINTENANCIER')
            ->orderBy('name')
            ->get();

        return response()->json($maintenanciers);
    }

    /**
     * Créer un utilisateur (Admin)
     */
    public function store(Request $request)
    {
        if ($request->filled('matricule')) {
            $request->merge([
                'matricule' => strtoupper(trim((string) $request->matricule)),
            ]);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', Password::defaults()],
            'role' => ['required', 'in:UTILISATEUR,MAINTENANCIER,CHEF_SERVICE,ADMIN'],
            'service' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'matricule' => ['required', 'string', 'max:50', 'exists:matricules,matricule', 'unique:users,matricule'],
        ], [
            'matricule.required' => 'Le matricule professionnel est obligatoire.',
            'matricule.exists' => 'Ce matricule n\'existe pas dans le référentiel.',
            'matricule.unique' => 'Ce matricule est déjà associé à un autre compte.',
        ]);

        $matriculeRecord = Matricule::where('matricule', $request->matricule)->firstOrFail();

        if (!$matriculeRecord->isActif()) {
            return response()->json([
                'message' => 'Ce matricule est inactif dans le référentiel.',
                'errors' => ['matricule' => ['Ce matricule est inactif dans le référentiel.']],
            ], 422);
        }

        if ($matriculeRecord->hasAccount()) {
            return response()->json([
                'message' => 'Ce matricule est déjà associé à un compte utilisateur.',
                'errors' => ['matricule' => ['Ce matricule est déjà associé à un compte utilisateur.']],
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'service' => $request->service ?: $matriculeRecord->service,
            'telephone' => $matriculeRecord->telephone,
            'matricule' => $matriculeRecord->matricule,
            'matricule_id' => $matriculeRecord->id,
        ]);

        return response()->json([
            'message' => 'Utilisateur créé avec succès',
            'user' => $user,
        ], 201);
    }

    /**
     * Afficher un utilisateur
     */
    public function show(User $user)
    {
        return response()->json($user);
    }

    /**
     * Mettre à jour un utilisateur (Admin)
     */
    public function update(Request $request, User $user)
    {
        if ($request->filled('matricule')) {
            $request->merge([
                'matricule' => strtoupper(trim((string) $request->matricule)),
            ]);
        }

        $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', 'in:UTILISATEUR,MAINTENANCIER,CHEF_SERVICE,ADMIN'],
            'service' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'matricule' => [
                'sometimes',
                'string',
                'max:50',
                'exists:matricules,matricule',
                Rule::unique('users', 'matricule')->ignore($user->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data = $request->only([
            'name', 'email', 'role', 'service', 'telephone', 'matricule', 'is_active',
        ]);

        if ($request->filled('matricule')) {
            $matriculeRecord = Matricule::where('matricule', $request->matricule)->firstOrFail();
            if ($matriculeRecord->user && $matriculeRecord->user->id !== $user->id) {
                return response()->json([
                    'message' => 'Ce matricule est déjà associé à un autre compte.',
                    'errors' => ['matricule' => ['Ce matricule est déjà associé à un autre compte.']],
                ], 422);
            }
            $data['matricule'] = $matriculeRecord->matricule;
            $data['matricule_id'] = $matriculeRecord->id;
            $data['telephone'] = $matriculeRecord->telephone;
        }

        $user->update($data);

        return response()->json([
            'message' => 'Utilisateur mis à jour',
            'user' => $user->fresh(),
        ]);
    }

    /**
     * Changer le mot de passe d'un utilisateur (Admin)
     */
    public function resetPassword(Request $request, User $user)
    {
        $request->validate([
            'password' => ['required', Password::defaults()],
        ]);

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'message' => 'Mot de passe réinitialisé',
        ]);
    }

    /**
     * Supprimer un utilisateur
     */
    public function destroy(User $user)
    {
        // Empêcher la suppression de son propre compte
        if ($user->id === auth()->id()) {
            return response()->json([
                'message' => 'Vous ne pouvez pas supprimer votre propre compte',
            ], 422);
        }

        // Vérifier s'il a des incidents
        if ($user->incidentsCrees()->exists()) {
            return response()->json([
                'message' => 'Cet utilisateur a des incidents associés. Désactivez-le plutôt.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'message' => 'Utilisateur supprimé',
        ]);
    }
}
