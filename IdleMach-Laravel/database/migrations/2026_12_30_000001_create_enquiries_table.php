<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->uuid('submission')->unique();
            $table->string('name', 120);
            $table->string('email');
            $table->string('subject', 180);
            $table->text('message');
            $table->string('status', 12)->default('pending');
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiries');
    }
};
