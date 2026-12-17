<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Support;

use Closure;

/**
 * Ends a request with a plain body: the headers, the body, then the end of the script.
 *
 * Every endpoint answers this way, and a request cannot be tested once it has exited. The two
 * effects that cannot be observed from outside, sending a header and ending the script, go
 * through closures that a test replaces; a host never needs to.
 */
final readonly class Responder
{
    /** @var Closure(string, bool): void */
    private Closure $sendHeader;

    /** @var Closure(): never */
    private Closure $terminate;

    /**
     * @param  (Closure(string, bool): void)|null  $sendHeader  Sends one header line; defaults to PHP's header().
     * @param  (Closure(): never)|null  $terminate  Ends the script; defaults to exit.
     */
    public function __construct(?Closure $sendHeader = null, ?Closure $terminate = null)
    {
        $this->sendHeader = $sendHeader ?? static function (string $line, bool $replace): void {
            header($line, $replace);
        };
        $this->terminate = $terminate ?? static function (): never {
            exit;
        };
    }

    /**
     * Send one header line, replacing an earlier header of the same name unless told otherwise.
     */
    public function header(string $line, bool $replace = true): void
    {
        ($this->sendHeader)($line, $replace);
    }

    /**
     * Answer with a body and end the request.
     *
     * @param  list<string>  $headers  Header lines, such as `Content-Type: text/plain; charset=utf-8`.
     */
    public function send(array $headers, string $body): never
    {
        foreach ($headers as $line) {
            $this->header($line);
        }

        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, JSON and Markdown bodies: escaping would corrupt them.

        $this->end();
    }

    /**
     * Answer 404 and end the request.
     */
    public function notFound(): never
    {
        status_header(404);

        $this->end();
    }

    /**
     * End the request.
     */
    public function end(): never
    {
        ($this->terminate)();
    }
}
