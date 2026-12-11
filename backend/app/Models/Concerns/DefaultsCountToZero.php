<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * 作成直後のモデルで、`count`(DBの既定値0)をメモリ上にも反映する。
 *
 * `count`を`$attributes`に入れると、INSERTに`count`が含まれるため、
 * `count`カラムが無い古いスキーマへ戻したマイグレーションテストでファクトリが使えなくなる。
 * そのためINSERTには含めず、作成後にメモリ上の値だけを補う(dirtyにはしないので、次の保存でも書き込まない)。
 * `count`のintegerキャストもこのトレイトが登録するため、モデル側の`casts()`には書かない。
 *
 * @phpstan-require-extends Model
 */
trait DefaultsCountToZero
{
    public function initializeDefaultsCountToZero(): void
    {
        $this->mergeCasts(['count' => 'integer']);
    }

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
