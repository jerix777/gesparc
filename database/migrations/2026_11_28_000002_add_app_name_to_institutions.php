<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nom de l'application et description propres à une juridiction (vides : ceux du niveau national).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('app_sigle', 60)->nullable()->after('active');
            $table->string('app_nom', 190)->nullable()->after('app_sigle');
        });
    }

    public function down(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn(['app_sigle', 'app_nom']);
        });
    }
};
