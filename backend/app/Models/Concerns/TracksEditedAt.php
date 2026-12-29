<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * 作成時と、ユーザーが内容を編集した保存のときだけ、`edited_at`を`created_at`・`updated_at`と同じ時刻で設定する。
 *
 * `updated_at`は行の更新日時で、編集以外の更新(has_tagsの同期など)でも変わる。
 * クエリビルダーの`update()`・SoftDeletesの論理削除・`increment()`/`decrement()`は`updateTimestamps()`を通らないため、`edited_at`は変わらない。
 * 同じ秒の間に続けて編集した場合は、楽観的排他制御(DetectsStaleData)が検出できるように、`edited_at`だけ前回の1秒後にする。
 * 編集対象の属性は各モデルが`editableAttributes()`で明示する。`$fillable`とは連動しない。
 * `edited_at`のdatetimeキャストもこのトレイトが登録するため、モデル側の`casts()`には書かない。
 *
 * @phpstan-require-extends Model
 */
trait TracksEditedAt
{
    /**
     * 次の`save()`を、編集対象の属性が変わっていなくても編集として扱うか。
     */
    protected bool $isMarkedAsEdited = false;

    /**
     * 編集とみなす属性。これらが変更された保存で`edited_at`を更新する。
     * 一括代入を許可する属性(`$fillable`)でも、ユーザーが編集する項目でなければ含めない。
     *
     * @return list<string>
     */
    abstract protected function editableAttributes(): array;

    public function initializeTracksEditedAt(): void
    {
        $this->mergeCasts(['edited_at' => 'datetime']);
    }

    /**
     * 本体の属性が変わらない編集(タグの付け替えなど)を、次の`save()`で編集として扱う。
     * モデルをdirtyにするため、`save()`は必ずUPDATEを発行する。
     * 印は保存時のタイムスタンプ更新で消えるため、`saveQuietly()`などイベントを発火しない保存の後にも残らない。
     */
    public function markAsEdited(): static
    {
        $this->isMarkedAsEdited = true;

        // dirtyにするための仮の値。保存時にupdateTimestamps()で設定し直す
        $this->setAttribute('edited_at', $this->nextEditedAt($this->freshTimestamp()));

        return $this;
    }

    /**
     * Eloquentのタイムスタンプ更新に合わせて、`edited_at`も同じ時刻で設定する。
     */
    public function updateTimestamps(): static
    {
        parent::updateTimestamps();

        // 新規作成時はcreated_at、編集時はupdated_atと同じ時刻にする
        $sourceColumn = $this->exists ? $this->getUpdatedAtColumn() : $this->getCreatedAtColumn();

        if ($sourceColumn !== null && $this->shouldStampEditedAt()) {
            $timestamp = $this->getAttribute($sourceColumn);
            $this->setAttribute('edited_at', $this->exists ? $this->nextEditedAt($timestamp) : $timestamp);
        }

        $this->isMarkedAsEdited = false;

        return $this;
    }

    /**
     * 編集日時を、必ず前回の`edited_at`より後の時刻にする。
     * カラムは秒精度のため、同じ秒に編集すると前回と同じ値になり、編集されたことを検出できない。
     */
    private function nextEditedAt(CarbonInterface $editedAt): CarbonInterface
    {
        $previous = $this->getOriginal('edited_at');
        $editedAt = $editedAt->copy()->startOfSecond();

        if ($previous instanceof CarbonInterface && $editedAt->lte($previous)) {
            return $previous->copy()->addSecond();
        }

        return $editedAt;
    }

    /**
     * 今回の保存で`edited_at`を設定するか。呼び出し側が`edited_at`を明示した場合(テスト・データ移行用)はその値を優先する。
     */
    private function shouldStampEditedAt(): bool
    {
        if ($this->isMarkedAsEdited) {
            return true;
        }

        if ($this->isDirty('edited_at')) {
            return false;
        }

        return ! $this->exists || $this->isDirty($this->editableAttributes());
    }
}
