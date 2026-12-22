<?php

namespace Tests\Unit;

use App\Support\Docs\SearchQuery;
use PHPUnit\Framework\TestCase;

class SearchQueryTest extends TestCase
{
    public function test_like_wildcards_are_escaped(): void
    {
        $this->assertSame('%50!% off!_now!!%', SearchQuery::like('50% off_now!'));
    }

    public function test_queries_are_trimmed_collapsed_and_limited(): void
    {
        $this->assertSame('install php', SearchQuery::normalize("  install \n\t php "));
        $this->assertSame(100, mb_strlen(SearchQuery::normalize(str_repeat('é', 300))));
    }

    public function test_personal_details_are_masked_before_review(): void
    {
        $this->assertSame('reset password for [email]', SearchQuery::sanitizeForReview('Reset password for Jane.Doe@example.com'));
        $this->assertSame('order [number] refund', SearchQuery::sanitizeForReview('order 4412-9981 refund'));
        $this->assertSame('call [number]', SearchQuery::sanitizeForReview('call +1 (555) 010-2233'));
        $this->assertSame('key [token]', SearchQuery::sanitizeForReview('key sk_live_ab12cd34ef56gh78'));
        $this->assertSame('see [link]', SearchQuery::sanitizeForReview('see https://example.com/a?b=c'));
        $this->assertSame('install on php 8', SearchQuery::sanitizeForReview('Install on PHP 8'));
    }

    public function test_snippets_center_on_the_match(): void
    {
        $text = str_repeat('alpha ', 50).'needle '.str_repeat('omega ', 50);
        $snippet = SearchQuery::snippet($text, 'needle', 60);

        $this->assertStringContainsString('needle', $snippet);
        $this->assertStringStartsWith('…', $snippet);
        $this->assertStringEndsWith('…', $snippet);
    }
}
