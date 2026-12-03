<?php

namespace App\Http\Middleware;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve clean Markdown when an AI agent or HTTP client requests `Accept: text/markdown`
 * on a public HTML page, replacing Cloudflare's edge "Markdown for Agents" feature in-app.
 */
class NegotiateMarkdown
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() || $response->getStatusCode() !== 200) {
            return $response;
        }

        $accept = (string) $request->headers->get('Accept', '');
        if (! str_contains(strtolower($accept), 'text/markdown')) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (! str_contains($contentType, 'text/html')) {
            return $response;
        }

        $html = (string) $response->getContent();
        if ($html === '') {
            return $response;
        }

        $markdown = $this->htmlToMarkdown($html);
        $tokens = (int) max(1, ceil(strlen($markdown) / 4));

        $response->setContent($markdown);
        $response->headers->set('Content-Type', 'text/markdown; charset=utf-8');
        $response->headers->set('X-Markdown-Tokens', (string) $tokens);

        $vary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary', ''))));
        if (! in_array('Accept', $vary, true)) {
            $vary[] = 'Accept';
            $response->headers->set('Vary', implode(', ', $vary));
        }

        return $response;
    }

    private function htmlToMarkdown(string $html): string
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $title = '';
        $titleNodes = $dom->getElementsByTagName('title');
        if ($titleNodes->length > 0) {
            $title = trim(preg_replace('/\s+/', ' ', (string) $titleNodes->item(0)?->textContent));
        }

        $mainNodes = $dom->getElementsByTagName('main');
        $root = $mainNodes->length > 0
            ? $mainNodes->item(0)
            : ($dom->getElementsByTagName('body')->item(0) ?? $dom->documentElement);

        if (! $root instanceof DOMNode) {
            return trim(strip_tags($html))."\n";
        }

        $body = trim($this->renderChildren($root));
        $body = (string) preg_replace("/\n{3,}/", "\n\n", $body);

        if ($title !== '' && ! str_starts_with($body, '# ')) {
            $body = "# {$title}\n\n{$body}";
        }

        return trim($body)."\n";
    }

    private function renderChildren(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $this->renderNode($child);
        }

        return $out;
    }

    private function renderNode(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return (string) preg_replace('/\s+/', ' ', $node->nodeValue ?? '');
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if (in_array($tag, ['script', 'style', 'svg', 'noscript', 'template', 'iframe'], true)) {
            return '';
        }

        return match ($tag) {
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => "\n\n".str_repeat('#', (int) $tag[1]).' '.trim($this->renderChildren($node))."\n\n",
            'p' => "\n\n".trim($this->renderChildren($node))."\n\n",
            'br' => "  \n",
            'hr' => "\n\n---\n\n",
            'strong', 'b' => '**'.trim($this->renderChildren($node)).'**',
            'em', 'i' => '*'.trim($this->renderChildren($node)).'*',
            'code' => $node->parentNode instanceof DOMElement && strtolower($node->parentNode->tagName) === 'pre'
                ? $node->textContent
                : '`'.trim($node->textContent).'`',
            'pre' => "\n\n```\n".trim($node->textContent)."\n```\n\n",
            'blockquote' => "\n\n> ".str_replace("\n", "\n> ", trim($this->renderChildren($node)))."\n\n",
            'a' => $this->renderLink($node),
            'ul', 'ol' => "\n\n".trim($this->renderList($node, $tag === 'ol'))."\n\n",
            'table' => "\n\n".$this->renderTable($node)."\n\n",
            'section', 'article', 'div', 'header', 'dl', 'dt', 'dd' => "\n".trim($this->renderChildren($node))."\n",
            default => $this->renderChildren($node),
        };
    }

    private function renderLink(DOMElement $node): string
    {
        $label = trim($this->renderChildren($node));
        $href = trim($node->getAttribute('href'));
        if ($href === '' || $label === '') {
            return $label;
        }

        return "[{$label}]({$href})";
    }

    private function renderList(DOMElement $node, bool $ordered): string
    {
        $lines = [];
        $i = 1;
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'li') {
                $prefix = $ordered ? "{$i}. " : '- ';
                $lines[] = $prefix.trim(preg_replace('/\s+/', ' ', $this->renderChildren($child)));
                $i++;
            }
        }

        return implode("\n", $lines);
    }

    private function renderTable(DOMElement $table): string
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['th', 'td'], true)) {
                    $cells[] = str_replace('|', '\\|', trim(preg_replace('/\s+/', ' ', $this->renderChildren($cell))));
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            return '';
        }

        $header = $rows[0];
        $lines = [
            '| '.implode(' | ', $header).' |',
            '| '.implode(' | ', array_fill(0, count($header), '---')).' |',
        ];
        foreach (array_slice($rows, 1) as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        return implode("\n", $lines);
    }
}
