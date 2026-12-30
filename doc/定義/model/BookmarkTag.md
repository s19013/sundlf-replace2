# テーブル 属性

[bookmark_tags](../db/bookmark_tags.md)

# リレーション

多対多

# 備考

このモデルは中間テーブルのモデル

## has_tags の同期

紐付けの増減に合わせて、親のブックマークの `bookmarks.has_tags` を同期する。同期の仕組みは [MemoTag.md](./MemoTag.md) と同じ。
