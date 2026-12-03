<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('makhzan_files', function (Blueprint $table) {
            $table->id();
            // Content address: identical bytes (same sha256 + size) are stored once.
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size');
            $table->string('original_name');
            $table->string('mime', 127)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['sha256', 'size']);
        });

        Schema::create('makhzan_file_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('makhzan_file_id');
            $table->unsignedBigInteger('makhzan_space_id');
            // Driver-specific handle: object key, Drive file id, or "<message_id>:<file_id>".
            $table->text('locator');
            $table->string('role', 10)->default('primary');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['makhzan_file_id', 'makhzan_space_id', 'deleted_at'], 'makhzan_location_unique');
            $table->index(['makhzan_space_id', 'deleted_at']);
            $table->foreign('makhzan_file_id')->references('id')->on('makhzan_files')->cascadeOnDelete();
            $table->foreign('makhzan_space_id')->references('id')->on('makhzan_spaces')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('makhzan_file_locations');
        Schema::dropIfExists('makhzan_files');
    }
};
