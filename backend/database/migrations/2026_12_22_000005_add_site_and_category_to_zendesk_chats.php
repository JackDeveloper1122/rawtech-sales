<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->string('site')->nullable();                 // website the chat started on, e.g. pagecraftbooks.co.uk
            $t->string('guess', 10)->nullable();            // ebook / website guessed from the visitor's words
            $t->string('category', 10)->nullable();         // final: ebook, website, or null (skipped / unsure)
            $t->index(['integration_id', 'site']);
            $t->index(['integration_id', 'category', 'outcome']);
        });
        Schema::table('integrations', function (Blueprint $t) {
            $t->json('site_categories')->nullable();        // {"pagecraftbooks.co.uk": "ebook", ...}
        });
    }

    public function down(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->dropIndex(['integration_id', 'site']);
            $t->dropIndex(['integration_id', 'category', 'outcome']);
            $t->dropColumn(['site', 'guess', 'category']);
        });
        Schema::table('integrations', function (Blueprint $t) {
            $t->dropColumn('site_categories');
        });
    }
};
