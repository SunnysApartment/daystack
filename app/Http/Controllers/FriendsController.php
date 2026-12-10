<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class FriendsController extends Controller
{
    /** The member's own entries and what they may read from the people they added, newest first. */
    public function __invoke(Request $request)
    {
        $me = $request->user();

        $posts = Post::openableBy($me)->live()
            ->where(fn ($q) => $q->whereIn('author_id', $me->friends()->select('users.id'))->orWhere('author_id', $me->id))
            ->with('author')->latest('published_at')->latest('id')
            ->paginate(config('daystack.page_size'))->withQueryString();

        return view('friends', ['posts' => $posts]);
    }
}
