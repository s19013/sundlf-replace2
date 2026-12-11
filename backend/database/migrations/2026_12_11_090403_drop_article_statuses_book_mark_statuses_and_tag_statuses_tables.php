<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `count`を本体へ戻し、アプリがstatusテーブルを使わなくなったため削除する。
     * 値は先行のマイグレーション(2026_12_11_085900)で本体へコピーしている。
     */
    public function up(): void
    {
        Schema::dropIfExists('tag_statuses');
        Schema::dropIfExists('book_mark_statuses');
        Schema::dropIfExists('article_statuses');
    }

    /**
     * statusテーブルを、削除前の構造(`has_tags`は2026_11_14_132716で削除済み)で作り直す。
     * 行は先行のマイグレーション(2026_12_11_085900)のdownで本体から作り直す。
     */
    public function down(): void
    {
        Schema::create('article_statuses', function (Blueprint $table) {
            $table->foreignId('article_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('book_mark_statuses', function (Blueprint $table) {
            $table->foreignId('book_mark_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('tag_statuses', function (Blueprint $table) {
            $table->foreignId('tag_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('count')->default(0);
            $table->timestamp('created_at')->nullable();
        });
    }
};
