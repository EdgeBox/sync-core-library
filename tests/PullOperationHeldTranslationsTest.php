<?php

declare(strict_types=1);

namespace EdgeBox\SyncCore\Tests;

use EdgeBox\SyncCore\V2\Syndication\PullOperation;

/**
 * The pull response body lists exactly the translations the site holds.
 *
 * @internal
 */
final class PullOperationHeldTranslationsTest extends SyncCoreTestCase
{
    private const DEEP_LINK = 'https://site.example.com/node/1';

    private const TARGET_UUID = '11111111-2222-4333-8444-555555555555';

    private const ENTITY_TYPE = ['namespaceMachineName' => 'node', 'machineName' => 'article', 'versionId' => 'v1'];

    public function testACarriedTranslationKeepsItsEntryAndAMissingOneGetsAnEntryWithTheRootsIdentity(): void
    {
        $operation = $this->pullOperation(['de']);
        $operation->setHeldTranslations([
            ['language' => 'de', 'name' => 'ignored'],
            ['language' => 'fr', 'name' => 'Bonjour', 'published' => false, 'viewUrl' => 'https://site.example.com/fr/node/1'],
        ]);

        $body = $operation->getResponseBody(self::DEEP_LINK, self::TARGET_UUID);

        $this->assertSame(['de', 'fr'], array_column($body['translations'], 'language'));
        $this->assertSame('de', $body['translations'][0]['name']);
        $this->assertSame([
            'remoteUuid' => self::TARGET_UUID,
            'remoteUniqueId' => 'node-1',
            'appType' => 'drupal',
            'poolMachineNames' => ['content'],
            'entityTypeByMachineName' => self::ENTITY_TYPE,
            'flowMachineName' => 'content',
            'name' => 'Bonjour',
            'language' => 'fr',
            'published' => false,
            'isTranslationRoot' => false,
            'viewUrl' => 'https://site.example.com/fr/node/1',
            'properties' => [],
        ], $body['translations'][1]);
        $this->assertSame(self::DEEP_LINK, $body['viewUrl']);
    }

    public function testATranslationTheSiteDoesNotHoldIsLeftOut(): void
    {
        $operation = $this->pullOperation(['de', 'fr']);
        $operation->setHeldTranslations([['language' => 'fr', 'name' => 'fr']]);

        $body = $operation->getResponseBody(self::DEEP_LINK);

        $this->assertSame(['fr'], array_column($body['translations'], 'language'));
    }

    public function testAnEmptyListLeavesNoTranslation(): void
    {
        $operation = $this->pullOperation(['de']);
        $operation->setHeldTranslations([]);

        $this->assertSame([], $operation->getResponseBody(self::DEEP_LINK)['translations']);
    }

    public function testWithoutAPublishedStateTheEntryTakesTheRoots(): void
    {
        $operation = $this->pullOperation([]);
        $operation->setHeldTranslations([['language' => 'it', 'name' => 'Ciao']]);

        $entry = $operation->getResponseBody(null)['translations'][0];

        $this->assertTrue($entry['published']);
        $this->assertArrayNotHasKey('viewUrl', $entry);
    }

    public function testHeldTranslationsAreMatchedAfterTheSiteLanguages(): void
    {
        $operation = $this->pullOperation(['en', 'de']);
        $operation->setSiteLanguages(['en' => 'it']);
        $operation->setHeldTranslations([
            ['language' => 'de', 'name' => 'de'],
            ['language' => 'fr', 'name' => 'Bonjour'],
        ]);

        $body = $operation->getResponseBody(self::DEEP_LINK);

        $this->assertSame('it', $body['language']);
        $this->assertSame(['de', 'fr'], array_column($body['translations'], 'language'));
        $this->assertSame('de', $body['translations'][0]['name']);
        $this->assertSame('Bonjour', $body['translations'][1]['name']);
    }

    public function testAnEntryWithoutALanguageIsIgnored(): void
    {
        $operation = $this->pullOperation([]);
        $operation->setHeldTranslations([['language' => '', 'name' => 'x'], ['name' => 'y'], ['language' => 'de', 'name' => 'de']]);

        $this->assertSame(['de'], array_column($operation->getResponseBody(null)['translations'], 'language'));
    }

    public function testWithoutAListTheBodyIsUnchanged(): void
    {
        $expected = json_encode($this->pullOperation(['de'])->getResponseBody(self::DEEP_LINK, self::TARGET_UUID));
        $operation = $this->pullOperation(['de']);
        $operation->setSiteLanguages([]);

        $this->assertSame($expected, json_encode($operation->getResponseBody(self::DEEP_LINK, self::TARGET_UUID)));
    }

    public function testADeletionAnswerStaysEmpty(): void
    {
        $operation = new PullOperation($this->syncCoreWithResponses([]), $this->revision('en'), true);
        $operation->setHeldTranslations([['language' => 'de', 'name' => 'de']]);

        $this->assertSame([], $operation->getResponseBody(self::DEEP_LINK));
    }

    /**
     * A pull of an English root with one translation per given language; each
     * translation is named after its language.
     *
     * @param string[] $translation_languages
     */
    private function pullOperation(array $translation_languages): PullOperation
    {
        $translations = [];
        foreach ($translation_languages as $language) {
            $translations[] = $this->revision($language);
        }

        $body = $this->revision('en');
        $body['translations'] = $translations;

        return new PullOperation($this->syncCoreWithResponses([]), $body, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function revision(string $language): array
    {
        return [
            'name' => $language,
            'published' => true,
            'remoteUuid' => 'aaaaaaaa-0000-4000-8000-000000000001',
            'remoteUniqueId' => 'node-1',
            'appType' => 'drupal',
            'language' => $language,
            'poolMachineNames' => ['content'],
            'isTranslationRoot' => 'en' === $language,
            'entityTypeByMachineName' => self::ENTITY_TYPE,
            'flowMachineName' => 'content',
        ];
    }
}
