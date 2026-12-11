<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * 作成直後のモデルで、`count`(DBの既定値0)をメモリ上にも反映する。
 *
 * `count`を`$attributes`に入れると、INSERTに`count`が含まれるため、
 * `count`カラムが無い古いスキーマへ戻したマイグレーションテストでファクトリが使えなくなる。
 * そのためINSERTには含めず、作成後にメモリ上の値だけを補う(dirtyにはしないので、次の保存でも書き込まない)。
 *
 * @phpstan-require-extends Model
 */
trait DefaultsCountToZero
{
    public static function bootDefaultsCountToZero(): void
    {
        static::created(function (Model $model): void {
            if (array_key_exists('count', $model->getAttributes())) {
                return;
            }

            $model->setAttribute('count', 0);
            $model->syncOriginalAttribute('count');
        });
    }
}
