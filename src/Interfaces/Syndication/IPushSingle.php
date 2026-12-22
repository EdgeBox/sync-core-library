<?php

namespace EdgeBox\SyncCore\Interfaces\Syndication;

use EdgeBox\SyncCore\Exception\SyncCoreException;

interface IPushSingle
{
    /**
     * Get a unique hash for the serialized entity. Exact implementation may
     * depend on the Sync Core version, so the entity hash may change between
     * updates of the module as well. This is intended as it allows the Sync
     * Core to request entities to be pushed again.
     * IMPORTANT: The hash should only be requested *after all properties were set
     * and the entity is completely serialized*. Otherwise it will create an
     * unreliable hash of the partial data available. As the hash is cached,
     * this will render all subsequent requests for the same entity hash unusable
     * as well!
     *
     * @return string
     */
    public function getEntityHash();

    /**
     * @return $this
     */
    public function toPool(string $pool_id);

    /**
     * @return $this
     */
    public function asDependency(bool $set);

    /**
     * @return $this
     */
    public function delete(bool $set);

    /**
     * @param array      $pool_machine_names
     *                                       Can be any pool if it's not syndicated like Drupal config entities
     * @param null|array $details
     *                                       Any additional properties you may want to add
     *
     * @return array|object
     */
    public function addReference(string $type, string $bundle, ?string $uuid, ?string $id, string $version, array $pool_machine_names, string $language, ?string $name, $details = null, ?string $view_url = null);

    /**
     * @param null|array $details
     *                            Any additional properties you may want to add
     *
     * @return array|object
     */
    public function addDependency(string $type, string $bundle, ?string $uuid, ?string $id, string $version, array $pool_machine_names, string $language, ?string $name, $details = null, ?string $view_url = null);

    /**
     * @param IPushSingle $embed_entity
     *                                  The definition of the whole entity
     * @param null|array  $details
     *                                  Any additional properties you may want to add
     *
     * @return array|object
     */
    public function embed(string $type, string $bundle, ?string $uuid, ?string $id, string $version, IPushSingle $embed_entity, $details = null);

    /**
     * @param mixed       $value
     * @param null|string $language
     *
     * @return $this
     */
    public function setProperty(string $name, $value, $language = null);

    /**
     * @param null|string $language
     *
     * @return $this
     */
    public function setName(string $value, $language = null);

    /**
     * @param null|string $language
     *
     * @return $this
     */
    public function setPublished(bool $value, $language = null);

    /**
     * @param null|string $language
     *
     * @return $this
     */
    public function setPreviewHtml(string $value, $language = null);

    /**
     * @param null|string $language
     *
     * @return $this
     */
    public function setSourceDeepLink(string $value, $language = null);

    /**
     * Metadata about the entity that Content Cloud publishes on the external
     * links of the entity's entries. Its delivery API is public, so the map
     * must hold no personal data. Belongs to the entity, not to one of its
     * translations; replaces the map an earlier call set, and an empty map
     * sends none.
     *
     * @param array<string, string> $metadata
     *
     * @return $this
     *
     * @throws \InvalidArgumentException when a value is not a string
     */
    public function setPublicMetadata(array $metadata);

    /**
     * Metadata about the entity that reaches Content Cloud only through a
     * project link whose entry settings turn exportPrivateLinkInformation on;
     * Sync Core answers it to no one. Belongs to the entity, not to one of its
     * translations; replaces the map an earlier call set, and an empty map
     * sends none.
     *
     * @param array<string, string> $metadata
     *
     * @return $this
     *
     * @throws \InvalidArgumentException when a value is not a string
     */
    public function setPrivateMetadata(array $metadata);

    /**
     * @param null|string $language
     *
     * @return null|mixed
     */
    public function getProperty(string $name, $language = null);

    /**
     * @return $this
     *
     * @throws SyncCoreException
     */
    public function execute();

    /**
     * @param string $content
     *                        The file content to store at the entity
     * @param string $name The filename
     * @param string $mimetype The mimetype
     *
     * @return $this
     */
    public function uploadFile(string $content, ?string $name = null, ?string $mimetype = null);

    /**
     * Get the serialized entity as it is sent to the Sync Core. Only needed for
     * debugging purpooses.
     *
     * @return mixed
     */
    public function getData();
}
