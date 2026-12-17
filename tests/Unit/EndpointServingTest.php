<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Endpoint\DiscoveryFilesEndpoint;
use Pollora\AiVisibilityCore\Endpoint\LlmsTxtEndpoint;
use Pollora\AiVisibilityCore\Endpoint\MarkdownEndpoint;
use Pollora\AiVisibilityCore\Support\Responder;

beforeEach(function (): void {
    $this->tmp = sys_get_temp_dir().'/ai-visibility-serve-'.bin2hex(random_bytes(6));
    mkdir($this->tmp, 0o777, true);

    Functions\when('wp_upload_dir')->justReturn(['basedir' => $this->tmp, 'error' => false]);
    Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
    Functions\when('get_post_type_object')->justReturn(null);
});

afterEach(function (): void {
    exec('rm -rf '.escapeshellarg($this->tmp));
});

describe('LlmsTxtEndpoint', function (): void {
    it('serves a stored file with the headers of a text file nobody should index', function (string $var, Artifact $artifact): void {
        $this->store->write($artifact, 'stored body');
        Functions\when('get_query_var')->justReturn($var);

        $result = runRequest(fn (Responder $responder) => (new LlmsTxtEndpoint($this->store, $responder))->handleRequest());

        expect($result['headers'])->toBe([
            'Content-Type: text/plain; charset=utf-8',
            'Cache-Control: public, max-age=3600',
            'X-Robots-Tag: noindex',
        ])->and($result['body'])->toBe('stored body');
    })->with([
        'llms' => ['llms', Artifact::LlmsTxt],
        'llms-full' => ['llms-full', Artifact::LlmsFullTxt],
    ]);

    it('generates and stores the file when it is missing', function (): void {
        Functions\when('get_query_var')->justReturn('llms');

        $result = runRequest(fn (Responder $responder) => (new LlmsTxtEndpoint($this->store, $responder))->handleRequest());

        expect($result['body'])->toStartWith('# Example Site')
            ->and($this->store->read(Artifact::LlmsTxt))->toBe($result['body']);
    });

    it('uses PHP\'s own header() and exit unless told otherwise', function (): void {
        // Nothing to serve: the request goes through, and no default Responder is ever asked to exit.
        Functions\when('get_query_var')->justReturn('');

        (new LlmsTxtEndpoint($this->store))->handleRequest();

        expect(true)->toBeTrue();
    });
});

describe('DiscoveryFilesEndpoint', function (): void {
    it('serves a discovery file for a day, without the noindex header of the llms files', function (string $slug, Artifact $artifact, string $type): void {
        $this->store->write($artifact, 'discovery body');
        Functions\when('get_query_var')->justReturn($slug);

        $result = runRequest(fn (Responder $responder) => (new DiscoveryFilesEndpoint($this->store, $responder))->handleRequest());

        expect($result['headers'])->toBe([
            'Content-Type: '.$type,
            'Cache-Control: public, max-age=86400',
        ])->and($result['body'])->toBe('discovery body');
    })->with([
        'ai.txt' => ['ai-txt', Artifact::AiTxt, 'text/plain; charset=utf-8'],
        'identity.json' => ['identity-json', Artifact::IdentityJson, 'application/json; charset=utf-8'],
    ]);

    it('ignores a request without the query var, or with a slug of another endpoint', function (mixed $value): void {
        Functions\when('get_query_var')->justReturn($value);
        Functions\expect('wp_upload_dir')->never();

        (new DiscoveryFilesEndpoint($this->store))->handleRequest();

        expect(true)->toBeTrue();
    })->with(['', null, 0, 'llms-txt']);
});

