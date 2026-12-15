<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Matricule extends Model
{
    use HasFactory;

    protected $fillable = [
        'matricule',
        'nom_prenoms',
        'telephone',
        'statut',
        'service',
    ];

    /**
     * Normaliser le matricule en majuscules sans espaces superflus.
     */
    protected function matricule(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => strtoupper(trim($value)),
        );
    }

    /**
     * Normaliser le numéro de téléphone (supprimer espaces, tirets, points).
     */
    protected function telephone(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => self::normalizeTelephone($value),
        );
    }

    /**
     * Nettoie et normalise un numéro de téléphone.
     */
    public static function normalizeTelephone(string $telephone): string
    {
        $cleaned = preg_replace('/[\s\.\-\(\)]+/', '', trim($telephone)) ?? '';
        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+' . substr($cleaned, 2);
        }

        return $cleaned;
    }

    /**
     * Compte utilisateur associé à ce matricule (relation 1-1).
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'matricule_id');
    }

    /**
     * Vérifie si le matricule est actif.
     */
    public function isActif(): bool
    {
        return $this->statut === 'ACTIF';
    }

    /**
     * Vérifie si ce matricule est déjà associé à un compte utilisateur.
     */
    public function hasAccount(): bool
    {
        return $this->user()->exists()
            || User::where('matricule', $this->matricule)->exists();
    }

    /**
     * Scope pour les matricules actifs.
     */
    public function scopeActif($query)
    {
        return $query->where('statut', 'ACTIF');
    }
}
