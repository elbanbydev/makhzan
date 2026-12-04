<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storely_spaces', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('driver', 20);
            $table->string('status', 20)->default('disabled');
            // Lower number fills first.
            $table->unsignedInteger('priority')->default(100);
            // Declared capacity in bytes; null means unknown. Drives usage percent and warnings.
            $table->unsignedBigInteger('capacity_bytes')->nullable();
            // Laravel "encrypted:array" cast (APP_KEY). Never exposed after saving.
            $table->text('credentials');
            $table->unsignedBigInteger('mirror_space_id')->nullable();
            // Fingerprint of the credentials that passed the live check, so an edit invalidates it.
            $table->string('checked_config_hash', 64)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->default(false);
            $table->string('last_check_message', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'priority']);
            $table->foreign('mirror_space_id')->references('id')->on('storely_spaces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storely_spaces');
    }
};
