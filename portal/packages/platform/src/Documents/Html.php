<?php

namespace HighEpsilon\Platform\Documents;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Whitelist sanitiser for the shared editor representation: basic structure and inline emphasis only, no attributes. */
final class Html
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="root">'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('root');
        $output = '';
        foreach ($root ? iterator_to_array($root->childNodes) : [] as $child) {
            $output .= self::node($child);
        }

        return trim($output);
    }

    private static function node(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return htmlspecialchars($node->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (! $node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->tagName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template'], true)) {
            return '';
        }
        $inner = '';
        foreach (iterator_to_array($node->childNodes) as $child) {
            $inner .= self::node($child);
        }
        if ($tag === 'div') {
            return '<p>'.$inner.'</p>';
        }
        if (! in_array($tag, self::ALLOWED, true)) {
            return $inner;
        }
        $tag = ['b' => 'strong', 'i' => 'em'][$tag] ?? $tag;

        return $tag === 'br' ? '<br>' : "<$tag>$inner</$tag>";
    }

    /** Plain text with line breaks becomes paragraphs (used for dictated or typed plain input). */
    public static function fromText(string $text): string
    {
        return collect(preg_split("/\R{2,}/", trim($text)))->filter()->map(fn ($p) => '<p>'.nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8'), false).'</p>')->implode('');
    }
}
