<?php

namespace App\Usecases\Memo;

use App\Exceptions\NotFoundException;
use App\Exceptions\UnprocessableException;
use App\Facades\Authenticated;
use App\Http\Requests\Memo\CompletelyDeleteMemoRequest;
use App\Models\Memo;
use App\Models\Tag;
use App\Usecases\Concerns\AssertOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CompletelyDeleteMemoUsecase
{
    use AssertOwner;

    public function __invoke(CompletelyDeleteMemoRequest $request): JsonResponse
    {
        $user = Authenticated::user();

        $id = (int) $request->validated('id');
        $memo = Memo::withTrashed()->find($id);

        if ($memo === null) {
            throw new NotFoundException('メモが見つかりませんでした。');
        }

        $this->assertOwner($memo, $user->id, 'メモが見つかりませんでした。');

        if (! $memo->trashed()) {
            throw new UnprocessableException('ゴミ箱にないメモは完全削除できません。');
        }

        $title = $memo->title;

        DB::transaction(function () use ($memo): void {
            $locked = Memo::withTrashed()->whereKey($memo->id)->lockForUpdate()->first();

            if ($locked === null || ! $locked->trashed()) {
                return;
            }

            // 中間テーブルの紐付けは物理削除で消えるため、先にタグを取得して使用回数を減算する
            $tagIds = $locked->tags()->pluck('tags.id');

            if ($tagIds->isNotEmpty()) {
                Tag::whereIn('id', $tagIds)->decrement('count');
            }

            // ON DELETE CASCADE を使って中間テーブルのデータも削除される
            $locked->forceDelete();
        });

        return response()->json([
            'messages' => ["{$title}を完全削除しました。"],
        ]);
    }
}
