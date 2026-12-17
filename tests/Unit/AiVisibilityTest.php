<?php

declare(strict_types=1);

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\AiVisibility;
use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Cache\MarkdownCache;
use Pollora\AiVisibilityCore\Configuration;
use Pollora\AiVisibilityCore\Support\FileStore;
use Pollora\AiVisibilityCore\Support\Uploads;

beforeEach(function (): void {
    $this->boot = function (array $settings = []): void {
        $this->setSettings($settings);
        $this->ai->register();
    };
});

/**
 * has_action()/has_filter() answer with the priority, or false. Callers here
 * only care whether the callback is attached at all.
 */
function isHooked(string $hook, string $callback): bool
{
    return has_action($hook, $callback) !== false || has_filter($hook, $callback) !== false;
}

describe('feature flags', function (): void {
    it('registers the llms.txt endpoint only when enabled', function (bool $enabled): void {
        ($this->boot)(['enable_llms_txt' => $enabled, 'enable_markdown' => false, 'enable_discovery' => false]);

        expect(isHooked('init', 'Pollora\AiVisibilityCore\Endpoint\LlmsTxtEndpoint->registerRewriteRules()'))
            ->toBe($enabled);
    })->with([true, false]);

    it('registers the Markdown endpoint only when enabled', function (bool $enabled): void {
        ($this->boot)(['enable_markdown' => $enabled, 'enable_llms_txt' => false, 'enable_discovery' => false]);

        expect(isHooked('init', 'Pollora\AiVisibilityCore\Endpoint\MarkdownEndpoint->registerRewriteRules()'))
            ->toBe($enabled);
    })->with([true, false]);

    it('registers the discovery endpoint only when enabled', function (bool $enabled): void {
        ($this->boot)(['enable_discovery' => $enabled, 'enable_llms_txt' => false, 'enable_markdown' => false]);

        expect(isHooked('init', 'Pollora\AiVisibilityCore\Endpoint\DiscoveryFilesEndpoint->registerRewriteRules()'))
            ->toBe($enabled);
    })->with([true, false]);

    it('hooks robots.txt only when enabled', function (bool $enabled): void {
        ($this->boot)(['enable_robots' => $enabled]);

        expect(isHooked('robots_txt', 'Pollora\AiVisibilityCore\RobotsTxt\AiDirectives->addDirectives()'))
            ->toBe($enabled);
    })->with([true, false]);

    it('registers abilities when the feature is on and WordPress provides the API', function (): void {
        // Defined here rather than relied upon: another test may or may not have
        // declared it already, and the outcome must not depend on test order.
        Functions\when('wp_register_ability')->justReturn(null);

        ($this->boot)(['enable_abilities' => true]);

        expect(has_action('wp_abilities_api_init', 'Pollora\AiVisibilityCore\Abilities\Registration->registerAbilities()'))
            ->not->toBeFalse()
            ->and(has_action('wp_abilities_api_categories_init', 'Pollora\AiVisibilityCore\Abilities\Registration->registerCategories()'))
            ->not->toBeFalse();
    });

    it('does not register abilities when the feature is switched off', function (): void {
        ($this->boot)(['enable_abilities' => false]);

        expect(has_action('wp_abilities_api_init'))->toBeFalse()
            ->and(has_action('wp_abilities_api_categories_init'))->toBeFalse();
    });
});

describe('always-on wiring', function (): void {
    beforeEach(function (): void {
        ($this->boot)([]);
    });

    it('schedules regeneration when a post is saved or deleted', function (): void {
        expect(has_action('save_post', 'Pollora\AiVisibilityCore\Cache\Invalidation->scheduleRegeneration()'))->toBe(20)
            ->and(has_action('delete_post', 'Pollora\AiVisibilityCore\Cache\Invalidation->scheduleRegeneration()'))->toBe(20);
    });

    it('listens on the cron hook', function (): void {
        expect(has_action('pollora_ai_visibility_regenerate', 'Pollora\AiVisibilityCore\Cache\Invalidation->regenerate()'))
            ->not->toBeFalse();
    });

    it('guards the canonical redirect', function (): void {
        expect(has_filter('redirect_canonical', 'Pollora\AiVisibilityCore\AiVisibility->preventTrailingSlash()'))->toBe(10);
    });

    it('flushes rewrite rules late on init, after the rules are registered', function (): void {
        expect(has_action('init', 'Pollora\AiVisibilityCore\AiVisibility->maybeFlushRewrites()'))->toBe(99);
    });
});

