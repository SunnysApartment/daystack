<?php

namespace App\Models;

use App\Enums\Visibility;
use App\Observers\UserObserver;
use Database\Factories\UserFactory;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

// is_admin, blocked_at, ask_enabled_at and google_id are deliberately not fillable.
#[Fillable(['name', 'username', 'email', 'password', 'bio', 'avatar_path', 'links', 'default_visibility', 'timezone'])]
#[Hidden(['password', 'remember_token'])]
#[ObservedBy(UserObserver::class)]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['bio' => ''];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $user->username = strtolower((string) $user->username);
            $user->email = strtolower((string) $user->email);
            if (! preg_match('/^[a-z0-9_]{3,30}$/', $user->username)) {
                throw ValidationException::withMessages(['username' => 'Use 3-30 lowercase letters, numbers or underscores.']);
            }
            if (count($user->links ?? []) > 5) {
                throw ValidationException::withMessages(['links' => 'At most 5 links.']);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'links' => 'array',
            'default_visibility' => Visibility::class,
            'is_admin' => 'boolean',
            'blocked_at' => 'datetime',
            'ask_enabled_at' => 'datetime',
        ];
    }

    /** Filament's verification mail (Laravel's default one needs a route this app does not have). */
    public function sendEmailVerificationNotification(): void
    {
        $notification = app(VerifyEmail::class);
        $notification->url = Filament::getVerifyEmailUrl($this);
        $this->notify($notification);
    }

    /** A blocked account cannot sign in to any panel; the admin panel also needs is_admin. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->blocked_at === null && ($panel->getId() !== 'admin' || $this->is_admin);
    }

    /** The avatar's address; the version changes with the file so browsers drop a cached old one. */
    public function avatarUrl(): string
    {
        return route('avatar', ['user' => $this->id, 'v' => substr(md5((string) $this->avatar_path), 0, 8)]);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'author_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** The people this member added; they may read this member's Friends entries. */
    public function friends(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id')->using(Follow::class)->withTimestamps();
    }

    /** The people who added this member; this member may read their Friends entries. */
    public function friendedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id')->using(Follow::class)->withTimestamps();
    }
}
