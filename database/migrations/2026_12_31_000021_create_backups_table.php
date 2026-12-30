<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 10)->default('running')->index();
            $t->string('file', 60)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedInteger('orders')->default(0);
            $t->unsignedInteger('photos')->default(0);
            $t->boolean('locked')->default(false);
            $t->string('error', 300)->nullable();
            $t->timestamp('copied_at')->nullable();
            $t->string('copy_error', 300)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
