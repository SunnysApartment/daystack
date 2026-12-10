<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Support\Facades\Gate;

class WriteController extends Controller
{
    public function create()
    {
        Gate::authorize('create', Post::class);

        return view('write', ['post' => null]);
    }

    public function edit(Post $post)
    {
        // Someone else's entry looks exactly like a missing one.
        abort_unless(auth()->user()->can('update', $post), 404);

        return view('write', ['post' => $post]);
    }
}
