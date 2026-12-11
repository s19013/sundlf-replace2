<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `count`(閲覧数・使用回数)を本体へ戻すため、本体にカラムを追加する。
     *
     * `count`は本体の`updated_at`を変えないようにstatusテーブルへ分けていたが、
     * 並び順・排他制御は`edited_at`を使うようになり、`updated_at`が変わっても影響しなくなったため分ける理由がなくなった。
     * 値は後続のマイグレーション(2026_12_11_085900)でstatusテーブルからコピーする。
     */
    public function up(): void
    {
        foreach (['articles', 'book_marks', 'tags'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('count')->default(0)->after('user_id');
            });
        }
    }

    /**
     * 本体の`count`を削除する。値は後続のマイグレーション(2026_12_11_085900)のdownでstatusテーブルへ書き戻されている。
     */
    public function down(): void
    {
        foreach (['articles', 'book_marks', 'tags'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('count');
            });
        }
    }
};
