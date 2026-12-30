# ide-helper

`barryvdh/laravel-ide-helper` でモデル類の`@property`などを定義したファイルを出力し、補完などが効くようにしている。

# 生成ファイル

- `_ide_helper.php`
- `_ide_helper_models.php`

# コマンド

```bash
mise generate:ide-helper
```

# 補足

出力されるファイルはgitで追跡しない。最初に`mise generate:init`を実行し、コードから生成されるファイル類をまとめて出力すること。
