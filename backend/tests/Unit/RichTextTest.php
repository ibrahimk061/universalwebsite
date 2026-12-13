<?php

namespace Tests\Unit;

use App\Support\Html\RichText;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    public function test_scripts_event_handlers_and_unsafe_links_are_removed(): void
    {
        $html = RichText::clean('<p onclick="x()">Hi <a href="javascript:alert(1)">bad</a></p><script>alert(1)</script><iframe src="https://e.com"></iframe><img src="x" onerror="y">');

        $this->assertSame('<p>Hi <a rel="noopener">bad</a></p>', $html);
    }

    public function test_allowed_structure_is_kept_and_links_get_noopener(): void
    {
        $html = RichText::clean('<h2>Size guide</h2><ul><li><strong>0–3M</strong></li></ul><table><tbody><tr><td>A</td></tr></tbody></table><p><a href="/baby/clothing/">Clothing</a> <a href="https://example.com/x">x</a></p>');

        $this->assertStringContainsString('<h2>Size guide</h2>', $html);
        $this->assertStringContainsString('<table><tbody><tr><td>A</td></tr></tbody></table>', $html);
        $this->assertStringContainsString('<a href="/baby/clothing/" rel="noopener">Clothing</a>', $html);
        $this->assertStringContainsString('<a href="https://example.com/x" rel="noopener">x</a>', $html);
    }

    public function test_h1_is_demoted_because_the_page_name_is_the_only_h1(): void
    {
        $this->assertSame('<h2>Title</h2>', RichText::clean('<h1 class="x">Title</h1>'));
    }

    public function test_plain_http_links_and_inline_styles_are_dropped(): void
    {
        $this->assertSame('<p>t <a rel="noopener">x</a></p>', RichText::clean('<p style="color:red">t <a href="http://example.com">x</a></p>'));
    }

    public function test_empty_editor_output_becomes_null(): void
    {
        $this->assertNull(RichText::clean('<p></p><p>&nbsp;</p>'));
        $this->assertNull(RichText::clean(null));
    }
}
