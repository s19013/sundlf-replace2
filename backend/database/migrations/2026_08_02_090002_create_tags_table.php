<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * タグ一覧の既定の並び順(edited_at降順)用に、(user_id, edited_at)のインデックスを作る。
     */
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamps();
            $table->timestamp('edited_at');

            $table->unique(['user_id', 'name']);
            $table->index(['user_id', 'edited_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
