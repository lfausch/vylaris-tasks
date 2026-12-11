<?php
declare(strict_types=1);

namespace VT\Core;

/** Whitelist-Sanitizer für Rich-Text (XSS-Schutz). */
final class Html
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'blockquote', 'code', 'pre', 'a', 'hr', 'span', 'div'];

    public static function clean(?string $html): string
    {
        $html = trim((string)$html);
        if ($html === '') return '';
        if (mb_strlen($html) > 200000) $html = mb_substr($html, 0, 200000);
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) return e(strip_tags($html));
        self::walk($body);
        $out = '';
        foreach ($body->childNodes as $c) $out .= $dom->saveHTML($c);
        return trim($out);
    }

    private static function walk(\DOMNode $node): void
    {
        $remove = [];
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'link', 'meta'], true)) {
                    $remove[] = $child;
                    continue;
                }
                if (!in_array($tag, self::TAGS, true)) {
                    // unbekanntes Tag: Inhalt behalten, Tag entfernen
                    self::walk($child);
                    while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                    $remove[] = $child;
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $n = strtolower($attr->name);
                    $keep = false;
                    if ($tag === 'a' && $n === 'href') {
                        $v = trim($attr->value);
                        $keep = (bool)preg_match('#^(https?://|mailto:|/|\#)#i', $v);
                    } elseif ($n === 'data-task' && preg_match('/^\d+$/', $attr->value)) {
                        $keep = true;
                    } elseif ($n === 'data-mention' && preg_match('/^\d+$/', $attr->value)) {
                        $keep = true;
                    } elseif ($n === 'class' && preg_match('/^(mention|task-link)$/', $attr->value)) {
                        $keep = true;
                    }
                    if (!$keep) $child->removeAttribute($attr->name);
                }
                if ($tag === 'a') {
                    $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    $child->setAttribute('target', '_blank');
                }
                self::walk($child);
            } elseif ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $remove[] = $child;
            }
        }
        foreach ($remove as $r) if ($r->parentNode) $r->parentNode->removeChild($r);
    }

    public static function text(?string $html, int $max = 300): string
    {
        $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], ' ', (string)$html)), ENT_QUOTES, 'UTF-8')) ?? '');
        return mb_strlen($t) > $max ? mb_substr($t, 0, $max - 1) . '…' : $t;
    }
}
