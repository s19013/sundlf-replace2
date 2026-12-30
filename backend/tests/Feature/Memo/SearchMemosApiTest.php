<?php

namespace Tests\Feature\Memo;

use App\Models\Memo;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SearchMemosApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return TestResponse<\Illuminate\Http\Response> */
    private function spaGet(string $url): TestResponse
    {
        return $this->withHeader('Referer', 'http://localhost')
            ->getJson($url);
    }

    // --- 正常系 ---

    public function test_キーワード無しでログインユーザーのメモが取得できること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id]);
        Memo::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
    }

    public function test_他ユーザーのメモは対象にならないこと(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id]);

        $otherUser = User::factory()->create();
        Memo::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
    }

    public function test_andキーワードで絞り込めること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'title' => '酸っぱいフルーツ']);
        Memo::factory()->create(['user_id' => $user->id, 'title' => '甘いフルーツ']);
        Memo::factory()->create(['user_id' => $user->id, 'title' => '野菜']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['keyword' => '酸っぱい フルーツ']));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.title', '酸っぱいフルーツ');
    }

    public function test_マイナスキーワードで除外できること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'title' => '酸っぱいフルーツ']);
        Memo::factory()->create(['user_id' => $user->id, 'title' => '甘いフルーツ']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['keyword' => 'フルーツ -酸っぱい']));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.title', '甘いフルーツ');
    }

    public function test_本文がnullのメモは本文のマイナスキーワードで除外されないこと(): void
    {
        $user = User::factory()->create();
        $memoWithoutBody = Memo::factory()->create(['user_id' => $user->id, 'title' => 'フルーツ', 'body' => null]);
        Memo::factory()->create(['user_id' => $user->id, 'title' => 'フルーツ', 'body' => '酸っぱい']);

        foreach (['body' => '-酸っぱい', 'both' => 'フルーツ -酸っぱい'] as $target => $keyword) {
            $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['keyword' => $keyword, 'target' => $target]));

            $response->assertStatus(200);
            $response->assertJsonCount(1, 'memos');
            $response->assertJsonPath('memos.0.id', $memoWithoutBody->id);
        }
    }

    public function test_targetにbodyを指定すると本文のみ検索されること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'title' => 'キーワード', 'body' => '無関係な本文']);
        Memo::factory()->create(['user_id' => $user->id, 'title' => '無関係なタイトル', 'body' => 'キーワードを含む本文']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['keyword' => 'キーワード', 'target' => 'body']));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.body', 'キーワードを含む本文');
    }

    public function test_完全一致タグで絞り込めること(): void
    {
        $user = User::factory()->create();
        $tagA = Tag::factory()->create(['user_id' => $user->id]);
        $tagB = Tag::factory()->create(['user_id' => $user->id]);

        $memoWithBoth = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithBoth->tags()->attach([$tagA->id, $tagB->id]);

        $memoWithOnlyA = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithOnlyA->tags()->attach([$tagA->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'exact_match_tags' => [$tagA->id, $tagB->id],
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.id', $memoWithBoth->id);
    }

    public function test_部分一致タグで絞り込めること(): void
    {
        $user = User::factory()->create();
        $tagA = Tag::factory()->create(['user_id' => $user->id]);
        $tagB = Tag::factory()->create(['user_id' => $user->id]);
        $tagC = Tag::factory()->create(['user_id' => $user->id]);

        $memoWithA = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithA->tags()->attach([$tagA->id]);

        $memoWithC = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithC->tags()->attach([$tagC->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'partial_match_tags' => [$tagA->id, $tagB->id],
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.id', $memoWithA->id);
    }

    public function test_除外タグで絞り込めること(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $memoWithTag = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithTag->tags()->attach([$tag->id]);

        $memoWithoutTag = Memo::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'exclusion_match_tags' => [$tag->id],
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.id', $memoWithoutTag->id);
    }

    public function test_is_tag_not_attachedでタグ無しメモのみ絞り込めること(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $memoWithTag = Memo::factory()->create(['user_id' => $user->id]);
        $memoWithTag->tags()->attach([$tag->id]);

        $memoWithoutTag = Memo::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_tag_not_attached' => '1',
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.id', $memoWithoutTag->id);
    }

    public function test_is_tag_not_attachedは本体のhas_tagsで絞り込むこと(): void
    {
        $user = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        $memoMarkedAsTagged = Memo::factory()->create(['user_id' => $user->id]);
        DB::table('memos')->where('id', $memoMarkedAsTagged->id)->update(['has_tags' => true]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_tag_not_attached' => '1',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$memo->id], $response->json('memos.*.id'));
    }

    public function test_is_tag_not_attachedの結果に他ユーザーのタグ無しメモは含まれないこと(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $memo = Memo::factory()->create(['user_id' => $user->id]);
        Memo::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_tag_not_attached' => '1',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$memo->id], $response->json('memos.*.id'));
        $response->assertJsonPath('pagination.total', 1);
    }

    public function test_is_tag_not_attachedとis_in_trashboxを組み合わせるとゴミ箱内のタグ無しメモだけ返ること(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['user_id' => $user->id]);
        $trashedWithoutTag = Memo::factory()->create(['user_id' => $user->id]);
        $trashedWithTag = Memo::factory()->create(['user_id' => $user->id]);
        $trashedWithTag->tags()->attach($tag->id);
        Memo::factory()->create(['user_id' => $user->id]);
        $trashedWithoutTag->delete();
        $trashedWithTag->delete();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_tag_not_attached' => '1',
            'is_in_trashbox' => '1',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$trashedWithoutTag->id], $response->json('memos.*.id'));
    }

    public function test_starsで星数を絞り込めること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'stars' => 5]);
        Memo::factory()->create(['user_id' => $user->id, 'stars' => 1]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['stars' => 5]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.stars', 5);
    }

    public function test_is_in_trashboxでゴミ箱のメモのみ絞り込めること(): void
    {
        $user = User::factory()->create();
        $activeMemo = Memo::factory()->create(['user_id' => $user->id]);
        $trashedMemo = Memo::factory()->create(['user_id' => $user->id]);
        $trashedMemo->delete();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['is_in_trashbox' => '1']));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.id', $trashedMemo->id);
        $response->assertJsonMissing(['id' => $activeMemo->id]);
    }

    public function test_item_numberで取得件数が制限されること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(5)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['item_number' => 2]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
    }

    public function test_item_numberが空の場合はデフォルトの10件で取得されること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(16)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['item_number' => '']));

        $response->assertStatus(200);
        $response->assertJsonCount(10, 'memos');
        $response->assertJsonPath('pagination.per_page', 10);
    }

    public function test_sortにtitleを指定すると降順で取得できること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'title' => 'あああ']);
        Memo::factory()->create(['user_id' => $user->id, 'title' => 'ううう']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['sort' => 'title']));

        $response->assertStatus(200);
        $response->assertJsonPath('memos.0.title', 'ううう');
    }

    public function test_sortにcountを指定すると閲覧数の多い順に取得できること(): void
    {
        $user = User::factory()->create();
        $few = Memo::factory()->create(['user_id' => $user->id, 'count' => 1]);
        $many = Memo::factory()->create(['user_id' => $user->id, 'count' => 3]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['sort' => 'count']));

        $response->assertStatus(200);
        $this->assertSame([$many->id, $few->id], $response->json('memos.*.id'));
        $this->assertSame([3, 1], $response->json('memos.*.count'));
    }

    public function test_sortを指定しない場合は編集日時の新しい順に取得できること(): void
    {
        $user = User::factory()->create();
        [$older, $newer] = $this->createMemosWithReversedUpdatedAt($user);

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(200);
        $this->assertSame([$newer->id, $older->id], $response->json('memos.*.id'));
    }

    public function test_sortにedited_atを指定すると編集日時の新しい順に取得できること(): void
    {
        $user = User::factory()->create();
        [$older, $newer] = $this->createMemosWithReversedUpdatedAt($user);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['sort' => 'edited_at']));

        $response->assertStatus(200);
        $this->assertSame([$newer->id, $older->id], $response->json('memos.*.id'));
    }

    public function test_edited_atの期間で絞り込めること(): void
    {
        $user = User::factory()->create();
        [$older, $newer] = $this->createMemosWithReversedUpdatedAt($user);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'edited_at_range_start' => '2026-01-02T00:00:00Z',
            'edited_at_range_end' => '2026-01-03T00:00:00Z',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$newer->id], $response->json('memos.*.id'));

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'edited_at_range_end' => '2026-01-01T12:00:00Z',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$older->id], $response->json('memos.*.id'));
    }

    public function test_ut_c以外のオフセット付き日時は_ut_cに変換して絞り込まれること(): void
    {
        $user = User::factory()->create();

        foreach (['created_at', 'edited_at'] as $column) {
            Memo::query()->forceDelete();
            Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-01 14:59:59']);
            $first = Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-01 15:00:00']);
            $last = Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-02 15:00:00']);
            Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-02 15:00:01']);

            $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
                "{$column}_range_start" => '2026-01-02T00:00:00+09:00',
                "{$column}_range_end" => '2026-01-03T00:00:00+09:00',
            ]));

            $response->assertStatus(200);
            $this->assertEqualsCanonicalizing([$first->id, $last->id], $response->json('memos.*.id'));
        }
    }

    public function test_日付だけの終了日はその日の終わりまで含むこと(): void
    {
        $user = User::factory()->create();

        foreach (['created_at', 'edited_at'] as $column) {
            Memo::query()->forceDelete();
            Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-02 23:59:59']);
            $first = Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-03 00:00:00']);
            $last = Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-03 23:59:59']);
            Memo::factory()->create(['user_id' => $user->id, $column => '2026-01-04 00:00:00']);

            foreach (['2026/01/03', '2026-01-03'] as $date) {
                $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
                    "{$column}_range_start" => $date,
                    "{$column}_range_end" => $date,
                ]));

                $response->assertStatus(200);
                $this->assertEqualsCanonicalizing([$first->id, $last->id], $response->json('memos.*.id'));
            }
        }
    }

    public function test_レスポンスにedited_atが含まれupdated_atは含まれないこと(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id, 'edited_at' => '2026-01-01 00:00:00']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(200);
        $response->assertJsonPath('memos.0.edited_at', '2026-01-01T00:00:00.000000Z');
        $response->assertJsonMissingPath('memos.0.updated_at');
    }

    public function test_paginationに現在ページ・最終ページ・1ページの件数・総件数が含まれること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(5)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['item_number' => 2]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
        $response->assertJson([
            'pagination' => [
                'current_page' => 1,
                'last_page' => 3,
                'per_page' => 2,
                'total' => 5,
            ],
        ]);
    }

    public function test_pageを指定すると該当ページのメモが取得できること(): void
    {
        $user = User::factory()->create();
        foreach (['a', 'b', 'c', 'd', 'e'] as $title) {
            Memo::factory()->create(['user_id' => $user->id, 'title' => $title]);
        }

        // title降順: e, d | c, b | a
        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'sort' => 'title',
            'item_number' => 2,
            'page' => 2,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
        $response->assertJsonPath('memos.0.title', 'c');
        $response->assertJsonPath('memos.1.title', 'b');
        $response->assertJsonPath('pagination.current_page', 2);
    }

    public function test_最終ページは端数の件数だけ取得できること(): void
    {
        $user = User::factory()->create();
        foreach (['a', 'b', 'c', 'd', 'e'] as $title) {
            Memo::factory()->create(['user_id' => $user->id, 'title' => $title]);
        }

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'sort' => 'title',
            'item_number' => 2,
            'page' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'memos');
        $response->assertJsonPath('memos.0.title', 'a');
        $response->assertJson(['pagination' => ['current_page' => 3, 'last_page' => 3]]);
    }

    public function test_キーワードで絞り込んだ結果の件数がtotalになること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(3)->create(['user_id' => $user->id, 'title' => 'フルーツ']);
        Memo::factory()->count(2)->create(['user_id' => $user->id, 'title' => '野菜']);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'keyword' => 'フルーツ',
            'item_number' => 2,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
        $response->assertJson(['pagination' => ['last_page' => 2, 'total' => 3]]);
    }

    public function test_paginationのtotalに他ユーザーのメモが含まれないこと(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(2)->create(['user_id' => $user->id]);

        $otherUser = User::factory()->create();
        Memo::factory()->count(3)->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(200);
        $response->assertJson(['pagination' => ['total' => 2]]);
    }

    public function test_ゴミ箱検索でもpaginationが返ること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->create(['user_id' => $user->id]);

        $trashedMemos = Memo::factory()->count(3)->create(['user_id' => $user->id]);
        foreach ($trashedMemos as $trashedMemo) {
            $trashedMemo->delete();
        }

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_in_trashbox' => '1',
            'item_number' => 2,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
        $response->assertJson(['pagination' => ['last_page' => 2, 'total' => 3]]);
    }

    public function test_edited_atが同値の場合はid降順で並び全ページで重複なく取得できること(): void
    {
        $user = User::factory()->create();
        $memos = Memo::factory()->count(5)->create([
            'user_id' => $user->id,
            'edited_at' => '2026-01-01 00:00:00',
        ]);

        $ids = [];
        foreach ([1, 2, 3] as $page) {
            $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
                'sort' => 'edited_at',
                'item_number' => 2,
                'page' => $page,
            ]));

            $response->assertStatus(200);
            $ids = array_merge($ids, $response->json('memos.*.id'));
        }

        $this->assertSame($memos->pluck('id')->sortDesc()->values()->all(), $ids);
    }

    public function test_ゴミ箱検索でsortにdeleted_atを指定するとゴミ箱に入れた日時の新しい順に取得できること(): void
    {
        $user = User::factory()->create();
        // 編集日時順やid順では逆の並びになるデータにする
        $trashedLater = Memo::factory()->create([
            'user_id' => $user->id,
            'edited_at' => '2026-01-01 00:00:00',
            'deleted_at' => '2026-01-04 00:00:00',
        ]);
        $trashedEarlier = Memo::factory()->create([
            'user_id' => $user->id,
            'edited_at' => '2026-01-02 00:00:00',
            'deleted_at' => '2026-01-03 00:00:00',
        ]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'is_in_trashbox' => 1,
            'sort' => 'deleted_at',
        ]));

        $response->assertStatus(200);
        $this->assertSame([$trashedLater->id, $trashedEarlier->id], $response->json('memos.*.id'));
    }

    public function test_sortにrandomを指定してもpaginationが返ること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(3)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'sort' => 'random',
            'item_number' => 2,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'memos');
        $response->assertJson(['pagination' => ['last_page' => 2, 'total' => 3]]);
    }

    // --- 異常系 ---

    public function test_該当メモが無い場合404が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaGet('/api/memos/search');

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['見つかりませんでした。']]);
    }

    public function test_sortに不正な値を指定すると422が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['sort' => 'invalid_column']));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('sort');
    }

    public function test_sortに旧名のupdated_atを指定すると422が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['sort' => 'updated_at']));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('sort');
    }

    public function test_旧名のupdated_atの期間パラメータを指定すると422が返ること(): void
    {
        $user = User::factory()->create();

        foreach (['updated_at_range_start', 'updated_at_range_end'] as $param) {
            $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([$param => '2026-01-01T00:00:00Z']));

            $response->assertStatus(422);
            $response->assertJsonValidationErrors($param);
        }
    }

    public function test_存在しないページを指定すると404が返ること(): void
    {
        $user = User::factory()->create();
        Memo::factory()->count(3)->create(['user_id' => $user->id]);

        // item_number=2なので最終ページは2
        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query([
            'item_number' => 2,
            'page' => 3,
        ]));

        $response->assertStatus(404);
        $response->assertJson(['messages' => ['見つかりませんでした。']]);
    }

    public function test_pageに0を指定すると422が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['page' => 0]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('page');
    }

    public function test_pageに数値以外を指定すると422が返ること(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->spaGet('/api/memos/search?'.http_build_query(['page' => 'abc']));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('page');
    }

    public function test_未認証の場合401が返ること(): void
    {
        $response = $this->spaGet('/api/memos/search');

        $response->assertStatus(401);
    }

    /**
     * 編集日時と行の更新日時の前後が逆になった2件のメモを作る。
     * 並べ替え・絞り込みがupdated_atではなくedited_atに基づくことを確かめるため。
     *
     * @return array{0: Memo, 1: Memo} [編集日時が古いメモ, 編集日時が新しいメモ]
     */
    private function createMemosWithReversedUpdatedAt(User $user): array
    {
        $older = Memo::factory()->create(['user_id' => $user->id, 'edited_at' => '2026-01-01 00:00:00']);
        $newer = Memo::factory()->create(['user_id' => $user->id, 'edited_at' => '2026-01-02 12:00:00']);
        DB::table('memos')->where('id', $older->id)->update(['updated_at' => '2026-01-05 00:00:00']);
        DB::table('memos')->where('id', $newer->id)->update(['updated_at' => '2026-01-04 00:00:00']);

        return [$older, $newer];
    }
}
