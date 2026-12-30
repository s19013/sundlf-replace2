# テーブル 属性

[tags](../db/tags.md)

## count(使用回数)

- 本体で持ち、integer にキャストする。
- メモ関連のUsecaseだけが増減するため、`$fillable` には含めない。
- `$attributes` にも入れず、INSERT は DB の既定値 0 に任せる。作成直後のメモリ上の値は、`DefaultsCountToZero` トレイトが `created` で 0 にする。

## edited_at(編集日時)

datetime にキャストする。`updated_at`(行の更新日時)との違いは [tags.md](../db/tags.md) を参照。

# 関数

## isOwner

### 引数

- string:userId

user_id と 引数userId が同じなら true

## editableAttributes

編集とみなす属性。タグ名(`name`)だけ。これが変わった保存で `edited_at` を更新する(`TracksEditedAt` トレイト)。
タグ名の変更(`UpdateTagUsecase`)で同じ名前を送った場合は変更なしとなり、何も書かない。

# リレーション

ほかはテーブル定義を参照

# 備考

## count(使用回数)の増減

増減の対象は `tags.count`。`tags.updated_at` は変わるが、`tags.edited_at` は変わらない(タグ検索の編集日時順に影響しない)。

複数のタグをまとめて増減するため、モデルやリポジトリにメソッドは作らず、メモ関連のUsecase内で `increment('count')` / `decrement('count')` を直接呼ぶ。

| タイミング | 増減                                       | 実装場所                                        |
| ---------- | ------------------------------------------ | ----------------------------------------------- |
| 作成       | 付与されたタグを +1                        | `Usecases/Memo/Concerns/SyncsMemoTags.php`      |
| 更新       | 新しく付与されたタグを +1、外れたタグを -1 | `Usecases/Memo/Concerns/SyncsMemoTags.php`      |
| 論理削除   | 変化なし(ゴミ箱内のメモも数えるため)       | `Usecases/Memo/DeleteMemoUsecase.php`           |
| 復元       | 変化なし(論理削除時に減算していないため)   | `Usecases/Memo/SalvageMemoUsecase.php`          |
| 完全削除   | 紐付いている全タグを -1(ブックマークも同じ) | `Usecases/Concerns/CompletelyDeletesEntry.php`  |

※ 作成・更新時は、紐付け状態が実際に変化したタグだけを増減する。
