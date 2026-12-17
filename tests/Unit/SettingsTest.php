<?php

declare(strict_types=1);

use Pollora\AiVisibilityCore\Configuration;
use Pollora\AiVisibilityCore\Settings;

it('returns the defaults when nothing has been saved', function (): void {
    expect($this->settings->get())->toBe(Settings::defaults());
});

it('keeps every default key when the stored row is partial', function (): void {
    $this->setSettings(['enable_markdown' => false]);

    $settings = $this->settings->get();

    expect($settings)->toHaveKeys(array_keys(Settings::defaults()))
        ->and($settings['enable_markdown'])->toBeFalse()
        ->and($settings['enable_robots'])->toBeTrue();
});

it('falls back to the defaults when the option row is not an array', function (): void {
    $this->setSettings([]);
    $this->setOption($this->configuration->settingsOption, 'corrupted-by-a-migration');

    expect($this->settings->get())->toBe(Settings::defaults());
});

describe('type coercion', function (): void {
    it('coerces truthy and falsy stored values to booleans', function (mixed $stored, bool $expected): void {
        $this->setSettings(['enable_robots' => $stored]);

        expect($this->settings->get()['enable_robots'])->toBe($expected);
    })->with([
        'checkbox on' => ['1', true],
        'checkbox off' => ['0', false],
        'empty string' => ['', false],
        'integer one' => [1, true],
        'integer zero' => [0, false],
        'null' => [null, false],
    ]);

    it('replaces a non-string description with the default', function (): void {
        $this->setSettings(['site_description' => ['unexpected', 'array']]);

        expect($this->settings->get()['site_description'])->toBe('');
    });

    it('drops non-string entries from list settings', function (): void {
        $this->setSettings(['crawlers_block' => ['CCBot', 42, null, '', 'Bytespider', ['nested']]]);

        expect($this->settings->get()['crawlers_block'])->toBe(['CCBot', 'Bytespider']);
    });

    it('returns a list, not a sparse array, after filtering', function (): void {
        $this->setSettings(['post_types' => [3 => 'post', 7 => 'page']]);

        expect($this->settings->get()['post_types'])->toBe(['post', 'page'])
            ->and(array_is_list($this->settings->get()['post_types']))->toBeTrue();
    });

    it('honours an explicitly emptied post type list', function (): void {
        $this->setSettings(['post_types' => []]);

        expect($this->settings->get()['post_types'])->toBe([]);
    });

    it('restores the default list when the stored value is not an array', function (): void {
        $this->setSettings(['post_types' => 'post,page']);

        expect($this->settings->get()['post_types'])->toBe(['post', 'page']);
    });
});

describe('posts_per_type bounds', function (): void {
    it('clamps the stored value into range', function (mixed $stored, int $expected): void {
        $this->setSettings(['posts_per_type' => $stored]);

        expect($this->settings->get()['posts_per_type'])->toBe($expected);
    })->with([
        'below the floor' => [0, Settings::MIN_POSTS_PER_TYPE],
        'negative' => [-25, Settings::MIN_POSTS_PER_TYPE],
        'above the ceiling' => [10_000, Settings::MAX_POSTS_PER_TYPE],
        'numeric string' => ['75', 75],
        'in range' => [12, 12],
        'not numeric' => ['many', 50],
        'float' => [12.9, 12],
    ]);
});

it('never lets a corrupt row reach a consumer as the wrong type', function (): void {
    $this->setSettings([
        'enable_llms_txt' => 'yes',
        'post_types' => null,
        'posts_per_type' => 'lots',
        'identity_socials' => 'https://example.com',
        'identity_email' => false,
    ]);

    $settings = $this->settings->get();

    expect($settings['enable_llms_txt'])->toBeBool()
        ->and($settings['post_types'])->toBeArray()
        ->and($settings['posts_per_type'])->toBeInt()
        ->and($settings['identity_socials'])->toBeArray()
        ->and($settings['identity_email'])->toBeString();
});

describe('the option the settings live in', function (): void {
    it('is the one the configuration names', function (): void {
        expect($this->settings->optionName())->toBe('pollora_ai_visibility_settings');

        $this->useConfiguration(Configuration::legacy());

        expect($this->settings->optionName())->toBe('ai_visibility_settings');
    });

    it('reads the row of the configured option, and only that one', function (): void {
        $this->useConfiguration(new Configuration(settingsOption: 'my_plugin_ai'));
        $this->setOption('my_plugin_ai', ['site_description' => 'Custom']);
        $this->setOption('pollora_ai_visibility_settings', ['site_description' => 'Default key']);
        $this->setOption('ai_visibility_settings', ['site_description' => 'Legacy key']);

        expect($this->settings->get()['site_description'])->toBe('Custom');
    });

    it('does not fall back to another configuration\'s row when its own is missing', function (): void {
        $this->useConfiguration(new Configuration(settingsOption: 'my_plugin_ai'));
        $this->setOption('pollora_ai_visibility_settings', ['enable_robots' => false]);
        $this->setOption('ai_visibility_settings', ['enable_robots' => false]);

        expect($this->settings->get())->toBe(Settings::defaults());
    });
});

