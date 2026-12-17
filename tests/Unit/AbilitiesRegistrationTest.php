<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Abilities\Registration;
use Pollora\AiVisibilityCore\Artifact;

beforeEach(function (): void {
    $this->abilities = [];
    $this->categories = [];

    Functions\when('wp_register_ability')->alias(function (string $name, array $args) {
        $this->abilities[$name] = $args;

        return null;
    });
    Functions\when('wp_register_ability_category')->alias(function (string $slug, array $args) {
        $this->categories[$slug] = $args;

        return null;
    });

    (new Registration($this->settings, $this->store, $this->invalidation))->registerCategories();
    (new Registration($this->settings, $this->store, $this->invalidation))->registerAbilities();
});

it('registers a single namespaced category', function (): void {
    expect($this->categories)->toHaveCount(1)
        ->and($this->categories)->toHaveKey('ai-visibility')
        ->and($this->categories['ai-visibility'])->toHaveKeys(['label', 'description']);
});

it('registers exactly the three documented abilities', function (): void {
    expect(array_keys($this->abilities))->toBe([
        'ai-visibility/get-llms-txt',
        'ai-visibility/regenerate',
        'ai-visibility/get-site-summary',
    ]);
});

it('namespaces every ability under the plugin', function (): void {
    foreach (array_keys($this->abilities) as $name) {
        expect($name)->toStartWith('ai-visibility/');
    }
});

it('files every ability under its own category', function (): void {
    foreach ($this->abilities as $ability) {
        expect($ability['category'])->toBe('ai-visibility');
    }
});

it('gives every ability a label, a description and an input schema', function (): void {
    foreach ($this->abilities as $name => $ability) {
        expect($ability)->toHaveKeys(['label', 'description', 'input_schema', 'execute_callback', 'permission_callback'], $name)
            ->and($ability['label'])->not->toBe('')
            ->and($ability['description'])->not->toBe('')
            ->and($ability['input_schema']['type'])->toBe('object');
    }
});

describe('permissions', function (): void {
    it('guards every ability with a capability check', function (): void {
        foreach ($this->abilities as $ability) {
            Functions\expect('current_user_can')->once()->andReturn(true);

            expect(($ability['permission_callback'])())->toBeTrue();
        }
    });

    it('requires manage_options to regenerate, and only read to look', function (): void {
        $required = [];
        Functions\when('current_user_can')->alias(static function (string $capability) use (&$required): bool {
            $required[] = $capability;

            return true;
        });

        foreach ($this->abilities as $ability) {
            ($ability['permission_callback'])();
        }

        expect($required)->toBe(['read', 'manage_options', 'read']);
    });

    it('refuses when the capability is absent', function (): void {
        Functions\when('current_user_can')->justReturn(false);

        foreach ($this->abilities as $ability) {
            expect(($ability['permission_callback'])())->toBeFalse();
        }
    });
});

describe('exposure to MCP', function (): void {
    it('marks every ability public so an MCP client can discover it', function (): void {
        foreach ($this->abilities as $ability) {
            expect($ability['meta']['mcp']['public'])->toBeTrue();
        }
    });
});

describe('get-site-summary', function (): void {
    it('reports the site identity and the counts of tracked types', function (): void {
        $this->setSettings(['post_types' => ['post', 'page']]);
        Functions\when('wp_count_posts')->alias(
            static fn (string $type): object => (object) ['publish' => $type === 'post' ? '12' : 3],
        );

        $summary = ($this->abilities['ai-visibility/get-site-summary']['execute_callback'])();

        expect($summary['name'])->toBe('Example Site')
            ->and($summary['url'])->toBe('https://example.test/')
            ->and($summary['language'])->toBe('en-US')
            ->and($summary['post_counts'])->toBe(['post' => 12, 'page' => 3])
            ->and($summary['llms_txt'])->toBe('https://example.test/llms.txt')
            ->and($summary['ai_txt'])->toBe('https://example.test/.well-known/ai.txt');
    });

    it('survives a post type wp_count_posts knows nothing about', function (): void {
        $this->setSettings(['post_types' => ['ghost']]);
        Functions\when('wp_count_posts')->justReturn(null);

        $summary = ($this->abilities['ai-visibility/get-site-summary']['execute_callback'])();

        expect($summary['post_counts'])->toBe(['ghost' => 0]);
    });
});

describe('get-llms-txt', function (): void {
    it('returns the stored llms.txt', function (): void {
        $tmp = sys_get_temp_dir().'/ai-visibility-abilities-'.bin2hex(random_bytes(6));
        mkdir($tmp, 0o777, true);
        Functions\when('wp_upload_dir')->justReturn(['basedir' => $tmp, 'error' => false]);
        Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
        $this->store->write(Artifact::LlmsTxt, 'stored llms');

        $result = ($this->abilities['ai-visibility/get-llms-txt']['execute_callback'])();

        exec('rm -rf '.escapeshellarg($tmp));

        expect($result)->toBe(['content' => 'stored llms']);
    });
});

describe('regenerate', function (): void {
    beforeEach(function (): void {
        $this->tmp = sys_get_temp_dir().'/ai-visibility-abilities-'.bin2hex(random_bytes(6));
        mkdir($this->tmp, 0o777, true);
        Functions\when('wp_upload_dir')->alias(fn (): array => ['basedir' => $this->tmp, 'error' => false]);
        Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
        Functions\when('get_post_type_object')->justReturn(null);
        Functions\when('wp_date')->justReturn('2026-12-17 10:00:00');
    });

    afterEach(function (): void {
        exec('rm -rf '.escapeshellarg($this->tmp));
    });

    it('regenerates every file and reports success', function (): void {
        $result = ($this->abilities['ai-visibility/regenerate']['execute_callback'])();

        expect($result)->toBe([
            'status' => 'success',
            'generated' => '2026-12-17 10:00:00',
            'files' => ['llms.txt', 'llms-full.txt', 'ai.txt', 'identity.json'],
            'failed' => [],
        ])->and($this->tmp.'/pollora-ai-visibility/llms.txt')->toBeReadableFile();
    });

    it('reports a partial run and names the files it could not write', function (): void {
        Functions\when('wp_upload_dir')->justReturn(['basedir' => '', 'error' => 'read-only']);

        $result = ($this->abilities['ai-visibility/regenerate']['execute_callback'])();

        expect($result['status'])->toBe('partial')
            ->and($result['failed'])->toBe(['llms.txt', 'llms-full.txt', 'ai.txt', 'identity.json']);
    });
});
