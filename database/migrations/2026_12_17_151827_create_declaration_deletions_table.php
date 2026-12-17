<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ce que disait une facture supprimée, et qui l'a supprimée.
 *
 * Une suppression emporte la déclaration, ses versements et ses révisions ;
 * audit_logs n'en garde que le chemin, sans montant (RecordAuditLog). Cette
 * table garde le reste, pour pouvoir dire quelle facture a disparu, et la
 * ressaisir au besoin. Pas de note privée, comme dans declaration_revisions.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('declaration_deletions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('invoice_rank');
            $table->string('designation', 150)->nullable();
            $table->string('invoice_reference', 50)->nullable();
            $table->unsignedBigInteger('amount_invoiced');
            $table->unsignedBigInteger('amount_received');
            $table->date('invoice_deposited_on')->nullable();
            $table->json('payments');
            // Same as declaration revisions: the author survives the account.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name');
            $table->timestamp('created_at')->nullable();

            $table->index(['pharmacy_id', 'insurer_id', 'period_year', 'period_month'], 'decl_deletions_month_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('declaration_deletions');
    }
};
