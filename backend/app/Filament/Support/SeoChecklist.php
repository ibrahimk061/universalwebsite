<?php

namespace App\Filament\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * On-page SEO checks shown under the Google preview (FlowTech "SEO suite").
 * Hints only: they never block saving and promise no ranking.
 */
final class SeoChecklist
{
    /** @return list<array{ok: bool, text: string}> */
    public static function analyse(string $keyphrase, string $title, string $description, string $slug, string $body, int $imageCount): array
    {
        $key = Str::lower(trim($keyphrase));
        $text = Str::lower(trim(html_entity_decode(strip_tags($body))));
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
        $titleLen = mb_strlen(trim($title));
        $descLen = mb_strlen(trim($description));
        $checks = [];

        if ($key === '') {
            $checks[] = ['ok' => false, 'text' => 'Set a focus keyphrase to check the page against it.'];
        } else {
            $checks[] = ['ok' => str_contains(Str::lower($title), $key), 'text' => 'Focus keyphrase in the SEO title.'];
            $checks[] = ['ok' => str_contains(Str::lower($description), $key), 'text' => 'Focus keyphrase in the meta description.'];
            $checks[] = ['ok' => str_contains($slug, Str::slug($key)), 'text' => 'Focus keyphrase in the URL slug.'];
            $checks[] = ['ok' => str_contains($text, $key), 'text' => 'Focus keyphrase in the product description.'];
        }
        $checks[] = ['ok' => $titleLen >= 30 && $titleLen <= 60, 'text' => "SEO title length {$titleLen} characters (aim for 30–60)."];
        $checks[] = ['ok' => $descLen >= 120 && $descLen <= 160, 'text' => "Meta description length {$descLen} characters (aim for 120–160)."];
        $checks[] = ['ok' => $words >= 150, 'text' => "Product description has {$words} words (aim for at least 150 useful words)."];
        $checks[] = ['ok' => $imageCount > 0, 'text' => $imageCount > 0 ? "{$imageCount} image(s) with alt text options." : 'Add at least one product image.'];

        return $checks;
    }

    /** @param  list<array{ok: bool, text: string}>  $checks */
    public static function render(array $checks): HtmlString
    {
        $passed = count(array_filter($checks, fn ($c) => $c['ok']));
        $html = '<div aria-label="SEO checklist" style="border:1px solid rgba(127,127,127,.25);border-radius:.5rem;padding:.75rem 1rem">'
            .'<p style="font-weight:600;margin-bottom:.5rem">SEO checklist · '.$passed.' of '.count($checks).' passed</p><ul style="display:grid;gap:.3rem">';
        foreach ($checks as $check) {
            $color = $check['ok'] ? '#16a34a' : '#f59e0b';
            $html .= '<li style="display:flex;gap:.5rem;align-items:flex-start;font-size:.875rem">'
                .'<span aria-hidden="true" style="flex:none;margin-top:.35rem;width:.6rem;height:.6rem;border-radius:999px;background:'.$color.'"></span>'
                .'<span><span class="fi-sr-only">'.($check['ok'] ? 'Good: ' : 'Improve: ').'</span>'.e($check['text']).'</span></li>';
        }

        return new HtmlString($html.'</ul></div>');
    }
}
