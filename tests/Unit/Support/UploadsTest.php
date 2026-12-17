<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\AiVisibilityCore\Configuration;
use Pollora\AiVisibilityCore\Support\Uploads;

beforeEach(function (): void {
    $this->basedir = sys_get_temp_dir().'/ai-visibility-uploads-'.bin2hex(random_bytes(6));
    mkdir($this->basedir, 0o777, true);

    Functions\when('wp_upload_dir')->alias(fn (): array => ['basedir' => $this->basedir, 'error' => false]);
    Functions\when('wp_mkdir_p')->alias(static fn (string $dir): bool => is_dir($dir) || mkdir($dir, 0o777, true));
});

afterEach(function (): void {
    exec('rm -rf '.escapeshellarg($this->basedir));
});

it('puts the files in the configured folder of the uploads directory, and creates it', function (): void {
    $uploads = new Uploads(new Configuration(uploadDirectory: 'my-files'));

    expect($uploads->directory())->toBe($this->basedir.'/my-files')
        ->and(is_dir($this->basedir.'/my-files'))->toBeTrue()
        ->and(is_dir($this->basedir.'/pollora-ai-visibility'))->toBeFalse()
        ->and(is_dir($this->basedir.'/ai-visibility'))->toBeFalse();
});

it('follows wherever WordPress keeps its uploads, whatever the layout', function (string $layout): void {
    $base = $this->basedir.'/'.$layout;
    mkdir($base, 0o777, true);
    Functions\when('wp_upload_dir')->justReturn(['basedir' => $base, 'error' => false]);

    expect((new Uploads(new Configuration))->path('llms.txt'))->toBe($base.'/pollora-ai-visibility/llms.txt');
})->with(['wp-content/uploads', 'web/app/uploads', 'public/content/uploads']);

it('reuses an existing folder without asking WordPress to create it', function (): void {
    mkdir($this->basedir.'/pollora-ai-visibility');
    Functions\expect('wp_mkdir_p')->never();

    expect((new Uploads(new Configuration))->directory())->toBe($this->basedir.'/pollora-ai-visibility');
});

it('has no location when WordPress reports an error', function (): void {
    Functions\when('wp_upload_dir')->justReturn(['error' => 'Disk full', 'basedir' => $this->basedir]);
    $uploads = new Uploads(new Configuration);

    expect($uploads->directory())->toBeNull()
        ->and($uploads->path('llms.txt'))->toBeNull();
});

it('has no location when WordPress gives no base directory', function (): void {
    Functions\when('wp_upload_dir')->justReturn(['error' => false, 'basedir' => '']);

    expect((new Uploads(new Configuration))->directory())->toBeNull();
});

it('has no location when the folder cannot be created', function (): void {
    Functions\when('wp_mkdir_p')->justReturn(false);

    expect((new Uploads(new Configuration))->directory())->toBeNull();
});
