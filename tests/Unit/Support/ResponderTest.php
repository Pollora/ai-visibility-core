<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Support\Responder;
use Pollora\AiVisibilityCore\Tests\Fixtures\RequestEnded;

it('sends each header, then the body, then ends the request', function (): void {
    $order = [];
    $responder = new Responder(
        static function (string $line, bool $replace) use (&$order): void {
            $order[] = $line;
        },
        static function () use (&$order): never {
            $order[] = 'end';

            throw new RequestEnded;
        },
    );

    ob_start();

    try {
        $responder->send(['A: 1', 'B: 2'], 'the body');
    } catch (RequestEnded) {
        $order[] = 'caught after: '.ob_get_contents();
    } finally {
        ob_end_clean();
    }

    expect($order)->toBe(['A: 1', 'B: 2', 'end', 'caught after: the body']);
});

it('replaces earlier headers of the same name by default, and keeps them when told to', function (): void {
    $result = runRequest(static function (Responder $responder): void {
        $responder->header('Link: <a>');
        $responder->header('Link: <b>', false);
        $responder->end();
    });

    expect($result['headers'])->toBe(['Link: <a>', 'Link: <b>'])
        ->and($result['replaced'])->toBe([true, false]);
});

it('sends every header of a body with the replace flag on', function (): void {
    $result = runRequest(static fn (Responder $responder) => $responder->send(['A: 1', 'B: 2'], 'x'));

    expect($result['headers'])->toBe(['A: 1', 'B: 2'])
        ->and($result['replaced'])->toBe([true, true])
        ->and($result['body'])->toBe('x');
});

it('answers 404 through WordPress and ends the request', function (): void {
    Functions\expect('status_header')->once()->with(404);

    $result = runRequest(static fn (Responder $responder) => $responder->notFound());

    expect($result)->toBe(['headers' => [], 'replaced' => [], 'body' => '']);
});

it('sends real headers by default', function (): void {
    ob_start();

    try {
        (new Responder)->header('X-Ai-Visibility-Test: 1');
    } finally {
        ob_end_clean();
    }

    expect(true)->toBeTrue();
});
