<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class FriendButton extends Component
{
    #[Locked]
    public int $userId;

    public function toggle()
    {
        $me = auth()->user();
        if (! $me) {
            return redirect()->route('filament.member.auth.login');
        }
        if ($me->blocked_at) { // EnsureNotBlocked is in the web group, but refuse here too
            $this->dispatch('sound', name: 'error');

            return;
        }

        if (config('daystack.require_verified_email') && ! $me->email_verified_at) {
            $this->dispatch('sound', name: 'error');

            return;
        }

        $target = User::whereNull('blocked_at')->find($this->userId);
        if (! $target || $target->is($me)) { // nothing is saved: yourself or a blocked/missing account
            $this->dispatch('sound', name: 'error');

            return;
        }

        if ($me->friends()->whereKey($target->id)->exists()) {
            $me->friends()->detach($target->id);
            $this->dispatch('sound', name: 'click');
        } else {
            try {
                $me->friends()->attach($target->id);
            } catch (UniqueConstraintViolationException) {
                // a concurrent tap already added them: same end state
            }
            $this->dispatch('sound', name: 'like');
        }
    }

    public function render()
    {
        $me = auth()->user();

        return view('livewire.friend-button', [
            'friend' => $me && $me->friends()->whereKey($this->userId)->exists(),
            'self' => $me?->id === $this->userId,
        ]);
    }
}
