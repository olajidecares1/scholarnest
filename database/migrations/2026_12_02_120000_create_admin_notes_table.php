<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Private notes for AkademicNest Team members: somewhere to keep a piece of
 * information (a contact, a reference, a reminder). Each note belongs to
 * the member who wrote it and nobody else sees it. The text is encrypted at
 * rest (App\Models\AdminNote), since notes like these often hold details
 * that should not sit readable in a database backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_notes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('title')->nullable();
            $table->longText('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_pinned', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notes');
    }
};
