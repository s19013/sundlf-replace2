<?php

namespace Tests\Feature\Console;

use App\Models\Bookmark;
use App\Models\Memo;
use App\Models\Tag;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

class PurgeExpiredTrashCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-29 18:00:00', 'UTC'));
    }

    private function purgeTrash(): PendingCommand
    {
        $command = $this->artisan('trash:purge');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    // --- 正常系 ---

    public function test_30日以上経ったメモとブックマークが全ユーザー分完全削除されること(): void
    {
        // ファクトリが1件ごとに別のユーザーを作る
        $entries = [
            Memo::factory()->create(['deleted_at' => now()->subDays(30)]),
            Memo::factory()->create(['deleted_at' => now()->subDays(100)]),
            Bookmark::factory()->create(['deleted_at' => now()->subDays(30)]),
        ];

        $this->purgeTrash()
            ->expectsOutputToContain('メモ: 2件、ブックマーク: 1件、失敗: 0件')
            ->assertSuccessful();

        foreach ($entries as $entry) {
            $this->assertModelMissing($entry);
        }
    }

    public function test_30日経っていないものとゴミ箱に無いものは残ること(): void
    {
        $entries = [];
        foreach ([Memo::class, Bookmark::class] as $entryClass) {
            $entries[] = $entryClass::factory()->create(['deleted_at' => now()->subDays(30)->addSecond()]);
            $entries[] = $entryClass::factory()->create(['created_at' => now()->subDays(100)]);
        }

        $this->purgeTrash()
            ->expectsOutputToContain('メモ: 0件、ブックマーク: 0件、失敗: 0件')
            ->assertSuccessful();

        foreach ($entries as $entry) {
            $this->assertModelExists($entry);
        }
    }

    public function test_紐付けが消えメモの分だけタグの使用回数が減りタグ自体は残ること(): void
    {
        $memo = Memo::factory()->create(['deleted_at' => now()->subDays(30)]);
        $bookmark = Bookmark::factory()->create(['user_id' => $memo->user_id, 'deleted_at' => now()->subDays(30)]);
        $tag = Tag::factory()->usageCount(3)->create(['user_id' => $memo->user_id]);
        $memo->tags()->attach($tag->id);
        $bookmark->tags()->attach($tag->id);

        $this->purgeTrash()->assertSuccessful();

        $this->assertDatabaseEmpty('memo_tags');
        $this->assertDatabaseEmpty('bookmark_tags');
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 2]);
    }

    public function test_ブックマークだけに付いたタグの使用回数は0のまま変わらないこと(): void
    {
        $bookmark = Bookmark::factory()->create(['deleted_at' => now()->subDays(30)]);
        $tag = Tag::factory()->usageCount(0)->create(['user_id' => $bookmark->user_id]);
        $bookmark->tags()->attach($tag->id);

        $this->purgeTrash()
            ->expectsOutputToContain('メモ: 0件、ブックマーク: 1件、失敗: 0件')
            ->assertSuccessful();

        $this->assertModelMissing($bookmark);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 0]);
    }

    public function test_処理の途中で復元されたメモは削除されないこと(): void
    {
        $first = Memo::factory()->create(['deleted_at' => now()->subDays(30)]);
        $restored = Memo::factory()->create(['deleted_at' => now()->subDays(30)]);
        // 削除対象のidを取得した後、1件目の削除中に2件目が復元された状況を作る
        Memo::deleting(function () use ($restored): void {
            Memo::withTrashed()->whereKey($restored->id)->update(['deleted_at' => null]);
        });

        $this->purgeTrash()
            ->expectsOutputToContain('メモ: 1件、ブックマーク: 0件、失敗: 0件')
            ->assertSuccessful();

        $this->assertModelMissing($first);
        $this->assertModelExists($restored);
    }

    // --- 異常系 ---

    public function test_1件の削除に失敗しても残りは削除され失敗として終了すること(): void
    {
        Exceptions::fake();
        $failing = Memo::factory()->create(['deleted_at' => now()->subDays(30)]);
        $tag = Tag::factory()->usageCount(1)->create(['user_id' => $failing->user_id]);
        $failing->tags()->attach($tag->id);
        $other = Memo::factory()->create(['deleted_at' => now()->subDays(30)]);
        Memo::deleting(function (Memo $memo) use ($failing): void {
            if ($memo->is($failing)) {
                throw new RuntimeException('削除に失敗');
            }
        });

        $this->purgeTrash()
            ->expectsOutputToContain('メモ: 1件、ブックマーク: 0件、失敗: 1件')
            ->assertFailed();

        $this->assertModelMissing($other);
        $this->assertModelExists($failing);
        // 失敗した分は、使用回数の減算もロールバックされる
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 1]);
        Exceptions::assertReported(RuntimeException::class);
    }

    // --- スケジュール ---

    public function test_毎日日本時間3時に実行されるよう登録されていること(): void
    {
        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'trash:purge'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events[0]->expression);
        $this->assertSame('Asia/Tokyo', $events[0]->timezone);
    }
}
