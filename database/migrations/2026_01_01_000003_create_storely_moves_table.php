<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storely_moves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('from_space_id');
            $table->unsignedBigInteger('to_space_id');
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedBigInteger('done')->default(0);
            $table->unsignedBigInteger('failed')->default(0);
            $table->string('status', 20)->default('running');
            // The host app's user id who started the drain; no foreign key (the users table is the app's).
            $table->unsignedBigInteger('started_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status']);
            $table->foreign('from_space_id')->references('id')->on('storely_spaces')->cascadeOnDelete();
            $table->foreign('to_space_id')->references('id')->on('storely_spaces')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storely_moves');
    }
};
