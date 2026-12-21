<?php

namespace App\Domain\Integrations\Services;

final readonly class IntegrationField
{
    /**
     * @param  bool  $secret  stored encrypted, never shown again after saving
     * @param  list<string>|null  $options  fixed choices (select)
     * @param  string|null  $pattern  regex the value must match (public IDs such as GTM-XXXX)
     */
    public function __construct(
        public string $key,
        public string $label,
        public bool $secret = false,
        public bool $required = false,
        public ?array $options = null,
        public ?string $help = null,
        public bool $url = false,
        public ?string $pattern = null,
    ) {}

    public static function secret(string $key, string $label, bool $required = true): self
    {
        return new self($key, $label, secret: true, required: $required);
    }

    public static function text(string $key, string $label, bool $required = false, ?string $help = null, ?string $pattern = null): self
    {
        return new self($key, $label, required: $required, help: $help, pattern: $pattern);
    }

    public static function url(string $key, string $label, ?string $help = null): self
    {
        return new self($key, $label, help: $help, url: true);
    }

    /** @param list<string> $options */
    public static function choice(string $key, string $label, array $options): self
    {
        return new self($key, $label, required: true, options: $options);
    }
}
