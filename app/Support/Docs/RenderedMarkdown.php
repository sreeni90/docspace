<?php

namespace App\Support\Docs;

/** One render of a revision: the page body, its table of contents and its search text agree. */
final class RenderedMarkdown
{
    /**
     * @param  list<array{level: int, id: string, text: string}>  $toc
     */
    public function __construct(
        public readonly string $html,
        public readonly array $toc,
        public readonly string $text,
    ) {}
}
