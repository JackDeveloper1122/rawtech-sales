<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integrations', function (Blueprint $t) {
            $t->string('category', 10)->default('mixed');       // ebook, website, mixed
            $t->json('department_categories')->nullable();      // {"Dept name": "ebook"|"website"|"skip"} when mixed
        });
    }

    public function down(): void
    {
        Schema::table('integrations', function (Blueprint $t) {
            $t->dropColumn(['category', 'department_categories']);
        });
    }
};
