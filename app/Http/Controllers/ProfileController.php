<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

class ProfileController extends Controller
{
    public function __invoke(Request $request, string $username)
    {
        // A blocked account is indistinguishable from a missing one.
        $user = User::where('username', strtolower($username))->whereNull('blocked_at')->firstOrFail();
        $tz = $user->timezone;
        $activity = $request->query('tab') === 'activity';

        $month = $this->parse('Y-m', $request->query('month'), $tz);
        $day = $this->parse('Y-m-d', $request->query('day'), $tz);
        $perPage = config('daystack.page_size');

        $viewer = $request->user();
        $owner = $viewer?->is($user) ?? false;
        $mine = fn () => Post::openableBy($viewer)->live()->where('author_id', $user->id);

        $items = $activity
            ? Comment::listable()->whereNull('removed_at')->where('author_id', $user->id)
                ->with('post.author')->latest()->latest('id')
            : $mine()->with('author')
                ->when($day, fn ($q) => $q->whereBetween('published_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()]))
                ->when(! $day && $month, fn ($q) => $q->whereBetween('published_at', [$month->copy()->startOfMonth()->utc(), $month->copy()->endOfMonth()->utc()]))
                ->latest('published_at')->latest('id');

        // Archives and calendar: one pass over the times of the entries this viewer may read, in the writer's timezone.
        $local = $mine()->pluck('published_at')->map(fn ($t) => $t->copy()->timezone($tz));
        $archives = $local->groupBy(fn ($t) => $t->format('Y-m'))->map->count()->sortKeysDesc();
        $shown = $day ?? $month ?? ($archives->isNotEmpty() ? Carbon::createFromFormat('Y-m-d', $archives->keys()->first().'-01', $tz) : now($tz));

        return view('profile', [
            'user' => $user,
            'activity' => $activity,
            'items' => $items->paginate($perPage)->withQueryString(),
            'month' => $month, 'day' => $day,
            'archives' => $archives,
            'calendarMonth' => $shown->copy()->startOfMonth(),
            'postDays' => $local->map->format('Y-m-d')->unique()->flip(),
            // Only the writer sees their drafts, scheduled entries and friends list.
            'drafts' => $owner ? Post::openableBy($viewer)->where('author_id', $user->id)->whereNot(fn ($q) => $q->live())->with('author')->latest('id')->get() : collect(),
            'friends' => $owner ? $user->friends()->whereNull('blocked_at')->orderBy('name')->get() : collect(),
            'owner' => $owner,
        ]);
    }

    /** Null for anything that is not a real date in the given format. */
    private function parse(string $format, mixed $value, string $tz): ?Carbon
    {
        try {
            $date = is_string($value) ? Carbon::createFromFormat('!'.$format, $value, $tz) : null;
        } catch (Throwable) {
            return null;
        }

        return $date && $date->format($format) === $value ? $date : null;
    }
}
