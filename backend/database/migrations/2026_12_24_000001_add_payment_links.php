<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integrations', function (Blueprint $t) {
            $t->json('payment_domains')->nullable();   // a chat with a link to one of these is a sale
        });
        Schema::table('zendesk_chats', function (Blueprint $t) {
            $t->json('link_hosts')->nullable();        // sites linked by reps or visited by the visitor during the chat
        });
    }

    public function down(): void
    {
        Schema::table('integrations', fn (Blueprint $t) => $t->dropColumn('payment_domains'));
        Schema::table('zendesk_chats', fn (Blueprint $t) => $t->dropColumn('link_hosts'));
    }
};
