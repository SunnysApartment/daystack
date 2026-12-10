<div class="prose max-w-none dark:prose-invert">
    {{-- Safe to print raw: Markdown::toHtml drops raw HTML and refuses unsafe link schemes. This is the only unescaped output in the admin area. --}}
    {!! \App\Support\Markdown::toHtml((string) $getRecord()->body_md) !!}
</div>
