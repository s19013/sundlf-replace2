<?php

namespace App\Usecases\Memo;

use App\Exceptions\NotFoundException;
use App\Facades\Authenticated;
use App\Http\Requests\Memo\SearchMemoRequest;
use App\Http\Resources\MemoResource;
use App\Http\Resources\PaginationResource;
use App\Models\Memo;
use App\Models\User;
use App\Tools\SearchToolKit;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SearchMemosUsecase
{
    public function __invoke(SearchMemoRequest $request): JsonResponse
    {
        $user = Authenticated::user();

        $query = $user->memos();

        if ($request->boolean('is_in_trashbox')) {
            $query->onlyTrashed();
        }

        if ($request->filled('keyword')) {
            $target = $request->string('target', 'title')->toString();
            $columns = match ($target) {
                'body' => ['body'],
                'both' => ['title', 'body'],
                default => ['title'],
            };

            $parsed = SearchToolKit::parseSearchQuery($request->string('keyword')->toString());
            $escapeClause = SearchToolKit::likeEscapeClause(DB::connection()->getDriverName());

            foreach ($parsed['and'] as $word) {
                $query->where(function ($andQuery) use ($columns, $word, $escapeClause): void {
                    foreach ($columns as $column) {
                        $andQuery->orWhereRaw("{$column} LIKE ? {$escapeClause}", ["%{$word}%"]);
                    }
                });
            }

            foreach ($parsed['not'] as $word) {
                foreach ($columns as $column) {
                    // bodyはNULLになりうる。NULLのNOT LIKEは真にならず除外されてしまうため、空文字として比較する
                    $query->whereRaw("COALESCE({$column}, '') NOT LIKE ? {$escapeClause}", ["%{$word}%"]);
                }
            }
        }

        if ($request->boolean('is_tag_not_attached')) {
            $query->where('has_tags', false);
        }

        foreach (array_map('intval', $request->array('exact_match_tags')) as $tagId) {
            $query->whereHas('tags', fn ($tagQuery) => $tagQuery->where('tags.id', $tagId));
        }

        if ($request->filled('partial_match_tags')) {
            $partialMatchTags = array_map('intval', $request->array('partial_match_tags'));
            $query->whereHas('tags', fn ($tagQuery) => $tagQuery->whereIn('tags.id', $partialMatchTags));
        }

        if ($request->filled('exclusion_match_tags')) {
            $exclusionMatchTags = array_map('intval', $request->array('exclusion_match_tags'));
            $query->whereDoesntHave('tags', fn ($tagQuery) => $tagQuery->whereIn('tags.id', $exclusionMatchTags));
        }

        if ($request->filled('stars')) {
            $query->where('stars', (int) $request->input('stars'));
        }

        $this->filterByDateRange($query, $request, 'created_at');
        $this->filterByDateRange($query, $request, 'edited_at');

        $sort = $request->string('sort', 'edited_at')->toString();
        $itemNumber = $request->integer('item_number') ?: 10;
        $page = $request->integer('page', 1);

        if ($sort === 'random') {
            $query->inRandomOrder();
        } else {
            // edited_at等は同値になりやすく、順序が不定だとページ間で重複・欠落するためidを第2キーにする
            $query->orderBy($sort, 'desc')->orderBy('id', 'desc');
        }

        $memos = $query->with('tags')->paginate($itemNumber, page: $page);

        // 検索結果が0件の場合と、存在しないページを指定された場合のどちらも404
        if ($memos->isEmpty()) {
            throw new NotFoundException;
        }

        return response()->json([
            'memos' => MemoResource::collection($memos->getCollection()),
            'pagination' => new PaginationResource($memos),
        ]);
    }

    /**
     * `{カラム名}_range_start`・`{カラム名}_range_end`で期間を絞り込む。両端を含む。
     *
     * DBにはUTCで保存しているため、オフセット付きの日時はUTCに変換してから比較する。
     * 時刻の無い終了日は、その日の終わりまで含むように翌日0時未満で比較する。
     *
     * @param  HasMany<Memo, User>  $query
     * @param  'created_at'|'edited_at'  $column
     */
    private function filterByDateRange(HasMany $query, SearchMemoRequest $request, string $column): void
    {
        $start = $request->date("{$column}_range_start");

        if ($start !== null) {
            $query->where($column, '>=', $start->utc());
        }

        $end = $request->date("{$column}_range_end");

        if ($end === null) {
            return;
        }

        $isDateOnly = date_parse($request->string("{$column}_range_end")->toString())['hour'] === false;

        if ($isDateOnly) {
            $query->where($column, '<', $end->addDay()->utc());
        } else {
            $query->where($column, '<=', $end->utc());
        }
    }
}
