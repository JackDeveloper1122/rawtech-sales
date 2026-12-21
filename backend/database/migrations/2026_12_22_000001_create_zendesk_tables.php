<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20)->default('zendesk');
            $t->string('subdomain');                       // websitecruise
            $t->foreignId('region_id')->constrained();
            $t->text('client_id');                         // encrypted
            $t->text('client_secret');                     // encrypted
            $t->text('access_token')->nullable();          // encrypted
            $t->text('refresh_token')->nullable();         // encrypted
            $t->string('redirect_uri');
            $t->string('oauth_state', 64)->nullable();
            $t->string('status', 20)->default('pending');  // pending, connected, error
            $t->text('cursor')->nullable();                // next page of the chat search
            $t->boolean('import_done')->default(false);
            $t->json('won_tags')->nullable();
            $t->json('ebook_departments')->nullable();     // department names that are e-book
            $t->timestamp('last_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'subdomain']);
        });

        Schema::create('zendesk_chats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $t->string('zendesk_id');
            $t->string('type', 20)->default('chat');       // chat, offline_msg
            $t->string('department')->nullable();
            $t->string('visitor_name')->nullable();
            $t->string('visitor_email')->nullable();
            $t->json('agent_names')->nullable();
            $t->json('tags')->nullable();
            $t->json('transcript');                        // [{author: visitor|agent, name, text, at}]
            $t->unsignedInteger('message_count')->default(0);
            $t->string('outcome', 10)->default('unknown'); // won, lost, unknown
            $t->timestamp('started_at')->nullable();
            $t->timestamps();
            $t->unique(['integration_id', 'zendesk_id']);
            $t->index(['integration_id', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zendesk_chats');
        Schema::dropIfExists('integrations');
    }
};
