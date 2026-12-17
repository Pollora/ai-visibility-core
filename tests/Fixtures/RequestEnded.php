<?php

declare(strict_types=1);

namespace Pollora\AiVisibilityCore\Tests\Fixtures;

use RuntimeException;

/**
 * Thrown by a test Responder where production code would end the script.
 */
final class RequestEnded extends RuntimeException {}
