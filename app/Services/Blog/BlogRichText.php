<?php

namespace App\Services\Blog;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

/**
 * Convierte el texto con formato básico (Markdown limitado) de los bloques en
 * HTML seguro. El HTML crudo se elimina y el resultado pasa por una lista
 * blanca de etiquetas/atributos; los enlaces sólo admiten http(s), mailto, tel,
 * rutas relativas del sitio y anclas.
 */
class BlogRichText
{
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'a', 'ul', 'ol', 'li', 'blockquote', 'code', 's', 'del'];

    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'img', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'video', 'audio', 'source', 'picture', 'template', 'noscript', 'link', 'meta'];

    public function toHtml(?string $markdown): string
    {
        $markdown = trim((string) $markdown);

        if ($markdown === '') {
            return '';
        }

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);

        return $this->sanitize($html);
    }

    public function inlineToHtml(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return '';
        }

        $html = Str::inlineMarkdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 5,
        ]);

        return $this->sanitize($html, ['p', 'ul', 'ol', 'li', 'blockquote']);
    }

    public function plainText(?string $markdown): string
    {
        $html = $this->toHtml($markdown);

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], [' ', ' ', ' '], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * @param  list<string>  $extraUnwrap  etiquetas permitidas que se desenvuelven en este contexto
     */
    public function sanitize(string $html, array $extraUnwrap = []): string
    {
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = null;
        foreach ($document->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'div') {
                $root = $child;
                break;
            }
        }

        if (! $root) {
            return '';
        }

        $this->cleanChildren($root, $extraUnwrap);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private function cleanChildren(DOMNode $node, array $extraUnwrap): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }

            if (! $child instanceof DOMElement) {
                $node->removeChild($child);

                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);

                continue;
            }

            $this->cleanChildren($child, $extraUnwrap);

            if (! in_array($tag, self::ALLOWED_TAGS, true) || in_array($tag, $extraUnwrap, true)) {
                $this->unwrap($child);

                continue;
            }

            $href = $tag === 'a' ? trim((string) $child->getAttribute('href')) : null;

            while ($child->attributes->length > 0) {
                $child->removeAttribute($child->attributes->item(0)->nodeName);
            }

            if ($tag === 'a') {
                $safe = $this->safeHref($href);

                if ($safe === null) {
                    $this->unwrap($child);

                    continue;
                }

                $child->setAttribute('href', $safe);

                if ($this->isExternal($safe)) {
                    $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    $child->setAttribute('target', '_blank');
                }
            }
        }
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if (! $parent) {
            return;
        }

        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    public function safeHref(?string $href): ?string
    {
        if ($href === null || $href === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $href)) {
            return null;
        }

        if (str_starts_with($href, '#')) {
            return $href;
        }

        if (str_starts_with($href, '/')) {
            return str_starts_with($href, '//') ? null : $href;
        }

        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));

        if (in_array($scheme, ['http', 'https'], true)) {
            return parse_url($href, PHP_URL_HOST) ? $href : null;
        }

        if (in_array($scheme, ['mailto', 'tel'], true)) {
            return $href;
        }

        return null;
    }

    private function isExternal(string $href): bool
    {
        if (! preg_match('#^https?://#i', $href)) {
            return false;
        }

        $host = strtolower((string) parse_url($href, PHP_URL_HOST));
        $internal = array_map('strtolower', BlogInternalHosts::all());

        return ! in_array($host, $internal, true);
    }
}
