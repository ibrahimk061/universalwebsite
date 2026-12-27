<?php

namespace App\Filament\Support;

use Illuminate\Support\HtmlString;

/**
 * Yoast-style SEO and readability analysis for the product editor, ported
 * from the FlowTech reference (src/lib/productSeoAnalysis.ts). Hints only:
 * nothing here blocks saving or promises a ranking.
 *
 * A check is ['id' => string, 'level' => 'good'|'improve'|'bad', 'label' => string, 'text' => string].
 */
final class SeoChecklist
{
    public const TITLE_MAX_PX = 580;

    public const DESC_MAX = 160;

    private const TRANSITIONS = [
        'also', 'because', 'however', 'therefore', 'for example', 'in addition', 'moreover', 'finally', 'first', 'second',
        'then', 'so', 'but', 'while', 'as a result', 'besides', 'furthermore', 'for instance', 'in short', 'overall',
        'এছাড়া', 'তবে', 'কারণ', 'তাই', 'যেমন', 'অতএব', 'ফলে',
    ];

    /**
     * @param  array{name?: string, seo_title?: string, seo_description?: string, short_description?: string, description_html?: string, slug?: string, focus_keyphrase?: string, synonyms?: list<string>, cornerstone?: bool, image_alt?: string, has_image?: bool, has_price?: bool, spec_count?: int, faq_count?: int, noindex?: bool, site_host?: string}  $in
     * @return list<array{id: string, level: string, label: string, text: string}>
     */
    public static function analyse(array $in): array
    {
        $out = [];
        $add = function (string $id, string $level, string $label, string $text) use (&$out): void {
            $out[] = ['id' => $id, 'level' => $level, 'label' => $label, 'text' => $text];
        };
        $needKp = fn (string $id, string $label) => $add($id, 'improve', $label, 'Set a focus keyphrase above to run this check.');

        $kp = self::norm($in['focus_keyphrase'] ?? '');
        $syn = array_values(array_filter(array_map(self::norm(...), $in['synonyms'] ?? [])));
        $all = $kp !== '' ? [$kp, ...$syn] : [];
        $title = trim(($in['seo_title'] ?? '') !== '' ? $in['seo_title'] : ($in['name'] ?? ''));
        $ownDesc = self::stripHtml($in['seo_description'] ?? '');
        $desc = $ownDesc !== '' ? $ownDesc : self::stripHtml($in['short_description'] ?? '');
        $long = (string) ($in['description_html'] ?? '');
        $body = ($in['short_description'] ?? '').' '.$long;

        // Focus keyphrase
        $kp === ''
            ? $add('kp', 'bad', 'Focus keyphrase', 'No focus keyphrase set. Add the main phrase buyers search for so the checks below can run.')
            : $add('kp', 'good', 'Focus keyphrase', "Target keyphrase is set: \"{$kp}\".");

        // Title width
        $len = mb_strlen($title);
        $px = self::textWidth($title);
        if ($px > self::TITLE_MAX_PX) {
            $add('title-width', 'improve', 'SEO title width', "SEO title is wider than the visible limit ({$len} chars, about {$px}px). Google may cut it.");
        } elseif ($len < 30) {
            $add('title-width', 'improve', 'SEO title width', "SEO title is short ({$len} chars). Use the space for the model, size or type.");
        } else {
            $add('title-width', 'good', 'SEO title width', "Good title width ({$len} chars, about {$px}px of ".self::TITLE_MAX_PX.'px).');
        }

        if ($kp === '') {
            $needKp('kp-title', 'Keyphrase in SEO title');
        } else {
            $t = self::norm($title);
            match (true) {
                str_starts_with($t, $kp) => $add('kp-title', 'good', 'Keyphrase in SEO title', 'The focus keyphrase appears at the start of the SEO title.'),
                str_contains($t, $kp) => $add('kp-title', 'good', 'Keyphrase in SEO title', 'The focus keyphrase appears in the SEO title. Moving it to the start helps a little more.'),
                default => $add('kp-title', 'bad', 'Keyphrase in SEO title', 'The SEO title does not contain the focus keyphrase.'),
            };
        }

        // Meta description
        $dl = mb_strlen($ownDesc);
        match (true) {
            $ownDesc === '' => $add('desc-len', 'improve', 'Meta description length', 'No meta description, so Google gets the start of the short description. Write one (120-160 chars).'),
            $dl > self::DESC_MAX => $add('desc-len', 'improve', 'Meta description length', "Meta description is {$dl} characters. Google shows about ".self::DESC_MAX.'; the rest is cut.'),
            $dl < 120 => $add('desc-len', 'improve', 'Meta description length', "Meta description is {$dl} characters. Aim for 120-160."),
            default => $add('desc-len', 'good', 'Meta description length', "Well done! Length is {$dl} characters (120-160 range)."),
        };

        if ($kp === '') {
            foreach (['kp-desc' => 'Keyphrase in meta description', 'kp-slug' => 'Keyphrase in slug', 'kp-intro' => 'Keyphrase in introduction', 'kp-density' => 'Keyphrase density', 'kp-subheading' => 'Keyphrase in subheading'] as $id => $label) {
                $needKp($id, $label);
            }
        } else {
            self::containsAny($desc, $all)
                ? $add('kp-desc', 'good', 'Keyphrase in meta description', 'The meta description contains the focus keyphrase.')
                : $add('kp-desc', 'bad', 'Keyphrase in meta description', 'The meta description does not contain the focus keyphrase or a synonym.');

            $slug = self::slugWords($in['slug'] ?? '');
            $kpSlug = self::slugWords($kp);
            $kpWords = array_values(array_filter(explode('-', $kpSlug)));
            $slugParts = explode('-', $slug);
            $inSlug = count(array_filter($kpWords, fn ($w) => in_array($w, $slugParts, true)));
            match (true) {
                $kpSlug !== '' && str_contains($slug, $kpSlug) => $add('kp-slug', 'good', 'Keyphrase in slug', 'The focus keyphrase appears in the URL slug.'),
                $kpWords !== [] && $inSlug / count($kpWords) >= 0.5 => $add('kp-slug', 'improve', 'Keyphrase in slug', 'Only part of the focus keyphrase is in the URL slug.'),
                default => $add('kp-slug', 'improve', 'Keyphrase in slug', 'The focus keyphrase does not appear in the URL slug.'),
            };

            $intro = self::firstParagraph($long) ?: self::stripHtml($in['short_description'] ?? '');
            self::containsAny($intro, $all)
                ? $add('kp-intro', 'good', 'Keyphrase in introduction', 'Your keyphrase or a synonym appears in the introduction.')
                : $add('kp-intro', 'improve', 'Keyphrase in introduction', 'Use the keyphrase or a synonym in the first paragraph of the description.');

            $words = count(self::wordsOf($body));
            $hits = array_sum(array_map(fn ($p) => self::countPhrase($body, $p), $all));
            $density = $words > 0 ? $hits * 100 / $words : 0;
            $d = number_format($density, 1);
            match (true) {
                $words === 0 => $add('kp-density', 'bad', 'Keyphrase density', 'There is no description text yet.'),
                $hits === 0 => $add('kp-density', 'bad', 'Keyphrase density', 'The keyphrase is not used in the description text.'),
                $density > 3 => $add('kp-density', 'bad', 'Keyphrase density', "Keyphrase density is {$d}% ({$hits} hits). That looks like keyword stuffing; use it less."),
                $density < 0.5 => $add('kp-density', 'improve', 'Keyphrase density', "Keyphrase density is {$d}% ({$hits} hits). Use it a few more times."),
                default => $add('kp-density', 'good', 'Keyphrase density', "Keyphrase density is {$d}% ({$hits} hits). Good balance."),
            };

            $heads = self::subheadings($long);
            match (true) {
                $heads === [] => $add('kp-subheading', 'improve', 'Keyphrase in subheading', 'The description has no H2/H3 subheadings.'),
                array_filter($heads, fn ($h) => self::containsAny($h, $all)) !== [] => $add('kp-subheading', 'good', 'Keyphrase in subheading', 'Focus keyphrase or a synonym is in an H2 or H3 heading.'),
                default => $add('kp-subheading', 'improve', 'Keyphrase in subheading', 'Use the keyphrase or a synonym in at least one H2/H3 heading.'),
            };
        }

        // Image alt
        $alt = trim($in['image_alt'] ?? '');
        match (true) {
            ! ($in['has_image'] ?? false) => $add('img-alt', 'bad', 'Image alt attributes', 'No product image yet.'),
            $alt === '' => $add('img-alt', 'bad', 'Image alt attributes', 'The main product image has no alt text.'),
            $kp !== '' && ! self::containsAny($alt, $all) => $add('img-alt', 'improve', 'Image alt attributes', 'The alt text does not contain the focus keyphrase.'),
            default => $add('img-alt', 'good', 'Image alt attributes', 'The main product image has descriptive alt text.'),
        };

        // Text length
        $wc = count(self::wordsOf($body));
        $cornerstone = (bool) ($in['cornerstone'] ?? false);
        $goodLen = $cornerstone ? 900 : 300;
        match (true) {
            $wc >= $goodLen => $add('text-len', 'good', 'Text length', "Great job! Product text contains {$wc} words."),
            $wc >= 150 => $add('text-len', 'improve', 'Text length', "Product text has {$wc} words. Aim for {$goodLen}+".($cornerstone ? ' (cornerstone)' : '').'.'),
            default => $add('text-len', 'bad', 'Text length', "Product text has only {$wc} words. Thin pages rank poorly; aim for {$goodLen}+."),
        };

        // Links
        preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $long, $m);
        $links = $m[1];
        $host = (string) ($in['site_host'] ?? '');
        $internal = count(array_filter($links, fn ($h) => str_starts_with($h, '/') || ($host !== '' && str_contains($h, $host))));
        $n = count($links);
        $n === 0
            ? $add('links', 'improve', 'Outbound & internal links', 'No links in the description. Link to related products, categories or guides.')
            : $add('links', 'good', 'Outbound & internal links', "{$n} link".($n > 1 ? 's' : '')." in the description ({$internal} internal).");

