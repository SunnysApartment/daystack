<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Members land on their friends page; visitors get the welcome page with the newest Public entries. */
    public function __invoke(Request $request)
    {
        if ($request->user()) {
            return app(FriendsController::class)($request);
        }

        return view('welcome', [
            'posts' => Post::listable()->with('author')->latest('published_at')->latest('id')->limit(10)->get(),
        ]);
    }
}
