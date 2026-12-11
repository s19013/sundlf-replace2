<?php

namespace Tests\Feature\Models;

use App\Models\BookMark;
use App\Models\Memo;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefaultsCountToZeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_作成直後のモデルのcountが0になること(): void
    {
        foreach ([Memo::factory()->create(), BookMark::factory()->create(), Tag::factory()->create()] as $model) {
            $this->assertSame(0, $model->count);
            $this->assertFalse($model->isDirty('count'));
        }
    }

    public function test_作成時に指定したcountはそのまま保たれること(): void
    {
        $tag = Tag::factory()->usageCount(3)->create();

        $this->assertSame(3, $tag->count);
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'count' => 3]);
    }

    public function test_作成後に別の属性を保存してもcountは書き込まないこと(): void
    {
        $memo = Memo::factory()->create();
        // 別のリクエストで閲覧数が増えた状態
        Memo::whereKey($memo->id)->update(['count' => 5]);

        $memo->update(['title' => '変更後のタイトル']);

        $this->assertDatabaseHas('articles', ['id' => $memo->id, 'count' => 5]);
    }
}
