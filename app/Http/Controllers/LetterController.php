<?php

namespace App\Http\Controllers;

use App\Models\Letter;
use App\Support\Outbox;

class LetterController extends Controller
{
    /** The writer's own copy. Sealed, someone else's and missing all look the same. */
    public function show(int $letter)
    {
        $letter = Letter::with('author')->where('author_id', auth()->id())->findOrFail($letter);
        abort_unless($letter->isOpen(), 404);

        return view('letters.show', ['letter' => $letter, 'link' => $letter->toSelf() ? null : Outbox::link('letter.open', $letter)]);
    }

    /** From the signed link in the email: no account needed. */
    public function open(int $letter)
    {
        $letter = Letter::with('author')->findOrFail($letter);
        abort_unless($letter->isOpen() && ! $letter->author->blocked_at, 404);

        return response()->view('letters.open', ['letter' => $letter])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
