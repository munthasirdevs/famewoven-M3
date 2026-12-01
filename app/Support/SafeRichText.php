<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use League\CommonMark\CommonMarkConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class SafeRichText
{
    public const SOURCE_LIMIT = 8000;

    public function render(string $markdown): HtmlString
    {
        $converter = new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'max_delimiters_per_line' => 200,
        ]);

        $allowed = (new HtmlSanitizerConfig)->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowElement('a', ['href', 'title'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowElement('ol', ['start'])
            ->withMaxInputLength(60000);

        foreach (['p', 'br', 'em', 'strong', 'ul', 'li', 'blockquote', 'pre', 'code'] as $element) {
            $allowed = $allowed->allowElement($element);
        }

        $source = mb_substr($markdown, 0, self::SOURCE_LIMIT, 'UTF-8');
        $html = $converter->convert($source)->getContent();

        return new HtmlString((new HtmlSanitizer($allowed))->sanitize($html));
    }
}
