<?php

namespace EdgeBox\SyncCore\V2\Syndication;

use EdgeBox\SyncCore\Interfaces\IApplicationInterface;
use EdgeBox\SyncCore\Interfaces\Syndication\IPullOperation;
use EdgeBox\SyncCore\V2\Configuration\DefineEntityType;
use EdgeBox\SyncCore\V2\Raw\Model\CreateRemoteEntityRevisionDto;
use EdgeBox\SyncCore\V2\Raw\Model\DeleteRemoteEntityRevisionDto;
use EdgeBox\SyncCore\V2\Raw\Model\FileEntity;
use EdgeBox\SyncCore\V2\Raw\Model\RemoteEntityDependency;
use EdgeBox\SyncCore\V2\Raw\Model\RemoteEntityEmbed;
use EdgeBox\SyncCore\V2\Raw\Model\RemoteEntityEmbedDraft;
use EdgeBox\SyncCore\V2\Raw\Model\RemoteEntityEmbedRootDraft;
use EdgeBox\SyncCore\V2\Raw\Model\RemoteEntityRootEmbed;
use EdgeBox\SyncCore\V2\Raw\ObjectSerializer;
use EdgeBox\SyncCore\V2\SyncCore;

class PullOperation implements IPullOperation
{
    /**
     * The key of an entry's language in the serialized response body.
     */
    private const BODY_LANGUAGE = 'language';

    /**
     * The key of the root's translations in the serialized response body.
     */
    private const BODY_TRANSLATIONS = 'translations';

    /**
     * The keys of the root's identity that an entry for a held translation
     * carries in the serialized response body.
     */
    private const HELD_TRANSLATION_IDENTITY = [
        'remoteUuid',
        'remoteUniqueId',
        'appType',
        'poolMachineNames',
        'entityTypeByMachineName',
        'flowMachineName',
    ];

    /**
     * @var SyncCore
     */
    protected $core;

    /**
     * @var CreateRemoteEntityRevisionDto|DeleteRemoteEntityRevisionDto|RemoteEntityEmbed|RemoteEntityEmbedDraft|RemoteEntityEmbedRootDraft|RemoteEntityRootEmbed
     */
    protected $dto;

    /**
     * @var null|PullOperation
     */
    protected $parentPullOperation;

    /**
     * @var CreateRemoteEntityRevisionDto[]
     */
    protected $translations;

    /**
     * @var int[]
     *
     * The indices of the embeds that were already processed during the pull operation.
     * This is used to get all non-processed entities after the root pull to also pull
     * them separately, e.g. menu items.
     */
    protected $processedEmbeds = [];

    /**
     * Cached file entity.
     *
     * @var null|FileEntity
     */
    protected $fileEntity;

    /**
     * The languages the site stored the pulled content in, keyed by the
     * source's language.
     *
     * @var array<string, string>
     */
    private $siteLanguages = [];

    /**
     * The translations the site holds of the pulled content besides its root,
     * or null to report the translations the pull carried. Entries come from
     * the site and are checked when the body is built.
     *
     * @var null|array<int, array<string, mixed>>
     */
    private $heldTranslations;

    /**
     * PullOperation constructor.
     *
     * @param array|RemoteEntityEmbed|RemoteEntityEmbedDraft|RemoteEntityEmbedRootDraft|RemoteEntityRootEmbed $body
     */
    public function __construct(SyncCore $core, $body, bool $delete, ?PullOperation $parentPullOperation = null)
    {
        $this->core = $core;
        $this->translations = [];

        if ($delete) {
            // Turn nested arrays into objects.
            $body = json_decode(json_encode($body));
            $this->dto = @ObjectSerializer::deserialize($body, DeleteRemoteEntityRevisionDto::class, []);
        } elseif ($body instanceof RemoteEntityEmbed || $body instanceof RemoteEntityEmbedDraft || $body instanceof RemoteEntityRootEmbed || $body instanceof RemoteEntityEmbedRootDraft) {
            $this->dto = $body;
            $this->parentPullOperation = $parentPullOperation;

            if ($body instanceof RemoteEntityRootEmbed || $body instanceof RemoteEntityEmbedRootDraft) {
                $translations = $this->dto->getTranslations();
                if ($translations) {
                    foreach ($translations as $translation_dto) {
                        $language = $translation_dto->getLanguage();
                        $this->translations[$language] = $translation_dto;
                    }
                }
            }
        } else {
            // Turn nested arrays into objects.
            $body = json_decode(json_encode($body));

            // Must call with @ as otherwise it will produce a notice
            // Warning: settype(): Invalid type in EdgeBox\SyncCore\V2\Raw\ObjectSerializer::deserialize() (line 341 of /opt/library/src/V2/Raw/ObjectSerializer.php)
            /**
             * @var CreateRemoteEntityRevisionDto $dto
             */
            $dto = @ObjectSerializer::deserialize($body, CreateRemoteEntityRevisionDto::class, []);
            $this->dto = $dto;

            $translations = $this->dto->getTranslations();
            if ($translations) {
                foreach ($translations as $translation_dto) {
                    $language = $translation_dto->getLanguage();
                    $this->translations[$language] = $translation_dto;
                }
            }
        }
    }

