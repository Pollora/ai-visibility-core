<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Cache;

use Pollora\AiVisibilityCore\Configuration;

/**
 * The per-post Markdown cache: one transient per post, a day long.
 */
final readonly class MarkdownCache
{
    public const int TTL = DAY_IN_SECONDS;

    public function __construct(private Configuration $configuration) {}

    /**
     * The cached Markdown of a post, or null when there is none.
     */
    public function get(int $postId): ?string
    {
        $cached = get_transient($this->key($postId));

        return is_string($cached) && $cached !== '' ? $cached : null;
    }

    public function put(int $postId, string $markdown): void
    {
        set_transient($this->key($postId), $markdown, self::TTL);
    }

    public function forget(int $postId): void
    {
        delete_transient($this->key($postId));
    }

    private function key(int $postId): string
    {
        return $this->configuration->markdownCachePrefix.$postId;
    }
}
