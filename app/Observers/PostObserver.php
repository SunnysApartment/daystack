<?php

namespace App\Observers;

use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\PostRevision;
use App\Support\Markdown;

class PostObserver
{
    public function saving(Post $post): void
    {
        if ($post->isDirty('body_md') || ! $post->exists) {
            $body = (string) $post->body_md;
            // Raw HTML is already dropped; a space after each block end keeps "Title" and "Body" apart.
            $html = preg_replace('~(</(?:h[1-6]|p|li|blockquote|pre|td|th)>|<br\s*/?>)~i', '$1 ', Markdown::toHtml($body));
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES);
            $post->excerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 280);
            $post->reading_minutes = max(1, (int) ceil(count(preg_split('/\s+/u', trim($body), -1, PREG_SPLIT_NO_EMPTY)) / 220));
        }
    }

    public function updating(Post $post): void
    {
        if ($post->getOriginal('status') !== PostStatus::Published || ! $post->isDirty(['title', 'body_md'])) {
            return;
        }
        PostRevision::create([
            'post_id' => $post->id,
            'editor_id' => auth()->id(),
            'title' => $post->getOriginal('title'),
            'body_md' => (string) $post->getOriginal('body_md'),
        ]);
        $post->edited_at = now();
    }
}
