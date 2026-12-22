<?php

namespace Tests\Unit;

use App\Filament\Support\SeoChecklist;
use PHPUnit\Framework\TestCase;

class SeoChecklistTest extends TestCase
{
    public function test_lists_all_fourteen_seo_checks_even_without_a_keyphrase(): void
    {
        $checks = SeoChecklist::analyse(['name' => 'Romper']);

        $this->assertCount(14, $checks);
        $this->assertSame('bad', $checks[0]['level']);
        $this->assertSame('improve', collect($checks)->firstWhere('id', 'kp-slug')['level']);
    }

    public function test_keyphrase_checks_pass_when_used_well(): void
    {
        $body = '<p>This organic cotton romper keeps babies cool.</p><h2>Why an organic cotton romper</h2><p>'.str_repeat('Soft fabric and easy snaps make changes quick. ', 40).'organic cotton romper. <a href="/rompers/">More rompers</a></p>';
        $checks = collect(SeoChecklist::analyse([
            'name' => 'Organic Cotton Romper',
            'seo_title' => 'Organic cotton romper for newborns | Soft and breathable',
            'seo_description' => str_pad('Organic cotton romper with easy snaps, made for warm days and gentle on newborn skin. Pick a size and colour that suit your baby best.', 130, '.'),
            'description_html' => $body,
            'slug' => 'organic-cotton-romper',
            'focus_keyphrase' => 'organic cotton romper',
            'image_alt' => 'Organic cotton romper in pink',
            'has_image' => true,
            'has_price' => true,
        ]))->keyBy('id');

        foreach (['kp', 'kp-title', 'kp-desc', 'kp-slug', 'kp-intro', 'kp-subheading', 'img-alt', 'text-len', 'links', 'schema', 'index', 'desc-len'] as $id) {
            $this->assertSame('good', $checks[$id]['level'], $id.': '.$checks[$id]['text']);
        }
        $this->assertGreaterThanOrEqual(80, SeoChecklist::score($checks->values()->all()));
    }

    public function test_cornerstone_needs_more_words_and_noindex_is_an_issue(): void
    {
        $checks = collect(SeoChecklist::analyse(['name' => 'X', 'description_html' => str_repeat('word ', 400), 'cornerstone' => true, 'noindex' => true]))->keyBy('id');

        $this->assertSame('improve', $checks['text-len']['level']);
        $this->assertSame('bad', $checks['index']['level']);
    }

    public function test_readability_flags_long_text_without_subheadings(): void
    {
        $checks = collect(SeoChecklist::readability('<p>'.str_repeat('The baby sleeps well in this soft cotton romper every night. ', 60).'</p>', ''))->keyBy('id');

        $this->assertSame('bad', $checks['subheads']['level']);
        $this->assertSame('bad', $checks['para-len']['level']);
        $this->assertSame('improve', $checks['starts']['level']);
        $this->assertArrayHasKey('flesch', $checks->all());
        $this->assertSame('bad', SeoChecklist::readability('', '')[0]['level']);
    }

    public function test_render_escapes_text(): void
    {
        $html = (string) SeoChecklist::render([['id' => 'x', 'level' => 'good', 'label' => '<b>L</b>', 'text' => '<script>']]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('1 Passed', $html);
    }
}
