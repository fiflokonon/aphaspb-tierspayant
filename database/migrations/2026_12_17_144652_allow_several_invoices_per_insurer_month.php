<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Autant de factures que nécessaire pour un même assureur et un même mois.
 *
 * Les quinzaines (`period_half` : 0 mois entier, 1 et 2) plafonnaient un mois
 * à deux factures. Elles cèdent la place à un rang libre, `invoice_rank`
 * (1, 2, 3…) : le mois entier et la 1ʳᵉ quinzaine deviennent la facture 1, la
 * 2ᵉ quinzaine la facture 2. Un mois ne mêlait jamais 0 et 1/2, donc aucune
 * collision.
 *
 * Deux champs facultatifs naissent avec : `designation` (nature ou objet de la
 * facture) et `invoice_reference` (son numéro), unique par officine et
 * assureur pour qu'une même facture ne se déclare pas deux fois.
 *
 * « Pas de facture » redevient une réponse au mois entier : elle n'a de sens
 * que pour un assureur sans aucune facture ce mois-là.
 *
 * Sous MySQL, la clé étrangère `pharmacy_id` s'appuie sur l'index unique qui
 * commence par elle : chaque nouvel index est posé avant le retrait de
 * l'ancien.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('declarations', function (Blueprint $table) {
            $table->unsignedSmallInteger('invoice_rank')->default(1)->after('period_month');
            $table->string('designation', 150)->nullable()->after('invoice_rank');
            $table->string('invoice_reference', 50)->nullable()->after('designation');
        });

        // La 2ᵉ quinzaine devient la facture 2, sauf si c'est la seule
        // facture du mois (1ʳᵉ quinzaine sans facture) : elle devient alors la
        // facture 1, que tout le reste suppose présente. Lu d'abord, écrit
        // ensuite : MySQL refuse un UPDATE dont la sous-requête relit la table.
        $second = DB::table('declarations')
            ->where('period_half', 2)
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('declarations as siblings')
                ->whereColumn('siblings.pharmacy_id', 'declarations.pharmacy_id')
                ->whereColumn('siblings.insurer_id', 'declarations.insurer_id')
                ->whereColumn('siblings.period_year', 'declarations.period_year')
                ->whereColumn('siblings.period_month', 'declarations.period_month')
                ->where('siblings.period_half', 1))
            ->pluck('id');

        DB::table('declarations')->whereIn('id', $second)->update(['invoice_rank' => 2]);

        Schema::table('declarations', function (Blueprint $table) {
            $table->unique(
                ['pharmacy_id', 'insurer_id', 'period_year', 'period_month', 'invoice_rank'],
                'decl_pharmacy_insurer_period_rank_unique',
            );
            $table->unique(['pharmacy_id', 'insurer_id', 'invoice_reference'], 'decl_pharmacy_insurer_reference_unique');
            $table->dropUnique('decl_pharmacy_insurer_period_half_unique');
        });

        Schema::table('declarations', function (Blueprint $table) {
            $table->dropColumn('period_half');
        });

        // Une mention « pas de facture » sur une quinzaine dont l'autre est
        // déclarée contredit désormais la facture : la facture fait foi.
        DB::table('nil_declarations')
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('declarations')
                ->whereColumn('declarations.pharmacy_id', 'nil_declarations.pharmacy_id')
                ->whereColumn('declarations.insurer_id', 'nil_declarations.insurer_id')
                ->whereColumn('declarations.period_year', 'nil_declarations.period_year')
                ->whereColumn('declarations.period_month', 'nil_declarations.period_month'))
            ->delete();

        // Les deux quinzaines sans facture ne font plus qu'une mention.
        $kept = DB::table('nil_declarations')
            ->selectRaw('MIN(id) as id')
            ->groupBy('pharmacy_id', 'insurer_id', 'period_year', 'period_month')
            ->pluck('id');

        DB::table('nil_declarations')->whereNotIn('id', $kept)->delete();

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->unique(['pharmacy_id', 'insurer_id', 'period_year', 'period_month'], 'nil_decl_pharmacy_insurer_period_unique');
            $table->dropUnique('nil_decl_pharmacy_insurer_period_half_unique');
        });

        Schema::table('nil_declarations', function (Blueprint $table) {
            $table->dropColumn('period_half');
        });

        Schema::table('insurer_pharmacy', function (Blueprint $table) {
            $table->dropColumn('fortnightly');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Only a month of one or two invoices has a fortnight to go back to: a
     * third invoice would have no `period_half`, and the old unique index
     * would refuse it. Rolling back with such months fails on purpose.
     */
    public function down(): void
    {
        Schema::table('insurer_pharmacy', function (Blueprint $table) {
            $table->boolean('fortnightly')->default(false);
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

        Schema::table('declarations', function (Blueprint $table) {
            $table->unsignedTinyInteger('period_half')->default(0)->after('period_month');
        });

        // Un mois à une seule facture redevient un mois entier ; un mois à
        // plusieurs, des quinzaines numérotées comme les factures.
        // Lu d'abord, écrit ensuite : MySQL refuse un UPDATE dont la
        // sous-requête relit la table mise à jour.
        $split = DB::table('declarations')
            ->whereExists(fn ($query) => $query->select(DB::raw(1))
                ->from('declarations as siblings')
                ->whereColumn('siblings.pharmacy_id', 'declarations.pharmacy_id')
                ->whereColumn('siblings.insurer_id', 'declarations.insurer_id')
                ->whereColumn('siblings.period_year', 'declarations.period_year')
                ->whereColumn('siblings.period_month', 'declarations.period_month')
                ->whereColumn('siblings.id', '<>', 'declarations.id'))
            ->pluck('id');

        DB::table('declarations')->whereIn('id', $split)->update(['period_half' => DB::raw('invoice_rank')]);

        Schema::table('declarations', function (Blueprint $table) {
            $table->unique(
                ['pharmacy_id', 'insurer_id', 'period_year', 'period_month', 'period_half'],
                'decl_pharmacy_insurer_period_half_unique',
            );
            $table->dropUnique('decl_pharmacy_insurer_period_rank_unique');
            $table->dropUnique('decl_pharmacy_insurer_reference_unique');
        });

        Schema::table('declarations', function (Blueprint $table) {
            $table->dropColumn(['invoice_rank', 'designation', 'invoice_reference']);
        });
    }
};
