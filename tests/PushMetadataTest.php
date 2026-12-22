<?php

declare(strict_types=1);

namespace EdgeBox\SyncCore\Tests;

use EdgeBox\SyncCore\Interfaces\Syndication\IPushSingle;
use EdgeBox\SyncCore\V2\Raw\ObjectSerializer;
use EdgeBox\SyncCore\V2\Syndication\SyndicationService;

/**
 * The public and private metadata of a pushed entity, as ObjectSerializer
 * writes the request body.
 *
 * @internal
 */
final class PushMetadataTest extends SyncCoreTestCase
{
    public function testAFilledMapIsSentAsAnObjectOfTexts(): void
    {
        $push = $this->push()
            ->setPublicMetadata(['department' => 'Invented Department'])
            ->setPrivateMetadata(['reviewer' => 'Invented Reviewer'])
        ;

        $body = $this->serialized($push);

        $this->assertEquals((object) ['department' => 'Invented Department'], $body->publicMetadata);
        $this->assertEquals((object) ['reviewer' => 'Invented Reviewer'], $body->privateMetadata);
    }

    public function testAnEmptyMapSendsNothing(): void
    {
        $body = $this->serialized($this->push()->setPublicMetadata([])->setPrivateMetadata([]));

        $this->assertObjectNotHasProperty('publicMetadata', $body);
        $this->assertObjectNotHasProperty('privateMetadata', $body);
    }

    public function testAnEmptyMapAfterAFilledOneSendsNull(): void
    {
        $push = $this->push()
            ->setPublicMetadata(['department' => 'Invented Department'])
            ->setPrivateMetadata(['reviewer' => 'Invented Reviewer'])
            ->setPublicMetadata([])
            ->setPrivateMetadata([])
        ;

        $body = $this->serialized($push);

        $this->assertObjectHasProperty('publicMetadata', $body);
        $this->assertNull($body->publicMetadata);
        $this->assertObjectHasProperty('privateMetadata', $body);
        $this->assertNull($body->privateMetadata);
    }

    public function testAValueThatIsNotTextIsRefused(): void
    {
        $push = $this->push();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The metadata value for "count" must be a string, int given.');

        $push->setPublicMetadata(['count' => 3]);
    }

    public function testAPrivateValueThatIsNotTextIsRefused(): void
    {
        $push = $this->push();

        $this->expectException(\InvalidArgumentException::class);

        $push->setPrivateMetadata(['reviewer' => ['Invented Reviewer']]);
    }

    public function testIntegerKeysStillGiveAJsonObject(): void
    {
        $json = json_encode(ObjectSerializer::sanitizeForSerialization($this->push()->setPublicMetadata(['first', 'second'])->getData()));

        $this->assertIsString($json);
        $this->assertStringContainsString('"publicMetadata":{"0":"first","1":"second"}', $json);
    }

    private function push(): IPushSingle
    {
        $service = new SyndicationService($this->syncCoreWithResponses([]));

        return $service->pushSingle('articles', 'node', 'article', 'article-version', 'en', '77777777-7777-4777-8777-777777777777', '7');
    }

    /**
     * The request body ObjectSerializer writes for the pushed entity, decoded
     * with JSON objects as objects so a map is told apart from a list.
     */
    private function serialized(IPushSingle $push): \stdClass
    {
        $body = json_decode((string) json_encode(ObjectSerializer::sanitizeForSerialization($push->getData())));
        $this->assertInstanceOf(\stdClass::class, $body);

        return $body;
    }
}
