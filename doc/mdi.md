# PrimeVueでMDIアイコンを使う方法

Vuetifyと違い、PrimeVueでMDIを使うにはSvgIconコンポーネントが必要。SvgIconは`main.ts`で読み込んでいるため、どこでも呼び出せる。

使いたいアイコンのパスを`@mdi/js`からインポートし、`path`に渡す。

```vue
<script>
import { mdiHome } from "@mdi/js";
</script>

<template>
  <SvgIcon type="mdi" :path="mdiHome" />
</template>
```
