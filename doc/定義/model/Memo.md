# テーブル 属性

[memos.md](../db/memos.md)

## count(閲覧数)

- 本体で持ち、integer にキャストする。
- 閲覧数の加算(`countIncrease`)だけが書くため、`$fillable` には含めない。
- `$attributes` にも入れず、INSERT は DB の既定値 0 に任せる。作成直後のメモリ上の値は、`DefaultsCountToZero` トレイトが `created` で 0 にする。

## has_tags(タグもちフラグ)

- 本体で持ち、boolean にキャストする。既定値は false。
- 中間モデルのイベントとタグ削除だけが書くため、`$fillable` には含めない。

## edited_at(編集日時)

datetime にキャストする。`updated_at`(行の更新日時)との違いは [memos.md](../db/memos.md) を参照。

# 追加属性

## isDeadlineApproaching

期限間近かどうか

deleted_at->copy()->addDays(削除までの期間 - 通知を出す日数)->isNowOrPast();

- 削除までの期間: `DAYS_UNTIL_PERMANENT_DELETE` = 30(日)
- 通知を出す日数: `DEADLINE_WARNING_DAYS` = 7(日)
- 論理削除から23日経過した時点(ちょうど23日後を含む)から true になる。
- `deleted_at`が null(論理削除されていない)の場合は false になる。
- 定数と判定は`Trashable`トレイト(`backend/app/Models/Concerns/Trashable.php`)にある。

## isInTrash

論理削除済みか

deleted_at IS NOT NULLの場合true

# 関数

## isOwner

### 引数

- string:userId

user_id と 引数userId が同じなら true

## countIncrease

`count` を +1(`HasIncrementableCount` トレイト)

※ 本体の行を更新するので updated_at は変わるが、編集ではないので edited_at は変わらない

## hasBeenEditedSinceRetrieval

### 引数

- string:fetched_at

`edited_at` > `fetched_at` の 場合 true

自分が取得した後に、ユーザーによる編集が行われていないか確認する(楽観的排他制御)。
`updated_at` だけが変わる編集以外の更新(has_tags の同期など)は、競合とみなさない。
`fetched_at` を解析できない場合は、上書きを防ぐため true を返す。

## markAsEdited

本体の属性が変わらない編集(タグの付け替え)を、次の `save()` で編集として扱う。`save()` で `edited_at` が `updated_at` と同じ時刻になる。印は保存後に消える。

## editableAttributes

編集とみなす属性。タイトル(`title`)・本文(`body`)・星(`stars`)。これらが変わった保存で `edited_at` を更新する。
編集対象の属性を追加した場合は、この一覧も更新すること。

`edited_at` の設定は `TracksEditedAt` トレイト(`backend/app/Models/Concerns/TracksEditedAt.php`)が行う。

- 作成時: `created_at` と同じ時刻(呼び出し側が明示した場合はその値)
- 編集対象の属性が変わった保存、または `markAsEdited()` 後の保存: `updated_at` と同じ時刻
- それ以外の保存、クエリビルダーの `update()`、`increment()`(閲覧数の加算)、論理削除(`delete()`): 変えない

## salvage

deleted_at を nullにする

# リレーション

ほかはテーブル定義を参照

## tags

中間テーブル(memo_tags) 経由でタグを取得

# 備考

## 状態

### 通常

通常の一覧･検索･閲覧･編集に表示される。
ゴミ箱関連の画面では表示されない。

### ゴミ箱

論理削除されている状態。
通常の一覧･検索･閲覧･編集には表示されない。
ゴミ箱関連の画面でのみ表示される。

### 完全削除済み

DBから削除され、復元できない。
