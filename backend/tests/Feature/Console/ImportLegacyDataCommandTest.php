<?php

namespace Tests\Feature\Console;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class ImportLegacyDataCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * legacy接続を、テスト用のインメモリSQLiteに差し替えて旧システムのテーブルを作る。
     * 旧システムのテーブルのうち、移行コマンドが読むカラムだけを持たせる。
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.legacy' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge('legacy');

        $schema = Schema::connection('legacy');

        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token')->nullable();
            $table->timestamps();
            $table->timestamp('logined_at')->nullable();
        });

        foreach (['articles' => 'body', 'book_marks' => 'url'] as $tableName => $contentColumn) {
            $schema->create($tableName, function (Blueprint $table) use ($contentColumn) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('count')->default(0);
                $table->string('title');
                $table->text($contentColumn);
                $table->softDeletes();
                $table->timestamps();
            });
        }

        $schema->create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('count')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        foreach (['article_tags' => 'article_id', 'book_mark_tags' => 'book_mark_id'] as $tableName => $parentColumn) {
            $schema->create($tableName, function (Blueprint $table) use ($parentColumn) {
                $table->unsignedBigInteger($parentColumn);
                $table->unsignedBigInteger('tag_id')->nullable();
                $table->timestamps();
            });
        }
    }

    private function runImport(): void
    {
        $command = $this->artisan('legacy:import');
        assert($command instanceof PendingCommand);
        $command->assertSuccessful()->run();
    }

    private function seedLegacyData(): void
    {
        $legacy = DB::connection('legacy');

        $legacy->table('users')->insert([
            'id' => 1, 'name' => '旧ユーザー', 'email' => 'legacy@example.com', 'password' => 'hashed',
            'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);

        $legacy->table('tags')->insert([
            ['id' => 1, 'name' => '有効なタグ', 'user_id' => 1, 'count' => 2, 'deleted_at' => null, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-02 00:00:00'],
            ['id' => 2, 'name' => '削除済みタグ', 'user_id' => 1, 'count' => 1, 'deleted_at' => '2020-01-03 00:00:00', 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-03 00:00:00'],
        ]);

        // 1: 有効なタグあり / 2: tag_idがNULLの行だけ(旧システムでのタグなし) / 3: 削除済みタグだけ / 4: 紐付けなし
        foreach ([1, 2, 3, 4] as $id) {
            $legacy->table('articles')->insert([
                'id' => $id, 'user_id' => 1, 'count' => $id * 10, 'title' => "メモ{$id}", 'body' => "本文{$id}",
                'deleted_at' => null, 'created_at' => '2020-02-01 00:00:00', 'updated_at' => "2020-02-0{$id} 12:00:00",
            ]);
        }
        $legacy->table('article_tags')->insert([
            ['article_id' => 1, 'tag_id' => 1],
            ['article_id' => 2, 'tag_id' => null],
            ['article_id' => 3, 'tag_id' => 2],
        ]);

        foreach ([1, 2] as $id) {
            $legacy->table('book_marks')->insert([
                'id' => $id, 'user_id' => 1, 'count' => $id * 100, 'title' => "ブックマーク{$id}", 'url' => "https://example.com/{$id}",
                'deleted_at' => null, 'created_at' => '2020-03-01 00:00:00', 'updated_at' => "2020-03-0{$id} 12:00:00",
            ]);
        }
        $legacy->table('book_mark_tags')->insert([
            ['book_mark_id' => 1, 'tag_id' => 1],
        ]);
    }

    public function test_ユーザーの最終利用日時に旧データの最終ログイン日時が設定されること(): void
    {
        $this->seedLegacyData();
        DB::connection('legacy')->table('users')->where('id', 1)->update(['logined_at' => '2020-01-05 03:00:00']);

        $this->runImport();

        $this->assertDatabaseHas('users', ['id' => 1, 'last_used_at' => '2020-01-05 03:00:00']);
    }

    public function test_メモとブックマークの編集日時に旧データの更新日時が設定されること(): void
    {
        $this->seedLegacyData();

        $this->runImport();

        foreach ([1, 2, 3, 4] as $id) {
            $this->assertDatabaseHas('memos', ['id' => $id, 'updated_at' => "2020-02-0{$id} 12:00:00", 'edited_at' => "2020-02-0{$id} 12:00:00"]);
        }
        foreach ([1, 2] as $id) {
            $this->assertDatabaseHas('bookmarks', ['id' => $id, 'updated_at' => "2020-03-0{$id} 12:00:00", 'edited_at' => "2020-03-0{$id} 12:00:00"]);
        }
    }

    public function test_メモとブックマークのhas_tagsが旧データの紐付けから本体に設定されること(): void
    {
        $this->seedLegacyData();

        $this->runImport();

        $this->assertDatabaseHas('memos', ['id' => 1, 'has_tags' => true]);
        $this->assertDatabaseHas('memos', ['id' => 2, 'has_tags' => false]);
        $this->assertDatabaseHas('memos', ['id' => 3, 'has_tags' => false]);
        $this->assertDatabaseHas('memos', ['id' => 4, 'has_tags' => false]);
        $this->assertDatabaseHas('bookmarks', ['id' => 1, 'has_tags' => true]);
        $this->assertDatabaseHas('bookmarks', ['id' => 2, 'has_tags' => false]);
    }

    public function test_タグとエントリーの所有者が異なる紐付けは取り込まずhas_tagsもfalseにすること(): void
    {
        $this->seedLegacyData();
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => 2, 'name' => '別の旧ユーザー', 'email' => 'other@example.com', 'password' => 'hashed',
            'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);
        $legacy->table('tags')->insert([
            'id' => 3, 'name' => '別ユーザーのタグ', 'user_id' => 2, 'count' => 2, 'deleted_at' => null, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);
        // ユーザー1のメモ5・ブックマーク3に、ユーザー2のタグだけが付いている
        $legacy->table('articles')->insert([
            'id' => 5, 'user_id' => 1, 'count' => 0, 'title' => 'メモ5', 'body' => '本文5',
            'deleted_at' => null, 'created_at' => '2020-02-01 00:00:00', 'updated_at' => '2020-02-05 12:00:00',
        ]);
        $legacy->table('book_marks')->insert([
            'id' => 3, 'user_id' => 1, 'count' => 0, 'title' => 'ブックマーク3', 'url' => 'https://example.com/3',
            'deleted_at' => null, 'created_at' => '2020-03-01 00:00:00', 'updated_at' => '2020-03-03 12:00:00',
        ]);
        $legacy->table('article_tags')->insert(['article_id' => 5, 'tag_id' => 3]);
        $legacy->table('book_mark_tags')->insert(['book_mark_id' => 3, 'tag_id' => 3]);

        $this->runImport();

        $this->assertDatabaseMissing('memo_tags', ['memo_id' => 5]);
        $this->assertDatabaseMissing('bookmark_tags', ['bookmark_id' => 3]);
        $this->assertDatabaseHas('memos', ['id' => 5, 'has_tags' => false]);
        $this->assertDatabaseHas('bookmarks', ['id' => 3, 'has_tags' => false]);
        // 所有者が同じ紐付けは今までどおり取り込む
        $this->assertDatabaseHas('memo_tags', ['memo_id' => 1, 'tag_id' => 1]);
        $this->assertDatabaseHas('bookmark_tags', ['bookmark_id' => 1, 'tag_id' => 1]);
    }

    public function test_dry_runでスキップする紐付けの件数を理由ごとに表示すること(): void
    {
        $this->seedLegacyData();
        $legacy = DB::connection('legacy');
        $legacy->table('tags')->insert([
            'id' => 3, 'name' => '別ユーザーのタグ', 'user_id' => 2, 'count' => 1, 'deleted_at' => null, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);
        $legacy->table('article_tags')->insert(['article_id' => 4, 'tag_id' => 3]);

        $command = $this->artisan('legacy:import', ['--dry-run' => true]);
        assert($command instanceof PendingCommand);
        $command
            ->expectsOutputToContain('article_tags: tag_id NULLの1件をスキップします')
            ->expectsOutputToContain('article_tags: 論理削除済みタグを参照する1件をスキップします')
            ->expectsOutputToContain('article_tags: タグとメモの所有者が異なる1件をスキップします')
            ->expectsOutputToContain('book_mark_tags: タグとブックマークの所有者が異なる0件をスキップします')
            ->expectsOutputToContain('has_tags=true になる articles: 1件 / 4件')
            ->assertSuccessful()
            ->run();
    }

    public function test_閲覧数が本体に取り込まれること(): void
    {
        $this->seedLegacyData();

        $this->runImport();

        foreach ([1, 2, 3, 4] as $id) {
            $this->assertDatabaseHas('memos', ['id' => $id, 'count' => $id * 10]);
        }
        foreach ([1, 2] as $id) {
            $this->assertDatabaseHas('bookmarks', ['id' => $id, 'count' => $id * 100]);
        }
    }

    public function test_タグの使用回数は旧データの値を使わずゴミ箱内も含むメモとブックマークの紐付け数から計算されること(): void
    {
        $this->seedLegacyData();
        $legacy = DB::connection('legacy');
        // タグ1はメモ1とブックマーク1に付いている(旧データのcountは2)
        // ゴミ箱内のメモ5にもタグ1を付けて旧データのcountとずらし、紐付けの無いタグ3には実態と合わないcountを入れる
        $legacy->table('articles')->insert([
            'id' => 5, 'user_id' => 1, 'count' => 0, 'title' => 'メモ5', 'body' => '本文5',
            'deleted_at' => '2020-02-10 00:00:00', 'created_at' => '2020-02-01 00:00:00', 'updated_at' => '2020-02-05 12:00:00',
        ]);
        $legacy->table('article_tags')->insert(['article_id' => 5, 'tag_id' => 1]);
        $legacy->table('tags')->insert([
            'id' => 3, 'name' => '紐付けの無いタグ', 'user_id' => 1, 'count' => 5, 'deleted_at' => null, 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00',
        ]);

        $this->runImport();

        $this->assertDatabaseHas('memo_tags', ['memo_id' => 5, 'tag_id' => 1]);
        $this->assertDatabaseHas('tags', ['id' => 1, 'count' => 3]);
        $this->assertDatabaseHas('tags', ['id' => 3, 'count' => 0]);
    }

    public function test_タグの編集日時に旧データの更新日時が設定され削除済みタグは取り込まれないこと(): void
    {
        $this->seedLegacyData();

        $this->runImport();

        $this->assertDatabaseHas('tags', ['id' => 1, 'updated_at' => '2020-01-02 00:00:00', 'edited_at' => '2020-01-02 00:00:00']);
        $this->assertDatabaseMissing('tags', ['id' => 2]);
    }

    public function test_旧データの更新日時がnullの行は作成日時を編集日時に設定し両方nullなら現在時刻を設定すること(): void
    {
        $this->seedLegacyData();
        $legacy = DB::connection('legacy');
        $legacy->table('articles')->insert([
            ['id' => 5, 'user_id' => 1, 'count' => 0, 'title' => 'メモ5', 'body' => '本文5', 'deleted_at' => null, 'created_at' => '2020-04-01 00:00:00', 'updated_at' => null],
            ['id' => 6, 'user_id' => 1, 'count' => 0, 'title' => 'メモ6', 'body' => '本文6', 'deleted_at' => null, 'created_at' => null, 'updated_at' => null],
        ]);
        $legacy->table('book_marks')->insert([
            ['id' => 3, 'user_id' => 1, 'count' => 0, 'title' => 'ブックマーク3', 'url' => 'https://example.com/3', 'deleted_at' => null, 'created_at' => '2020-04-02 00:00:00', 'updated_at' => null],
            ['id' => 4, 'user_id' => 1, 'count' => 0, 'title' => 'ブックマーク4', 'url' => 'https://example.com/4', 'deleted_at' => null, 'created_at' => null, 'updated_at' => null],
        ]);
        $legacy->table('tags')->insert([
            ['id' => 3, 'name' => 'タグ3', 'user_id' => 1, 'count' => 0, 'deleted_at' => null, 'created_at' => '2020-04-03 00:00:00', 'updated_at' => null],
            ['id' => 4, 'name' => 'タグ4', 'user_id' => 1, 'count' => 0, 'deleted_at' => null, 'created_at' => null, 'updated_at' => null],
        ]);
        $this->freezeTime();
        $now = now()->toDateTimeString();

        $this->runImport();

        $this->assertDatabaseHas('memos', ['id' => 5, 'edited_at' => '2020-04-01 00:00:00']);
        $this->assertDatabaseHas('memos', ['id' => 6, 'edited_at' => $now]);
        $this->assertDatabaseHas('bookmarks', ['id' => 3, 'edited_at' => '2020-04-02 00:00:00']);
        $this->assertDatabaseHas('bookmarks', ['id' => 4, 'edited_at' => $now]);
        $this->assertDatabaseHas('tags', ['id' => 3, 'edited_at' => '2020-04-03 00:00:00']);
        $this->assertDatabaseHas('tags', ['id' => 4, 'edited_at' => $now]);
    }

    public function test_同じユーザーの有効なタグの名前が重複する場合は2件目以降がリネームされること(): void
    {
        $this->seedLegacyData();
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert(['id' => 2, 'name' => '別ユーザー', 'email' => 'other@example.com', 'password' => 'hashed']);
        $legacy->table('tags')->insert([
            ['id' => 3, 'name' => '有効なタグ', 'user_id' => 1, 'count' => 0, 'deleted_at' => null],
            ['id' => 4, 'name' => '削除済みタグ', 'user_id' => 1, 'count' => 0, 'deleted_at' => null],
            ['id' => 5, 'name' => '有効なタグ', 'user_id' => 2, 'count' => 0, 'deleted_at' => null],
        ]);

        $this->runImport();

        $this->assertDatabaseHas('tags', ['id' => 1, 'name' => '有効なタグ']);
        $this->assertDatabaseHas('tags', ['id' => 3, 'name' => '有効なタグ(旧タグID:3)']);
        // 論理削除済みのタグ・別ユーザーのタグとは重複扱いにしない
        $this->assertDatabaseHas('tags', ['id' => 4, 'name' => '削除済みタグ']);
        $this->assertDatabaseHas('tags', ['id' => 5, 'name' => '有効なタグ']);
    }
}
