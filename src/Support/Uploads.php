<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Support;

use Pollora\AiVisibilityCore\Configuration;

/**
 * Where the generated files live: a directory inside the site's uploads directory.
 *
 * The location always comes from wp_upload_dir(), so it follows a relocated content directory
 * (Bedrock's `web/app`, a Pollora `public/content`, a filtered `upload_dir`).
 */
final readonly class Uploads
{
    public function __construct(private Configuration $configuration) {}

    /**
     * Absolute path to the directory holding the generated files.
     *
     * Returns null when the uploads directory is unusable (read-only mount, disk full, filtered to
     * an invalid path) so callers can fall back to generating on the fly rather than writing into
     * the void.
     */
    public function directory(): ?string
    {
        $uploads = wp_upload_dir();

        if (! empty($uploads['error']) || empty($uploads['basedir'])) {
            return null;
        }

        $dir = $uploads['basedir'].'/'.$this->configuration->uploadDirectory;

        if (! is_dir($dir) && ! wp_mkdir_p($dir)) {
            return null;
        }

        return $dir;
    }

    /**
     * Absolute path of one generated file, or null when it cannot be located.
     */
    public function path(string $filename): ?string
    {
        $dir = $this->directory();

        return $dir === null ? null : $dir.'/'.$filename;
    }
}
