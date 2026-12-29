<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

final class CmsSanitizer
{
    private const ALLOWED_TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'blockquote',
        'ul',
        'ol',
        'li',
        'h2',
        'h3',
        'h4',
        'code',
        'pre',
        'a',
        'span',
    ];

    private const ALLOWED_LINK_ATTRS = ['href', 'target', 'rel'];

    public static function sanitizeHtml(?string $html): string
    {
        if ($html === null) {
            return '';
        }

        $cleanInput = mb_scrub($html, 'UTF-8');
        if (trim($cleanInput) === '') {
            return '';
        }

        $encoded = mb_encode_numericentity(
            $cleanInput,
            [0x80, 0x10FFFF, 0, ~0],
            'UTF-8'
        );

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        $loaded = $doc->loadHTML(
            '<div id="cms-root">'.$encoded.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return nl2br(e(strip_tags($cleanInput)), false);
        }

        $root = $doc->getElementById('cms-root');
        if (! $root instanceof DOMElement) {
            return nl2br(e(strip_tags($cleanInput)), false);
        }

        self::sanitizeNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * @param  array<string, mixed>  $cell
     */
    public static function renderTableCellHtml(array $cell): string
    {
        foreach (['content', 'html'] as $key) {
            $raw = trim((string) ($cell[$key] ?? ''));
            if ($raw !== '') {
                $sanitized = self::sanitizeHtml($raw);
                if ($sanitized !== '') {
                    return $sanitized;
                }
            }
        }

        $value = trim((string) ($cell['value'] ?? ''));
        if ($value === '') {
            return '';
        }

        return nl2br(e($value), false);
    }

    public static function sanitizeUrl(?string $url): string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1 || str_starts_with($trimmed, '//')) {
            return '#';
        }

        if (str_starts_with($trimmed, '/')) {
            return $trimmed;
        }

        $parts = parse_url($trimmed);
        if ($parts === false || empty($parts['scheme'])) {
            return '#';
        }

        $scheme = strtolower((string) $parts['scheme']);
        $allowed = array_map(
            'strtolower',
            (array) config('cms.allowed_link_schemes', ['http', 'https'])
        );

        return in_array($scheme, $allowed, true) ? $trimmed : '#';
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        $children = iterator_to_array($node->childNodes);

        foreach ($children as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $fragment = $node->ownerDocument?->createDocumentFragment();
                if ($fragment !== null) {
                    while ($child->firstChild !== null) {
                        $fragment->appendChild($child->firstChild);
                    }
                    $node->replaceChild($fragment, $child);
                }

                continue;
            }

            $attrs = $child->attributes ? iterator_to_array($child->attributes) : [];
            foreach ($attrs as $attr) {
                $name = strtolower($attr->name);

                if ($tag === 'a' && $name === 'href') {
                    $safeHref = self::sanitizeUrl($attr->value);
                    if ($safeHref === '#') {
                        $child->removeAttribute($attr->name);
                    } else {
                        $child->setAttribute('href', $safeHref);
                        $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    }

                    continue;
                }

                if ($tag === 'a' && $name === 'target') {
                    $href = (string) $child->getAttribute('href');
                    if ($attr->value === '_blank' && preg_match('#^https?://#i', $href) === 1) {
                        $child->setAttribute('target', '_blank');
                    } else {
                        $child->removeAttribute($attr->name);
                    }

                    continue;
                }

                if (! ($tag === 'a' && in_array($name, self::ALLOWED_LINK_ATTRS, true))) {
                    $child->removeAttribute($attr->name);
                }
            }

            self::sanitizeNode($child);
        }
    }
}
