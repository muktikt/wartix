<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Services\TelegramLinkTokenService;
use PHPUnit\Framework\TestCase;

class TelegramLinkTokenServiceTest extends TestCase
{
    public function test_token_is_long_random_and_telegram_safe(): void
    {
        $service = new TelegramLinkTokenService();
        $event = new Event(['title' => 'Example Event']);

        $first = $service->generate($event);
        $second = $service->generate($event);

        $this->assertSame(48, strlen($first));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $first);
        $this->assertNotSame($first, $second);
        $this->assertStringNotContainsString('example', strtolower($first));
    }
}
