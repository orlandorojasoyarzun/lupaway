<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            // What a moderator decided: all empty while the place waits, and the reason and the comment only after a rejection.
            $table->string('rejection_reason', 32)->nullable();
            $table->text('rejection_comment')->nullable();
            // The decision stays when the account of the moderator is deleted; only the name is lost.
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['rejection_reason', 'rejection_comment', 'reviewed_at']);
        });
    }
};
