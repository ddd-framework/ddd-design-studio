<?php

declare(strict_types=1);

namespace DDD\Domain\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinition;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioViewerRights;
use DDD\Infrastructure\Services\Service;

/**
 * Who may use the design studio. The default lets accounts with an admin role do everything and everyone else
 * nothing. An application with its own rule (e.g. staff only, no partner users) subclasses this service and registers
 * the subclass under this class' service id.
 */
class DesignAccessPolicyService extends Service
{
    /**
     * @param Account|null $account the authenticated account, null without one
     * @return bool may see canvases, boards, comments and statuses
     */
    public function canView(?Account $account): bool
    {
        return (bool)($account?->roles?->isAdmin());
    }

    /**
     * Narrows canView() to projects. The start page lists only the projects an account may view, and every canvas of
     * a project it may not view counts as not found (the studio asks canViewProject() before canViewCanvas()).
     * @param Account|null $account
     * @param DesignProjectDefinition $projectDefinition
     * @return bool may see the project (default: canView())
     */
    public function canViewProject(?Account $account, DesignProjectDefinition $projectDefinition): bool
    {
        return $this->canView($account);
    }

    /**
     * Narrows canView() to canvases. A canvas an account may not view is left out of the start page, its search and its
     * recent visits, and its routes answer 404 (DesignStudioCanvasViewsService::getCanvasDefinition()).
     * @param Account|null $account
     * @param DesignCanvasDefinition $canvasDefinition
     * @return bool may see the canvas (default: canView())
     */
    public function canViewCanvas(?Account $account, DesignCanvasDefinition $canvasDefinition): bool
    {
        return $this->canView($account);
    }

    /**
     * @param Account|null $account
     * @return bool may write, resolve and delete comments
     */
    public function canComment(?Account $account): bool
    {
        return $this->canView($account);
    }

    /**
     * @param Account|null $account
     * @return bool may set the status of a board
     */
    public function canSetStatus(?Account $account): bool
    {
        return $this->canView($account);
    }

    /**
     * @param Account|null $account
     * @return bool may mark a comment as a decision
     */
    public function canDecide(?Account $account): bool
    {
        return $this->canView($account);
    }

    /**
     * The rights the studio page shows: it greys out what the account may not do. Built from canComment(),
     * canSetStatus() and canDecide(), so an application overrides those, not this method.
     * @param Account|null $account
     * @return DesignStudioViewerRights
     */
    public function getViewerRights(?Account $account): DesignStudioViewerRights
    {
        $designStudioViewerRights = new DesignStudioViewerRights();
        $designStudioViewerRights->canComment = $this->canComment($account);
        $designStudioViewerRights->canSetStatus = $this->canSetStatus($account);
        $designStudioViewerRights->canDecide = $this->canDecide($account);
        return $designStudioViewerRights;
    }

    /**
     * @param Account $account
     * @return string the name shown as the author of a comment or a status change
     */
    public function getAccountDisplayName(Account $account): string
    {
        return 'Account ' . $account->id;
    }
}
