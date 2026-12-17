<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Endpoint;

use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Support\FileStore;
use Pollora\AiVisibilityCore\Support\Responder;

/**
 * Serves llms.txt and llms-full.txt via WordPress rewrite rules.
 * Files are served from static cache on disk when available.
 */
final readonly class LlmsTxtEndpoint
{
    public const string QUERY_VAR = 'ai_visibility_file';

    private Responder $responder;

    public function __construct(private FileStore $store, ?Responder $responder = null)
    {
        $this->responder = $responder ?? new Responder;
    }

    public function registerRewriteRules(): void
    {
        add_rewrite_rule('^llms\.txt$', 'index.php?'.self::QUERY_VAR.'=llms', 'top');
        add_rewrite_rule('^llms-full\.txt$', 'index.php?'.self::QUERY_VAR.'=llms-full', 'top');

        add_filter('query_vars', [$this, 'registerQueryVar']);
    }

    /**
     * @param  array<int, string>  $vars
     * @return array<int, string>
     */
    public function registerQueryVar(array $vars): array
    {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    public function handleRequest(): void
    {
        $artifact = self::resolve(get_query_var(self::QUERY_VAR));

        if (! $artifact instanceof Artifact) {
            return;
        }

        $this->serve($artifact, $this->store->readOrGenerate($artifact));
    }

    /**
     * Map the query var to the file it stands for.
     */
    private static function resolve(mixed $queryVar): ?Artifact
    {
        return match ($queryVar) {
            'llms' => Artifact::LlmsTxt,
            'llms-full' => Artifact::LlmsFullTxt,
            default => null,
        };
    }

    private function serve(Artifact $artifact, string $content): never
    {
        $this->responder->send([
            'Content-Type: '.$artifact->contentType(),
            'Cache-Control: public, max-age='.$artifact->maxAge(),
            'X-Robots-Tag: noindex',
        ], $content);
    }
}
