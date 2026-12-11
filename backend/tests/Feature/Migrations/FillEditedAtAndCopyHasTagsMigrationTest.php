<?php

namespace Tests\Feature\Migrations;

use App\Models\BookMark;
use App\Models\Memo;
use App\Models\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FillEditedAtAndCopyHasTagsMigrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * statusテーブルの`has_tags`は後続のマイグレーションで削除されるため、後続のマイグレーションを`down()`して復元してから検証する。
     * テストDB(SQLite)ではDDLもトランザクション内で実行されるので、テスト終了時に元のスキーマへ戻る。
     */
    protected function setUp(): void
    {
        parent::setUp();

        // 新しい順に取り消す
        $laterMigrationFileNames = [
            '2026_12_11_090403_drop_article_statuses_book_mark_statuses_and_tag_statuses_tables.php',
            '2026_12_11_085900_copy_count_from_status_tables_to_articles_book_marks_and_tags_tables.php',
            '2026_12_11_085859_add_count_to_articles_book_marks_and_tags_tables.php',
            '2026_11_14_132716_finalize_edited_at_and_has_tags_on_articles_book_marks_and_tags_tables.php',
        ];

        foreach ($laterMigrationFileNames as $fileName) {
            $migration = require database_path("migrations/{$fileName}");
            assert($migration instanceof Migration && method_exists($migration, 'down'));
            $migration->down();
        }
    }

    /**
     * status行は作成時に自動では作られないため、テストごとに用意する。
     */
    private function insertStatusRow(Memo|BookMark $entry, bool $hasTags): void
    {
        [$tableName, $keyName] = $entry instanceof Memo
            ? ['article_statuses', 'article_id']
            : ['book_mark_statuses', 'book_mark_id'];

        DB::table($tableName)->insert([$keyName => $entry->id, 'has_tags' => $hasTags]);
    }

    private function runMigration(string $method): void
    {
        $migration = require database_path('migrations/2026_11_04_093018_fill_edited_at_and_copy_has_tags_to_articles_book_marks_and_tags_tables.php');
        assert($migration instanceof Migration && method_exists($migration, $method));
        $migration->{$method}();
    }

    public function test_upでゴミ箱内も含めた全行のedited_atにupdated_atが写されること(): void
    {
        $memo = Memo::factory()->create();
        $trashedMemo = Memo::factory()->create();
        $trashedMemo->delete();
        $bookMark = BookMark::factory()->create();
        $trashedBookMark = BookMark::factory()->create();
        $trashedBookMark->delete();
        $tag = Tag::factory()->create();

        // 行の取り違えを検出できるよう、行ごとに異なる値を入れる
        DB::table('articles')->where('id', $memo->id)->update(['updated_at' => '2020-01-01 00:00:01']);
        DB::table('articles')->where('id', $trashedMemo->id)->update(['updated_at' => '2020-01-01 00:00:02']);
        DB::table('book_marks')->where('id', $bookMark->id)->update(['updated_at' => '2020-01-01 00:00:03']);
        DB::table('book_marks')->where('id', $trashedBookMark->id)->update(['updated_at' => '2020-01-01 00:00:04']);
        DB::table('tags')->where('id', $tag->id)->update(['updated_at' => '2020-01-01 00:00:05']);

        $this->runMigration('up');

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'edited_at' => '2020-01-01 00:00:01']);
        $this->assertDatabaseHas('articles', ['id' => $trashedMemo->id, 'edited_at' => '2020-01-01 00:00:02']);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'edited_at' => '2020-01-01 00:00:03']);
        $this->assertDatabaseHas('book_marks', ['id' => $trashedBookMark->id, 'edited_at' => '2020-01-01 00:00:04']);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'edited_at' => '2020-01-01 00:00:05']);
    }

    public function test_upでupdated_atがnullの行はedited_atにcreated_atが写されること(): void
    {
        $memo = Memo::factory()->create();
        $bookMark = BookMark::factory()->create();
        $tag = Tag::factory()->create();

        DB::table('articles')->where('id', $memo->id)->update(['created_at' => '2020-01-01 00:00:01', 'updated_at' => null]);
        DB::table('book_marks')->where('id', $bookMark->id)->update(['created_at' => '2020-01-01 00:00:02', 'updated_at' => null]);
        DB::table('tags')->where('id', $tag->id)->update(['created_at' => '2020-01-01 00:00:03', 'updated_at' => null]);

        $this->runMigration('up');

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'edited_at' => '2020-01-01 00:00:01']);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'edited_at' => '2020-01-01 00:00:02']);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'edited_at' => '2020-01-01 00:00:03']);
    }

    public function test_upでupdated_atとcreated_atがともにnullの行もedited_atがnullにならないこと(): void
    {
        $memo = Memo::factory()->create();
        $bookMark = BookMark::factory()->create();
        $tag = Tag::factory()->create();

        // 後続のマイグレーションでNOT NULLにできるよう、現在時刻で補われることを確認する
        DB::table('articles')->where('id', $memo->id)->update(['created_at' => null, 'updated_at' => null]);
        DB::table('book_marks')->where('id', $bookMark->id)->update(['created_at' => null, 'updated_at' => null]);
        DB::table('tags')->where('id', $tag->id)->update(['created_at' => null, 'updated_at' => null]);

        $this->runMigration('up');

        $this->assertNotNull(DB::table('articles')->where('id', $memo->id)->value('edited_at'));
        $this->assertNotNull(DB::table('book_marks')->where('id', $bookMark->id)->value('edited_at'));
        $this->assertNotNull(DB::table('tags')->where('id', $tag->id)->value('edited_at'));
    }

    public function test_upでstatusのhas_tagsがゴミ箱内も含めて本体へ写されること(): void
    {
        $memo = Memo::factory()->create();
        $memoWithoutTags = Memo::factory()->create();
        $trashedMemo = Memo::factory()->create();
        $trashedMemo->delete();
        $bookMark = BookMark::factory()->create();
        $trashedBookMark = BookMark::factory()->create();
        $trashedBookMark->delete();

        $this->insertStatusRow($memo, true);
        $this->insertStatusRow($memoWithoutTags, false);
        $this->insertStatusRow($trashedMemo, true);
        $this->insertStatusRow($bookMark, true);
        $this->insertStatusRow($trashedBookMark, true);

        $this->runMigration('up');

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'has_tags' => true]);
        $this->assertDatabaseHas('articles', ['id' => $memoWithoutTags->id, 'has_tags' => false]);
        $this->assertDatabaseHas('articles', ['id' => $trashedMemo->id, 'has_tags' => true]);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'has_tags' => true]);
        $this->assertDatabaseHas('book_marks', ['id' => $trashedBookMark->id, 'has_tags' => true]);
    }

    public function test_upでstatus行が無い本体のhas_tagsはfalseのままになること(): void
    {
        $memo = Memo::factory()->create();
        $bookMark = BookMark::factory()->create();

        $this->runMigration('up');

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'has_tags' => false]);
        $this->assertDatabaseHas('book_marks', ['id' => $bookMark->id, 'has_tags' => false]);
    }

    public function test_upでupdated_atを変更しないこと(): void
    {
        $memo = Memo::factory()->create();
        $bookMark = BookMark::factory()->create();
        $tag = Tag::factory()->create();
        $this->insertStatusRow($memo, true);
        $this->insertStatusRow($bookMark, true);
        $memoUpdatedAt = DB::table('articles')->where('id', $memo->id)->value('updated_at');
        $bookMarkUpdatedAt = DB::table('book_marks')->where('id', $bookMark->id)->value('updated_at');
        $tagUpdatedAt = DB::table('tags')->where('id', $tag->id)->value('updated_at');

        $this->travel(1)->minutes();
        $this->runMigration('up');

        $this->assertSame($memoUpdatedAt, DB::table('articles')->where('id', $memo->id)->value('updated_at'));
        $this->assertSame($bookMarkUpdatedAt, DB::table('book_marks')->where('id', $bookMark->id)->value('updated_at'));
        $this->assertSame($tagUpdatedAt, DB::table('tags')->where('id', $tag->id)->value('updated_at'));
    }

    public function test_downで本体のhas_tagsがゴミ箱内も含めてstatusテーブルへ書き戻されること(): void
    {
        $memo = Memo::factory()->create();
        $memoWithoutTags = Memo::factory()->create();
        $trashedMemo = Memo::factory()->create();
        $trashedMemo->delete();
        $bookMark = BookMark::factory()->create();
        $bookMarkWithoutTags = BookMark::factory()->create();

        DB::table('articles')->whereIn('id', [$memo->id, $trashedMemo->id])->update(['has_tags' => true]);
        DB::table('book_marks')->where('id', $bookMark->id)->update(['has_tags' => true]);
        // 書き戻しを確認できるよう、statusには本体と逆の値を入れておく
        $this->insertStatusRow($memo, false);
        $this->insertStatusRow($memoWithoutTags, true);
        $this->insertStatusRow($trashedMemo, false);
        $this->insertStatusRow($bookMark, false);
        $this->insertStatusRow($bookMarkWithoutTags, true);

        $this->runMigration('down');

        $this->assertDatabaseHas('article_statuses', ['article_id' => $memo->id, 'has_tags' => true]);
        $this->assertDatabaseHas('article_statuses', ['article_id' => $memoWithoutTags->id, 'has_tags' => false]);
        $this->assertDatabaseHas('article_statuses', ['article_id' => $trashedMemo->id, 'has_tags' => true]);
        $this->assertDatabaseHas('book_mark_statuses', ['book_mark_id' => $bookMark->id, 'has_tags' => true]);
        $this->assertDatabaseHas('book_mark_statuses', ['book_mark_id' => $bookMarkWithoutTags->id, 'has_tags' => false]);
    }
}
