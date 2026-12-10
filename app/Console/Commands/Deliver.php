<?php

namespace App\Console\Commands;

use App\Models\Circle;
use App\Models\CircleInvite;
use App\Models\Letter;
use App\Models\Storybook;
use App\Notifications\LetterArrived;
use App\Notifications\LetterOpened;
use App\Support\Outbox;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Once a day: letters whose day has come, the week's family questions, and old invitations swept up. */
#[Signature('daystack:deliver')]
class Deliver extends Command
{
    /** shortcut: one request sends them all, about a second each; needs a queue once a day brings more than this. */
    private const BATCH = 20;

    protected $description = "Send today's letters and family questions";

    public function handle(): int
    {
        $this->letters();
        $this->questions();
        CircleInvite::where('expires_at', '<', now())->delete();
        Circle::whereNotExists(fn ($m) => $m->selectRaw('1')->from('circle_user')->whereColumn('circle_id', 'circles.id'))->delete(); // everyone deleted their account

        return self::SUCCESS;
    }

    private function letters(): void
    {
        // The furthest-ahead time zone first narrows the list; isOpen() then asks in the writer's own.
        Letter::whereNull('delivered_at')->where('opens_on', '<=', now('Pacific/Kiritimati')->toDateString())
            ->whereHas('author', fn ($a) => $a->whereNull('blocked_at'))->with('author')->orderBy('updated_at')->orderBy('id')
            ->get()->filter(fn (Letter $l) => $l->isOpen())->take(self::BATCH)
            ->each(function (Letter $letter) {
                $told = $letter->author->notifications()->where('type', LetterOpened::class)->where('data->letter_id', $letter->id)->exists();
                if (! $told) {
                    $letter->author->notify(new LetterOpened($letter));
                }
                // With no mailbox, or a failed send, a letter to someone else stays due and is tried again tomorrow.
                if (Outbox::send($letter->recipient_email ?? $letter->author->email, new LetterArrived($letter)) || $letter->toSelf()) {
                    $letter->forceFill(['delivered_at' => now()])->save();
                } else {
                    $letter->touch(); // to the back of the line, so one bad address cannot hold up the rest
                }
            });
    }

    private function questions(): void
    {
        Storybook::whereNull('paused_at')->where('next_on', '<=', now('Pacific/Kiritimati')->toDateString())
            ->whereHas('owner', fn ($o) => $o->whereNull('blocked_at'))->with('owner')->orderBy('next_on')->orderBy('id')
            ->get()->filter(fn (Storybook $b) => $b->isDue())->take(self::BATCH)->each->askNext();
    }
}
