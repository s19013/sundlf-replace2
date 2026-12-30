# 目的

APIのルートが変わっても変更が少なくて済むように、ziggyを導入している。

# 実行

1. バックエンドに新たなルートを作成する
2. `mise generate:ziggy`を実行し、以下のファイルを生成、更新する
   - `frontend/src/shared/api/ziggy.js`
   - `frontend/src/shared/types/ziggy.d.ts`

# 補足

## 型

`frontend/env.d.ts`で`@/shared/api/ziggy`の型を追加している。

## ziggyRoute.ts

`route()`を短く書くための独自の関数を、`frontend/src/shared/api/ziggyRoute.ts`に用意している。

`@routes` Bladeディレクティブがないと、Ziggyの設定はグローバルに利用できない。そのため、次のように毎回`route()`へ手動で渡す必要がある([公式の説明](https://github.com/tighten/ziggy?tab=readme-ov-file#importing-the-route-function))。

```ts
route('sanctum.csrf-cookie', undefined, undefined, Ziggy)
```

# 参考

- [Ziggyガイド - LaravelとJavaScriptを繋ぐ魔法のツール](https://zenn.dev/oz006/articles/99aba4b4626f89)
- [Ziggy](https://github.com/tighten/ziggy?tab=readme-ov-file)
