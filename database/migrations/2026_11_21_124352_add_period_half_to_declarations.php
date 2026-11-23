<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturation par quinzaine.
 *
 * `period_half` : 0 = mois entier, 1 = 1ʳᵉ quinzaine, 2 = 2ᵉ quinzaine
 * (App\Enums\PeriodHalf). Les lignes existantes valent toutes 0, sans reprise.
 *
 * La nouvelle contrainte unique est posée avant le retrait de l'ancienne : sous
 * MySQL, la clé étrangère `pharmacy_id` s'appuie sur l'index qui commence par
 * elle, et refuserait qu'on le retire sans remplaçant.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('declarations', function (Blueprint $table) {
            $table->unsignedTinyInteger('period_half')->default(0)->after('period_month');
        });

        Schema::table('declarations', function (Blueprint $table) {
            $table->unique(
                ['pharmacy_id', 'insurer_id', 'period_year', 'period_month', 'period_half'],
                'decl_pharmacy_insurer_period_half_unique',
            );
            $table->dropUnique('decl_pharmacy_insurer_period_unique');
        });

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->unsignedTinyInteger('period_half')->default(0)->after('period_month');
        });

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->unique(
                ['pharmacy_id', 'insurer_id', 'period_year', 'period_month', 'period_half'],
                'nil_decl_pharmacy_insurer_period_half_unique',
            );
            $table->dropUnique('nil_decl_pharmacy_insurer_period_unique');
        });

        Schema::table('insurer_pharmacy', function (Blueprint $table) {
            $table->boolean('fortnightly')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('insurer_pharmacy', function (Blueprint $table) {
            $table->dropColumn('fortnightly');
        });

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->unique(['pharmacy_id', 'insurer_id', 'period_year', 'period_month'], 'nil_decl_pharmacy_insurer_period_unique');
            $table->dropUnique('nil_decl_pharmacy_insurer_period_half_unique');
        });

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->dropColumn('period_half');
        });

        Schema::table('declarations', function (Blueprint $table) {
            $table->unique(
                ['pharmacy_id', 'insurer_id', 'period_year', 'period_month'],
                'decl_pharmacy_insurer_period_unique',
            );
            $table->dropUnique('decl_pharmacy_insurer_period_half_unique');
        });

        Schema::table('declarations', function (Blueprint $table) {
            $table->dropColumn('period_half');
        });
    }
};