describe('save', function (): void {
    it('writes the normalised settings to the configured option and returns them', function (): void {
        $this->useConfiguration(new Configuration(settingsOption: 'my_plugin_ai'));

        $saved = $this->settings->save(['posts_per_type' => 9000, 'post_types' => ['post', 7], 'enable_robots' => '0']);

        expect($saved['posts_per_type'])->toBe(Settings::MAX_POSTS_PER_TYPE)
            ->and($saved['post_types'])->toBe(['post'])
            ->and($saved['enable_robots'])->toBeFalse()
            ->and($this->optionValues)->toBe(['my_plugin_ai' => $saved])
            ->and($this->settings->get())->toBe($saved);
    });

    it('writes nothing under the default name when a custom one is given', function (): void {
        $this->useConfiguration(new Configuration(settingsOption: 'my_plugin_ai'));

        $this->settings->save([]);

        expect(array_keys($this->optionValues))->toBe(['my_plugin_ai']);
    });
});

describe('corrupt rows', function (): void {
    it('degrades every kind of corrupt row to the defaults', function (mixed $row): void {
        $this->setOption('pollora_ai_visibility_settings', $row);

        expect($this->settings->get())->toBe(Settings::defaults());
    })->with([
        'string' => 'corrupted-by-a-migration',
        'integer' => 42,
        'false' => false,
        'null' => null,
        'true' => true,
    ]);

    it('normalises a row whose every value has the wrong type', function (): void {
        $this->setSettings([
            'enable_abilities' => [],
            'site_description' => 12,
            'post_types' => 'post',
            'posts_per_type' => [],
            'crawlers_allow' => new stdClass,
            'crawlers_block' => 1.5,
            'identity_email' => null,
            'identity_socials' => ['https://a.example', 3, ''],
        ]);

        $settings = $this->settings->get();

        expect($settings['enable_abilities'])->toBeFalse()
            ->and($settings['site_description'])->toBe('')
            ->and($settings['post_types'])->toBe(['post', 'page'])
            ->and($settings['posts_per_type'])->toBe(Settings::DEFAULT_POSTS_PER_TYPE)
            ->and($settings['crawlers_allow'])->toBe(Settings::defaults()['crawlers_allow'])
            ->and($settings['crawlers_block'])->toBe(Settings::defaults()['crawlers_block'])
            ->and($settings['identity_email'])->toBe('')
            ->and($settings['identity_socials'])->toBe(['https://a.example']);
    });

    it('bounds posts_per_type to 1..200 whatever the shape', function (): void {
        expect(Settings::MIN_POSTS_PER_TYPE)->toBe(1)
            ->and(Settings::MAX_POSTS_PER_TYPE)->toBe(200)
            ->and(Settings::normalize(['posts_per_type' => 1])['posts_per_type'])->toBe(1)
            ->and(Settings::normalize(['posts_per_type' => 200])['posts_per_type'])->toBe(200)
            ->and(Settings::normalize(['posts_per_type' => 201])['posts_per_type'])->toBe(200)
            ->and(Settings::normalize(['posts_per_type' => '0'])['posts_per_type'])->toBe(1);
    });
});

it('starts a new site with these settings', function (): void {
    expect(Settings::defaults())->toBe([
        'enable_llms_txt' => true,
        'enable_markdown' => true,
        'enable_robots' => true,
        'enable_discovery' => true,
        'enable_abilities' => true,
        'site_description' => '',
        'post_types' => ['post', 'page'],
        'posts_per_type' => 50,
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
        'crawlers_block' => ['CCBot', 'Bytespider'],
        'identity_email' => '',
        'identity_socials' => [],
    ]);
});

it('keeps every key it knows, and none it does not', function (): void {
    expect(array_keys(Settings::normalize(['unknown' => 1, 'enable_robots' => false])))->toBe(array_keys(Settings::defaults()));
});

it('lets an explicit false switch a feature off', function (string $feature): void {
    expect(Settings::normalize([$feature => false])[$feature])->toBeFalse()
        ->and(Settings::normalize([])[$feature])->toBeTrue();
})->with(['enable_llms_txt', 'enable_markdown', 'enable_robots', 'enable_discovery', 'enable_abilities']);
