<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 10)->default('running');
            $t->boolean('photos')->default(true);
            $t->unsignedTinyInteger('step')->default(0);
            $t->string('file', 60)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->json('counts')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
