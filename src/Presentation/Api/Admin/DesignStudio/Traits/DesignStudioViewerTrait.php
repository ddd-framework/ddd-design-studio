<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\DesignStudio\Traits;

use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioViewerStatesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * Shared by the design studio controller traits: every action asks the access policy explicitly (the studio's
 * repositories deny foreign accounts every row as well).
 */
trait DesignStudioViewerTrait
{
    /**
     * @return Account the authenticated account, which may view the studio
     * @throws ForbiddenException
     */
    protected function requireDesignStudioViewer(): Account
    {
        $authAccount = AuthService::instance()->getAccount();
        /** @var DesignAccessPolicyService $designAccessPolicyService */
        $designAccessPolicyService = DDDService::instance()->getService(DesignAccessPolicyService::class);
        if (!$authAccount || !$designAccessPolicyService->canView($authAccount)) {
            throw new ForbiddenException('This account may not use the design studio');
        }
        return $authAccount;
    }

    /**
     * Puts what the viewer just did first in its recent visits (the start page's "Continue where you left off"). Only
     * the routes people use record visits; a failure never fails the action.
     * @param Account $viewer
     * @param DesignCanvasDefinition $canvasDefinition
     * @param string|null $boardKey null = the canvas as a whole
     * @param string $action one of DesignStudioRecentVisit::ACTIONS
     * @return void
     */
    protected function recordDesignStudioVisit(Account $viewer, DesignCanvasDefinition $canvasDefinition, ?string $boardKey, string $action): void
    {
        try {
            /** @var DesignStudioViewerStatesService $designStudioViewerStatesService */
            $designStudioViewerStatesService = DDDService::instance()->getService(DesignStudioViewerStatesService::class);
            $designStudioViewerStatesService->recordVisit($viewer, $canvasDefinition, $boardKey, $action);
        } catch (Throwable) {
            // the visit is a convenience: the action itself has succeeded
        }
    }

    /**
     * recordDesignStudioVisit() for an action that names the canvas by its keys (a comment's).
     * @param Account $viewer
     * @param string|null $projectKey
     * @param string|null $canvasKey
     * @param string|null $boardKey
     * @param string $action
     * @return void
     */
    protected function recordDesignStudioVisitByKeys(Account $viewer, ?string $projectKey, ?string $canvasKey, ?string $boardKey, string $action): void
    {
        if ($projectKey === null || $canvasKey === null) {
            return;
        }
        try {
            /** @var DesignStudioCanvasViewsService $designStudioCanvasViewsService */
            $designStudioCanvasViewsService = DDDService::instance()->getService(DesignStudioCanvasViewsService::class);
            $canvasDefinition = $designStudioCanvasViewsService->getCanvasDefinition($projectKey, $canvasKey);
        } catch (Throwable) {
            return;
        }
        $this->recordDesignStudioVisit($viewer, $canvasDefinition, $boardKey, $action);
    }
}
