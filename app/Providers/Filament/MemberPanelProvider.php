<?php

namespace App\Providers\Filament;

use App\Filament\Member\Pages\Auth\EditProfile;
use App\Filament\Member\Pages\Auth\Login;
use App\Filament\Member\Pages\Auth\Register;
use App\Filament\Member\Pages\Auth\RequestPasswordReset;
use App\Http\Middleware\EnsureNotBlocked;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class MemberPanelProvider extends PanelProvider
{
    // The blog's muted slate blue; Filament's own palette generator would boost the chroma to bright cyan. Shared with the admin panel.
    public const PRIMARY = [
        50 => '#f3f6f7',
        100 => '#e6ebee',
        200 => '#ced7dc',
        300 => '#acbdc6',
        400 => '#839ca9',
        500 => '#5a7b8c',
        600 => '#4f6c7b',
        700 => '#425a66',
        800 => '#344751',
        900 => '#28373f',
        950 => '#1b252a',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('member')
            ->path('dashboard')
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset(RequestPasswordReset::class)
            ->emailVerification(isRequired: (bool) config('daystack.require_verified_email'))
            ->profile(EditProfile::class)
            ->databaseNotifications()
            ->brandName('Daystack')
            ->brandLogo('/logo.svg') // relative: asset() runs before the request, so it would build http:// links behind Vercel
            ->darkModeBrandLogo('/logo-dark.svg')
            ->brandLogoHeight('2rem')
            ->favicon('/favicon.svg')
            ->colors(['primary' => self::PRIMARY])
            ->viteTheme('resources/css/filament/member/theme.css')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Vite::withEntryPoints(['resources/js/sounds.js'])->toHtml())
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.member.google-button'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::AUTH_REGISTER_FORM_AFTER, fn () => view('filament.member.google-button', ['timezone' => true]), scopes: Register::class)
            ->userMenuItems([
                Action::make('journal')->label('Back to my journal')->icon('heroicon-o-book-open')
                    ->url(fn () => route('profile', auth()->user()->username)),
                Action::make('sound')->label('Sounds off')->icon('heroicon-o-speaker-wave')->url('#')->extraAttributes(['data-sound-toggle' => true]),
            ])
            ->discoverResources(in: app_path('Filament/Member/Resources'), for: 'App\Filament\Member\Resources')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureNotBlocked::class,
            ], isPersistent: true);
    }
}
