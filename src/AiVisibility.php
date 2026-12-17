<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore;

use Pollora\AiVisibilityCore\Abilities\Registration;
use Pollora\AiVisibilityCore\Cache\Invalidation;
use Pollora\AiVisibilityCore\Cache\MarkdownCache;
use Pollora\AiVisibilityCore\Endpoint\DiscoveryFilesEndpoint;
use Pollora\AiVisibilityCore\Endpoint\LlmsTxtEndpoint;
use Pollora\AiVisibilityCore\Endpoint\MarkdownEndpoint;
use Pollora\AiVisibilityCore\RobotsTxt\AiDirectives;
use Pollora\AiVisibilityCore\Support\FileStore;
use Pollora\AiVisibilityCore\Support\Uploads;

/**
 * Makes a WordPress site readable by AI engines: llms.txt, llms-full.txt, Markdown twins of
 * posts, robots.txt directives, discovery files and abilities.
 *
 * This is everything but the administration screen: a host (a plugin, a mu-plugin, a Bedrock or
 * Pollora project) builds it with a {@see Configuration}, calls {@see self::register()} once, and
 * reaches the parts it needs for its own screens through the accessors.
 */
final class AiVisibility
{
    public const string TEXT_DOMAIN = 'pollora-ai-visibility-core';

    private readonly Settings $settings;

    private readonly Uploads $uploads;

    private readonly FileStore $store;

    private readonly MarkdownCache $markdownCache;

    private readonly Invalidation $invalidation;

    private bool $registered = false;

    public function __construct(private readonly Configuration $configuration = new Configuration)
    {
        $this->settings = new Settings($configuration);
        $this->uploads = new Uploads($configuration);
        $this->store = new FileStore($this->uploads, $this->settings);
        $this->markdownCache = new MarkdownCache($configuration);
        $this->invalidation = new Invalidation($configuration, $this->settings, $this->store, $this->markdownCache);
    }

    public function configuration(): Configuration
    {
        return $this->configuration;
    }

    /**
     * The settings reader and writer.
     */
    public function settings(): Settings
    {
        return $this->settings;
    }

    /**
     * Where the generated files live.
     */
    public function uploads(): Uploads
    {
        return $this->uploads;
    }

    /**
     * Reads and writes the generated files.
     */
    public function store(): FileStore
    {
        return $this->store;
    }

    /**
     * The per-post Markdown cache.
     */
    public function markdownCache(): MarkdownCache
    {
        return $this->markdownCache;
    }

    /**
     * Regenerate every generated file now.
     *
     * @return list<string> Names of the files that could not be written.
     */
    public function regenerate(): array
    {
        return $this->invalidation->regenerateAll();
    }

    /**
     * Build one file's contents from the current site state, without storing it.
     */
    public function generate(Artifact $artifact): string
    {
        return $artifact->generate($this->settings);
    }

    /**
     * When the files were last regenerated, as a Unix timestamp, or 0 when they never were.
     */
    public function lastGenerated(): int
    {
        $time = get_option($this->configuration->lastGeneratedOption, 0);

        return is_numeric($time) ? (int) $time : 0;
    }

    /**
     * Ask for the rewrite rules to be flushed once, on the next request.
     *
     * A host calls this when it is activated, or when a setting that changes the URLs is saved.
     */
    public function requestRewriteFlush(): void
    {
        update_option($this->configuration->flushRewriteOption, true);
    }

    /**
     * Attach every hook the library needs. Calling it twice has no further effect.
     *
     * Call it on or after `plugins_loaded`, once the options can be read.
     */
    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;
        $settings = $this->settings->get();

        add_action('init', [$this, 'loadTranslations']);

        // Endpoints
        if ($settings['enable_llms_txt']) {
            $llmsEndpoint = new LlmsTxtEndpoint($this->store);
            add_action('init', [$llmsEndpoint, 'registerRewriteRules']);
            add_action('template_redirect', [$llmsEndpoint, 'handleRequest']);
        }

        if ($settings['enable_markdown']) {
            $markdownEndpoint = new MarkdownEndpoint($this->markdownCache);
            add_action('init', [$markdownEndpoint, 'registerRewriteRules']);
            add_action('init', [$markdownEndpoint, 'registerQueryVars']);
            add_action('template_redirect', [$markdownEndpoint, 'handleRequest']);
        }

        if ($settings['enable_discovery']) {
            $discoveryEndpoint = new DiscoveryFilesEndpoint($this->store);
            add_action('init', [$discoveryEndpoint, 'registerRewriteRules']);
            add_action('template_redirect', [$discoveryEndpoint, 'handleRequest']);
        }

        // Robots.txt
        if ($settings['enable_robots']) {
            $aiDirectives = new AiDirectives($this->settings);
            add_filter('robots_txt', [$aiDirectives, 'addDirectives'], 20, 2);
        }

        // Cache invalidation
        add_action('save_post', [$this->invalidation, 'scheduleRegeneration'], 20, 2);
        add_action('delete_post', [$this->invalidation, 'scheduleRegeneration'], 20);
        add_action($this->configuration->cronHook, [$this->invalidation, 'regenerate']);

        // Abilities API (WP 6.9+)
        if ($settings['enable_abilities'] && function_exists('wp_register_ability')) {
            $abilities = new Registration($this->settings, $this->store, $this->invalidation);
            add_action('wp_abilities_api_categories_init', [$abilities, 'registerCategories']);
            add_action('wp_abilities_api_init', [$abilities, 'registerAbilities']);
        }

        // Prevent WordPress trailing slash redirect on our file-like URLs
        add_filter('redirect_canonical', [$this, 'preventTrailingSlash'], 10, 2);

        // Flush rewrite rules once after activation, once every rule is registered
        add_action('init', [$this, 'maybeFlushRewrites'], 99);
    }

    /**
     * Load the translations the library ships, whatever way it was installed.
     */
    public function loadTranslations(): void
    {
        load_textdomain(
            self::TEXT_DOMAIN,
            sprintf('%s/languages/%s-%s.mo', dirname(__DIR__), self::TEXT_DOMAIN, determine_locale()),
        );
    }

    /**
     * Disable WordPress canonical trailing slash redirect for the file-like endpoints.
     * Without this, /llms.txt is 301'd to /llms.txt/ which breaks the spec.
     */
    public function preventTrailingSlash(string|false $redirect, string $requested): string|false
    {
        $patterns = [
            '#/llms\.txt$#',
            '#/llms-full\.txt$#',
            '#/ai-discovery/ai\.txt$#',
            '#/ai-discovery/identity\.json$#',
            '#/\.well-known/ai\.txt$#',
            '#/\.well-known/identity\.json$#',
            '#\.md$#',
        ];

        $path = wp_parse_url($requested, PHP_URL_PATH);

        if (! is_string($path)) {
            return $redirect;
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return false;
            }
        }

        return $redirect;
    }

    /**
     * Flush the rewrite rules once if a flush was requested.
     */
    public function maybeFlushRewrites(): void
    {
        if (get_option($this->configuration->flushRewriteOption)) {
            flush_rewrite_rules();
            delete_option($this->configuration->flushRewriteOption);
        }
    }
}
