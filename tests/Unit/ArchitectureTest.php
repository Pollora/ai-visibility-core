<?php

declare(strict_types=1);

/**
 * Structural rules. These catch the class of mistake that compiles, passes the
 * unit tests, and is only noticed once the library is on somebody else's site.
 */
arch('every source file declares strict types')
    ->expect('Pollora\AiVisibilityCore')
    ->toUseStrictTypes();

arch('classes are final unless there is a reason not to be')
    ->expect('Pollora\AiVisibilityCore')
    ->classes()
    ->toBeFinal();

arch('the library depends on no framework: Laravel and Pollora stay out')
    ->expect('Pollora\AiVisibilityCore')
    ->not->toUse(['Illuminate', 'Laravel', 'Pollora\Framework', 'Pollora\Hook']);

arch('generators depend on no other layer')
    ->expect('Pollora\AiVisibilityCore\Generator')
    ->not->toUse([
        'Pollora\AiVisibilityCore\Cache',
        'Pollora\AiVisibilityCore\Abilities',
    ]);

arch('support helpers stay dependency-free')
    ->expect('Pollora\AiVisibilityCore\Support\Filters')
    ->not->toUse([
        'Pollora\AiVisibilityCore\Endpoint',
        'Pollora\AiVisibilityCore\Generator',
    ]);

arch('nothing debugs in production code')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray', 'error_log', 'phpinfo'])
    ->not->toBeUsed();

arch('no raw SQL')
    ->expect(['mysqli_query', 'mysql_query'])
    ->not->toBeUsed();

arch('no dynamic code execution')
    ->expect(['eval', 'create_function', 'assert', 'extract'])
    ->not->toBeUsed();

arch('no unserialize on anything that could come from a request')
    ->expect('unserialize')
    ->not->toBeUsed();

arch('no outbound HTTP: the library describes the site, it does not call home')
    ->expect(['curl_init', 'file_get_contents', 'fsockopen', 'wp_remote_get', 'wp_remote_post'])
    ->not->toBeUsed()
    ->ignoring([
        // FileStore reads the library's own cache files from disk.
        'Pollora\AiVisibilityCore\Support\FileStore',
    ]);
