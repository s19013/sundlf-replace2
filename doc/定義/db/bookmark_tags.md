# カラム

| カラム名     | ラベル         | 型                  | nullable | デフォルト値 | インデックス | 備考                                                                                                  |
| ------------ | -------------- | ------------------- | -------- | ------------ | ------------ | ----------------------------------------------------------------------------------------------------- |
| bookmark_id  | ブックマークID | bigint(20) UNSIGNED | false    |              | true         | 外部キー（`bookmarks.id`）、`bookmark_tags_bookmark_id_index`                                         |
| tag_id       | タグID         | bigint(20) UNSIGNED | false    |              | true         | 外部キー（`tags.id`）、`bookmark_tags_tag_id_index`                                                    |
| created_at   | 作成日時       | timestamp           | true     | NULL         | false        |                                                                                                       |
| updated_at   | 更新日時       | timestamp           | true     | NULL         | false        |                                                                                                       |

ブックマークとタグを紐づける中間テーブル（`タグ/概要.md`参照）。主キーの定義はなし。

# リレーション

## bookmark_id

`bookmarks.id` を参照する外部キー。1つのブックマークは複数のタグと紐づく。

## tag_id

`tags.id` を参照する外部キー。1つのタグは複数のブックマークと紐づく。

# 制約

## bookmark_id

外部キー制約（`bookmark_tags_bookmark_id_foreign`）。`ON DELETE CASCADE` のため、参照先のブックマークが削除されると、この中間テーブルの行も削除される（`タグ/概要.md`にある「ブックマークが完全削除されたら中間テーブルからも削除する」仕様に対応）。

## tag_id

外部キー制約（`bookmark_tags_tag_id_foreign`）。`ON DELETE CASCADE` のため、参照先のタグが削除されると、この中間テーブルの行も削除される（同上の仕様に対応）。

## bookmark_id + tag_id (新規)

unique制約。同じ組み合わせの重複登録を、データベース側でも防ぐ。

# 備考

以前は、タグが1つも紐付いていない状態を`tag_id = NULL`の行で表していた。この意味を`has_tags`カラム（現在は[`bookmarks.md`](./bookmarks.md)）に統合したため、`tag_id`をNOT NULLに変更した。`tag_id`がNULLの行は今後作らない。
