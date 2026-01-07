<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pixel_streaming_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->integer('signaling_port')->unique();
            $table->integer('streamer_port')->nullable();
            $table->integer('signaling_pid')->nullable();
            $table->integer('ue_pid')->nullable();
            $table->string('status')->default('starting'); // starting, running, stopping, stopped
            $table->timestamp('last_activity')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pixel_streaming_instances');
    }
};
