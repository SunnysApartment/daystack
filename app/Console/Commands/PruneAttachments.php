<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('daystack:prune-attachments')]
class PruneAttachments extends Command
{
    protected $description = 'Delete uploads that no post used within 24 hours';

    public function handle(): int
    {
        $count = 0;
        Attachment::whereNull('post_id')->where('created_at', '<', now()->subDay())
            ->lazyById()->each(function (Attachment $a) use (&$count) {
                Storage::disk('local')->delete($a->path);
                $a->delete();
                $count++;
            });
        $this->info("Pruned {$count} unused uploads.");

        return self::SUCCESS;
    }
}
