<?php

namespace App\Actions\Account;

use App\Models\Order;
use App\Models\Shop;
use App\Models\Upload;
use App\Models\User;
use App\Services\Files\FileStore;
use App\Services\SignalService;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a user for good, with every shop they own: rows first (the shop's tables cascade)
 * in one transaction, files only after that succeeded. Shops where the user is staff stay.
 */
class DeleteAccount
{
    public function __construct(private FileStore $files, private SignalService $signals) {}

    public function handle(User $user): void
    {
        $shops = Shop::query()->where('owner_id', $user->id)->get();
        $ids = $shops->modelKeys();
        $uploads = Upload::withoutGlobalScopes()->whereIn('shop_id', $ids)->get(['id']);
        // Orders whose files were pruned have no signal file any more.
        $orders = Order::withoutGlobalScopes()->whereIn('shop_id', $ids)->whereNull('files_deleted_at')->get(['id']);

        DB::transaction(function () use ($user, $shops) {
            $shops->each(fn (Shop $shop) => $shop->delete());
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        foreach ($uploads as $upload) {
            $this->files->disk()->deleteDirectory($upload->chunkDir());
            $this->files->disk()->deleteDirectory($this->files->uploadDir($upload->id));
        }

        $orders->each(fn (Order $order) => $this->signals->forget($order));

        foreach ($shops as $shop) {
            $this->files->disk()->deleteDirectory("shops/{$shop->id}");
            $this->files->disk()->deleteDirectory("billing/{$shop->id}");
            $this->signals->forget($shop);
        }
    }
}
