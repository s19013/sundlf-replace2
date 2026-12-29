<?php

namespace App\Usecases\Memo;

use App\Exceptions\NotFoundException;
use App\Exceptions\UnprocessableException;
use App\Facades\Authenticated;
use App\Http\Requests\Memo\SalvageMemoRequest;
use App\Models\Memo;
use App\Usecases\Concerns\AssertOwner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SalvageMemoUsecase
{
    use AssertOwner;

    public function __invoke(SalvageMemoRequest $request): JsonResponse
    {
        $user = Authenticated::user();

        $id = (int) $request->validated('id');
        $memo = Memo::withTrashed()->find($id);

        if ($memo === null) {
            throw new NotFoundException('メモが見つかりませんでした。');
        }

        $this->assertOwner($memo, $user->id, 'メモが見つかりませんでした。');

        // 取得後に、別タブやtrash:purgeで完全削除・復元されている場合があるため、行ロックを取って確認し直す
        $salvaged = DB::transaction(function () use ($memo): Memo {
            /** @var Memo|null $locked */
            $locked = Memo::withTrashed()->whereKey($memo->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new NotFoundException('メモが見つかりませんでした。');
            }

            if (! $locked->trashed()) {
                throw new UnprocessableException('ゴミ箱にないメモは復元できません。');
            }

            $locked->salvage();

            return $locked;
        });

        return response()->json([
            'messages' => ["{$salvaged->title} を復元しました。"],
        ]);
    }
}
