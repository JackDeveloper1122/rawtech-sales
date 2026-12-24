<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->boolean('won_manual')->default(false);     // marked won from the team's list; never auto-overridden
        });

        Schema::create('chat_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('zendesk_chat_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('outcome', 10);                     // outcome when analysed: won / lost
            $t->json('notes');                             // structured notes the AI took
            $t->string('model', 60);
            $t->timestamps();
        });

        Schema::create('playbook_entries', function (Blueprint $t) {
            $t->id();
            $t->string('category', 10);                    // ebook / website
            $t->foreignId('region_id')->constrained();
            $t->string('section', 20);                     // opener, discovery, objection, pricing, closing, followup, tone, avoid
            $t->string('title');
            $t->text('guidance');                          // what to do, in plain words
            $t->json('examples')->nullable();              // short real lines from winning chats
            $t->json('source_chat_ids')->nullable();       // zendesk_chats.id the point came from
            $t->string('status', 10)->default('draft');    // draft, approved
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->index(['category', 'region_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playbook_entries');
        Schema::dropIfExists('chat_notes');
        Schema::table('zendesk_chats', fn (Blueprint $t) => $t->dropColumn('won_manual'));
    }
};
