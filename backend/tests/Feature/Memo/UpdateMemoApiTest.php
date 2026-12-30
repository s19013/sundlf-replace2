<?php

namespace Tests\Feature\Memo;

use App\Models\Memo;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UpdateMemoApiTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $data
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function spaPatch(string $url, array $data): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->patchJson($url, $data);
    }

    // --- 正常系 ---

    public function test_正常な入力で更新され200が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '旧タイトル']);
        $fetchedAt = $memo->edited_at->copy()->addMinute()->toIso8601String();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '新タイトル',
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['messages' => ['更新しました。']]);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '新タイトル']);
    }

    public function test_レスポンスのedited_atを使えば続けて更新しても競合にならないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'edited_at' => '2026-01-01 00:00:00']);
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '1回目',
            'tags' => [$tag->id],
            'fetched_at' => '2026-01-01T00:00:00Z',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('memo.title', '1回目');
        $response->assertJsonPath('memo.tags.0.id', $tag->id);
        $response->assertJsonPath('memo.edited_at', $memo->fresh()?->edited_at->toJSON());

        $this->travel(1)->minutes();
        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '2回目',
            'fetched_at' => $response->json('memo.edited_at'),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '2回目']);
    }

    public function test_本文に空文字かnullを送ると本文が空になりedited_atが更新されること(): void
    {
        $user = User::factory()->create();

        foreach (['', null] as $emptyBody) {
            $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '題名', 'body' => '本文', 'edited_at' => '2026-01-01 00:00:00']);

            $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
                'body' => $emptyBody,
                'fetched_at' => now()->toIso8601String(),
            ]);

            $response->assertStatus(200);
            $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '題名', 'body' => null]);
            $this->assertTrue($memo->fresh()?->edited_at->gt('2026-01-01 00:00:00'));
        }
    }

    public function test_タイトルを送らなければタイトルは変わらないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '題名']);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'body' => '新しい本文',
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '題名', 'body' => '新しい本文']);
    }

    public function test_本文を送らなければ本文は変わらないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'body' => '本文']);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '新しい題名',
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '新しい題名', 'body' => '本文']);
    }

    public function test_タグを付け替えると新しいタグはincrease外れたタグはdecreaseすること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $oldTag = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $newTag = Tag::factory()->usageCount(0)->create(['user_id' => $user->id]);
        $memo->tags()->attach($oldTag->id);
        $fetchedAt = $memo->edited_at->copy()->addMinute()->toIso8601String();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [$newTag->id],
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('tags', ['id' => $oldTag->id, 'count' => 0]);
        $this->assertDatabaseHas('tags', ['id' => $newTag->id, 'count' => 1]);
        $this->assertDatabaseHas('memo_tags', ['memo_id' => $memo->id, 'tag_id' => $newTag->id]);
        $this->assertDatabaseMissing('memo_tags', ['memo_id' => $memo->id, 'tag_id' => $oldTag->id]);
    }

    public function test_タグを付け替えて使用回数が増減してもタグのedited_atは更新されないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $oldTag = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $newTag = Tag::factory()->create(['user_id' => $user->id]);
        $memo->tags()->attach($oldTag->id);
        $oldTagEditedAt = $oldTag->fresh()?->edited_at->toIso8601String();
        $newTagEditedAt = $newTag->fresh()?->edited_at->toIso8601String();

        $this->travel(1)->minutes();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [$newTag->id],
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $freshOldTag = $oldTag->fresh();
        $freshNewTag = $newTag->fresh();
        $this->assertSame(0, $freshOldTag?->count);
        $this->assertSame(1, $freshNewTag?->count);
        $this->assertNotNull($oldTagEditedAt);
        $this->assertSame($oldTagEditedAt, $freshOldTag->edited_at->toIso8601String());
        $this->assertSame($newTagEditedAt, $freshNewTag->edited_at->toIso8601String());
    }

    public function test_タグを全て外すとhas_tagsがfalseになること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $memo->tags()->attach($tag->id);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [],
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'has_tags' => false]);
    }

    public function test_tagsにnullを送ると全てのタグが外れて使用回数が減ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $memo->tags()->attach($tag->id);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => null,
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(0, 'memo.tags');
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'has_tags' => false]);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 0]);
    }

    public function test_タグ無しのメモにタグを付けるとhas_tagsがtrueになること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [$tag->id],
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'has_tags' => true]);
    }

    public function test_タグだけを付け替えるとedited_atが更新されること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->create(['user_id' => $user->id]);
        $beforeEditedAt = $memo->fresh()?->edited_at->toIso8601String();

        $this->travel(1)->minutes();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [$tag->id],
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $fresh = $memo->fresh();
        $this->assertNotSame($beforeEditedAt, $fresh?->edited_at->toIso8601String());
        $this->assertSame($fresh?->updated_at?->toIso8601String(), $fresh?->edited_at->toIso8601String());
    }

    public function test_タグを同じ内容で送るとedited_atもupdated_atも更新されないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $memo->tags()->attach($tag->id);
        $before = $memo->fresh();

        $this->travel(1)->minutes();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'tags' => [$tag->id],
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(200);
        $fresh = $memo->fresh();
        $this->assertSame($before?->edited_at->toIso8601String(), $fresh?->edited_at->toIso8601String());
        $this->assertSame($before?->updated_at?->toIso8601String(), $fresh?->updated_at?->toIso8601String());
    }

    public function test_fetched_atより後の更新が編集以外だけなら競合にならず更新されること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '旧タイトル']);
        $editedAt = $memo->fresh()?->edited_at;
        if ($editedAt === null) {
            $this->fail('edited_at was not set.');
        }
        $fetchedAt = $editedAt->copy()->addMinute()->toIso8601String();
        // 取得後に、編集以外の理由で行だけが更新された状態にする
        DB::table('memos')->where('id', $memo->id)->update(['updated_at' => $editedAt->copy()->addMinutes(5)]);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '新タイトル',
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '新タイトル']);
    }

    // --- 異常系 ---

    public function test_タイトルに空文字かnullを送ると422が返り更新されないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '題名', 'body' => '本文']);

        foreach (['', null] as $emptyTitle) {
            $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
                'title' => $emptyTitle,
                'body' => '新しい本文',
                'fetched_at' => now()->toIso8601String(),
            ]);

            $response->assertStatus(422);
            $response->assertJsonValidationErrors(['title']);
            $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '題名', 'body' => '本文']);
        }
    }

    public function test_タイトルが256文字以上の場合422が返り更新されないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '題名']);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => str_repeat('あ', 256),
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['title']);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '題名']);
    }

    public function test_更新対象のメモが存在しない場合404が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPatch('/api/memos/9999', [
            'title' => '新タイトル',
            'fetched_at' => now()->toIso8601String(),
        ]);

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['メモが見つかりませんでした。']]);
    }

    public function test_他人のメモを更新しようとすると404が返ること(): void
    {
        $owner = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $owner->id]);
        $otherUser = User::factory()->create();
        $fetchedAt = $memo->edited_at->copy()->addMinute()->toIso8601String();

        $response = $this->actingAs($otherUser)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '新タイトル',
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['メモが見つかりませんでした。']]);
    }

    public function test_fetched_atより後に編集されていた場合409が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $editedAt = $memo->fresh()?->edited_at;
        if ($editedAt === null) {
            $this->fail('edited_at was not set.');
        }
        $fetchedAt = $editedAt->copy()->subMinute()->toIso8601String();

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '新タイトル',
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(409);
        $response->assertJson([
            'messages' => [
                '保存できませんでした。',
                '他の画面でメモが更新されています。',
                '競合状態を修正してください',
            ],
        ]);
        $response->assertJsonStructure(['saved']);
        $this->assertDatabaseMissing('memos', ['id' => $memo->id, 'title' => '新タイトル']);
    }

    public function test_取得後の同じ秒の間に編集されていた場合も409が返ること(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 12:00:00.100'));
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $fetchedAt = $memo->fresh()?->edited_at->toJSON();

        $this->travelTo(Carbon::parse('2026-01-01 12:00:00.900'));
        $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '先に保存した編集',
            'fetched_at' => $fetchedAt,
        ])->assertStatus(200);

        $response = $this->actingAs($user)->spaPatch("/api/memos/{$memo->id}", [
            'title' => '後から保存した編集',
            'fetched_at' => $fetchedAt,
        ]);

        $response->assertStatus(409);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'title' => '先に保存した編集']);
    }

    public function test_未認証の場合401が返ること(): void
    {
        $memo = Memo::factory()->create();

        $response = $this->spaPatch("/api/memos/{$memo->id}", ['title' => '新タイトル']);

        $response->assertStatus(401);
    }
}
