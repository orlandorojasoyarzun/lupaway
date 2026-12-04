<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            // The slug is the stable key for filters; the name is only what people read.
            $table->string('slug')->unique();
            $table->string('name');
            $table->timestamps();
        });

        // Deleting a place or a service only removes the links between them.
        Schema::create('place_service', function (Blueprint $table) {
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['place_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_service');
        Schema::dropIfExists('services');
    }
};
