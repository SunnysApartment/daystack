@if (! empty($timezone))
    {{-- The browser knows the member's zone; the server validates it and falls back to UTC. --}}
    <div x-data x-init="$wire.set('data.timezone', Intl.DateTimeFormat().resolvedOptions().timeZone, false)"></div>
@endif
@if (config('services.google.client_id'))
    <p style="text-align:center;margin-top:1rem">
        <a class="daystack-google" href="{{ route('auth.google.redirect') }}">Continue with Google</a>
    </p>
@endif
