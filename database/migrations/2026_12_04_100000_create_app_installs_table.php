<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a portal has been opened as an INSTALLED app, per account.
 *
 * What lets the Install button in a browser say "already installed on this
 * device". On an iPhone the browser and the installed app keep entirely
 * separate storage, so nothing on the phone can tell Safari the app is there;
 * the installed app tells the server instead, and Safari asks it.
 *
 * `device` is a coarse description (platform, OS version, screen size), not an
 * identifier, see resources/js/pwa.js deviceKey().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_installs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('portal', 20);
            $table->morphs('owner');
            $table->string('device', 100);
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['owner_type', 'owner_id', 'portal', 'device'], 'app_installs_owner_portal_device_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_installs');
    }
};
