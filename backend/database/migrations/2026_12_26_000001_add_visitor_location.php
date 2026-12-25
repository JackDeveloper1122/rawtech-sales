<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $t) {
            $t->string('ip', 45)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('region_name', 80)->nullable();
            $t->string('country_name', 80)->nullable();
            $t->decimal('lat', 9, 6)->nullable();
            $t->decimal('lng', 9, 6)->nullable();
            $t->string('timezone', 60)->nullable();
            $t->string('user_agent', 400)->nullable();
            $t->string('browser', 40)->nullable();
            $t->string('os', 40)->nullable();
            $t->string('device', 20)->nullable();
            $t->string('current_url', 500)->nullable();
            $t->string('current_title', 200)->nullable();
            $t->string('referrer', 500)->nullable();
            $t->timestamp('geo_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visitors', fn (Blueprint $t) => $t->dropColumn([
            'ip', 'city', 'region_name', 'country_name', 'lat', 'lng', 'timezone', 'user_agent',
            'browser', 'os', 'device', 'current_url', 'current_title', 'referrer', 'geo_checked_at',
        ]));
    }
};
