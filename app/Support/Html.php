<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list HTML sanitiser for content written by staff (pages, journal posts, product descriptions).
 * No dependency: it parses with DOM, keeps only known-safe tags/attributes/URL schemes and drops everything else
 * (scripts, styles, iframes, forms, event handlers, javascript: links, inline styles).
 */
class Html
{
    /** tag => allowed attributes */
    protected const ALLOWED = [
        'p' => ['class'], 'br' => [], 'hr' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'small' => [],
        'sub' => [], 'sup' => [], 'span' => ['class'], 'div' => ['class'], 'blockquote' => ['class'], 'pre' => [], 'code' => [],
        'h2' => ['class'], 'h3' => ['class'], 'h4' => ['class'], 'h5' => ['class'], 'ul' => ['class'], 'ol' => ['class'], 'li' => [],
        'a' => ['href', 'title', 'target', 'rel', 'class'], 'img' => ['src', 'alt', 'title', 'width', 'height', 'loading', 'class'],
        'figure' => ['class'], 'figcaption' => [], 'table' => ['class'], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];

    /** Removed together with everything inside them. */
    protected const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'svg', 'math', 'noscript', 'template', 'applet', 'frame', 'frameset', 'audio', 'video', 'source'];

    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') return '';

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="zaari-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('zaari-root');
        if (! $root) return e(strip_tags($html));
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) $out .= $doc->saveHTML($child);

        return $out;
    }

    protected static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $node->removeChild($child);
                continue;
            }
            if (! $child instanceof DOMElement) continue;

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }
            self::walk($child);
            if (! isset(self::ALLOWED[$tag])) {
                // unknown wrapper: keep its (already cleaned) children, drop the tag
                while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                $node->removeChild($child);
                continue;
            }
            self::attributes($child, $tag);
        }
    }

    protected static function attributes(DOMElement $el, string $tag): void
    {
        $allowed = self::ALLOWED[$tag];
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            if (! in_array($name, $allowed, true)) { $el->removeAttribute($attr->name); continue; }
            if (in_array($name, ['href', 'src'], true) && ! self::safeUrl($attr->value, $name === 'src')) $el->removeAttribute($attr->name);
        }
        if ($tag === 'a' && strtolower($el->getAttribute('target')) === '_blank') $el->setAttribute('rel', 'noopener noreferrer');
        if ($tag === 'a' && ! $el->hasAttribute('href') && ! $el->childNodes->length) $el->parentNode?->removeChild($el);
    }

    protected static function safeUrl(string $url, bool $image): bool
    {
        $url = trim(preg_replace('/[\x00-\x20]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5)) ?? '');
        if ($url === '') return false;
        if (str_starts_with($url, '//')) return false;
        if (preg_match('#^(/|\#|\?)#', $url)) return true;
        if (! preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $m)) return true; // relative path
        $scheme = strtolower($m[1]);

        return $image ? in_array($scheme, ['http', 'https'], true) : in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}
