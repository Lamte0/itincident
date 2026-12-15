<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('matricules', function (Blueprint $table) {
            $table->id();
            $table->string('matricule', 50)->unique();
            $table->string('nom_prenoms');
            $table->string('telephone', 30);
            $table->enum('statut', ['ACTIF', 'INACTIF'])->default('ACTIF');
            $table->string('service')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('matricule_id')
                ->nullable()
                ->after('matricule')
                ->unique()
                ->constrained('matricules')
                ->nullOnDelete();
        });

        // Synchroniser les utilisateurs existants ayant déjà un matricule
        $existingUsers = DB::table('users')
            ->whereNotNull('matricule')
            ->where('matricule', '!=', '')
            ->get();

        $now = now();
        foreach ($existingUsers as $user) {
            $code = strtoupper(trim((string) $user->matricule));
            $matriculeRow = DB::table('matricules')->where('matricule', $code)->first();

            if (!$matriculeRow) {
                $matriculeId = DB::table('matricules')->insertGetId([
                    'matricule' => $code,
                    'nom_prenoms' => $user->name,
                    'telephone' => $user->telephone ?: '',
                    'statut' => $user->is_active ? 'ACTIF' : 'INACTIF',
                    'service' => $user->service,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $matriculeId = $matriculeRow->id;
            }

            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'matricule' => $code,
                    'matricule_id' => $matriculeId,
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('matricule_id');
        });

        Schema::dropIfExists('matricules');
    }
};