        // Schema
        $specs = (int) ($in['spec_count'] ?? 0);
        $faqs = (int) ($in['faq_count'] ?? 0);
        ($in['has_price'] ?? false) && ($in['has_image'] ?? false)
            ? $add('schema', 'good', 'Schema.org Product & Offer', 'Product, Offer, price and stock schema are output'.($specs ? ", plus {$specs} spec properties" : '').($faqs ? " and {$faqs} FAQs" : '').'.')
            : $add('schema', 'improve', 'Schema.org Product & Offer', 'Add a price and an image so Google can show price and stock in results.');

        // Indexing
        ($in['noindex'] ?? false)
            ? $add('index', 'bad', 'Search engine indexing', 'This product is set to noindex (Advanced tab), so Google will not show it.')
            : $add('index', 'good', 'Search engine indexing', 'Indexable: Google, Bing and other crawlers may index this product.');

        return $out;
    }

    /** @return list<array{id: string, level: string, label: string, text: string}> */
    public static function readability(string $longDescription, string $shortDescription): array
    {
        $out = [];
        $add = function (string $id, string $level, string $label, string $text) use (&$out): void {
            $out[] = ['id' => $id, 'level' => $level, 'label' => $label, 'text' => $text];
        };
        $html = trim($longDescription) !== '' ? $longDescription : $shortDescription;
        $sentences = self::sentencesOf($html);
        $words = self::wordsOf($html);
        if ($words === []) {
            $add('empty', 'bad', 'Text', 'There is no description text to check yet.');

            return $out;
        }

        $long = count(array_filter($sentences, fn ($s) => count(self::wordsOf($s)) > 20));
        $pct = $sentences ? (int) round($long * 100 / count($sentences)) : 0;
        match (true) {
            $pct <= 25 => $add('sentence-len', 'good', 'Sentence length', "{$pct}% of sentences have more than 20 words. Great!"),
            $pct <= 35 => $add('sentence-len', 'improve', 'Sentence length', "{$pct}% of sentences have more than 20 words (keep it under 25%)."),
            default => $add('sentence-len', 'bad', 'Sentence length', "{$pct}% of sentences are longer than 20 words. Split some of them."),
        };

        preg_match_all('/<p[^>]*>([\s\S]*?)<\/p>/i', $html, $m);
        $paras = array_map(fn ($p) => count(self::wordsOf($p)), $m[1]);
        $longest = $paras ? max($paras) : count($words);
        match (true) {
            $longest <= 150 => $add('para-len', 'good', 'Paragraph length', 'No paragraph is too long.'),
            $longest <= 200 => $add('para-len', 'improve', 'Paragraph length', "The longest paragraph has {$longest} words. Keep paragraphs under 150."),
            default => $add('para-len', 'bad', 'Paragraph length', "A paragraph has {$longest} words. Break it up."),
        };

        $heads = count(self::subheadings($html));
        $wc = count($words);
        match (true) {
            $wc <= 300 || ($heads > 0 && $wc / ($heads + 1) <= 300) => $add('subheads', 'good', 'Subheading distribution', 'Text is well broken up with subheadings.'),
            $heads === 0 => $add('subheads', 'bad', 'Subheading distribution', 'Long text with no subheadings. Add H2/H3 headings.'),
            default => $add('subheads', 'improve', 'Subheading distribution', 'Some sections are longer than 300 words. Add another subheading.'),
        };

        $withT = count(array_filter($sentences, fn ($s) => array_filter(self::TRANSITIONS, fn ($t) => self::countPhrase($s, $t) > 0) !== []));
        $tPct = $sentences ? (int) round($withT * 100 / count($sentences)) : 0;
        match (true) {
            $tPct >= 30 => $add('transitions', 'good', 'Transition words', "{$tPct}% of sentences use transition words."),
            $tPct >= 20 => $add('transitions', 'improve', 'Transition words', "{$tPct}% of sentences use transition words. Aim for 30%."),
            default => $add('transitions', 'improve', 'Transition words', "Only {$tPct}% of sentences use transition words (also, because, however...)."),
        };

        $first = fn (string $s) => mb_strtolower(self::wordsOf($s)[0] ?? '');
        $repeats = 0;
        for ($k = 2; $k < count($sentences); $k++) {
            $f = $first($sentences[$k]);
            if ($f !== '' && $f === $first($sentences[$k - 1]) && $f === $first($sentences[$k - 2])) {
                $repeats++;
            }
        }
        $repeats === 0
            ? $add('starts', 'good', 'Consecutive sentences', 'Good variety in how sentences start.')
            : $add('starts', 'improve', 'Consecutive sentences', "{$repeats} place".($repeats > 1 ? 's' : '').' where 3+ sentences in a row start with the same word.');

        $latin = count(array_filter($words, fn ($w) => preg_match('/^[a-z]/i', $w))) / count($words);
        if ($latin > 0.7 && $sentences) {
            $syl = array_sum(array_map(self::syllables(...), $words));
            $score = (int) round(206.835 - 1.015 * (count($words) / count($sentences)) - 84.6 * ($syl / count($words)));
            match (true) {
                $score >= 50 => $add('flesch', 'good', 'Flesch reading ease', "Reading ease is {$score}. Easy enough for most buyers."),
                $score >= 30 => $add('flesch', 'improve', 'Flesch reading ease', "Reading ease is {$score} (fairly difficult). Use shorter sentences and simpler words."),
                default => $add('flesch', 'bad', 'Flesch reading ease', "Reading ease is {$score} (very difficult). Simplify the text."),
            };
        }

        return $out;
    }

    /** 0-100 score from the checks (good 9 points, improve 5, bad 0). */
    public static function score(array $checks): int
    {
        if ($checks === []) {
            return 0;
        }
        $pts = array_sum(array_map(fn ($c) => match ($c['level']) {
            'good' => 9, 'improve' => 5, default => 0,
        }, $checks));

        return (int) round($pts * 100 / (count($checks) * 9));
    }

    /** @return array{label: string, color: string} */
    public static function scoreLabel(int $score): array
    {
        return match (true) {
            $score >= 80 => ['label' => 'Good', 'color' => '#16a34a'],
            $score >= 50 => ['label' => 'OK', 'color' => '#d97706'],
            default => ['label' => 'Needs work', 'color' => '#dc2626'],
        };
    }

    public static function badge(string $text, int $score): HtmlString
    {
        $c = self::scoreLabel($score)['color'];

        return new HtmlString('<span style="display:inline-block;border:1px solid '.$c.';color:'.$c.';border-radius:999px;padding:.05rem .55rem;font-size:.7rem;font-weight:600">'.e($text).'</span>');
    }

    /**
     * Check list with All / Issues / Improvements / Passed filter (Alpine, no server round trip).
     *
     * @param  list<array{id: string, level: string, label: string, text: string}>  $checks
     */
    public static function render(array $checks, string $title = 'SEO analysis'): HtmlString
    {
        $counts = ['bad' => 0, 'improve' => 0, 'good' => 0];
        foreach ($checks as $c) {
            $counts[$c['level']]++;
        }
        $dot = ['bad' => '#dc2626', 'improve' => '#f59e0b', 'good' => '#16a34a'];
        $word = ['bad' => 'Issue', 'improve' => 'Improve', 'good' => 'Good'];
        $tabs = ['all' => 'All ('.count($checks).')', 'bad' => $counts['bad'].' Issues', 'improve' => $counts['improve'].' Improvements', 'good' => $counts['good'].' Passed'];
        $tabColor = ['all' => 'inherit', 'bad' => '#dc2626', 'improve' => '#d97706', 'good' => '#059669'];

        $html = '<div x-data="{ f: \'all\' }" aria-label="'.e($title).'" style="border:1px solid rgba(127,127,127,.25);border-radius:.5rem">'
            .'<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;border-bottom:1px solid rgba(127,127,127,.2);padding:.6rem 1rem">'
            .'<p style="font-size:.875rem;font-weight:600">'.e($title).'</p><div role="group" aria-label="Filter checks" style="display:inline-flex;border-radius:.375rem;background:rgba(127,127,127,.1);padding:2px;font-size:.75rem;font-weight:500">';
        foreach ($tabs as $k => $label) {
            $html .= '<button type="button" x-on:click="f = \''.$k.'\'" x-bind:aria-pressed="f === \''.$k.'\'" x-bind:style="f === \''.$k.'\' ? { background: \'var(--bb-raised)\', boxShadow: \'0 1px 2px rgba(0,0,0,.08)\' } : { background: \'transparent\', boxShadow: \'none\' }" style="border-radius:.25rem;padding:.2rem .6rem;color:'.$tabColor[$k].'">'.e($label).'</button>';
        }
        $html .= '</div></div><ul>';
        foreach ($checks as $c) {
            $html .= '<li x-show="f === \'all\' || f === \''.$c['level'].'\'" style="border-top:1px solid rgba(127,127,127,.12)"><div style="display:flex;gap:.6rem;align-items:flex-start;padding:.5rem 1rem;font-size:.8125rem">'
                .'<span aria-hidden="true" style="display:inline-block;flex:none;margin-top:.4rem;width:.5rem;height:.5rem;border-radius:999px;background:'.$dot[$c['level']].'"></span>'
                .'<span><span class="fi-sr-only">'.$word[$c['level']].': </span><b style="font-weight:600">'.e($c['label']).':</b> <span style="opacity:.75">'.e($c['text']).'</span></span></div></li>';
        }

        return new HtmlString($html.'</ul></div>');
    }

    // ---- text helpers ----

    public static function stripHtml(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h\d|\/li)[^>]*>/i', ' ', $html) ?? ''), ENT_QUOTES | ENT_HTML5)) ?? '');
    }

    /** @return list<string> */
    public static function wordsOf(string $text): array
    {
        $parts = preg_split('/\s+/u', self::stripHtml($text)) ?: [];

        return array_values(array_filter(array_map(fn ($w) => preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $w) ?? '', $parts), fn ($w) => $w !== ''));
    }

    public static function countPhrase(string $text, string $phrase): int
    {
        $p = self::norm($phrase);
        if ($p === '') {
            return 0;
        }
        $t = ' '.(preg_replace('/[^\p{L}\p{N}]+/u', ' ', self::norm(self::stripHtml($text))) ?? '').' ';
        $needle = ' '.trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $p) ?? '').' ';

        return self::overlapCount($t, $needle);
    }

    private static function overlapCount(string $t, string $needle): int
    {
        $n = 0;
        $i = mb_strpos($t, $needle);
        while ($i !== false) {
            $n++;
            $i = mb_strpos($t, $needle, $i + mb_strlen($needle) - 1);
        }

        return $n;
    }

    /** Approximate width of a Google title in px (20px Arial). */
    public static function textWidth(string $text): int
    {
        $w = 0.0;
        foreach (mb_str_split($text) as $ch) {
            $w += match (true) {
                str_contains("iljtf.,;:'|!I ", $ch) => $ch === ' ' ? 5.6 : 5.0,
                str_contains('mwMW', $ch) => 15.5,
                ctype_upper($ch) => 13.0,
                ctype_digit($ch) => 11.1,
                default => 10.2,
            };
        }

        return (int) round($w);
    }

    private static function norm(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($s)) ?? '');
    }

    private static function slugWords(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9\x{0980}-\x{09FF}]+/u', '-', self::norm($s)) ?? '', '-');
    }

    /** @param list<string> $phrases */
    private static function containsAny(string $text, array $phrases): bool
    {
        foreach ($phrases as $p) {
            if (self::countPhrase($text, $p) > 0) {
                return true;
            }
        }

        return false;
    }

    private static function firstParagraph(string $html): string
    {
        if (preg_match('/<p[^>]*>([\s\S]*?)<\/p>/i', $html, $m)) {
            return self::stripHtml($m[1]);
        }
        $parts = preg_split('/(?<=[.!?।])\s+/u', self::stripHtml($html)) ?: [];

        return implode(' ', array_slice($parts, 0, 2));
    }

    /** @return list<string> */
    private static function subheadings(string $html): array
    {
        preg_match_all('/<h[2-4][^>]*>([\s\S]*?)<\/h[2-4]>/i', $html, $m);

        return array_map(self::stripHtml(...), $m[1]);
    }

    /** @return list<string> */
    private static function sentencesOf(string $html): array
    {
        $parts = preg_split('/(?<=[.!?।])\s+/u', self::stripHtml($html)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => self::wordsOf($s) !== []));
    }

    private static function syllables(string $word): int
    {
        $w = preg_replace('/[^a-z]/', '', strtolower($word)) ?? '';
        if ($w === '') {
            return 0;
        }
        if (strlen($w) <= 3) {
            return 1;
        }
        $w = preg_replace('/^y/', '', preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $w) ?? '') ?? '';
        preg_match_all('/[aeiouy]{1,2}/', $w, $m);

        return max(1, count($m[0]));
    }
}
