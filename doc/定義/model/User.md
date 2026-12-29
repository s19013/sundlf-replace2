# テーブル 属性

[user](../db/users.md)

# 追加属性

なし

# 関数

## recordLastUsedAt

その日(日本時間)初めての利用であれば、last_used_atをnow(UTC)で更新する。updated_atは更新しない。

ミドルウェア`RecordLastUsedAt`が、ログイン中のユーザーの全APIリクエストで呼び出す。

# リレーション

テーブル定義ドキュメント参照

# 備考
