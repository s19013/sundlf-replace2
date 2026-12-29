<?php

namespace Tests\Feature\Memo;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CreateMemoApiTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $data
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function spaPost(string $url, array $data): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->postJson($url, $data);
    }

    // --- 正常系 ---

    public function test_正常な入力でメモが作成されidが返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'body' => '本文',
            'stars' => 3,
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['id']);
    }

    public function test_作成するとmemosテーブルにレコードが作成されること(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'body' => '本文',
            'stars' => 3,
        ]);

        $this->assertDatabaseHas('memos', [
            'user_id' => $user->id,
            'title' => '新規メモ',
            'body' => '本文',
            'stars' => 3,
        ]);
    }

    public function test_本文を指定せずに作成するとbodyがnullで保存されること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $response->json('id'), 'body' => null]);
    }

    public function test_タグを指定して作成すると紐付き該当タグのcountがincreaseすること(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->usageCount(0)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'tags' => [$tag->id],
        ]);

        $memoId = $response->json('id');

        $this->assertDatabaseHas('memo_tags', ['memo_id' => $memoId, 'tag_id' => $tag->id]);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 1]);
    }

    public function test_タグを指定して作成するとhas_tagsがtrueになること(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'tags' => [$tag->id],
        ]);

        $this->assertDatabaseHas('memos', ['id' => $response->json('id'), 'has_tags' => true]);
    }

    public function test_タグを指定せずに作成するとhas_tagsがfalseになること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
        ]);

        $this->assertDatabaseHas('memos', ['id' => $response->json('id'), 'has_tags' => false]);
    }

    public function test_他人のタグidのみを指定して作成するとhas_tagsがfalseになること(): void
    {
        $user = User::factory()->create();
        $otherTag = Tag::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'tags' => [$otherTag->id],
        ]);

        $this->assertDatabaseHas('memos', ['id' => $response->json('id'), 'has_tags' => false]);
    }

    public function test_他人のタグidを指定しても紐付かないこと(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherTag = Tag::factory()->usageCount(0)->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->spaPost('/api/memos', [
            'title' => '新規メモ',
            'tags' => [$otherTag->id],
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure(['id']);
        $memoId = $response->json('id');
        $this->assertNotNull($memoId);

        $this->assertDatabaseMissing('memo_tags', ['memo_id' => $memoId, 'tag_id' => $otherTag->id]);
        $this->assertDatabaseHas('tags', ['id' => $otherTag->id, 'count' => 0]);
    }

    // --- 異常系 ---

    public function test_タイトルが未送信か空文字かnullの場合422が返り作成されないこと(): void
    {
        $user = User::factory()->create();

        foreach ([[], ['title' => ''], ['title' => null]] as $emptyTitle) {
            $response = $this->actingAs($user)->spaPost('/api/memos', [...$emptyTitle, 'body' => '本文']);

            $response->assertStatus(422);
            $response->assertJsonValidationErrors(['title']);
        }

        $this->assertDatabaseCount('memos', 0);
    }

    public function test_タイトルは255文字まで作成でき256文字以上は422が返ること(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->spaPost('/api/memos', ['title' => str_repeat('あ', 255)])->assertStatus(200);

        $response = $this->actingAs($user)->spaPost('/api/memos', ['title' => str_repeat('あ', 256)]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['title']);
        $this->assertDatabaseCount('memos', 1);
    }

    public function test_tagsに数値以外を含めると422が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos', ['title' => '新規メモ', 'tags' => ['abc']]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('tags.0');
    }

    public function test_未認証の場合401が返ること(): void
    {
        $response = $this->spaPost('/api/memos', ['title' => '新規メモ']);

        $response->assertStatus(401);
    }
}
