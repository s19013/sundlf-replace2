<?php

namespace App\Usecases\Memo\Concerns;

use App\Models\Memo;
use App\Models\Tag;
use App\Models\User;

trait SyncsMemoTags
{
    /**
     * ログインユーザーが所有するタグに絞り込んだ上でメモへの紐付けを同期し、
     * 新しく付与されたタグは使用回数(`tags.count`)をincrease、外されたタグはdecreaseする。
     * `has_tags`(`articles`)は中間モデル(MemoTag)のイベントで同期される。
     * タグの付け替えはユーザーによる編集とみなすため、戻り値で増減の有無を返し、呼び出し側で`edited_at`を更新する。
     *
     * 中間テーブルへのINSERTは外部キー検査で`tags`の行に共有ロックを取り、その後の`increment('count')`は同じ行に排他ロックを取る。
     * 同じタグを付ける同時リクエスト同士でロックの格上げが競合してデッドロックしないよう、
     * 増減し得るタグ行(リクエストのタグと現在のタグ)を`sync()`の前にid順で排他ロックしておく。
     *
     * @param  array<int, int>|null  $tagIds
     * @return bool タグの増減があったかどうか
     */
    private function syncTags(Memo $memo, User $user, ?array $tagIds): bool
    {
        $requestedTagIds = collect($tagIds ?? []);
        $beforeTagIds = $memo->tags()->pluck('tags.id');

        $lockedTagIds = $user->tags()
            ->whereIn('id', $requestedTagIds->merge($beforeTagIds)->unique()->values())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        $validTagIds = $lockedTagIds->intersect($requestedTagIds)->values();

        $memo->tags()->sync($validTagIds);

        $addedTagIds = $validTagIds->diff($beforeTagIds);
        $removedTagIds = $beforeTagIds->diff($validTagIds);

        if ($addedTagIds->isNotEmpty()) {
            Tag::whereIn('id', $addedTagIds)->increment('count');
        }

        if ($removedTagIds->isNotEmpty()) {
            Tag::whereIn('id', $removedTagIds)->decrement('count');
        }

        return $addedTagIds->isNotEmpty() || $removedTagIds->isNotEmpty();
    }
}
