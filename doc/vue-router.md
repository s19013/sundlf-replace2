# 新規追加したmetaタグの型定義

`frontend/src/app/router/types.d.ts` にmetaタグの型を定義しています。

# ナビゲーションガード

- AuthUserGuard.ts laravelで言うauthガード
  - 未認証ユーザーはログインページ（例: `/login`）へリダイレクト
- GuestUserGuard.ts laravelで言うguestガード
  - 認証済みユーザーはホーム（例: `/`）へリダイレクト

index.ts のガードが、ログイン済みでもナビゲーションのたびに`authStore`の`checkAuth()`でサーバーに確認します(別タブでのログアウトやセッション切れを検出するため)。
上記2つのガードによるリダイレクトでは、リダイレクト元への移動時に確認済みなので、確認を繰り返しません。
セッション切れが検出された場合、`requiresAuth`の画面へ移動しようとしていればログインページへリダイレクトします。
通信エラーなどで確認できなかった場合も、未認証として扱います。

# ルール

## 認証ユーザーだけ通す

metaタグに`requiresAuth:true`をつける

## 非認証ユーザーだけ通す

metaタグに`guestOnly:true`をつける
