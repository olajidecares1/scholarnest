<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suspicious activity, and the addresses blocked for it. See
 * App\Services\Security\SecurityMonitor and the Super Admin's Security page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            $table->string('severity', 10)->index();
            $table->string('summary', 255);
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 255)->nullable();
            // What they were using and roughly where, in words for the page:
            // "Samsung Galaxy A54 5G (SM-A546B) · Android 14 · Chrome",
            // "Ikeja, Lagos, Nigeria · MTN Nigeria". See DeviceDetector and
            // IpLocation; the parts are in details.
            $table->string('device', 160)->nullable();
            $table->string('location', 160)->nullable();
            $table->string('method', 10)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('guard', 20)->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address', 45)->unique();
            $table->string('reason', 255);
            $table->timestamp('blocked_until')->nullable();
            $table->unsignedInteger('times_blocked')->default(1);
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_ips');
        Schema::dropIfExists('security_events');
    }
};
