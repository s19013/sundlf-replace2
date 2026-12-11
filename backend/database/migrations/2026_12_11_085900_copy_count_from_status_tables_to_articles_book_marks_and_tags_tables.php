<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * statusテーブルの`count`を本体へコピーする。ゴミ箱内の行も対象にする。status行が無い本体は0にする。
     * statusテーブルは、読み書きを本体へ切り替えた後に別のマイグレーションで削除する。
     */
    public function up(): void
    {
        DB::table('articles')->update([
            'count' => DB::raw('COALESCE((SELECT article_statuses.count FROM article_statuses WHERE article_statuses.article_id = articles.id), 0)'),
        ]);

        DB::table('book_marks')->update([
            'count' => DB::raw('COALESCE((SELECT book_mark_statuses.count FROM book_mark_statuses WHERE book_mark_statuses.book_mark_id = book_marks.id), 0)'),
        ]);

        DB::table('tags')->update([
            'count' => DB::raw('COALESCE((SELECT tag_statuses.count FROM tag_statuses WHERE tag_statuses.tag_id = tags.id), 0)'),
        ]);
    }

    /**
     * 本体の`count`で、全行分(ゴミ箱内を含む)のstatus行を作り直す。
     * 先にstatus行を削除し、本体とstatus行が1対1になるようにする。
     */
    public function down(): void
    {
        DB::table('tag_statuses')->delete();
        DB::table('book_mark_statuses')->delete();
        DB::table('article_statuses')->delete();

        DB::table('article_statuses')->insertUsing(
            ['article_id', 'count', 'created_at'],
            DB::table('articles')->select('id', 'count', 'created_at'),
        );

        DB::table('book_mark_statuses')->insertUsing(
            ['book_mark_id', 'count', 'created_at'],
            DB::table('book_marks')->select('id', 'count', 'created_at'),
        );

        DB::table('tag_statuses')->insertUsing(
            ['tag_id', 'count', 'created_at'],
            DB::table('tags')->select('id', 'count', 'created_at'),
        );
    }
};
