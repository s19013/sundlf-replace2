# OpenAPI 型生成ドキュメント

`dedoc/scramble` を使い、Laravel のリクエスト・レスポンスを TypeScript の型として出力している。

# コマンド

```bash
mise generate:openapi
```

実行される処理は次のとおり。

1. laravelコンテナで、`dedoc/scramble`がリクエスト・レスポンス情報をOpenAPIのjsonとして出力する
2. jsonをvueコンテナに移す
3. jsonを`schema.d.ts`に変換する

# 参照

- https://scramble.dedoc.co/
- https://zenn.dev/noxis/articles/b1c064a1516c03
- https://openapi-ts.dev/ja/introduction
