<?php

declare(strict_types=1);

use Pollora\AiVisibilityCore\Configuration;
use Pollora\AiVisibilityCore\InvalidConfigurationException;

it('defaults to names of its own, so that a new site collides with nothing', function (): void {
    $configuration = new Configuration;

    expect($configuration->settingsOption)->toBe('pollora_ai_visibility_settings')
        ->and($configuration->uploadDirectory)->toBe('pollora-ai-visibility')
        ->and($configuration->cronHook)->toBe('pollora_ai_visibility_regenerate')
        ->and($configuration->flushRewriteOption)->toBe('pollora_ai_visibility_flush_rewrite')
        ->and($configuration->lastGeneratedOption)->toBe('pollora_ai_visibility_last_generated')
        ->and($configuration->markdownCachePrefix)->toBe('pollora_ai_visibility_md_');
});

it('carries the names the plugin has always used, so that an existing site carries over', function (): void {
    $legacy = Configuration::legacy();

    expect($legacy->settingsOption)->toBe('ai_visibility_settings')
        ->and($legacy->uploadDirectory)->toBe('ai-visibility')
        ->and($legacy->cronHook)->toBe('ai_visibility_regenerate')
        ->and($legacy->flushRewriteOption)->toBe('ai_visibility_flush_rewrite')
        ->and($legacy->lastGeneratedOption)->toBe('ai_visibility_last_generated')
        ->and($legacy->markdownCachePrefix)->toBe('ai_vis_md_');
});

it('accepts a name given by position or by name', function (): void {
    $configuration = new Configuration(cronHook: 'my_cron');

    expect($configuration->cronHook)->toBe('my_cron')
        ->and($configuration->settingsOption)->toBe('pollora_ai_visibility_settings');
});

it('refuses an empty name, and says which', function (string $name): void {
    expect(fn () => new Configuration(...[$name => '']))
        ->toThrow(InvalidConfigurationException::class, sprintf('The name "%s" cannot be empty.', $name));
})->with([
    'settingsOption',
    'uploadDirectory',
    'cronHook',
    'flushRewriteOption',
    'lastGeneratedOption',
    'markdownCachePrefix',
]);

it('is an invalid argument, not a bare exception', function (): void {
    expect(fn () => new Configuration(cronHook: ''))->toThrow(InvalidArgumentException::class);
});

it('accepts a name up to the limit and refuses a longer one', function (): void {
    $longest = str_repeat('a', Configuration::MAX_NAME_LENGTH);

    expect((new Configuration(cronHook: $longest))->cronHook)->toBe($longest)
        ->and((new Configuration(uploadDirectory: $longest))->uploadDirectory)->toBe($longest)
        ->and(fn () => new Configuration(settingsOption: $longest.'a'))
        ->toThrow(InvalidConfigurationException::class, 'The name "settingsOption" is longer than 150 characters.');
});

it('accepts an upload directory that is one folder name', function (string $directory): void {
    expect((new Configuration(uploadDirectory: $directory))->uploadDirectory)->toBe($directory);
})->with(['ai-visibility', 'AI_Visibility', 'v2.files', '7days', 'a']);

it('refuses an upload directory that could leave the uploads directory or is not a folder name', function (string $directory): void {
    expect(fn () => new Configuration(uploadDirectory: $directory))
        ->toThrow(InvalidConfigurationException::class, 'The upload directory must be a single folder name');
})->with([
    'current directory' => '.',
    'parent directory' => '..',
    'climbing' => '../elsewhere',
    'nested' => 'ai/visibility',
    'absolute' => '/etc',
    'backslash' => 'ai\\visibility',
    'leading dot' => '.hidden',
    'leading dash' => '-rf',
    'space' => 'ai visibility',
    'trailing newline' => "ai-visibility\n",
    'null byte' => "ai\0visibility",
]);
