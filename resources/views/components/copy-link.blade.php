@props(['url', 'label'])
{{-- A read-only field, so the link can be copied by hand where the clipboard is blocked. --}}
<div class="copy-link" x-data="{ copied: false }">
    <input type="text" readonly value="{{ $url }}" aria-label="{{ $label }}" x-ref="url" x-on:focus="$el.select()">
    <button type="button" class="button" x-on:click="navigator.clipboard.writeText($refs.url.value).then(() => copied = true, () => $refs.url.focus())"
        x-text="copied ? 'Copied' : 'Copy link'">Copy link</button>
</div>
