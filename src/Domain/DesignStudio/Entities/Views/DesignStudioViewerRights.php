<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Entities\Views;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the signed-in account may do on a canvas, as DesignAccessPolicyService answers it: the studio page greys out
 * the actions it may not do (menus, buttons) instead of offering them and failing. Never stored; the routes check the
 * same rules again.
 */
class DesignStudioViewerRights extends ValueObject
{
    /** @var bool May write, reply to, resolve, reopen and delete comments (DesignAccessPolicyService::canComment()) */
    public bool $canComment = false;

    /** @var bool May set the review status of a board (DesignAccessPolicyService::canSetStatus()) */
    public bool $canSetStatus = false;

    /** @var bool May mark a comment as a decision (DesignAccessPolicyService::canDecide()) */
    public bool $canDecide = false;
}
