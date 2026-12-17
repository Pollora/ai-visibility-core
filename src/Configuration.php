<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore;

/**
 * The names under which the library stores things on a site: the settings option, the directory
 * of the generated files, the cron hook, two bookkeeping options and the prefix of the Markdown
 * transients.
 *
 * The defaults suit a site that gets the library for the first time. A plugin that already ran
 * its own copy of this code passes the names it has always used, so that the settings, schedule
 * and generated files of an existing site carry over unchanged: see {@see self::legacy()}.
 *
 * The names that appear in public hooks and filters (`ai_visibility_llms_txt`,
 * `ai_visibility_markdown_meta`, ...) and the query variables are not configurable: they are part
 * of the public API that themes and plugins rely on.
 */
final readonly class Configuration
{
    /** Longest name accepted: option names stop at 191 characters, and a transient name adds a prefix and a post ID to its own. */
    public const int MAX_NAME_LENGTH = 150;

    /**
     * @param  non-empty-string  $settingsOption  Option holding the settings.
     * @param  non-empty-string  $uploadDirectory  Name of the directory, inside the uploads directory, holding the generated files: one path segment.
     * @param  non-empty-string  $cronHook  Hook of the debounced regeneration.
     * @param  non-empty-string  $flushRewriteOption  Option that asks for the rewrite rules to be flushed on the next request.
     * @param  non-empty-string  $lastGeneratedOption  Option holding the time of the last regeneration.
     * @param  non-empty-string  $markdownCachePrefix  Prefix of the transients caching the Markdown of each post.
     */
    public function __construct(
        public string $settingsOption = 'pollora_ai_visibility_settings',
        public string $uploadDirectory = 'pollora-ai-visibility',
        public string $cronHook = 'pollora_ai_visibility_regenerate',
        public string $flushRewriteOption = 'pollora_ai_visibility_flush_rewrite',
        public string $lastGeneratedOption = 'pollora_ai_visibility_last_generated',
        public string $markdownCachePrefix = 'pollora_ai_visibility_md_',
    ) {
        $names = [
            'settingsOption' => $settingsOption,
            'uploadDirectory' => $uploadDirectory,
            'cronHook' => $cronHook,
            'flushRewriteOption' => $flushRewriteOption,
            'lastGeneratedOption' => $lastGeneratedOption,
            'markdownCachePrefix' => $markdownCachePrefix,
        ];

        foreach ($names as $name => $value) {
            if ($value === '') {
                throw new InvalidConfigurationException(sprintf('The name "%s" cannot be empty.', $name));
            }

            if (strlen($value) > self::MAX_NAME_LENGTH) {
                throw new InvalidConfigurationException(sprintf('The name "%s" is longer than %d characters.', $name, self::MAX_NAME_LENGTH));
            }
        }

        // A single path segment that cannot climb out of the uploads directory: `.`, `..` and anything with a slash are out.
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/', $uploadDirectory) !== 1) {
            throw new InvalidConfigurationException('The upload directory must be a single folder name made of letters, digits, dots, dashes and underscores.');
        }
    }

    /**
     * The names used by the AmphiBee AI Visibility plugin before it moved to this library.
     *
     * Pass them from that plugin so that an existing site keeps its settings, its schedule and its generated files.
     */
    public static function legacy(): self
    {
        return new self(
            settingsOption: 'ai_visibility_settings',
            uploadDirectory: 'ai-visibility',
            cronHook: 'ai_visibility_regenerate',
            flushRewriteOption: 'ai_visibility_flush_rewrite',
            lastGeneratedOption: 'ai_visibility_last_generated',
            markdownCachePrefix: 'ai_vis_md_',
        );
    }
}