describe('preventTrailingSlash', function (): void {
    beforeEach(function (): void {
        $this->plugin = $this->ai;
    });

    it('cancels the redirect for a plugin endpoint', function (string $url): void {
        expect($this->plugin->preventTrailingSlash('https://example.test/redirected/', $url))->toBeFalse();
    })->with([
        'https://example.test/llms.txt',
        'https://example.test/llms-full.txt',
        'https://example.test/.well-known/ai.txt',
        'https://example.test/.well-known/identity.json',
        'https://example.test/ai-discovery/ai.txt',
        'https://example.test/ai-discovery/identity.json',
        'https://example.test/some/post.md',
        'https://example.test/index.md',
        'https://example.test/nested/path/page.md?utm_source=x',
    ]);

    it('leaves ordinary URLs to WordPress', function (string $url): void {
        expect($this->plugin->preventTrailingSlash('https://example.test/canonical/', $url))
            ->toBe('https://example.test/canonical/');
    })->with([
        'https://example.test/a-normal-post',
        'https://example.test/llms.txt.html',
        'https://example.test/markdown-tips/',
        'https://example.test/',
    ]);

    it('passes a false redirect straight through', function (): void {
        expect($this->plugin->preventTrailingSlash(false, 'https://example.test/anything'))->toBeFalse();
    });

    it('does not choke on an unparseable URL', function (): void {
        expect($this->plugin->preventTrailingSlash('https://example.test/x/', 'http://:'))
            ->toBe('https://example.test/x/');
    });
});

describe('maybeFlushRewrites', function (): void {
    it('flushes once and clears the marker', function (): void {
        $this->setOption('pollora_ai_visibility_flush_rewrite', true);
        Functions\expect('flush_rewrite_rules')->once();

        $this->ai->maybeFlushRewrites();

        expect($this->optionValues)->not->toHaveKey('pollora_ai_visibility_flush_rewrite');
    });

    it('does nothing on a normal request', function (): void {
        Functions\expect('flush_rewrite_rules')->never();

        $this->ai->maybeFlushRewrites();
    });
});

describe('the entry point', function (): void {
    it('exposes the parts a host needs for its own screens', function (): void {
        expect($this->ai->configuration())->toBe($this->configuration)
            ->and($this->ai->settings()->optionName())->toBe('pollora_ai_visibility_settings')
            ->and($this->ai->uploads())->toBeInstanceOf(Uploads::class)
            ->and($this->ai->store())->toBeInstanceOf(FileStore::class)
            ->and($this->ai->markdownCache())->toBeInstanceOf(MarkdownCache::class);
    });

    it('builds with the names of a new site when none are given', function (): void {
        expect((new AiVisibility)->configuration())->toEqual(new Configuration);
    });

    it('attaches its hooks once, however many times it is registered', function (): void {
        Actions\expectAdded('save_post')->once();
        Actions\expectAdded('init')->times(6);
        Filters\expectAdded('redirect_canonical')->once();

        $this->ai->register();
        $this->ai->register();
    });

    it('loads the translations it ships, for the locale of the request', function (): void {
        Functions\when('determine_locale')->justReturn('fr_FR');
        Functions\expect('load_textdomain')->once()->with(
            'pollora-ai-visibility-core',
            dirname(__DIR__, 2).'/languages/pollora-ai-visibility-core-fr_FR.mo',
        );

        $this->ai->loadTranslations();
    });

    it('asks for the translations on init', function (): void {
        ($this->boot)([]);

        expect(has_action('init', 'Pollora\AiVisibilityCore\AiVisibility->loadTranslations()'))->not->toBeFalse();
    });
});

describe('lastGenerated', function (): void {
    it('is zero before the first regeneration', function (): void {
        expect($this->ai->lastGenerated())->toBe(0);
    });

    it('reads the time the configured option holds', function (mixed $stored, int $expected): void {
        $this->setOption('pollora_ai_visibility_last_generated', $stored);

        expect($this->ai->lastGenerated())->toBe($expected);
    })->with([
        'integer' => [1_700_000_000, 1_700_000_000],
        'numeric string' => ['1700000000', 1_700_000_000],
        'garbage' => ['yesterday', 0],
        'array' => [[1], 0],
    ]);
});

describe('requestRewriteFlush', function (): void {
    it('marks the flush for the next request, under the configured name', function (): void {
        $this->useConfiguration(new Configuration(flushRewriteOption: 'my_flush'));

        $this->ai->requestRewriteFlush();

        expect($this->optionValues)->toBe(['my_flush' => true]);
    });

    it('is honoured by maybeFlushRewrites', function (): void {
        $this->ai->requestRewriteFlush();
        Functions\expect('flush_rewrite_rules')->once();

        $this->ai->maybeFlushRewrites();

        expect($this->optionValues)->toBe([]);
    });
});

describe('generate', function (): void {
    it('builds a file from the current settings without storing it', function (): void {
        Functions\when('get_post_type_object')->justReturn(null);
        Functions\expect('wp_upload_dir')->never();
        $this->setSettings(['site_description' => 'About us']);

        expect($this->ai->generate(Artifact::AiTxt))->toContain('Description: About us');
    });
});

