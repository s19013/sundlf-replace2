# テーブル 属性

[bookmarks.md](../db/bookmarks.md)

count(閲覧数)・has_tags(タグもちフラグ)・edited_at(編集日時)の扱いは、[Memo.md](./Memo.md) と同じ。

# 追加属性

`isDeadlineApproaching`・`isInTrash` は [Memo.md](./Memo.md) と同じ。

# 関数

次の関数は [Memo.md](./Memo.md) と同じ。

- `isOwner`
- `countIncrease`
- `hasBeenEditedSinceRetrieval`
- `markAsEdited`
- `salvage`

## editableAttributes

編集とみなす属性。タイトル(`title`)・URL(`url`)・星(`stars`)。これらが変わった保存で `edited_at` を更新する。
編集対象の属性を追加した場合は、この一覧も更新すること。

`edited_at` を設定するタイミングは [Memo.md](./Memo.md) と同じ。

# リレーション

ほかはテーブル定義を参照

## tags

中間テーブル(bookmark_tags) 経由でタグを取得

# 備考

状態(通常・ゴミ箱・完全削除済み)の定義は [Memo.md](./Memo.md) と同じ。
