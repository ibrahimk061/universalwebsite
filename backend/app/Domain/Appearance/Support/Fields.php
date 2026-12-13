<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Media\Models\Media;
use Illuminate\Support\Carbon;
use Throwable;

/** Small validators shared by sections and banners. Each throws with the field path. */
final class Fields
{
    public static function text(mixed $value, int $max, string $field, bool $required = false): ?string
    {
        $value = $value === null ? '' : trim(strip_tags((string) $value));
        if ($required && $value === '') {
            throw new AppearanceRuleViolation('This field is required.', $field);
        }
        if (mb_strlen($value) > $max) {
            throw new AppearanceRuleViolation("Use up to {$max} characters.", $field);
        }

        return $value === '' ? null : $value;
    }

    public static function url(mixed $value, string $field, bool $required = false): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            if ($required) {
                throw new AppearanceRuleViolation('Enter a link.', $field);
            }

            return null;
        }
        if (! SafeUrl::isValid($value)) {
            throw new AppearanceRuleViolation('Enter a link starting with /, https://, mailto: or tel:.', $field);
        }

        return trim((string) $value);
    }

    public static function image(mixed $value, string $field, bool $required = false): ?int
    {
        if ($value === null || $value === '') {
            if ($required) {
                throw new AppearanceRuleViolation('Choose an image.', $field);
            }

            return null;
        }
        $media = Media::query()->find((int) $value);
        if ($media === null || ! str_starts_with($media->mime_type, 'image/')) {
            throw new AppearanceRuleViolation('Choose an image from the media library.', $field);
        }

        return $media->id;
    }

    /**
     * @param  array<string, string>|list<string>  $options
     */
    public static function oneOf(mixed $value, array $options, string $field, ?string $default = null): string
    {
        $keys = array_is_list($options) ? $options : array_keys($options);
        if (($value === null || $value === '') && $default !== null) {
            return $default;
        }
        if (! is_string($value) || ! in_array($value, $keys, true)) {
            throw new AppearanceRuleViolation('Choose an option from the list.', $field);
        }

        return $value;
    }

    /**
     * Stored as UTC ISO-8601. Values without an offset are read in the app
     * timezone (UTC): the admin date pickers show Bangladesh time and
     * convert to UTC themselves.
     */
    public static function datetime(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value)->utc()->toIso8601String();
        } catch (Throwable) {
            throw new AppearanceRuleViolation('Enter a valid date and time.', $field);
        }
    }

    /**
     * @param  array<string, mixed>  $data  with starts_at / ends_at already normalised
     */
    public static function schedule(array $data, string $field): void
    {
        if ($data['starts_at'] !== null && $data['ends_at'] !== null && $data['ends_at'] <= $data['starts_at']) {
            throw new AppearanceRuleViolation('The end must be after the start.', "{$field}.ends_at");
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function isLive(array $item, ?Carbon $now = null): bool
    {
        $now ??= now();
        if (! ($item['enabled'] ?? false)) {
            return false;
        }
        if (($item['starts_at'] ?? null) !== null && $now->lt(Carbon::parse($item['starts_at']))) {
            return false;
        }

        return ($item['ends_at'] ?? null) === null || $now->lt(Carbon::parse($item['ends_at']));
    }

    /**
     * @param  array<int, mixed>  $items
     */
    public static function count(array $items, int $min, int $max, string $field, string $what): void
    {
        $n = count($items);
        if ($n < $min || $n > $max) {
            throw new AppearanceRuleViolation($min === $max ? "Add exactly {$min} {$what}." : "Add {$min} to {$max} {$what}.", $field);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public static function ids(array $ids): array
    {
        return array_values(array_unique(array_map('intval', array_filter($ids, fn ($v) => is_numeric($v)))));
    }
}
