<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 2)->unique();          // US, UK, AU
            $t->string('name');
            $t->string('currency', 3);                // USD, GBP, AUD
            $t->string('symbol', 4);                  // $, £, A$
            $t->string('locale', 5);                  // en-US, en-GB, en-AU
            $t->string('timezone');                   // visitor-side timezone for quiet hours
            $t->timestamps();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();             // ebook, website
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('agent_personas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->foreignId('region_id')->constrained()->cascadeOnDelete();
            $t->string('name');                       // Emily, Charlotte, Chloe, Jake, Oliver, Liam
            $t->string('gender', 10);
            $t->string('tone');
            $t->timestamps();
            $t->unique(['category_id', 'region_id']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 10)->default('rep');   // admin, rep
            $t->string('pseudo_name')->nullable();    // name customers see
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('region_id')->nullable()->constrained()->nullOnDelete();
            $t->time('shift_start')->nullable();      // Karachi time
            $t->time('shift_end')->nullable();
            $t->string('status', 10)->default('active');   // active, disabled
            $t->string('presence', 10)->default('offline'); // online, away, offline
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('public_key')->unique();       // used in the widget snippet: data-brand="..."
            $t->string('name');
            $t->string('url');
            $t->foreignId('category_id')->constrained();
            $t->foreignId('region_id')->constrained();
            $t->string('status', 20)->default('draft'); // draft, live, prices_changed, paused
            $t->json('profile')->nullable();          // about, audience, tone, selling points, FAQs from the scan
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
        });

        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedInteger('price');             // minor units (pence / cents)
            $t->json('features')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('add_ons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->unsignedInteger('price');             // minor units
            $t->string('unit', 20)->default('flat');  // flat, per_page, per_unit
            $t->timestamps();
        });

        Schema::create('pricing_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('region_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('max_discount_pct')->default(10);
            $t->unsignedInteger('approval_over');     // minor units; packages above this need a rep
            $t->timestamps();
            $t->unique(['region_id', 'category_id']);
        });

        Schema::create('visitors', function (Blueprint $t) {
            $t->id();
            $t->string('public_id')->unique();        // v-4821
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('notes')->nullable();
            $t->json('tags')->nullable();
            $t->string('color', 9)->default('#3B82C4');
            $t->unsignedTinyInteger('lead_score')->default(0);
            $t->json('lead')->nullable();             // need, stage, budget
            $t->json('path')->nullable();             // referrer + pages
            $t->string('country', 2)->nullable();
            $t->unsignedInteger('visits')->default(1);
            $t->unsignedInteger('time_on_site')->default(0); // seconds
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visitor_id')->constrained()->cascadeOnDelete();
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->foreignId('agent_persona_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // covering / taking-over rep
            $t->string('owner', 10)->default('agent');   // agent, human
            $t->string('status', 10)->default('open');   // open, closed, won, lost
            $t->json('pending_approval')->nullable();    // {amount, breakdown, rule}
            $t->unsignedInteger('won_amount')->nullable(); // minor units
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->string('author', 10);                    // visitor, agent, human, note
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->index(['conversation_id', 'sent_at']);
        });

        Schema::create('shortcuts', function (Blueprint $t) {
            $t->id();
            $t->string('trigger')->unique();             // /split
            $t->text('body');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shortcuts');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('pricing_rules');
        Schema::dropIfExists('add_ons');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('brands');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('category_id');
            $t->dropConstrainedForeignId('region_id');
            $t->dropColumn(['role', 'pseudo_name', 'shift_start', 'shift_end', 'status', 'presence']);
        });
        Schema::dropIfExists('agent_personas');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('regions');
    }
};
