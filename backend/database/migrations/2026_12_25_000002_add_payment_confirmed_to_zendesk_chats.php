<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zendesk_chats', function (Blueprint $t) {
            // A link was sent and then the payment was confirmed in the chat ("welcome aboard", "payment received", customer: "done").
            $t->boolean('payment_confirmed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('zendesk_chats', fn (Blueprint $t) => $t->dropColumn('payment_confirmed'));
    }
};
