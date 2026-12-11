<?php

namespace Tests\Feature\Migrations;

use App\Models\BookMark;
use App\Models\Memo;
use App\Models\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * `count`をstatusテーブルから本体へ戻すマイグレーションを検証する。
 */
class MoveCountBackToEntryTablesMigrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 今回のマイグレーション(古い順)。
     */
    private const MIGRATION_FILE_NAMES = [
        '2026_12_11_085859_add_count_to_articles_book_marks_and_tags_tables.php',
        '2026_12_11_085900_copy_count_from_status_tables_to_articles_book_marks_and_tags_tables.php',
    ];

    /**
     * 今回のマイグレーションを新しい順に`down()`し、移行前の構造(`count`はstatusテーブルだけにある)にしてから検証する。
     * カラムの追加・削除だけでテーブルを作り直さないため、RefreshDatabaseのトランザクション内で実行してよい。
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (array_reverse(self::MIGRATION_FILE_NAMES) as $fileName) {
            $this->runMigration($fileName, 'down');
        }
    }

    private function runMigration(string $fileName, string $method): void
    {
        $migration = require database_path("migrations/{$fileName}");
        assert($migration instanceof Migration && method_exists($migration, $method));
        $migration->{$method}();
    }

    private function migrateAll(): void
    {
        foreach (self::MIGRATION_FILE_NAMES as $fileName) {
            $this->runMigration($fileName, 'up');
        }
    }

    private function rollbackAll(): void
    {
        foreach (array_reverse(self::MIGRATION_FILE_NAMES) as $fileName) {
            $this->runMigration($fileName, 'down');
        }
    }

    /**
     * 作成時に自動で作られたstatus行を消し、テストごとに必要なstatus行だけを入れられるようにする。
     */
    private function deleteAllStatusRows(): void
    {
        DB::table('article_statuses')->delete();
        DB::table('book_mark_statuses')->delete();
        DB::table('tag_statuses')->delete();
    }

    public function test_upで本体にcountが追加されること(): void
    {
        $this->migrateAll();

        foreach (['articles', 'book_marks', 'tags'] as $tableName) {
            $this->assertTrue(Schema::hasColumn($tableName, 'count'), $tableName);
        }
    }

    public function test_upでstatusのcountがゴミ箱内も含めて本体へコピーされること(): void
    {
        $memo = Memo::factory()->create();
        $trashedMemo = Memo::factory()->create();
        $trashedMemo->delete();
        $bookMark = BookMark::factory()->create();
        $trashedBookMark = BookMark::factory()->create();
        $trashedBookMark->delete();
        $tag = Tag::factory()->create();
        $this->deleteAllStatusRows();

        // 行の取り違えを検出できるよう、行ごとに異なる値を入れる
        DB::table('article_statuses')->insert([
            ['article_id' => $memo->id, 'count' => 3],
            ['article_id' => $trashedMemo->id, 'count' => 5],
        ]);
        DB::table('book_mark_statuses')->insert([
            ['book_mark_id' => $bookMark->id, 'count' => 7],
            ['book_mark_id' => $trashedBookMark->id, 'count' => 9],
        ]);
        DB::table('tag_statuses')->insert(['tag_id' => $tag->id, 'count' => 2]);

        $this->migrateAll();

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'count' => 3]);
        $this->assertDatabaseHas('articles', ['id' => $trashedMemo->id, 'count' => 5]);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'count' => 7]);
        $this->assertDatabaseHas('book_marks', ['id' => $trashedBookMark->id, 'count' => 9]);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 2]);
    }

    public function test_upでstatus行が無い本体のcountは0になること(): void
    {
        $memo = Memo::factory()->create();
        $bookMark = BookMark::factory()->create();
        $tag = Tag::factory()->create();
        $this->deleteAllStatusRows();

        $this->migrateAll();

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'count' => 0]);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'count' => 0]);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 0]);
    }

    public function test_downで本体のcountからstatus行がゴミ箱内も含めて全行分作り直されること(): void
    {
        $this->migrateAll();
        $memo = Memo::factory()->create(['created_at' => '2020-01-02 03:04:05']);
        $trashedMemo = Memo::factory()->create();
        $trashedMemo->delete();
        $bookMark = BookMark::factory()->create();
        $tag = Tag::factory()->create();
        DB::table('articles')->where('id', $memo->id)->update(['count' => 3]);
        DB::table('articles')->where('id', $trashedMemo->id)->update(['count' => 5]);
        DB::table('book_marks')->where('id', $bookMark->id)->update(['count' => 7]);
        DB::table('tags')->where('id', $tag->id)->update(['count' => 2]);
        // 本体と食い違うstatus行や、本体の無いstatus行が残っていても作り直されること
        $this->deleteAllStatusRows();
        DB::table('article_statuses')->insert(['article_id' => $memo->id, 'count' => 99]);

        $this->rollbackAll();

        $this->assertDatabaseCount('article_statuses', 2);
        $this->assertDatabaseHas('article_statuses', ['article_id' => $memo->id, 'count' => 3, 'created_at' => '2020-01-02 03:04:05']);
        $this->assertDatabaseHas('article_statuses', ['article_id' => $trashedMemo->id, 'count' => 5]);
        $this->assertDatabaseCount('book_mark_statuses', 1);
        $this->assertDatabaseHas('book_mark_statuses', ['book_mark_id' => $bookMark->id, 'count' => 7]);
        $this->assertDatabaseCount('tag_statuses', 1);
        $this->assertDatabaseHas('tag_statuses', ['tag_id' => $tag->id, 'count' => 2]);

        foreach (['articles', 'book_marks', 'tags'] as $tableName) {
            $this->assertFalse(Schema::hasColumn($tableName, 'count'), $tableName);
        }
    }
}
