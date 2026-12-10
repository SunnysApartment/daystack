<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    /** A picture goes to its owner, or to whoever may open the entry it belongs to. Anyone else gets the same 404 as a missing one. */
    public function __invoke(Attachment $attachment)
    {
        $viewer = auth()->user();
        $allowed = ($viewer && $viewer->id === $attachment->owner_id)
            || ($attachment->post_id && Post::query()->whereKey($attachment->post_id)->openableBy($viewer)->exists());
        abort_unless($allowed && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, null, [
            'Content-Type' => $attachment->mime_type,
            // Never kept by a shared cache, so a removed friend cannot fetch it from one later.
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
