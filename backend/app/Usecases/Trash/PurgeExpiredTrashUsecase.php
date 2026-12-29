<?php

namespace App\Usecases\Trash;

use App\Models\Bookmark;
use App\Models\Memo;
use App\Usecases\Concerns\CompletelyDeletesEntry;
use Illuminate\Support\Collection;
use Throwable;

/**
 * ゴミ箱に入れてから一定期間が過ぎたメモ・ブックマークを、全ユーザー分まとめて完全削除する。
 */
class PurgeExpiredTrashUsecase
{
    use CompletelyDeletesEntry;

    private const CHUNK_SIZE = 500;

    /**
     * @return array{memos: int, bookmarks: int, failed: int} 削除した件数と、削除に失敗した件数
     */
    public function __invoke(): array
    {
        [$deletedMemos, $failedMemos] = $this->purge(Memo::class);
        [$deletedBookmarks, $failedBookmarks] = $this->purge(Bookmark::class);

        return [
            'memos' => $deletedMemos,
            'bookmarks' => $deletedBookmarks,
            'failed' => $failedMemos + $failedBookmarks,
        ];
    }

    /**
     * 1件ずつ別のトランザクションで削除し、失敗したものは記録して次へ進む。
     *
     * @param  class-string<Memo>|class-string<Bookmark>  $entryClass
     * @return array{int, int} [削除した件数, 失敗した件数]
     */
    private function purge(string $entryClass): array
    {
        $deleted = 0;
        $failed = 0;

        // 本文などの大きなカラムを読み込まないよう、idだけを取得する
        $entryClass::query()->expiredInTrash()->select('id')->chunkById(
            self::CHUNK_SIZE,
            function (Collection $entries) use ($entryClass, &$deleted, &$failed): void {
                foreach ($entries as $entry) {
                    try {
                        // id取得後に復元されたり、ゴミ箱に入れ直されたりしたものを消さないよう、ロック時にも期限を確認する
                        if ($this->completelyDelete($entryClass::query()->expiredInTrash()->whereKey($entry->id))) {
                            $deleted++;
                        }
                    } catch (Throwable $e) {
                        report($e);
                        $failed++;
                    }
                }
            },
        );

        return [$deleted, $failed];
    }
}