describe('custom names', function (): void {
    beforeEach(function (): void {
        $this->tmp = sys_get_temp_dir().'/ai-visibility-names-'.bin2hex(random_bytes(6));
        mkdir($this->tmp, 0o777, true);

        // Every name the library reads or writes goes through one of these.
        $this->touched = [];
        $record = function (string $kind): Closure {
            return function (string $name) use ($kind): void {
                $this->touched[] = $kind.':'.$name;
            };
        };
        $options = $record('option');
        $transients = $record('transient');

        Functions\when('get_option')->alias(function (string $name, mixed $default = false) use ($options): mixed {
            $options($name);

            return $this->optionValues[$name] ?? $default;
        });
        Functions\when('update_option')->alias(function (string $name, mixed $value) use ($options): bool {
            $options($name);
            $this->optionValues[$name] = $value;

            return true;
        });
        Functions\when('delete_option')->alias(function (string $name) use ($options): bool {
            $options($name);
            unset($this->optionValues[$name]);

            return true;
        });
        Functions\when('get_transient')->alias(function (string $name) use ($transients): bool {
            $transients($name);

            return false;
        });
        Functions\when('set_transient')->alias(function (string $name) use ($transients): bool {
            $transients($name);

            return true;
        });
        Functions\when('delete_transient')->alias(function (string $name) use ($transients): bool {
            $transients($name);

            return true;
        });
        Functions\when('wp_next_scheduled')->alias(function (string $hook): bool {
            $this->touched[] = 'cron:'.$hook;

            return false;
        });
        Functions\when('wp_schedule_single_event')->alias(function (int $time, string $hook): bool {
            $this->touched[] = 'cron:'.$hook;

            return true;
        });
        Functions\when('wp_is_post_revision')->justReturn(false);
        Functions\when('wp_is_post_autosave')->justReturn(false);
        Functions\when('get_post_type')->justReturn('post');
        Functions\when('get_post_type_object')->justReturn(null);
        Functions\when('flush_rewrite_rules')->justReturn(null);
        Functions\when('wp_upload_dir')->justReturn(['basedir' => $this->tmp, 'error' => false]);
        Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
        Functions\when('wp_delete_file')->alias(static function (string $path): void {
            is_file($path) && unlink($path);
        });

        $this->useConfiguration(new Configuration(
            settingsOption: 'acme_settings',
            uploadDirectory: 'acme-files',
            cronHook: 'acme_regenerate',
            flushRewriteOption: 'acme_flush',
            lastGeneratedOption: 'acme_last',
            markdownCachePrefix: 'acme_md_',
        ));
    });

    afterEach(function (): void {
        exec('rm -rf '.escapeshellarg($this->tmp));
    });

    it('touches no option, transient, hook or folder of the defaults or of the legacy names', function (): void {
        $this->ai->register();
        $this->ai->requestRewriteFlush();
        $this->ai->maybeFlushRewrites();
        $this->invalidation->scheduleRegeneration(42);
        $this->markdownCache->get(42);
        $this->markdownCache->put(42, '# Markdown');
        $this->ai->settings()->save(['site_description' => 'Acme']);
        $this->ai->regenerate();
        $this->ai->lastGenerated();
        $this->store->readOrGenerate(Artifact::LlmsTxt);

        $touched = array_values(array_unique($this->touched));
        sort($touched);

        expect($touched)->toBe([
            'cron:acme_regenerate',
            'option:acme_flush',
            'option:acme_last',
            'option:acme_settings',
            'transient:acme_md_42',
        ])
            ->and(array_keys($this->optionValues))->toBe(['acme_settings', 'acme_last'])
            ->and(is_dir($this->tmp.'/acme-files'))->toBeTrue()
            ->and(glob($this->tmp.'/*'))->toBe([$this->tmp.'/acme-files']);
    });

    it('writes every file under the configured folder', function (): void {
        $this->ai->regenerate();

        foreach (Artifact::cases() as $artifact) {
            expect($this->tmp.'/acme-files/'.$artifact->value)->toBeReadableFile();
        }
    });

    it('listens on the configured cron hook, and on no other', function (): void {
        $this->ai->register();

        expect(has_action('acme_regenerate', 'Pollora\AiVisibilityCore\Cache\Invalidation->regenerate()'))->not->toBeFalse()
            ->and(has_action('pollora_ai_visibility_regenerate'))->toBeFalse()
            ->and(has_action('ai_visibility_regenerate'))->toBeFalse();
    });

    it('reads its settings from the configured option when it registers', function (): void {
        $this->setOption('acme_settings', ['enable_robots' => false]);
        $this->setOption('pollora_ai_visibility_settings', ['enable_robots' => true]);

        $this->ai->register();

        expect(has_filter('robots_txt'))->toBeFalse();
    });
});
