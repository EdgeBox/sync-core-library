<?php

namespace EdgeBox\SyncCore\V2\Embed;

use EdgeBox\SyncCore\Helpers\EmbedResult;
use EdgeBox\SyncCore\Interfaces\Embed\IEmbedFeature;
use EdgeBox\SyncCore\V2\SyncCore;

/**
 * @deprecated The screens that moved a site from Sync Core v1 to v2 are gone.
 *   This feature renders nothing and loads no frame.
 */
class MigrateEmbed implements IEmbedFeature
{
    public function __construct(SyncCore $core, array $params)
    {
    }

    public function run()
    {
        return new EmbedResult(EmbedResult::TYPE_RENDER, '');
    }
}
