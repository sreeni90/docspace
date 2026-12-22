<?php

namespace Tests\Unit;

use App\Support\Docs\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

class MarkdownRendererTest extends TestCase
{
    private function render(string $markdown)
    {
        return (new MarkdownRenderer)->render($markdown);
    }

    /** A05-T02: no executable content from the author survives rendering. */
    public function test_raw_html_and_unsafe_urls_are_neutralized(): void
    {
        $html = $this->render(implode("\n\n", [
            '<script>alert(1)</script>',
            '<img src=x onerror=alert(2)>',
            '<div onclick="alert(3)">click</div>',
            '[a](javascript:alert(4)) [b](JaVaScRiPt:alert(5)) [c](vbscript:x) [d](data:text/html;base64,PHNjcmlwdD4=)',
            '![e](javascript:alert(6)) ![f](data:image/svg+xml;base64,PHN2Zz4=)',
            '<iframe src="https://evil.example"></iframe>',
            '[ok](https://example.com/docs) [mail](mailto:help@example.com) [rel](/help/acme/a/other)',
        ]))->html;

        $this->assertDoesNotMatchRegularExpression('/<(script|iframe|div|object|embed|style)\b/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
        $this->assertStringNotContainsStringIgnoringCase('vbscript:', $html);
        $this->assertStringNotContainsString('data:', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html, 'Raw HTML is shown as text.');
        $this->assertStringContainsString('href="https://example.com/docs"', $html);
        $this->assertStringContainsString('href="mailto:help&#64;example.com"', $html);
        $this->assertStringContainsString('href="/help/acme/a/other"', $html);
        $this->assertStringContainsString('rel="nofollow noopener noreferrer"', $html);
    }

    /** A05-T03: repeated headings get distinct, stable anchors. */
    public function test_repeated_headings_get_distinct_anchors(): void
    {
        $markdown = "## Setup\n\none\n\n## Setup\n\ntwo\n\n### Setup\n\n## Setup 2\n";
        $first = $this->render($markdown);
        $second = $this->render($markdown);

        $ids = array_column($first->toc, 'id');
        $this->assertSame(['setup', 'setup-2', 'setup-3', 'setup-2-2'], $ids);
        $this->assertSame(count($ids), count(array_unique($ids)));
        foreach ($ids as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $first->html);
            $this->assertStringContainsString('href="#'.$id.'"', $first->html);
        }
        $this->assertSame($first->html, $second->html, 'Anchors are stable across renders.');
    }

    public function test_the_table_of_contents_lists_h2_and_h3_and_h1_becomes_h2(): void
    {
        $out = $this->render("# Install\n\n### Requirements\n\n#### Deep\n\n## <b>Upgrade</b> *now*\n");

        $this->assertStringNotContainsString('<h1', $out->html);
        $this->assertSame([
            ['level' => 2, 'id' => 'install', 'text' => 'Install'],
            ['level' => 3, 'id' => 'requirements', 'text' => 'Requirements'],
            ['level' => 2, 'id' => 'upgrade-now', 'text' => 'Upgrade now'],
        ], $out->toc);
    }

    public function test_plain_text_drops_markup_and_heading_anchors(): void
    {
        $out = $this->render("## Requirements\n\nPHP **8.3** or later.\n\n```\nphp -v\n```");

        $this->assertSame('Requirements PHP 8.3 or later. php -v', $out->text);
    }

    public function test_tables_and_code_blocks_render(): void
    {
        $html = $this->render("| Host | PHP |\n|:-|-:|\n| Shared | 8.3 |\n\n```php\necho 1;\n```")->html;

        $this->assertStringContainsString('<th align="left">Host</th>', $html);
        $this->assertStringContainsString('<code class="language-php">', $html);
    }
}
