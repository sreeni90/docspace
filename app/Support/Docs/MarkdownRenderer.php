<?php

namespace App\Support\Docs;

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\RawMarkupContainerInterface;
use League\CommonMark\Node\StringContainerHelper;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The only way Markdown becomes HTML, used for previews and publication alike.
 *
 * 1. CommonMark escapes raw HTML and drops unsafe link schemes.
 * 2. Headings get unique, stable anchors from the parsed tree; # becomes h2,
 *    so the article title stays the page's only h1.
 * 3. The HTML is sanitized again with an element and attribute allowlist.
 */
class MarkdownRenderer
{
    public const MAX_LENGTH = 200_000;

    private ?MarkdownConverter $converter = null;

    private ?HtmlSanitizer $sanitizer = null;

    /** @var list<array{level: int, id: string, text: string}> */
    private array $toc = [];

    public function render(string $markdown): RenderedMarkdown
    {
        $this->toc = [];
        $markdown = Str::limit(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $markdown), self::MAX_LENGTH, '');

        $html = (string) $this->converter()->convert($markdown);
        $html = $this->sanitizer()->sanitize($html);

        return new RenderedMarkdown($html, $this->toc, self::plainText($html));
    }

    /** Text for search and snippets: visible words only, whitespace collapsed. */
    public static function plainText(string $html): string
    {
        $html = preg_replace('#<a [^>]*class="heading-anchor"[^>]*>.*?</a>#s', '', $html) ?? $html;
        $text = html_entity_decode(strip_tags(str_replace(['<', '>'], [' <', '> '], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function converter(): MarkdownConverter
    {
        if ($this->converter) {
            return $this->converter;
        }

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'max_delimiters_per_line' => 200,
            'renderer' => ['soft_break' => "\n"],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new AutolinkExtension);
        $environment->addEventListener(DocumentParsedEvent::class, fn (DocumentParsedEvent $event) => $this->anchorHeadings($event));

        return $this->converter = new MarkdownConverter($environment);
    }

    private function anchorHeadings(DocumentParsedEvent $event): void
    {
        $used = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if (! $node instanceof Heading) {
                continue;
            }

            if ($node->getLevel() === 1) {
                $node->setLevel(2);
            }

            $text = trim(StringContainerHelper::getChildText($node, [RawMarkupContainerInterface::class]));
            $id = $this->uniqueId(Str::slug(Str::limit($text, 60, '')) ?: 'section', $used);
            $node->data->set('attributes/id', $id);

            $anchor = new Link('#'.$id);
            $anchor->data->set('attributes/class', 'heading-anchor');
            $anchor->data->set('attributes/aria-label', 'Link to this section');
            $anchor->appendChild(new Text('#'));
            $node->appendChild(new Text(' '));
            $node->appendChild($anchor);

            if (in_array($node->getLevel(), [2, 3], true)) {
                $this->toc[] = ['level' => $node->getLevel(), 'id' => $id, 'text' => Str::limit($text, 120)];
            }
        }
    }

    /** Repeated headings get -2, -3… and never collide with a heading that already uses that name. */
    private function uniqueId(string $base, array &$used): string
    {
        $id = $base;
        $n = 2;
        while (isset($used[$id])) {
            $id = $base.'-'.$n++;
        }
        $used[$id] = true;

        return $id;
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->forceAttribute('a', 'rel', 'nofollow noopener noreferrer')
            ->withMaxInputLength(self::MAX_LENGTH * 4);

        foreach (['p', 'br', 'hr', 'strong', 'em', 'del', 'blockquote', 'ul', 'li', 'pre', 'table', 'thead', 'tbody', 'tr'] as $element) {
            $config = $config->allowElement($element);
        }
        foreach (['h2', 'h3', 'h4', 'h5', 'h6'] as $element) {
            $config = $config->allowElement($element, ['id']);
        }

        return $this->sanitizer = new HtmlSanitizer($config
            ->allowElement('ol', ['start'])
            ->allowElement('code', ['class'])
            ->allowElement('th', ['align'])
            ->allowElement('td', ['align'])
            ->allowElement('a', ['href', 'title', 'class', 'aria-label'])
            ->allowElement('img', ['src', 'alt', 'title']));
    }
}
