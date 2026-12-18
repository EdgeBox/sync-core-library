<?php

declare(strict_types=1);

namespace EdgeBox\SyncCore\Tests;

use EdgeBox\SyncCore\Helpers\EmbedResult;
use EdgeBox\SyncCore\Tests\Support\TestApplication;
use EdgeBox\SyncCore\V2\Embed\EmbedService;
use EdgeBox\SyncCore\V2\SyncCore;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class MigrateEmbedTest extends TestCase
{
    public function testMigrateRendersNothingAndSendsNoRequest(): void
    {
        // An empty queue: any request the embed made would fail the test.
        $handler = HandlerStack::create(new MockHandler([]));
        $core = new SyncCore(new TestApplication(new Client(['handler' => $handler])), 'https://core.example.com/sync-core');

        $result = (new EmbedService($core))->migrate(['pools' => [], 'flows' => [], 'settings' => []])->run();

        $this->assertInstanceOf(EmbedResult::class, $result);
        $this->assertSame('', $result->getRenderedHtml());
        $this->assertNull($result->getRedirectUrl());
    }

    public function testTheSitePageNoLongerForwardsMigrated(): void
    {
        $handler = HandlerStack::create(new MockHandler([]));
        $core = new SyncCore(new TestApplication(new Client(['handler' => $handler])), 'https://core.example.com/sync-core');

        $html = (new EmbedService($core))->registerSite(['migrated' => true])->run()->getRenderedHtml();

        $this->assertStringNotContainsString('"migrated"', $html);
        $this->assertStringNotContainsString('.migration-form', $html);
    }
}
