<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->longText('raw')->nullable();        // the chat exactly as Zendesk returned it, so it can be re-read later
            $t->unsignedInteger('agent_message_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->dropColumn(['raw', 'agent_message_count']);
        });
    }
};
