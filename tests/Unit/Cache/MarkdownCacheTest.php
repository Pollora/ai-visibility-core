<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Cache\MarkdownCache;
use Pollora\AiVisibilityCore\Configuration;

it('keeps the Markdown of a post under the configured prefix for a day', function (): void {
    $cache = new MarkdownCache(new Configuration(markdownCachePrefix: 'my_md_'));

    Functions\expect('set_transient')->once()->with('my_md_512', '# Title', DAY_IN_SECONDS);

    $cache->put(512, '# Title');
});

it('reads the transient of that post', function (): void {
    Functions\expect('get_transient')->once()->with('pollora_ai_visibility_md_7')->andReturn('# Cached');

    expect((new MarkdownCache(new Configuration))->get(7))->toBe('# Cached');
});

it('treats a missing, empty or foreign value as no cache', function (mixed $stored): void {
    Functions\when('get_transient')->justReturn($stored);

    expect((new MarkdownCache(new Configuration))->get(7))->toBeNull();
})->with([
    'missing' => false,
    'empty' => '',
    'array' => [['x']],
    'integer' => 5,
]);

it('drops the transient of exactly that post', function (): void {
    Functions\expect('delete_transient')->once()->with('ai_vis_md_512');

    (new MarkdownCache(Configuration::legacy()))->forget(512);
});

it('lasts a day', function (): void {
    expect(MarkdownCache::TTL)->toBe(86_400);
});
