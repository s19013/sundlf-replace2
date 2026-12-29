<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * タグ一覧の既定の並び順(edited_at降順)用に、(user_id, edited_at)のインデックスを作る。
     *
     * 既定の照合順序(utf8mb4_unicode_ci)は「バス」と「パス」を同じ名前とみなすため、nameは濁点・半濁点を区別するものにする。
     * 大文字小文字、ひらがなとカタカナ、全角と半角は区別しない。SQLite(テスト)には無い照合順序なので指定しない。
     */
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $name = $table->string('name');
            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $name->collation('utf8mb4_uca1400_as_ci');
            }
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
