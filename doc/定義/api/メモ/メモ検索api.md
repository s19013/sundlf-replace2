# api名

memos.search

# 概要

このAPIはメモの検索を行います。

# エンドポイント

get /api/memos/search

# 認証

必須

# クエリパラメータ

最新の詳細な型はscramble生成のOpenAPI/schema.d.ts参照

| 名前                   | 型     | 必須 | デフォルト | 説明                               |
| ---------------------- | ------ | ---- | ---------- | ---------------------------------- |
| keyword                | string | no   | null       |                                    |
| item_number            | int    | no   | 10         | 表示数(1〜100)                     |
| page                   | int    | no   | 1          | ページ番号(1以上)                  |
| sort                   | string | no   | edited_at  | 何でソートするか                   |
| target                 | string | no   | title      | 何を対象に検索するか               |
| is_tag_not_attached    | bool   | no   | null       | タグ無しのデータを検索するか       |
| exact_match_tags       | array  | no   | null       | 紐付けする完全一致タグのid         |
| partial_match_tags     | array  | no   | null       | 紐付けする部分一致タグのid         |
| exclusion_match_tags   | array  | no   | null       | 紐付けする除外タグのid             |
| stars                  | int    | no   | null       | メモにつけた星の数                 |
| created_at_range_start | string | no   | null       | 下記「期間の形式」参照             |
| created_at_range_end   | string | no   | null       | 下記「期間の形式」参照             |
| edited_at_range_start  | string | no   | null       | 下記「期間の形式」参照             |
| edited_at_range_end    | string | no   | null       | 下記「期間の形式」参照             |
| is_in_trashbox         | bool   | no   | null       | trueなら論理削除のデータのみを対象 |

## 期間の形式

`*_range_start`・`*_range_end`は両端を含む。

- 時刻付き: ISO8601形式(例: `2026-01-02T15:00:00Z`、`2026-01-03T00:00:00+09:00`)。オフセットがあればUTCに変換して比較する。
- 日付だけ: `2026/01/03`または`2026-01-03`。UTCの日付として扱い、終了日はその日の終わりまで含む。

ユーザーのタイムゾーンの1日で絞り込む場合、フロントはその日の始まりと終わりをUTCに変換し、時刻付きで送る。

# レスポンス

ステータスコード:200

```json
{
  "memos": [
    "メモモデル1",
    :
  ],
  "pagination": {
    "current_page": 2,
    "last_page": 12,
    "per_page": 10,
    "total": 115
  }
}
```

※ タグ情報は検索に使うだけで、フロントには返さなくてよい。

## pagination

| 名前         | 型  | 説明                                           |
| ------------ | --- | ---------------------------------------------- |
| current_page | int | 現在のページ番号                               |
| last_page    | int | 最終ページ番号(1以上)                          |
| per_page     | int | 1ページあたりの表示数(`item_number`の値)       |
| total        | int | 検索条件に一致したメモの総件数(全ページの合計) |

# バリデーション

- `keyword`: `['nullable', 'string']`
- `item_number`: `['nullable', 'integer', 'min:1', 'max:100']`
- `page`: `['nullable', 'integer', 'min:1']`
- `sort`: `['nullable', 'string', 'in:edited_at,created_at,deleted_at,title,count,random']`
- `target`: `['nullable', 'string', 'in:title,body,both']`
- `is_tag_not_attached`: `['nullable', 'boolean']`
- `exact_match_tags`: `['nullable', 'array']`
- `exact_match_tags.*`: `['integer']`
- `partial_match_tags`: `['nullable', 'array']`
- `partial_match_tags.*`: `['integer']`
- `exclusion_match_tags`: `['nullable', 'array']`
- `exclusion_match_tags.*`: `['integer']`
- `stars`: `['nullable', 'integer', 'min:0', 'max:5']`
- `created_at_range_start`: `['nullable', 'date']`
- `created_at_range_end`: `['nullable', 'date']`
- `edited_at_range_start`: `['nullable', 'date']`
- `edited_at_range_end`: `['nullable', 'date']`
- `is_in_trashbox`: `['nullable', 'boolean']`
- `updated_at_range_start`: `['prohibited']`
- `updated_at_range_end`: `['prohibited']`

旧名のパラメータ(`sort=updated_at`、`updated_at_range_start`、`updated_at_range_end`)は受け付けず、422 を返す(#134 で `edited_at` に改名)。`updated_at_range_*` はルールに書かないと無視されるだけなので、`prohibited` で明示的に拒否する。

# 処理の流れ

- キーワードをand検索キーワード、マイナス検索キーワードで仕分けして配列化
- クエリに応じた検索処理
- `item_number`件ごとに区切り、`page`ページ目を取得(総件数・最終ページも算出)
- レスポンス返却

# エラー

## 検索結果なし、または存在しないページを指定

`page`が`last_page`を超えている場合など、そのページに表示するメモが無いときも同じ404を返す。

ステータスコード:404

```json
{
  "messages": ["見つかりませんでした。"]
}
```

# 備考

- 並び順は`sort`で指定した項目の降順。値が同じメモ同士は`id`の降順で決まる(ページ間で重複・欠落しないようにするため)。
- `sort=edited_at`(既定)と`edited_at_range_*`は、ユーザーが内容を編集した日時(`memos.edited_at`)を使う。行の更新日時(`updated_at`)は、タグ削除による`has_tags`の変化などでも変わるため使わない(`memos.md`参照)。
- ゴミ箱への移動・復元でも`edited_at`は変わらないため、`sort`を指定しなければゴミ箱一覧も編集した順に並ぶ。ゴミ箱に入れた順に並べるときは、`is_in_trashbox=true`と一緒に`sort=deleted_at`を指定する。
- ゴミ箱以外の検索で`sort=deleted_at`を指定した場合、`deleted_at`は全件 NULL なので`id`の降順になる。
- `is_tag_not_attached`は本体の`memos.has_tags`で判定する(`(user_id, has_tags, deleted_at, edited_at)`のインデックスを使う)。
- 本文が NULL のメモは、マイナス検索では本文が空文字のメモとして扱う(除外されない)。
- `sort=random`はリクエストごとにシャッフルされるため、ページを切り替えると同じメモが再び現れたり、抜けたりすることがある。ページ間の整合性は保証しない。
- フロントは`pagination.current_page`と`pagination.last_page`から、ページネーション(先頭・前へ・直接リンク・プルダウン・次へ・末尾)を組み立てる。
