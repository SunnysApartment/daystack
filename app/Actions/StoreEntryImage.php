<?php

namespace App\Actions;

use App\Models\Attachment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class StoreEntryImage
{
    public const MAX_UNLINKED = 20;

    public const UPLOADS_PER_HOUR = 30;

    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp']; // never SVG

    public const MAX_KB = 5120;

    /**
     * Stores the image on the default (private) disk and records it; the row joins the entry when the entry is saved. The file is
     * only ever served by the media route, which checks who may see it.
     */
    public function store(TemporaryUploadedFile $file, User $owner): Attachment
    {
        Validator::make(['picture' => $file], [
            'picture' => ['required', 'file', 'mimetypes:'.implode(',', self::IMAGE_TYPES), 'max:'.self::MAX_KB],
        ])->validate();

        // Replaying the exposed upload method would otherwise store a 5 MB copy each time.
        $limit = fn (string $message) => throw ValidationException::withMessages(['picture' => $message]);
        $key = 'post-upload:'.$owner->id;
        if (Attachment::where('owner_id', $owner->id)->whereNull('post_id')->where('created_at', '>', now()->subDay())->count() >= self::MAX_UNLINKED) {
            $limit('Too many unused uploads. Save your entry, or try again tomorrow.');
        }
        if (RateLimiter::tooManyAttempts($key, self::UPLOADS_PER_HOUR)) {
            $limit('You are uploading too fast. Try again later.');
        }
        RateLimiter::hit($key, 3600);

        $path = $file->store('media/'.$owner->id); // the default disk: local files here, Cloudflare R2 online

        return tap((new Attachment)->forceFill([
            'owner_id' => $owner->id,
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
        ]))->save();
    }

    /** Attaches the writer's loose uploads that the saved body actually uses, found by their /media/{id} address. */
    public function link(Post $post): void
    {
        preg_match_all('~/media/(\d{1,18})(?!\d)~', (string) $post->body_md, $m);

        Attachment::where('owner_id', $post->author_id)->whereNull('post_id')->whereIn('id', $m[1])->update(['post_id' => $post->id]);
    }
}
