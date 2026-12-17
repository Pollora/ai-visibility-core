<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Artifact;
use Pollora\AiVisibilityCore\Configuration;

/**
 * These tests hit a real temporary directory rather than a virtual filesystem:
 * the atomic write depends on rename() semantics, which only a real one has.
 */
beforeEach(function (): void {
    $this->uploads = sys_get_temp_dir().'/ai-visibility-tests-'.bin2hex(random_bytes(6));
    mkdir($this->uploads.'/pollora-ai-visibility', 0o777, true);

    Functions\when('wp_upload_dir')->alias(fn (): array => [
        'basedir' => $this->uploads,
        'error' => false,
    ]);
    Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
    Functions\when('wp_delete_file')->alias(static function (string $path): void {
        if (is_file($path)) {
            unlink($path);
        }
    });
});

afterEach(function (): void {
    if (is_dir($this->uploads)) {
        exec('rm -rf '.escapeshellarg($this->uploads));
    }
});

it('writes and reads a file back verbatim', function (): void {
    $contents = "# Example Site\n\n> Tagline with émoji 🎉 and a trailing newline\n";

    expect($this->store->write(Artifact::LlmsTxt, $contents))->toBeTrue()
        ->and($this->store->read(Artifact::LlmsTxt))->toBe($contents);
});

it('reports null for a file that was never written', function (): void {
    expect($this->store->read(Artifact::AiTxt))->toBeNull();
});

it('leaves no temporary files behind after a successful write', function (): void {
    $this->store->write(Artifact::LlmsTxt, 'content');

    $leftovers = glob($this->uploads.'/pollora-ai-visibility/*.tmp');

    expect($leftovers)->toBe([]);
});

it('overwrites an existing file rather than appending', function (): void {
    $this->store->write(Artifact::LlmsTxt, 'first version, quite long');
    $this->store->write(Artifact::LlmsTxt, 'second');

    expect($this->store->read(Artifact::LlmsTxt))->toBe('second');
});

it('reports failure instead of throwing when the uploads directory is unusable', function (): void {
    Functions\when('wp_upload_dir')->justReturn(['error' => 'No space left on device', 'basedir' => '']);

    expect($this->store->write(Artifact::LlmsTxt, 'content'))->toBeFalse()
        ->and($this->store->read(Artifact::LlmsTxt))->toBeNull()
        ->and($this->store->stat(Artifact::LlmsTxt))->toBeNull();
});

describe('readOrGenerate', function (): void {
    it('serves the cached file without regenerating', function (): void {
        $this->store->write(Artifact::LlmsTxt, 'cached body');

        // No generator stubs are registered: calling one would fail the test.
        expect($this->store->readOrGenerate(Artifact::LlmsTxt))->toBe('cached body');
    });

    it('generates and caches when the file is missing', function (): void {
        Functions\when('get_post_type_object')->justReturn(null);

        $generated = $this->store->readOrGenerate(Artifact::LlmsTxt);

        expect($generated)->toContain('# Example Site')
            ->and($this->store->read(Artifact::LlmsTxt))->toBe($generated);
    });

    it('still returns content when the cache cannot be written', function (): void {
        Functions\when('wp_upload_dir')->justReturn(['error' => 'read-only', 'basedir' => '']);
        Functions\when('get_post_type_object')->justReturn(null);

        expect($this->store->readOrGenerate(Artifact::LlmsTxt))->toContain('# Example Site');
    });
});

describe('stat', function (): void {
    it('reports the size of a written file', function (): void {
        $this->store->write(Artifact::AiTxt, str_repeat('x', 128));

        $stat = $this->store->stat(Artifact::AiTxt);

        expect($stat)->not->toBeNull()
            ->and($stat['size'])->toBe(128)
            ->and($stat['mtime'])->toBeGreaterThan(0);
    });

    it('returns null for a missing file', function (): void {
        expect($this->store->stat(Artifact::IdentityJson))->toBeNull();
    });
});

it('purges every generated file', function (): void {
    foreach (Artifact::cases() as $artifact) {
        $this->store->write($artifact, 'content');
    }

    $this->store->purge();

    foreach (Artifact::cases() as $artifact) {
        expect($this->store->read($artifact))->toBeNull();
    }
});

it('creates the plugin subdirectory when it does not exist yet', function (): void {
    exec('rm -rf '.escapeshellarg($this->uploads.'/pollora-ai-visibility'));

    expect($this->store->write(Artifact::LlmsTxt, 'content'))->toBeTrue()
        ->and(is_dir($this->uploads.'/pollora-ai-visibility'))->toBeTrue();
});

describe('failures', function (): void {
    it('reports failure when the temporary file cannot be written', function (): void {
        chmod($this->uploads.'/pollora-ai-visibility', 0o500);

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        $written = $this->store->write(Artifact::LlmsTxt, 'content');
        restore_error_handler();

        chmod($this->uploads.'/pollora-ai-visibility', 0o700);

        expect($written)->toBeFalse()->and($warnings)->not->toBeEmpty();
    })->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root ignores directory permissions');

    it('removes its temporary file and reports failure when it cannot move it into place', function (): void {
        // A directory where the file belongs: rename() cannot replace it.
        mkdir($this->uploads.'/pollora-ai-visibility/llms.txt');

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        $written = $this->store->write(Artifact::LlmsTxt, 'content');
        restore_error_handler();

        expect($written)->toBeFalse()
            ->and($warnings)->not->toBeEmpty()
            ->and(glob($this->uploads.'/pollora-ai-visibility/*.tmp'))->toBe([]);
    });
});

it('writes under the configured folder, not under a default or legacy one', function (): void {
    $this->useConfiguration(new Configuration(uploadDirectory: 'acme-files'));

    $this->store->write(Artifact::LlmsTxt, 'content');

    expect($this->uploads.'/acme-files/llms.txt')->toBeReadableFile()
        ->and(is_dir($this->uploads.'/ai-visibility'))->toBeFalse()
        ->and(is_dir($this->uploads.'/pollora-ai-visibility'))->toBeTrue();
});
