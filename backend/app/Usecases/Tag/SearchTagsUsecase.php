<?php

namespace App\Usecases\Tag;

use App\Exceptions\NotFoundException;
use App\Facades\Authenticated;
use App\Http\Requests\Tag\SearchTagRequest;
use App\Http\Resources\PaginationResource;
use App\Http\Resources\TagResource;
use App\Tools\SearchToolKit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SearchTagsUsecase
{
    public function __invoke(SearchTagRequest $request): JsonResponse
    {
        $user = Authenticated::user();

        $query = $user->tags();

        if ($request->filled('keywords')) {
            $parsed = SearchToolKit::parseSearchQuery($request->string('keywords')->toString());
            $escapeClause = SearchToolKit::likeEscapeClause(DB::connection()->getDriverName());

            foreach ($parsed['and'] as $word) {
                $query->whereRaw("name LIKE ? {$escapeClause}", ["%{$word}%"]);
            }

            foreach ($parsed['not'] as $word) {
                $query->whereRaw("name NOT LIKE ? {$escapeClause}", ["%{$word}%"]);
            }
        }

        $sort = $request->string('sort', 'edited_at')->toString();
        $itemNumber = $request->integer('item_number') ?: 10;
        $page = $request->integer('page', 1);

        // count等は同値になりやすく、順序が不定だとページ間で重複・欠落するためidを第2キーにする
        $tags = $query->orderBy($sort, 'desc')
            ->orderBy('id', 'desc')
            ->paginate($itemNumber, page: $page);

        // 検索結果が0件の場合と、存在しないページを指定された場合のどちらも404
        if ($tags->isEmpty()) {
            throw new NotFoundException;
        }

        return response()->json([
            'tags' => TagResource::collection($tags->getCollection()),
            'pagination' => new PaginationResource($tags),
        ]);
    }
}
