<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class LandingHtml
{
    public static function render(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $container = $document->getElementsByTagName('div')->item(0);

            return $container ? self::children($container) : '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function children(DOMNode $node): string
    {
        $result = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $result .= htmlspecialchars($child->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                $allowed = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'b', 'i', 'u', 'strong', 'em', 'br', 'ul', 'ol', 'li', 'blockquote', 'code', 'pre', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'svg', 'math'], true)) {
                    continue;
                }
                $content = self::children($child);
                if ($tag === 'a' || $tag === 'img') {
                    $attribute = $tag === 'a' ? 'href' : 'src';
                    $url = trim($child->getAttribute($attribute));
                    if ($tag === 'img' && str_starts_with($url, '/storage/landing/editor/')) {
                        $url = '/media/'.substr($url, strlen('/storage/'));
                    }
                    if (preg_match('~^(?:https?://|/(?!/)|\#)~i', $url) && ! preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
                        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        $alt = htmlspecialchars($child->getAttribute('alt'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        $result .= $tag === 'img' ? '<img src="'.$safeUrl.'" alt="'.$alt.'">' : '<a href="'.$safeUrl.'">'.$content.'</a>';
                    } else {
                        $result .= $content;
                    }
                } else {
                    $result .= in_array($tag, $allowed, true) ? '<'.$tag.'>'.$content.($tag === 'br' ? '' : '</'.$tag.'>') : $content;
                }
            }
        }

        return $result;
    }
}
