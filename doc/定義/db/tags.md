# カラム

| カラム名   | ラベル       | 型                  | nullable | デフォルト値 | インデックス | 備考                                                                      |
| ---------- | ------------ | ------------------- | -------- | ------------ | ------------ | ------------------------------------------------------------------------- |
| id         | ID           | bigint(20) UNSIGNED | false    |              | true         | 主キー、AUTO_INCREMENT                                                    |
| name       | タグ名       | varchar(255)        | false    |              | false        |                                                                           |
| user_id    | ユーザーID   | bigint(20) UNSIGNED | false    |              | true         | 外部キー（`users.id`）、`tags_user_id_index`                              |
| count      | 使用回数     | bigint(20) UNSIGNED | false    | 0            | false        | 紐づくメモとブックマークの数（下記「count」参照）                         |
| created_at | 作成日時     | timestamp           | true     | NULL         | false        |                                                                           |
| updated_at | 行の更新日時 | timestamp           | true     | NULL         | false        | 行を更新するたびに変わる（Laravel 標準）                                  |
| edited_at  | 編集日時     | timestamp           | false    |              | true         | ユーザーがタグ名を編集した日時、`(user_id, edited_at)` の複合インデックス |

# リレーション

## user_id

`users.id` を参照する外部キー。1ユーザーは複数のタグを持つ。

## id

中間テーブル `memo_tags.tag_id` から参照される。タグはメモ・ブックマークと中間テーブル経由で紐づく（`タグ/概要.md`参照）。

# 制約

## user_id

外部キー制約（`tags_user_id_foreign`）。`ON DELETE CASCADE` のため、参照先のユーザーが削除されると、このタグも同時に削除される。

## user_id + name (新規)

ユニーク制約。ユーザー単位での重複を、DB側でも防ぐ。

# 備考

## name の照合順序

`utf8mb4_uca1400_as_ci`(MariaDB専用。MySQLでは使えない)。重複の判定(ユニーク制約と登録・更新時のチェック)とタグ検索に影響する。

- 区別する: 濁点・半濁点(「バス」と「パス」)
- 区別しない: 大文字と小文字(「PHP」と「php」)、ひらがなとカタカナ、全角と半角の英字

DBの既定の`utf8mb4_unicode_ci`は濁点・半濁点を区別せず、「バス」があると「パス」を登録できなかった。そのため、このカラムだけ変えている。

テストのSQLiteには無い照合順序なので、マイグレーションではMySQL/MariaDBドライバのときだけ指定する。

## count

- 紐づくメモとブックマークの数。ゴミ箱内も数え、`memo_tags` と `bookmark_tags` の行数の合計と一致する。
- 作成・更新では差分だけ増減し、完全削除で減らす。論理削除・復元では触らない。
- 増減は複数のタグをまとめて行うため、モデルにメソッドは作らず、メモ関連のUsecaseで `Tag::whereIn('id', …)->increment('count')` / `decrement('count')` を直接呼ぶ。
- 旧データの移行(`legacy:import`)では、旧データの `count` は移行しない紐付けの分も含むため使わない。紐付けの移行後に、`memo_tags` と `bookmark_tags` の数の合計(ゴミ箱内も含む)を計算して入れる。
- #127 で `tag_statuses` に分離していた。当時は増減のたびに `tags.updated_at` が変わり、タグ検索の更新日順に影響していた（#122）ため。#134 で `edited_at` を分けたことで分離の理由がなくなり、#139 で本体に戻して `tag_statuses` を削除した。

## updated_at と edited_at

メモ（[`memos.md`](./memos.md)）と同じ考え方で、2つの日時を分けている。

- `edited_at` が変わるのは、作成時（`created_at` と同じ時刻）と、タグ名を変更して保存したときだけ。同じ名前で保存しても変わらない。
- メモ・ブックマークへの紐付けの追加・解除、完全削除による使用回数の増減では、`updated_at` は変わるが `edited_at` は変わらない。
- タグ検索の並べ替え（`sort=edited_at`）と API のレスポンスは `edited_at` を使う。`updated_at` は API に出さない。
- タグ一覧の既定の並び順（`edited_at` 降順）用に、`(user_id, edited_at)` の複合インデックスがある。`sort=count` 用のインデックスは、タグの件数が少ない（1,000件で1.7ms）ため作らない。

## 削除について

論理削除は行わず、物理削除する。
