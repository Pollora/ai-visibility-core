<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore;

/**
 * Reads, normalises and stores the settings.
 *
 * @phpstan-type AiVisibilitySettings array{
 *     enable_llms_txt: bool,
 *     enable_markdown: bool,
 *     enable_robots: bool,
 *     enable_discovery: bool,
 *     enable_abilities: bool,
 *     site_description: string,
 *     post_types: list<string>,
 *     posts_per_type: int<1, 200>,
 *     crawlers_allow: list<string>,
 *     crawlers_block: list<string>,
 *     identity_email: string,
 *     identity_socials: list<string>,
 * }
 */
final readonly class Settings
{
    /** Bounds for posts_per_type, enforced on read as well as on save. */
    public const int MIN_POSTS_PER_TYPE = 1;

    public const int MAX_POSTS_PER_TYPE = 200;

    public const int DEFAULT_POSTS_PER_TYPE = 50;

    public function __construct(private Configuration $configuration) {}

    /**
     * Name of the option the settings live in, for a settings screen that registers it.
     *
     * @return non-empty-string
     */
    public function optionName(): string
    {
        return $this->configuration->settingsOption;
    }

    /**
     * The effective settings, always in a known shape.
     *
     * Anything may end up in the option row — a half-written update, a stale value from an older
     * version, a migration script. Normalising on read means no consumer has to guess, and a
     * corrupt row degrades to defaults instead of a fatal.
     *
     * @return AiVisibilitySettings
     */
    public function get(): array
    {
        $stored = get_option($this->configuration->settingsOption, []);

        return self::normalize(is_array($stored) ? $stored : []);
    }

    /**
     * Store settings, normalised, and return what was written.
     *
     * @param  array<mixed>  $settings
     * @return AiVisibilitySettings
     */
    public function save(array $settings): array
    {
        $normalized = self::normalize($settings);

        update_option($this->configuration->settingsOption, $normalized);

        return $normalized;
    }

    /**
     * Coerce an arbitrary array into the settings shape, filling gaps with defaults.
     *
     * @param  array<mixed>  $stored
     * @return AiVisibilitySettings
     */
    public static function normalize(array $stored): array
    {
        $defaults = self::defaults();

        return [
            'enable_llms_txt' => self::bool($stored, 'enable_llms_txt', $defaults['enable_llms_txt']),
            'enable_markdown' => self::bool($stored, 'enable_markdown', $defaults['enable_markdown']),
            'enable_robots' => self::bool($stored, 'enable_robots', $defaults['enable_robots']),
            'enable_discovery' => self::bool($stored, 'enable_discovery', $defaults['enable_discovery']),
            'enable_abilities' => self::bool($stored, 'enable_abilities', $defaults['enable_abilities']),
            'site_description' => self::string($stored, 'site_description', $defaults['site_description']),
            'post_types' => self::stringList($stored, 'post_types', $defaults['post_types']),
            'posts_per_type' => self::postsPerType($stored['posts_per_type'] ?? $defaults['posts_per_type']),
            'crawlers_allow' => self::stringList($stored, 'crawlers_allow', $defaults['crawlers_allow']),
            'crawlers_block' => self::stringList($stored, 'crawlers_block', $defaults['crawlers_block']),
            'identity_email' => self::string($stored, 'identity_email', $defaults['identity_email']),
            'identity_socials' => self::stringList($stored, 'identity_socials', $defaults['identity_socials']),
        ];
    }

    /**
     * @return AiVisibilitySettings
     */
    public static function defaults(): array
    {
        return [
            'enable_llms_txt' => true,
            'enable_markdown' => true,
            'enable_robots' => true,
            'enable_discovery' => true,
            'enable_abilities' => true,
            'site_description' => '',
            'post_types' => ['post', 'page'],
            'posts_per_type' => self::DEFAULT_POSTS_PER_TYPE,
            'crawlers_allow' => [
                'GPTBot',
                'OAI-SearchBot',
                'ChatGPT-User',
                'ClaudeBot',
                'Claude-SearchBot',
                'Claude-User',
                'PerplexityBot',
                'Perplexity-User',
                'Google-Extended',
                'Amazonbot',
            ],
            'crawlers_block' => [
                'CCBot',
                'Bytespider',
            ],
            'identity_email' => '',
            'identity_socials' => [],
        ];
    }

    /**
     * @param  array<mixed>  $stored
     */
    private static function bool(array $stored, string $key, bool $default): bool
    {
        return array_key_exists($key, $stored) ? (bool) $stored[$key] : $default;
    }

    /**
     * @param  array<mixed>  $stored
     */
    private static function string(array $stored, string $key, string $default): string
    {
        $value = $stored[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /**
     * @param  array<mixed>  $stored
     * @param  list<string>  $default
     * @return list<string>
     */
    private static function stringList(array $stored, string $key, array $default): array
    {
        $value = $stored[$key] ?? null;

        if (! is_array($value)) {
            return $default;
        }

        $strings = [];

        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $strings[] = $item;
            }
        }

        return $strings;
    }

    /**
     * @return int<1, 200>
     */
    private static function postsPerType(mixed $value): int
    {
        $count = is_numeric($value) ? (int) $value : self::DEFAULT_POSTS_PER_TYPE;

        return max(self::MIN_POSTS_PER_TYPE, min(self::MAX_POSTS_PER_TYPE, $count));
    }
}
