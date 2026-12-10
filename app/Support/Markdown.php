<?php

namespace App\Support;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Tempest\Highlight\Highlighter;
use Tempest\Highlight\Language;
use Throwable;

class Markdown implements NodeRendererInterface
{
    /** Safe HTML for user-written Markdown: raw HTML is dropped, unsafe link schemes are refused. */
    public static function toHtml(string $md): string
    {
        static $converter;

        $converter ??= new MarkdownConverter(tap(new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 30, // hostile deeply nested input
            'max_delimiters_per_line' => 200,
        ]), function (Environment $env) {
            $env->addExtension(new CommonMarkCoreExtension);
            $env->addExtension(new GithubFlavoredMarkdownExtension); // tables, task lists, strikethrough, autolinks
            $env->addRenderer(FencedCode::class, new self, 10); // fenced code only: inline code stays plain
        }));

        return (string) $converter->convert(mb_scrub($md, 'UTF-8'));
    }

    private static function highlighter(): Highlighter
    {
        static $built;
        if (! $built) {
            $h = new Highlighter;
            // Tempest's {: :} {+ +} {~ ~} markers in user text can add classes and spans and even throw: no injections.
            $languages = (fn () => $this->languages)->call($h); // private list; wrap each without its injections
            foreach ($languages as $language) {
                $h->addLanguage(self::bare($language));
            }
            $built = $h; // only a fully wrapped highlighter is kept
        }

        return $built;
    }

    private static function bare(Language $inner): Language
    {
        return new class($inner) implements Language
        {
            public function __construct(private Language $inner) {}

            public function getName(): string
            {
                return $this->inner->getName();
            }

            public function getAliases(): array
            {
                return $this->inner->getAliases();
            }

            public function getInjections(): array
            {
                return [];
            }

            public function getPatterns(): array
            {
                return $this->inner->getPatterns();
            }
        };
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer)
    {
        /** @var FencedCode $node */
        $code = $node->getLiteral();
        $lang = preg_match('/^\w+/', $node->getInfoWords()[0] ?? '', $m) ? strtolower($m[0]) : '';
        $plain = '<pre><code>'.e($code).'</code></pre>';

        // Only registered languages are highlighted; tempest treats any other name as text with injections on.
        $highlighter = self::highlighter();
        if (! in_array($lang, $highlighter->getSupportedLanguageNames(), true)) {
            return $plain;
        }

        try {
            return '<pre data-lang="'.e($lang).'" class="notranslate">'.$highlighter->parse($code, $lang).'</pre>';
        } catch (Throwable $e) {
            report($e);

            return $plain;
        }
    }
}
