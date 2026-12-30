# api名

user.cancel-membership

# 概要

このAPIは退会処理を行います。

# エンドポイント

post `/api/user/cancel-membership`

# 認証

必須

# レスポンス

ステータスコード:200

```json
{
  "messages": ["退会しました。"]
}
```

# 処理の流れ

- ログイン中のユーザーを取得
- `web`ガードでログアウト(必ず物理削除より前に行う)
- ユーザーテーブルからデータを物理削除
- ユーザーが今まで作成したデータを物理削除
- セッションを無効化し、CSRFトークンを再生成
- `Auth::forgetGuards()`で、ガードが保持しているユーザーを破棄
- レスポンス返却

# エラー

# 備考

## 削除したユーザーの行を復活させないための注意

削除済みのモデルを`save()`すると、UPDATEではなくINSERTになり、退会したユーザーの行が復活する。
次の2か所で`save()`が呼ばれうるため、「処理の流れ」の順序を守る。

- `Auth::guard('web')->logout()`は、remember tokenがあるとそれを更新するために`save()`を呼ぶ。物理削除より後に呼んではいけない。
- `RecordLastUsedAt`ミドルウェアは、全APIの処理後に`$request->user()`の`last_used_at`を`save()`する。`web`ガードでログアウトしても`sanctum`ガードはユーザーを保持し続けるため、`Auth::forgetGuards()`も必要。

実装時は、`last_used_at`が前日以前のユーザーが退会しても`users`に行が残らないことをテストする。
