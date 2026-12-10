{{-- Cloudflare Turnstile. wire:ignore keeps Livewire from redrawing the widget; the token goes into the form state. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div wire:ignore
        x-data="{ id: null }"
        x-init="
            const path = @js($getStatePath());
            const draw = () => { id = turnstile.render($refs.box, {
                sitekey: @js(config('services.turnstile.site_key')),
                callback: (token) => $wire.set(path, token, false),
                'expired-callback': () => $wire.set(path, null, false),
            }) };
            if (window.turnstile) { draw() } else {
                const s = document.createElement('script');
                s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
                s.onload = draw;
                document.head.appendChild(s);
            }
        "
        x-on:turnstile-reset.window="if (id !== null) turnstile.reset(id); $wire.set(@js($getStatePath()), null, false)">
        <div x-ref="box"></div>
    </div>
</x-dynamic-component>
