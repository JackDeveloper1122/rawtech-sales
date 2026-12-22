<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integrations', function (Blueprint $t) {
            $t->unsignedSmallInteger('import_months')->default(6); // how far back to import
        });
    }

    public function down(): void
    {
        Schema::table('integrations', function (Blueprint $t) {
            $t->dropColumn('import_months');
        });
    }
};
