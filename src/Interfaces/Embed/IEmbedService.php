<?php

namespace EdgeBox\SyncCore\Interfaces\Embed;

use EdgeBox\SyncCore\Interfaces\Governance\ActingUser;

interface IEmbedService
{
    public const REGISTER_SITE = 'register-site';
    public const PULL_DASHBOARD = 'pull-dashboard';
    public const SITE_REGISTERED = 'site-registered';
    public const SITE_SETTINGS = 'site-settings';
    public const ENTITY_STATUS = 'entity-status';
    public const OPTIMIZE = 'optimize';
    public const BOX_UPDATE_STATUS = 'box.update-status';

    /**
     * @deprecated The screens that moved a site from Sync Core v1 to v2 are
     *   gone. Nothing opens this embed any more, and the frame no longer sends
     *   the message that pointed at it.
     */
    public const MIGRATE = 'migrate';
    public const FLOW_FORM = 'flow-form';
    public const SYNDICATION_DASHBOARD = 'syndication-dashboard';

    // The value is the embed's id on the wire and, with the dot read as a
    // slash, the route people land on. Both carry the name the product shows
    // its users, which is not the name this code gives the topic.
    public const GOVERNANCE_CONTENT_INVENTORY = 'brand-presence.content-inventory';

    // The issue screen, which is the one a CMS hosts: a site token reaches its
    // own site's issues through it, where the content inventory above is the
    // whole project's and is read in the application. The value is the embed's
    // id on the wire and the route people land on: an entry of its own for a
    // site's frame, beside the application's Brand Presence area rather than
    // inside it, so the screen a site hosts carries none of that area's
    // navigation and is laid out to the height of what it shows.
    public const GOVERNANCE_ISSUES = 'brand-presence-issues';

    public const BOX_PAGE_FIGURES = 'box.page-figures';

    /**
     * @return IEmbedFeature
     */
    public function registerSite(?array $params);

    /**
     * @return IEmbedFeature
     */
    public function siteRegistered(?array $params);

    /**
     * @return IEmbedFeature
     */
    public function siteSettings(?array $params);

    /**
     * @return IEmbedFeature
     */
    public function pullDashboard(?array $params);

    /**
     * @return IEmbedFeature
     */
    public function entityStatus(array $params);

    /**
     * @return IEmbedFeature
     */
    public function optimize(array $params);

    /**
     * @return IEmbedFeature
     */
    public function updateStatusBox(array $params);

    /**
     * @deprecated The screens that moved a site from Sync Core v1 to v2 are
     *   gone. The feature returned renders nothing and loads no frame.
     *
     * @return IEmbedFeature
     */
    public function migrate(array $params);

    /**
     * @return IEmbedFeature
     */
    public function flowForm(array $params);

    /**
     * @return IEmbedFeature
     */
    public function syndicationDashboard(array $params);

    /**
     * @return IEmbedFeature
     */
    public function governanceContentInventory(array $params, ?ActingUser $as = null);

    /**
     * The issue screen, for a site to host beside its own content.
     *
     * The frame is signed with the site's own credentials, so it shows that
     * site's issues and no other site's. The acting person's scopes decide what
     * they may do on a row: a person carrying issue:own:write gets the status
     * control and the two verdicts, and anyone else reads the same rows with
     * the status as text. Sync Core refuses a write for a token without the
     * scope either way.
     *
     * @return IEmbedFeature
     */
    public function governanceIssues(array $params, ?ActingUser $as = null);

    /**
     * The box that renders one page's figures, sized to fill the region it is
     * placed in. The figures travel from the site's own storage into the frame
     * markup the site renders; this makes no request of its own.
     *
     * The frame is measured again each time it is uncovered, so a site may
     * place it in a collapsed `details` element or a tab that is not selected
     * and needs no script of its own to size it once it is shown.
     *
     * The named array carries the page-figures record in the record's own
     * snake_case, so a site hands the record over rather than copying it
     * figure by figure: entity_type, entity_uuid and langcode name the page,
     * and content_health_percent_0_to_100, open_issue_count, content_priority,
     * cited_in_answers_last_30_days, summary_updated and tags are its figures.
     * PageFiguresBoxParams states what each name is held to.
     *
     * @return IEmbedFeature
     */
    public function pageFigures(array $params, ?ActingUser $as = null);
}
