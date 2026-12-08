<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forgot password for Portal 2 (spec: api-portal-recruitment/docs/superpowers/specs/2026-10-21-portal-web-design.md).
 * The candidate asks for a link (POST /candidate/forgot-password); the emailed link carries "id|token" and only the
 * SHA-256 of the token is stored, like the login tokens. A link works once and for 60 minutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_candidate_password_reset', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Portal 2 forgot-password links; the email holds "id|token"');

            $table->id();
            $table->unsignedBigInteger('id_candidate_account');
            $table->char('token', 64)->unique('unique_trn_candidate_password_reset_by_token')->comment('SHA-256 of the token');
            $table->dateTime('expires_at')->comment('60 minutes after the request');
            $table->dateTime('used_at')->nullable()->comment('Set when the password was reset with it; a link works once');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->foreign('id_candidate_account', 'FK_trn_candidate_password_reset_to_account')
                ->references('id')->on('trn_candidate_account')
                ->onUpdate('cascade')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_password_reset');
    }
};
