<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Support;

use LogicException;
use Middag\WordPress\Http\Contract\ResponseEmitterInterface;

/**
 * A response emitter that records what it would send.
 */
final class RecordingEmitter implements ResponseEmitterInterface
{
    public ?int $status = null;

    /** @var array<string, list<string>> */
    public array $headers = [];

    public string $body = '';

    public function status(int $code): void
    {
        $this->status = $code;
    }

    public function header(string $name, string $value): void
    {
        $this->headers[$name][] = $value;
    }

    public function redirect(string $url): void
    {
        $this->headers['Location'][] = $url;
    }

    public function write(string $body): void
    {
        $this->body .= $body;
    }

    public function terminate(): never
    {
        throw new LogicException('terminate() is not expected in this test.');
    }
}
