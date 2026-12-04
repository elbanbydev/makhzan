<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storely_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // Lower number is evaluated first.
            $table->unsignedInteger('priority')->default(100);
            // Free-form category matched against the store() option; 'any' matches everything.
            $table->string('category', 50)->default('any');
            $table->unsignedBigInteger('min_size')->nullable();
            $table->unsignedBigInteger('max_size')->nullable();
            $table->unsignedBigInteger('storely_space_id');
            $table->unsignedBigInteger('mirror_space_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'priority']);
            $table->foreign('storely_space_id')->references('id')->on('storely_spaces')->cascadeOnDelete();
            $table->foreign('mirror_space_id')->references('id')->on('storely_spaces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storely_routing_rules');
    }
};
