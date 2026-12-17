<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Cache;

use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Configuration;
use Pollora\AiVisibilityCore\Settings;
use Pollora\AiVisibilityCore\Support\FileStore;

/**
 * Handles cache invalidation with debounced regeneration.
 */
final readonly class Invalidation
{
    /**
     * Seconds to wait before regenerating, so a burst of saves costs one pass.
     */
    public const int DEBOUNCE = 60;

    public function __construct(
        private Configuration $configuration,
        private Settings $settings,
        private FileStore $store,
        private MarkdownCache $markdown,
    ) {}

    /**
     * Schedule a debounced regeneration after a post changed.
     */
    public function scheduleRegeneration(int $postId, ?\WP_Post $post = null): void
    {
        // Skip revisions and autosaves
        if (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false) {
            return;
        }

        $postType = $post instanceof \WP_Post ? $post->post_type : get_post_type($postId);

        if (! is_string($postType)) {
            return;
        }

        if (! in_array($postType, $this->settings->get()['post_types'], true)) {
            return;
        }

        // Invalidate individual Markdown cache
        $this->markdown->forget($postId);

        // Schedule debounced regeneration of static files
        if (wp_next_scheduled($this->configuration->cronHook) === false) {
            wp_schedule_single_event(time() + self::DEBOUNCE, $this->configuration->cronHook);
        }
    }

    /**
     * Cron entry point. An action callback must not return anything.
     */
    public function regenerate(): void
    {
        $this->regenerateAll();
    }

    /**
     * Regenerate every static file. Called by wp_cron, WP-CLI or the admin.
     *
     * @return list<string> Names of the files that could not be written.
     */
    public function regenerateAll(): array
    {
        $failed = [];

        foreach (Artifact::cases() as $artifact) {
            if (! $this->store->write($artifact, $artifact->generate($this->settings))) {
                $failed[] = $artifact->value;
            }
        }

        update_option($this->configuration->lastGeneratedOption, time());

        return $failed;
    }
}
