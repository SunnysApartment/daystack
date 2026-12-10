<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function __invoke(Request $request, string $username, string $slug)
    {
        // Missing and hidden posts throw the same ModelNotFoundException, which renders as a real 404.
        $me = $request->user();
        $post = Post::findByLink($username, $slug, $me)->load('author');

        return view('post', [
            'post' => $post,
            // Only live Public entries belong in search engines.
            'noindex' => $post->visibility !== Visibility::Public || $post->status !== PostStatus::Published,
        ]);
    }
}
