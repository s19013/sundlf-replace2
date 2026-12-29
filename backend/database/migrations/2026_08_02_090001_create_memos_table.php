<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 一覧・タグなし検索を、既定の並び順(edited_at降順)のままインデックスで絞り込み・ソートするための複合インデックスを作る。
     * ゴミ箱以外の一覧は`deleted_at IS NULL`で絞り込むため、edited_atの前にdeleted_atを含める。
     * 並び順の第2キーのidは、InnoDBがセカンダリインデックスの末尾に主キーとして持つため含めない。
     * 先頭列がuser_idなので外部キーにも使え、user_id単体のインデックスは作らない。
     */
    public function up(): void
    {
        Schema::create('memos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('count')->default(0);
            $table->unsignedTinyInteger('stars')->default(0);
            $table->string('title');
            $table->longText('body')->nullable();
            $table->boolean('has_tags')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->timestamp('edited_at');

            $table->index(['user_id', 'deleted_at', 'edited_at']);
            $table->index(['user_id', 'has_tags', 'deleted_at', 'edited_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('memos');
    }
};
