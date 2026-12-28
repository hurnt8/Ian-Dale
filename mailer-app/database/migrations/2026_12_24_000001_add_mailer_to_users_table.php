<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Compte d'envoi de l'agent (clé d'un compte MAIL_ACCOUNT_n du .env, ex. « compte_2 ») ; null = compte par défaut.
        if (Schema::hasColumn('users', 'mailer')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('mailer', 32)->nullable()->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mailer');
        });
    }
};
