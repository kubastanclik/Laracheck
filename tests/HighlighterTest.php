<?php

namespace Phpguard\Laracheck\Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;
use Phpguard\Laracheck\Support\Highlighter;

class HighlighterTest extends BaseTestCase
{
    public function test_php_lines_keep_their_numbers_and_get_token_classes(): void
    {
        $lines = Highlighter::php([41 => '    $total = $order->sum(\'price\') * 2; // net', 42 => '    throw new RuntimeException("Order failed");']);

        $this->assertSame([41, 42], array_keys($lines));
        $this->assertStringContainsString('<span class="tok-var">$total</span>', $lines[41]);
        $this->assertStringContainsString('<span class="tok-str">&#039;price&#039;</span>', $lines[41]);
        $this->assertStringContainsString('<span class="tok-num">2</span>', $lines[41]);
        $this->assertStringContainsString('<span class="tok-cmt">// net</span>', $lines[41]);
        $this->assertStringContainsString('<span class="tok-kw">throw</span>', $lines[42]);
        $this->assertStringContainsString('<span class="tok-cls">RuntimeException</span>', $lines[42]);
    }

    public function test_php_output_is_escaped(): void
    {
        $lines = Highlighter::php([1 => 'echo "<script>alert(1)</script>";']);

        $this->assertStringNotContainsString('<script>', $lines[1]);
        $this->assertStringContainsString('&lt;script&gt;', $lines[1]);
    }

    public function test_multi_line_comments_are_closed_on_every_line(): void
    {
        $lines = Highlighter::php([10 => '/**', 11 => ' * Docs', 12 => ' */', 13 => 'function a() {}']);

        foreach ([10, 11, 12] as $n) {
            $this->assertStringStartsWith('<span class="tok-cmt">', $lines[$n]);
            $this->assertStringEndsWith('</span>', $lines[$n]);
        }
        $this->assertStringContainsString('<span class="tok-kw">function</span>', $lines[13]);
    }

    public function test_a_snippet_starting_inside_a_doc_block_is_still_highlighted(): void
    {
        $lines = Highlighter::php([5 => '     * @return void', 6 => '     */', 7 => '    public function handle() {}']);

        $this->assertStringContainsString('tok-cmt', $lines[5]);
        $this->assertStringContainsString('<span class="tok-kw">public</span>', $lines[7]);
    }

    public function test_sql(): void
    {
        $html = Highlighter::sql('select * from "users" where "email" = ? and id in (1, 2) limit 10');

        $this->assertStringContainsString('<span class="tok-kw">select</span>', $html);
        $this->assertStringContainsString('<span class="tok-kw">where</span>', $html);
        $this->assertStringContainsString('<span class="tok-id">&quot;users&quot;</span>', $html);
        $this->assertStringContainsString('<span class="tok-var">?</span>', $html);
        $this->assertStringContainsString('<span class="tok-num">10</span>', $html);
        $this->assertSame('select * from "users"', html_entity_decode(strip_tags(Highlighter::sql('select * from "users"'))));
    }
}
