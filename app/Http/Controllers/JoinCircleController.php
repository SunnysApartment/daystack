<?php

namespace App\Http\Controllers;

use App\Models\CircleInvite;
use Illuminate\Http\Request;

class JoinCircleController extends Controller
{
    public function show(Request $request, string $token)
    {
        $invite = CircleInvite::forToken($token)->with('circle', 'inviter')->firstOrFail();
        if (! $request->user()) {
            $request->session()->put('url.intended', $request->fullUrl()); // back here after signing in or up
        }

        return response()->view('shared.join', ['invite' => $invite, 'token' => $token])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function store(Request $request, string $token)
    {
        $invite = CircleInvite::forToken($token)->firstOrFail();

        return $invite->accept($request->user())
            ? redirect()->route('shared.show', $invite->circle_id)
            : back()->withErrors(['join' => 'This journal is already full.']);
    }
}
