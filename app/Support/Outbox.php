<?php

namespace App\Support;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/** Email to people outside Daystack, and the private links in it. */
class Outbox
{
    public const PER_DAY = 10;

    /** False while the site has no mailbox: the "log" mailer only writes to a file. */
    public static function ready(): bool
    {
        return config('mail.default') !== 'log';
    }

    /** Anyone may sign up, so each member may start only a few emails to strangers a day. */
    public static function allow(int $userId): bool
    {
        return RateLimiter::attempt('outbox:'.$userId, self::PER_DAY, fn () => true, 86400);
    }

    /** A mailbox that is down must not lose the writer's work, so a failure is reported, not thrown. */
    public static function send(string $email, Notification $message): bool
    {
        return self::ready() && rescue(function () use ($email, $message) {
            Notifier::route('mail', $email)->notifyNow($message);

            return true;
        }, false);
    }

    /** Signed without the host: the nightly job runs on Vercel's own address, not on the site's. */
    public static function link(string $route, mixed $parameters): string
    {
        return rtrim(config('app.url'), '/').URL::signedRoute($route, $parameters, absolute: false);
    }
}
