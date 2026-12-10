<?php

namespace App\Http\Controllers;

use App\Models\Story;
use App\Models\Storybook;
use App\Notifications\StoryTold;
use App\Support\Outbox;
use Illuminate\Http\Request;

/** show/store/stop/stopped are reached by signed links, without an account; print is the owner's. */
class StoryController extends Controller
{
    public function show(int $story)
    {
        $story = $this->story($story);

        return $this->quiet('stories.answer', ['story' => $story, 'book' => $story->storybook, 'stop' => Outbox::link('story.stop', $story->storybook)]);
    }

    public function store(Request $request, int $story)
    {
        $story = $this->story($story);
        $data = $request->validate(['body_md' => 'required|string|max:100000'], ['body_md.required' => 'Write a few words first.']);
        $first = $story->answered_at === null;
        $story->forceFill(['body_md' => $data['body_md'], 'answered_at' => $story->answered_at ?? now()])->save();
        if ($first) {
            $story->storybook->owner->notify(new StoryTold($story));
        }

        return redirect()->to($story->link())->with('told', true);
    }

    public function stop(int $storybook)
    {
        return $this->quiet('stories.stop', ['book' => Storybook::with('owner')->findOrFail($storybook)]);
    }

    /** Forgetting the address is what makes it final: the owner has no way to turn the emails back on. */
    public function stopped(int $storybook)
    {
        $book = Storybook::findOrFail($storybook);
        $book->update(['teller_email' => null]);

        return redirect()->to(Outbox::link('story.stop', $book));
    }

    public function print(int $storybook)
    {
        $book = Storybook::where('owner_id', auth()->id())->findOrFail($storybook);

        return $this->quiet('stories.print', ['book' => $book, 'stories' => $book->stories()->whereNotNull('answered_at')->orderBy('answered_at')->get()]);
    }

    private function story(int $id): Story
    {
        return Story::whereNotNull('asked_at')->whereHas('storybook.owner', fn ($o) => $o->whereNull('blocked_at'))
            ->with('storybook.owner')->findOrFail($id);
    }

    private function quiet(string $view, array $data)
    {
        return response()->view($view, $data)->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
