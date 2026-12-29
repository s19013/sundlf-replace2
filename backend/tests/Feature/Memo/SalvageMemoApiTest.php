<?php

namespace Tests\Feature\Memo;

use App\Models\Memo;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SalvageMemoApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return TestResponse<\Illuminate\Http\Response> */
    private function spaPost(string $url): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->postJson($url);
    }

    // --- 正常系 ---

    public function test_論理削除済みメモを復元でき200が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id, 'title' => '復元対象']);
        $memo->delete();

        $response = $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(200);
        $response->assertJson(['messages' => ['復元対象 を復元しました。']]);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'deleted_at' => null]);
    }

    public function test_複数タグ付きメモを復元してもタグのcountは変化しないこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $tag1 = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $tag2 = Tag::factory()->usageCount(1)->create(['user_id' => $user->id]);
        $memo->tags()->attach([$tag1->id, $tag2->id]);
        $memo->delete();

        $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $this->assertDatabaseHas('tags', ['id' => $tag1->id, 'count' => 1]);
        $this->assertDatabaseHas('tags', ['id' => $tag2->id, 'count' => 1]);
    }

    public function test_タグなしメモを復元できること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $memo->delete();

        $response = $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(200);
        $this->assertDatabaseHas('memos', ['id' => $memo->id, 'deleted_at' => null]);
    }

    // --- 異常系 ---

    public function test_存在しないメモの場合404が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaPost('/api/memos/9999/salvage');

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['メモが見つかりませんでした。']]);
    }

    public function test_論理削除されていないメモの場合422が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(422);
        $response->assertJson(['messages' => ['ゴミ箱にないメモは復元できません。']]);
    }

    public function test_取得後に別の処理で完全削除された場合404が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $memo->delete();
        // メモを取得した直後に、trash:purgeなどが物理削除した状況を作る
        Memo::retrieved(function (Memo $retrieved): void {
            DB::table('memos')->where('id', $retrieved->id)->delete();
        });

        $response = $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['メモが見つかりませんでした。']]);
    }

    public function test_取得後に別の処理で復元された場合422が返ること(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $memo->delete();
        Memo::retrieved(function (Memo $retrieved): void {
            DB::table('memos')->where('id', $retrieved->id)->update(['deleted_at' => null]);
        });

        $response = $this->actingAs($user)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(422);
        $response->assertJson(['messages' => ['ゴミ箱にないメモは復元できません。']]);
    }

    public function test_他人のメモを復元しようとすると404が返ること(): void
    {
        $owner = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $owner->id]);
        $memo->delete();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['メモが見つかりませんでした。']]);
    }

    public function test_未認証の場合401が返ること(): void
    {
        $memo = Memo::factory()->create();
        $memo->delete();

        $response = $this->spaPost("/api/memos/{$memo->id}/salvage");

        $response->assertStatus(401);
    }
}
