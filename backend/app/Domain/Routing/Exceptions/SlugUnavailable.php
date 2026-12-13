<?php

namespace App\Domain\Routing\Exceptions;

use RuntimeException;

final class SlugUnavailable extends RuntimeException
{
    public static function reserved(string $slug): self
    {
        return new self("\"{$slug}\" is a reserved word and cannot be used as a URL.");
    }

    public static function taken(string $slug): self
    {
        return new self("The URL \"/{$slug}/\" is already used by another product, page or category.");
    }

    public static function invalid(string $slug): self
    {
        return new self("\"{$slug}\" is not a valid URL slug. Use lowercase English letters, numbers and single hyphens.");
    }
}
