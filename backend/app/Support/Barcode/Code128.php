<?php

namespace App\Support\Barcode;

use InvalidArgumentException;

/**
 * Minimal Code 128 (set B) encoder that renders an inline SVG, for courier
 * labels. Set B covers printable ASCII, which is all consignment ids and
 * order references use. No dependency needed for this one format.
 */
final class Code128
{
    /** Bar/space widths for symbol values 0–106 (106 = stop, 7 elements). */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;

    private const STOP = 106;

    /** @return list<int> module widths, alternating bar/space, starting with a bar */
    public static function widths(string $value): array
    {
        if ($value === '' || preg_match('/^[\x20-\x7E]{1,80}$/', $value) !== 1) {
            throw new InvalidArgumentException('Code 128 set B needs 1–80 printable ASCII characters.');
        }
        $codes = [self::START_B];
        $sum = self::START_B;
        foreach (str_split($value) as $i => $char) {
            $code = ord($char) - 32;
            $codes[] = $code;
            $sum += $code * ($i + 1);
        }
        $codes[] = $sum % 103;
        $codes[] = self::STOP;

        $widths = [];
        foreach ($codes as $code) {
            foreach (str_split(self::PATTERNS[$code]) as $w) {
                $widths[] = (int) $w;
            }
        }

        return $widths;
    }

    /** Inline SVG that scales to its container's width (with a 10-module quiet zone). */
    public static function svg(string $value, int $height = 60): string
    {
        $x = 10;
        $rects = '';
        foreach (self::widths($value) as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="'.$height.'"/>';
            }
            $x += $w;
        }
        $total = $x + 10;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$total.' '.$height.'" preserveAspectRatio="none" role="img" aria-label="Barcode '
            .e($value).'" style="width:100%;height:'.$height.'px;display:block" shape-rendering="crispEdges">'.$rects.'</svg>';
    }
}
