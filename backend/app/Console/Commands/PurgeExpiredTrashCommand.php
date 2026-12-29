<?php

namespace App\Console\Commands;

use App\Usecases\Trash\PurgeExpiredTrashUsecase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PurgeExpiredTrashCommand extends Command
{
    protected $signature = 'trash:purge';

    protected $description = 'ゴミ箱に入れてから30日以上経ったメモ・ブックマークを完全削除する';

    public function handle(PurgeExpiredTrashUsecase $purgeExpiredTrash): int
    {
        $result = $purgeExpiredTrash();

        $message = "期限切れのゴミ箱を完全削除しました。メモ: {$result['memos']}件、ブックマーク: {$result['bookmarks']}件、失敗: {$result['failed']}件";

        if ($result['failed'] > 0) {
            $this->error($message);
            Log::error($message);

            return self::FAILURE;
        }

        $this->info($message);
        Log::info($message);

        return self::SUCCESS;
    }
}