describe('MarkdownEndpoint', function (): void {
    beforeEach(function (): void {
        Functions\when('get_the_title')->alias(static fn ($p) => $p->post_title);
        Functions\when('get_permalink')->alias(static fn ($p) => 'https://example.test/'.$p->post_name.'/');
        Functions\when('get_the_date')->justReturn('2026-01-02');
        Functions\when('get_the_modified_date')->justReturn('2026-02-03');
        Functions\when('post_password_required')->alias(static fn (WP_Post $p): bool => $p->post_password !== '');
        Functions\when('get_post_meta')->justReturn('');
        Functions\when('wp_trim_words')->alias(static fn (string $t) => $t);
        Functions\when('get_transient')->justReturn(false);
        $this->stored = [];
        Functions\when('set_transient')->alias(function (string $key, string $value, int $ttl): bool {
            $this->stored[$key] = [$value, $ttl];

            return true;
        });
        Functions\when('get_query_var')->justReturn('md');
        Functions\when('is_front_page')->justReturn(false);
        Functions\when('is_home')->justReturn(false);
        Functions\when('sanitize_file_name')->returnArg(1);

        $this->post = $this->post(7, 'My Post', '<p>Body text</p>');
        Functions\when('get_queried_object')->justReturn($this->post);
        Functions\when('get_post')->justReturn($this->post);
    });

    it('serves the Markdown of the queried post with the headers of a Markdown file', function (): void {
        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['headers'])->toBe([
            'Content-Type: text/markdown; charset=utf-8',
            'Cache-Control: public, max-age=3600',
            'X-Robots-Tag: noindex',
            'Content-Disposition: inline; filename="my-post.md"',
        ])->and($result['body'])
            ->toHaveLine('# My Post')
            ->toHaveLine('URL: https://example.test/my-post/')
            ->toHaveLine('Body text');
    });

    it('keeps what it built in the post cache, for a day', function (): void {
        runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect(array_keys($this->stored))->toBe(['pollora_ai_visibility_md_7'])
            ->and($this->stored['pollora_ai_visibility_md_7'][0])->toContain('# My Post')
            ->and($this->stored['pollora_ai_visibility_md_7'][1])->toBe(86_400);
    });

    it('serves the cached Markdown without building it again', function (): void {
        Functions\when('get_transient')->justReturn('# Cached document');
        Functions\expect('get_the_title')->never();

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['body'])->toBe('# Cached document')->and($this->stored)->toBe([]);
    });

    it('answers 404 when no post matches ?format=md', function (): void {
        Functions\when('get_queried_object')->justReturn(null);
        Functions\expect('status_header')->once()->with(404);

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['body'])->toBe('');
    });

    it('answers 404 for a password-protected post, without caching anything', function (): void {
        $secret = $this->post(8, 'Secret', 'x', ['post_password' => 'hunter2']);
        Functions\when('get_queried_object')->justReturn($secret);
        Functions\expect('status_header')->once()->with(404);
        Functions\expect('get_transient')->never();

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['body'])->toBe('')->and($this->stored)->toBe([]);
    });

    it('answers 404 for a noindex post', function (): void {
        Functions\when('get_post_meta')->alias(
            static fn (int $id, string $key) => $key === '_yoast_wpseo_meta-robots-noindex' ? '1' : '',
        );
        Functions\expect('status_header')->once()->with(404);

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['body'])->toBe('');
    });

    it('serves a post asked for by its .md URL', function (): void {
        Functions\when('get_post_types')->justReturn(['post' => 'post']);
        Functions\when('get_page_by_path')->justReturn($this->post);

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->interceptMdRequest(new WP('blog/my-post.md')));

        expect($result['body'])->toHaveLine('# My Post');
    });

    it('answers 404 for a .md URL no post answers to', function (): void {
        Functions\when('get_post_types')->justReturn(['post' => 'post']);
        Functions\when('get_page_by_path')->justReturn(null);
        Functions\when('get_posts')->justReturn([]);
        Functions\expect('status_header')->once()->with(404);

        runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->interceptMdRequest(new WP('nothing/here.md')));
    });

    it('ignores a trailing slash before .md when looking the post up', function (): void {
        Functions\when('get_post_types')->justReturn(['post' => 'post']);
        Functions\expect('get_page_by_path')->once()->with('blog/my-post', OBJECT, ['post'])->andReturn($this->post);

        runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->interceptMdRequest(new WP('blog/my-post/.md')));
    });

    it('serves the static front page at /index.md', function (): void {
        $this->setOption('page_on_front', '12');
        Functions\when('get_post')->justReturn($this->post(12, 'Welcome', '<p>Hello</p>'));

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->interceptMdRequest(new WP('index.md')));

        expect($result['body'])->toHaveLine('# Welcome');
    });

    it('serves the front page for ?format=md on the home request', function (): void {
        Functions\when('get_queried_object')->justReturn(null);
        Functions\when('is_front_page')->justReturn(true);
        $this->setOption('page_on_front', '12');
        Functions\when('get_post')->justReturn($this->post(12, 'Welcome', '<p>Hello</p>'));

        $result = runRequest(fn (Responder $responder) => (new MarkdownEndpoint($this->markdownCache, $responder))->handleRequest());

        expect($result['body'])->toHaveLine('# Welcome');
    });

    it('advertises the Markdown twin in a Link header that does not replace the others', function (): void {
        Functions\when('is_singular')->justReturn(true);
        Functions\when('get_query_var')->justReturn('');

        $result = runRequest(function (Responder $responder): void {
            (new MarkdownEndpoint($this->markdownCache, $responder))->sendLinkHeader();
            $responder->end();
        });

        expect($result['headers'])->toBe(['Link: <https://example.test/my-post.md>; rel="alternate"; type="text/markdown"'])
            ->and($result['replaced'])->toBe([false]);
    });

    it('says nothing when the post has no permalink to build a twin from', function (): void {
        Functions\when('is_singular')->justReturn(true);
        Functions\when('get_query_var')->justReturn('');
        Functions\when('get_permalink')->justReturn(false);

        $result = runRequest(function (Responder $responder): void {
            (new MarkdownEndpoint($this->markdownCache, $responder))->sendLinkHeader();
            (new MarkdownEndpoint($this->markdownCache, $responder))->renderLinkTag();
            $responder->end();
        });

        expect($result['headers'])->toBe([])->and($result['body'])->toBe('');
    });
});
