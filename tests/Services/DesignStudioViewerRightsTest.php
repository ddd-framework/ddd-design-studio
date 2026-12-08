<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioCanvasView;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioViewerRights;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCanvasGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCanvasesControllerTrait;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * DesignAccessPolicyService::getViewerRights() answers what the canvas page greys out, from the policy's own hooks, and
 * the canvas route puts it into the canvas view.
 */
class DesignStudioViewerRightsTest extends DesignSystemTestCase
{
    protected function tearDown(): void
    {
        $noAccount = null;
        AuthService::instance()->setAccount($noAccount);
        $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, null);
        parent::tearDown();
    }

    public function testTheCanvasRouteAnswersTheViewerRights(): void
    {
        $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null;
            }

            public function canSetStatus(?Account $account): bool
            {
                return false;
            }
        });
        $viewer = new Account();
        $viewer->id = 7;
        AuthService::instance()->setAccount($viewer);
        $designStudioCanvasViewsService = new class extends DesignStudioCanvasViewsService {
            public function getCanvasDefinition(string $projectKey, string $canvasKey): DesignCanvasDefinition
            {
                $designCanvasDefinition = new DesignCanvasDefinition();
                $designCanvasDefinition->projectKey = $projectKey;
                $designCanvasDefinition->canvasKey = $canvasKey;
                return $designCanvasDefinition;
            }

            public function getCanvasView(DesignCanvasDefinition $canvasDefinition, ?string $themeReference, Account $viewer): DesignStudioCanvasView
            {
                return new DesignStudioCanvasView();
            }
        };
        $controller = new class {
            use DesignStudioCanvasesControllerTrait;
        };
        $requestDto = new DesignStudioCanvasGetRequestDto();
        $requestDto->projectKey = 'app';
        $requestDto->canvasKey = 'onboarding';

        $responseDto = $controller->getCanvas($requestDto, $designStudioCanvasViewsService);

        $this->assertTrue($responseDto->designStudioCanvasView->viewerRights->canComment);
        $this->assertFalse($responseDto->designStudioCanvasView->viewerRights->canSetStatus);
        $this->assertTrue($responseDto->designStudioCanvasView->viewerRights->canDecide);
    }

    public function testRightsFollowTheOverriddenHooks(): void
    {
        $designAccessPolicyService = new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null;
            }

            public function canSetStatus(?Account $account): bool
            {
                return false;
            }

            public function canDecide(?Account $account): bool
            {
                return $account?->id === 1;
            }
        };
        $account = new Account();
        $account->id = 7;

        $designStudioViewerRights = $designAccessPolicyService->getViewerRights($account);

        $this->assertTrue($designStudioViewerRights->canComment);
        $this->assertFalse($designStudioViewerRights->canSetStatus);
        $this->assertFalse($designStudioViewerRights->canDecide);
    }

    public function testNoAccountMayDoNothingByDefault(): void
    {
        $designStudioViewerRights = (new DesignAccessPolicyService())->getViewerRights(null);

        $this->assertFalse($designStudioViewerRights->canComment);
        $this->assertFalse($designStudioViewerRights->canSetStatus);
        $this->assertFalse($designStudioViewerRights->canDecide);
    }

    public function testCanvasViewSerializesTheRights(): void
    {
        $designStudioCanvasView = new DesignStudioCanvasView();
        $designStudioCanvasView->viewerRights = new DesignStudioViewerRights();
        $designStudioCanvasView->viewerRights->canComment = true;

        $serialized = json_decode(json_encode($designStudioCanvasView->toObject()), true);

        $this->assertTrue($serialized['viewerRights']['canComment']);
        $this->assertFalse($serialized['viewerRights']['canSetStatus']);
        $this->assertFalse($serialized['viewerRights']['canDecide']);
    }
}
