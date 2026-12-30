<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Plusieurs comptes d'envoi par agent (rotation automatique) : liste JSON de clés « compte_n ».
        if (! Schema::hasColumn('users', 'mailers')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('mailers')->nullable();
            });
        }

        // Reprend le compte unique déjà attribué
        DB::table('users')->whereNotNull('mailer')->whereNull('mailers')->orderBy('id')->each(function ($u) {
            DB::table('users')->where('id', $u->id)->update(['mailers' => json_encode([$u->mailer])]);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mailers');
        });
    }
};
