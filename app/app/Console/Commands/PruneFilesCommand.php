<?php

namespace App\Console\Commands;

use App\Services\Maintenance\FilePruner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Manual run of the hourly file clean-up (the scheduler calls FilePruner directly). */
#[Signature('files:prune')]
#[Description('Delete order files past the retention time and abandoned uploads')]
class PruneFilesCommand extends Command
{
    public function handle(FilePruner $pruner): int
    {
        $result = $pruner->run();
        $this->info("Order file sets deleted: {$result['orders']}, abandoned uploads deleted: {$result['uploads']}, expired saved photos: {$result['saved_photos']}, old support images: {$result['support_images']}");

        return self::SUCCESS;
    }
}
