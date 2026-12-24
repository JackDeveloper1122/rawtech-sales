<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->unsignedInteger('floor')->nullable()->after('price'); // lowest price the AI may accept (minor units)
        });

        Schema::table('visitors', function (Blueprint $t) {
            $t->string('token_hash', 64)->nullable()->unique(); // widget session secret (sha256)
        });

        Schema::table('conversations', function (Blueprint $t) {
            $t->timestamp('reply_due_at')->nullable();     // when the AI should answer (debounced)
            $t->string('needs_rep', 30)->nullable();       // approval, ready_to_pay, asked_for_human, complaint, ...
            $t->string('needs_rep_note')->nullable();
            $t->timestamp('hot_at')->nullable();
        });

        Schema::create('ai_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $t->string('provider', 20);
            $t->string('model', 60);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('cached_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedBigInteger('cost_micros')->default(0); // millionths of a US dollar
            $t->timestamp('created_at')->index();
        });

        Schema::create('app_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('ai_usage');
        Schema::table('conversations', fn (Blueprint $t) => $t->dropColumn(['reply_due_at', 'needs_rep', 'needs_rep_note', 'hot_at']));
        Schema::table('visitors', function (Blueprint $t) {
            $t->dropUnique(['token_hash']);
            $t->dropColumn('token_hash');
        });
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn('floor'));
    }
};