    public function isEmbedded($type, $entity_uuid)
    {
        $embeds = $this->dto->getEmbed();
        foreach ($embeds as $embed) {
            if ($embed->getEntityTypeNamespaceMachineName() === $type && $embed->getRemoteUuid() === $entity_uuid) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    public function getPoolIds()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return [];
        }

        return $this->dto->getPoolMachineNames();
    }

    /**
     * @return string
     */
    public function getEntityTypeNamespaceMachineName()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return $this->dto->getEntityTypeNamespaceMachineName();
        }
        if ($this->dto instanceof RemoteEntityEmbed || $this->dto instanceof RemoteEntityEmbedDraft || $this->dto instanceof RemoteEntityRootEmbed || $this->dto instanceof RemoteEntityEmbedRootDraft) {
            return $this->dto->getEntityTypeNamespaceMachineName();
        }

        return $this->dto->getEntityTypeByMachineName()->getNamespaceMachineName();
    }

    /**
     * @return string
     */
    public function getEntityTypeMachineName()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return $this->dto->getEntityTypeMachineName();
        }
        if ($this->dto instanceof RemoteEntityEmbed || $this->dto instanceof RemoteEntityEmbedDraft || $this->dto instanceof RemoteEntityRootEmbed || $this->dto instanceof RemoteEntityEmbedRootDraft) {
            return $this->dto->getEntityTypeMachineName();
        }

        return $this->dto->getEntityTypeByMachineName()->getMachineName();
    }

    public function getEntityTypeVersionId()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return '';
        }

        return $this->dto->getEntityTypeByMachineName()->getVersionId();
    }

    public function getId()
    {
        return $this->dto->getRemoteUniqueId() ?? $this->dto->getRemoteUuid();
    }

    public function getUuid()
    {
        return $this->dto->getRemoteUuid();
    }

    public function getVersionId(?string $language = null, ?bool $including_translations = false)
    {
        $dto = $language ? ($this->translations[$language] ?? null) : $this->dto;

        $method = $including_translations ? 'getVersionIdWithTranslations' : 'getVersionId';

        if ($dto && method_exists($dto, $method)) {
            return $dto->{$method}() ?? null;
        }

        return null;
    }

    public function getSourceUrl(?string $language = null)
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return '';
        }

        $dto = $language && isset($this->translations[$language]) ? $this->translations[$language] : $this->dto;

        if ($dto && method_exists($dto, 'getViewUrl')) {
            $url = $dto->getViewUrl();
            if ($url) {
                return $url;
            }
        }

        if ($this->parentPullOperation) {
            return $this->parentPullOperation->getSourceUrl($language);
        }

        return '';
    }

    public function getUsedTranslationLanguages()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return [];
        }

        if ($this->dto instanceof CreateRemoteEntityRevisionDto && !empty($this->dto->getAllLanguages())) {
            $languages = $this->dto->getAllLanguages();

            // Exclude the root language.
            return array_diff($languages, [$this->dto->getLanguage()]);
        }

        return array_keys($this->translations);
    }

    public function getProperty(string $name, ?string $language = null)
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return null;
        }
        $properties = $language && $language !== $this->dto->getLanguage() ? $this->translations[$language]->getProperties() : $this->dto->getProperties();
        foreach ($properties as $property) {
            if ($property->getName() === $name) {
                // Turn objects into arrays.
                return json_decode(json_encode($property->getValue()), true);
            }
        }

        return null;
    }

    public function embedProcessed(int $index)
    {
        if ($this->parentPullOperation) {
            $this->parentPullOperation->embedProcessed($index);

            return;
        }
        $this->processedEmbeds[] = $index;
    }

    public function getNextUnprocessedEmbed()
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return null;
        }

        $embedded = $this->dto->getEmbed();
        if (is_array($embedded)) {
            foreach ($embedded as $index => $embed) {
                if (in_array($index, $this->processedEmbeds)) {
                    continue;
                }

                $this->processedEmbeds[] = $index;

                return new PullOperation($this->core, $embed, false, $this);
            }
        }

        return null;
    }

    public function loadReference(array $data)
    {
        if ($this->parentPullOperation) {
            return $this->parentPullOperation->loadReference($data);
        }

        // Need to turn arrays into objects.
        $data = json_decode(json_encode($data));

        /**
         * @var RemoteEntityDependency $referenceDto
         */
        $referenceDto = @ObjectSerializer::deserialize($data, RemoteEntityDependency::class);

        $embeds = $this->dto->getEmbed();
        $embed = null;
        $embedIndex = null;
        if (is_array($embeds)) {
            for ($i = 0; $i < count($embeds); ++$i) {
                $candidate = $embeds[$i];
                if ($candidate->getEntityTypeNamespaceMachineName() === $referenceDto->getEntityTypeNamespaceMachineName()
                    && $candidate->getLanguage() === $referenceDto->getLanguage()
            && $candidate->getEntityTypeMachineName() === $referenceDto->getEntityTypeMachineName()
            && $candidate->getRemoteUuid() === $referenceDto->getRemoteUuid()
            && $candidate->getRemoteUniqueId() === $referenceDto->getRemoteUniqueId()) {
                    $embed = $candidate;
                    $embedIndex = $i;

                    break;
                }
            }
        }

        /*if(!$embed) {
            throw new InternalContentSyncError("Embedded entity not found: ".$referenceDto->getEntityTypeNamespaceMachineName().".".$referenceDto->getEntityTypeMachineName()." ".$candidate->getRemoteUuid()." / ".$referenceDto->getRemoteUniqueId()." (".$referenceDto->getLanguage().")");
        }*/

        /**
         * @var RemoteEntityEmbed|RemoteEntityEmbedDraft|RemoteEntityRootEmbed|RemoteEntityRootEmbedDraft $embed
         */

        return new PullOperationEmbed($this->core, $referenceDto, $this, $embedIndex, $embed);
    }

    public function loadReferencesByProperties(array $properties)
    {
        $result = [];

        if ($this->parentPullOperation) {
            return $this->parentPullOperation->loadReferencesByProperties($properties);
        }

        $embeds = $this->dto->getEmbed();
        if (is_array($embeds)) {
            for ($i = 0; $i < count($embeds); ++$i) {
                $candidate = $embeds[$i];
                $candidate_properties = $candidate->getProperties();
                $all_match = true;
                foreach ($properties as $name => $value) {
                    $matches = false;
                    foreach ($candidate_properties as $property) {
                        if ($property->getName() === $name) {
                            $prop_value = $property->getValue();
                            $check_value = $value;
                            while (is_array($check_value)) {
                                $key = array_key_first($check_value);
                                $prop_value = ((array) $prop_value)[$key] ?? null;
                                $check_value = $check_value[$key];
                            }
                            if ($prop_value === $check_value) {
                                $matches = true;

                                break;
                            }
                        }
                    }
                    if (!$matches) {
                        $all_match = false;

                        break;
                    }
                }
                if ($all_match) {
                    /**
                     * @var RemoteEntityDependency $referenceDto
                     */
                    $referenceDto = @ObjectSerializer::deserialize($candidate->__toString(), RemoteEntityDependency::class);
                    $result[] = new PullOperationEmbed($this->core, $referenceDto, $this, $i, $candidate);
                }
            }
        }

        return $result;
    }

    public function loadFile()
    {
        $file_entity = $this->loadFileEntity();

        return $file_entity ? new File($file_entity) : null;
    }

    public function downloadFile()
    {
        $file = $this->loadFile();

        return $file ? $file->download() : null;
    }

    public function getName(?string $language = null)
    {
        $dto = $language && isset($this->translations[$language]) ? $this->translations[$language] : $this->dto;

        return $dto->getName();
    }

    public function getResponseBody(?string $entity_deep_link, ?string $target_remote_uuid = null)
    {
        if ($this->dto instanceof DeleteRemoteEntityRevisionDto) {
            return [];
        }

        $dto = $this->dto;

        if (!empty($target_remote_uuid)) {
            $dto->setRemoteUuid($target_remote_uuid);

            if ($dto instanceof CreateRemoteEntityRevisionDto) {
                $translations = $dto->getTranslations();
                if (!empty($translations) && is_array($translations)) {
                    foreach ($translations as $translation_dto) {
                        $translation_dto->setRemoteUuid($target_remote_uuid);
                    }
                }
                $dto->setTranslations($translations);
            } elseif ($dto instanceof RemoteEntityRootEmbed) {
                $translations = $dto->getTranslations();
                if (!empty($translations) && is_array($translations)) {
                    foreach ($translations as $translation_dto) {
                        $translation_dto->setRemoteUuid($target_remote_uuid);
                    }
                }
                $dto->setTranslations($translations);
            } elseif ($dto instanceof RemoteEntityEmbedRootDraft) {
                $translations = $dto->getTranslations();
                if (!empty($translations) && is_array($translations)) {
                    foreach ($translations as $translation_dto) {
                        $translation_dto->setRemoteUuid($target_remote_uuid);
                    }
                }
                $dto->setTranslations($translations);
            }
        }

        $data = $dto->jsonSerialize();

        // Turn objects into arrays
        $data = json_decode(json_encode($data), true);

        if (!empty($this->siteLanguages)) {
            $data = $this->applySiteLanguages($data);
        }

        if (null !== $this->heldTranslations) {
            $data = $this->applyHeldTranslations($data);
        }

        if ($entity_deep_link) {
            $data['viewUrl'] = $entity_deep_link;
        }

        return $data;
    }

    public function setSiteLanguages(array $site_languages): void
    {
        $this->siteLanguages = $site_languages;
    }

    public function setHeldTranslations(array $held_translations): void
    {
        $this->heldTranslations = array_values($held_translations);
    }

    /**
     * Try to load a file that was already embedded in the pull request to avoid
     * additional requests to the Sync Core.
     *
     * @return null|FileEntity
     */
    public function loadEmbeddedFileEntity(string $id)
    {
        if ($this->parentPullOperation) {
            return $this->parentPullOperation->loadEmbeddedFileEntity($id);
        }

        if (!$this->dto instanceof CreateRemoteEntityRevisionDto) {
            return null;
        }

        $files = $this->dto->getFiles();
        if (!$files) {
            return null;
        }

        foreach ($files as $file) {
            if ($file->getId() === $id) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Load the Sync Core file object.
     *
     * @return null|FileEntity
     */
    protected function loadFileEntity()
    {
        if ($this->fileEntity) {
            return $this->fileEntity;
        }

        $reference = $this->getProperty(DefineEntityType::FILE_PROPERTY_NAME);
        if (empty($reference) || empty($reference['id'])) {
            return null;
        }

        $embedded = $this->loadEmbeddedFileEntity($reference['id']);
        if ($embedded) {
            return $embedded;
        }

        $request = $this->core->getClient()->fileControllerItemRequest($reference['id']);

        /**
         * @var FileEntity $file
         */
        $this->fileEntity = $this->core->sendToSyncCoreAndExpect($request, FileEntity::class, IApplicationInterface::SYNC_CORE_PERMISSIONS_CONTENT, false, SyncCore::FILE_DOWNLOAD_RETRY_COUNT);

        return $this->fileEntity;
    }

    /**
     * Replace the languages of a serialized response body with the ones the
     * site stored the content in.
     *
     * A translation the map moves to a language the root or another moved
     * translation already has is left out, and so is a translation the map
     * does not move whose language a moved entry now has: the site stored it
     * in that entry. Two entries the map does not move are never touched, so
     * a language the source's body already repeats passes through.
     */
    private function applySiteLanguages(array $data): array
    {
        // The site's languages the body holds; true where the map moved the
        // entry holding it there.
        $held = [];

        $root_language = $this->entryLanguage($data);
        if (null !== $root_language) {
            $site_language = $this->siteLanguage($root_language);
            $held[$site_language] = $site_language !== $root_language;
            $data[self::BODY_LANGUAGE] = $site_language;
        }

        if (!isset($data[self::BODY_TRANSLATIONS]) || !is_array($data[self::BODY_TRANSLATIONS])) {
            return $data;
        }

        // Moved translations first, so a moved translation is kept over an
        // unmoved one wherever either stands in the body. Of two translations
        // moved to one language, the first is kept.
        $moved = [];
        $left_out = [];
        foreach ($data[self::BODY_TRANSLATIONS] as $index => $translation) {
            $language = $this->entryLanguage($translation);
            if (null === $language) {
                continue;
            }
            $site_language = $this->siteLanguage($language);
            if ($site_language === $language) {
                continue;
            }
            $moved[$index] = true;
            if (isset($held[$site_language])) {
                $left_out[$index] = true;

                continue;
            }
            $held[$site_language] = true;
            $data[self::BODY_TRANSLATIONS][$index][self::BODY_LANGUAGE] = $site_language;
        }

        foreach ($data[self::BODY_TRANSLATIONS] as $index => $translation) {
            $language = $this->entryLanguage($translation);
            if (null !== $language && !isset($moved[$index]) && !empty($held[$language])) {
                $left_out[$index] = true;
            }
        }

        if (!empty($left_out)) {
            $data[self::BODY_TRANSLATIONS] = array_values(array_diff_key($data[self::BODY_TRANSLATIONS], $left_out));
        }

        return $data;
    }

    /**
     * List exactly the translations the site holds in the translations of a
     * serialized response body.
     *
     * A held translation the body already carries keeps its entry; one it
     * does not carry gets an entry with the root's identity and the held
     * translation's language, name, state and URL, without values. A body
     * without a language is not the answer about a root and stays as it is.
     */
    private function applyHeldTranslations(array $data): array
    {
        if (null === $this->entryLanguage($data)) {
            return $data;
        }

        $carried = [];
        foreach ($data[self::BODY_TRANSLATIONS] ?? [] as $translation) {
            $language = $this->entryLanguage($translation);
            if (null !== $language && !isset($carried[$language])) {
                $carried[$language] = $translation;
            }
        }

        $translations = [];
        foreach ($this->heldTranslations as $held) {
            $language = $held['language'] ?? null;
            if (!is_string($language) || '' === $language) {
                continue;
            }
            $translations[] = $carried[$language] ?? $this->heldTranslationEntry($data, $held);
        }
        $data[self::BODY_TRANSLATIONS] = $translations;

        return $data;
    }

    /**
     * The serialized entry for a translation the site holds and the pull did
     * not carry.
     *
     * @param array<string, mixed> $root the serialized root
     * @param array<string, mixed> $held the held translation
     *
     * @return array<string, mixed>
     */
    private function heldTranslationEntry(array $root, array $held): array
    {
        $entry = [];
        foreach (self::HELD_TRANSLATION_IDENTITY as $key) {
            if (isset($root[$key])) {
                $entry[$key] = $root[$key];
            }
        }
        $entry['name'] = (string) ($held['name'] ?? '');
        $entry[self::BODY_LANGUAGE] = $held['language'];
        $published = $held['published'] ?? null;
        if (is_bool($published)) {
            $entry['published'] = $published;
        } elseif (isset($root['published'])) {
            $entry['published'] = $root['published'];
        }
        $entry['isTranslationRoot'] = false;
        if (isset($held['viewUrl']) && is_string($held['viewUrl'])) {
            $entry['viewUrl'] = $held['viewUrl'];
        }
        $entry['properties'] = [];

        return $entry;
    }

    /**
     * The language of a serialized body entry, or null if it names none.
     *
     * @param mixed $entry
     */
    private function entryLanguage($entry): ?string
    {
        if (!is_array($entry) || !isset($entry[self::BODY_LANGUAGE]) || !is_string($entry[self::BODY_LANGUAGE])) {
            return null;
        }

        return $entry[self::BODY_LANGUAGE];
    }

    /**
     * The language the site stored content of the given source language in.
     */
    private function siteLanguage(string $language): string
    {
        $site_language = $this->siteLanguages[$language] ?? null;

        return is_string($site_language) && '' !== $site_language ? $site_language : $language;
    }
}
