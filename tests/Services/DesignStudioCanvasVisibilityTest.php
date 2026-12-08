<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComments;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignCanvasDefinition;
use DDD\Domain\DesignStudio\Entities\Definitions\DesignProjectDefinition;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardExportRegion;
use DDD\Domain\DesignStudio\Entities\Exports\DesignBoardPictureExport;
use DDD\Domain\DesignStudio\Entities\Themes\DesignAppliedTheme;
use DDD\Domain\DesignStudio\Entities\Thumbnails\DesignStudioThumbnail;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioOverview;
use DDD\Domain\DesignStudio\Entities\Views\DesignStudioProjectSummaries;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignBoardAssetsService;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Domain\DesignStudio\Services\DesignProjectDefinitionsService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardExportsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Infrastructure\Exceptions\BadGatewayException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioAssetContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioBoardPictureGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCommentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCommentPatchRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCommentReplyRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioCommentResolveRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Dtos\DesignStudioThumbnailContentGetRequestDto;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCommentsControllerTrait;
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait;
use DDD\Presentation\Services\RequestService;
use DDD\Symfony\Commands\DesignStudio\DesignStudioShow;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Every route honours DesignAccessPolicyService::canViewProject() / canViewCanvas(): a canvas the viewer may not see
 * answers 404 on the comment-id routes (before the action runs), on the content routes (board, asset, thumbnail, PNG
 * download), and is left out of the expiring threads.
 */
class DesignStudioCanvasVisibilityTest extends DesignSystemTestCase
{
    /** @var string[] services replaced for a test */
    protected array $replacedServiceClasses = [];

    protected ?Account $viewer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeCanvasFile('canvas.json', json_encode(['boards' => ['a.html' => ['x' => 0, 'y' => 0]]]));
        $this->writeCanvasFile('a.html', '<html><head></head><body>visible</body></html>');
        $this->writeFile($this->projectRootDirectory . '/design/secret/canvas.json', json_encode(['boards' => ['s.html' => ['x' => 0, 'y' => 0]]]));
        $this->writeFile($this->projectRootDirectory . '/design/secret/s.html', '<html><head></head><body>secret</body></html>');
        $this->replaceService(DesignProjectDefinitionsService::class, new class extends DesignProjectDefinitionsService {
            protected function getProjectsConfig(): array
            {
                return [[
                    'key' => 'app',
                    'label' => 'App',
                    'canvases' => [
                        ['key' => 'onboarding', 'folder' => 'design/canvas'],
                        ['key' => 'secret', 'folder' => 'design/secret'],
                    ],
                ]];
            }
        });
        $this->replaceService(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canView(?Account $account): bool
            {
                return $account !== null;
            }

            public function canViewProject(?Account $account, DesignProjectDefinition $projectDefinition): bool
            {
                return true;
            }

            public function canViewCanvas(?Account $account, DesignCanvasDefinition $canvasDefinition): bool
            {
                return $canvasDefinition->canvasKey !== 'secret';
            }
        });
        $this->viewer = new Account();
        $this->viewer->id = 7;
        AuthService::instance()->setAccount($this->viewer);
    }

    protected function tearDown(): void
    {
        $noAccount = null;
        AuthService::instance()->setAccount($noAccount);
        foreach ($this->replacedServiceClasses as $serviceClass) {
            $this->getTestContainer()->setTestInstance($serviceClass, null);
        }
        parent::tearDown();
    }

    protected function replaceService(string $serviceClass, object $service): void
    {
        $this->getTestContainer()->setTestInstance($serviceClass, $service);
        $this->replacedServiceClasses[] = $serviceClass;
    }

    /**
     * @return DesignStudioCommentsService comments 1 (onboarding) and 2 (secret); records every action it is asked for
     */
    protected function createCommentsService(): DesignStudioCommentsService
    {
        $designStudioComments = new DesignStudioComments();
        foreach ([1 => 'onboarding', 2 => 'secret'] as $commentId => $canvasKey) {
            $designStudioComment = new DesignStudioComment();
            $designStudioComment->id = $commentId;
            $designStudioComment->projectKey = 'app';
            $designStudioComment->canvasKey = $canvasKey;
            $designStudioComment->boardKey = $canvasKey === 'secret' ? 's.html' : 'a.html';
            $designStudioComment->text = "Thread on $canvasKey";
            $designStudioComments->add($designStudioComment);
        }
        return new class($designStudioComments) extends DesignStudioCommentsService {
            /** @var string[] actions that ran */
            public array $ranActions = [];

            public function __construct(protected DesignStudioComments $testComments)
            {
            }

            public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?DesignStudioComment
            {
                foreach ($this->testComments->getElements() as $designStudioComment) {
                    if ($designStudioComment->id === (int)$entityId) {
                        return $designStudioComment;
                    }
                }
                return null;
            }

            public function findExpiringThreads(?int $withinDays = null): DesignStudioComments
            {
                return $this->testComments;
            }

            public function reply(DesignStudioComment $designStudioComment, string $text, string $authorKind, ?string $authorName = null): DesignStudioComment
            {
                $this->ranActions[] = 'reply';
                return $designStudioComment;
            }

            public function changeComment(DesignStudioComment $designStudioComment, ?string $text, ?bool $isDecision): DesignStudioComment
            {
                $this->ranActions[] = 'change';
                return $designStudioComment;
            }

            public function resolveThread(DesignStudioComment $designStudioComment, ?string $replyText, string $authorKind, ?string $authorName = null): DesignStudioComment
            {
                $this->ranActions[] = 'resolve';
                return $designStudioComment;
            }

            public function reopenThread(DesignStudioComment $designStudioComment): DesignStudioComment
            {
                $this->ranActions[] = 'reopen';
                return $designStudioComment;
            }

            public function keepThread(DesignStudioComment $designStudioComment): DesignStudioComment
            {
                $this->ranActions[] = 'keep';
                return $designStudioComment;
            }

            public function deleteComment(DesignStudioComment $designStudioComment): void
            {
                $this->ranActions[] = 'delete';
            }
        };
    }

    protected function createCommentsController(): object
    {
        return new class {
            use DesignStudioCommentsControllerTrait;

            protected function recordDesignStudioVisitByKeys(Account $viewer, ?string $projectKey, ?string $canvasKey, ?string $boardKey, string $action): void
            {
            }
        };
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function provideCommentRoutes(): array
    {
        return [
            'reply' => ['replyToComment'],
            'patch' => ['patchComment'],
            'resolve' => ['resolveComment'],
            'reopen' => ['reopenComment'],
            'keep' => ['keepComment'],
            'delete' => ['deleteComment'],
        ];
    }

    protected function callCommentRoute(string $routeMethodName, int $commentId, DesignStudioCommentsService $designStudioCommentsService): mixed
    {
        $controller = $this->createCommentsController();
        $requestDto = new DesignStudioCommentGetRequestDto();
        $requestDto->designStudioCommentId = $commentId;
        $replyDto = new DesignStudioCommentReplyRequestDto();
        $replyDto->text = 'Reply';
        $patchDto = new DesignStudioCommentPatchRequestDto();
        $patchDto->text = 'Changed';
        $resolveDto = new DesignStudioCommentResolveRequestDto();
        return match ($routeMethodName) {
            'replyToComment' => $controller->replyToComment($requestDto, $replyDto, $designStudioCommentsService),
            'patchComment' => $controller->patchComment($requestDto, $patchDto, $designStudioCommentsService),
            'resolveComment' => $controller->resolveComment($requestDto, $resolveDto, $designStudioCommentsService),
            default => $controller->$routeMethodName($requestDto, $designStudioCommentsService),
        };
    }

    /**
     * @dataProvider provideCommentRoutes
     */
    public function testCommentRouteAnswers404OnAHiddenCanvasBeforeTheActionRuns(string $routeMethodName): void
    {
        $designStudioCommentsService = $this->createCommentsService();
        try {
            $this->callCommentRoute($routeMethodName, 2, $designStudioCommentsService);
            $this->fail("$routeMethodName answered for a comment on a hidden canvas");
        } catch (NotFoundException) {
        }
        $this->assertSame([], $designStudioCommentsService->ranActions);

        // the same route on a visible canvas runs its action
        $this->callCommentRoute($routeMethodName, 1, $designStudioCommentsService);
        $this->assertCount(1, $designStudioCommentsService->ranActions);
    }

    public function testExpiringThreadsLeaveHiddenCanvasesOut(): void
    {
        $this->replaceService(DesignStudioCommentsService::class, $this->createCommentsService());
        $controller = $this->createCommentsController();
        $responseDto = $controller->getExpiringComments($this->getTestContainer()->get(DesignStudioCommentsService::class));
        $canvasKeys = array_map(
            static fn(DesignStudioComment $designStudioComment): string => (string)$designStudioComment->canvasKey,
            $responseDto->designStudioComments->getElements()
        );
        $this->assertSame(['onboarding'], array_values($canvasKeys));
    }

    protected function createContentService(): DesignBoardContentService
    {
        return new class extends DesignBoardContentService {
            public function authenticateContentToken(?string $contentToken): Account
            {
                // as the real check: the token's account becomes the signed-in account
                $account = new Account();
                $account->id = 7;
                AuthService::instance()->setAccount($account);
                return $account;
            }
        };
    }

    public function testBoardAndAssetRoutesAnswer404OnAHiddenCanvas(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designStudioCanvasViewsService = new DesignStudioCanvasViewsService();
        $boardRequestDto = $this->createBoardRequest(null, null);
        $boardRequestDto->canvasKey = 'secret';
        $boardRequestDto->boardKey = 's.html';
        $requestStack = new RequestStack();
        $requestStack->push(Request::create(static::APPLICATION_ORIGIN . '/content/boards/app/secret/s.html'));
        $requestService = new class($requestStack) extends RequestService {
            public function __construct(protected RequestStack $testRequestStack)
            {
            }

            public function getRequestStack(): RequestStack
            {
                return $this->testRequestStack;
            }
        };
        try {
            $controller->getBoardHtml(
                $boardRequestDto,
                $this->createContentService(),
                $designStudioCanvasViewsService,
                $this->getTestContainer()->get(DesignBoardAssetsService::class),
                $requestService
            );
            $this->fail('The board route answered for a hidden canvas');
        } catch (NotFoundException) {
        }

        $assetRequestDto = new DesignStudioAssetContentGetRequestDto();
        $assetRequestDto->projectKey = 'app';
        $assetRequestDto->canvasKey = 'secret';
        $assetRequestDto->assetPath = 'logo.png';
        $assetRequestDto->token = 't';
        $this->expectException(NotFoundException::class);
        $controller->getAsset(
            $assetRequestDto,
            $this->createContentService(),
            $designStudioCanvasViewsService,
            $this->getTestContainer()->get(DesignBoardAssetsService::class)
        );
    }

    public function testThumbnailRouteAnswers404ForABoardOfAHiddenCanvasOnly(): void
    {
        $designStudioCanvasViewsService = new DesignStudioCanvasViewsService();
        /** @var DesignProjectDefinitionsService $designProjectDefinitionsService */
        $designProjectDefinitionsService = $this->getTestContainer()->get(DesignProjectDefinitionsService::class);
        $contentHashesByCanvasKey = [];
        foreach (['onboarding', 'secret'] as $canvasKey) {
            $canvasDefinition = $designProjectDefinitionsService->getCanvasDefinition('app', $canvasKey);
            $contentHashesByCanvasKey[$canvasKey] = $this->designDirectoryReaderService->readCanvas($canvasDefinition)->boards->first()->contentHash;
        }
        $this->assertNotSame($contentHashesByCanvasKey['onboarding'], $contentHashesByCanvasKey['secret']);
        $this->assertTrue($designStudioCanvasViewsService->isBoardContentVisibleTo($this->viewer, $contentHashesByCanvasKey['onboarding']));
        $this->assertFalse($designStudioCanvasViewsService->isBoardContentVisibleTo($this->viewer, $contentHashesByCanvasKey['secret']));

        $designStudioThumbnailsService = new class extends DesignStudioThumbnailsService {
            public ?string $contentHash = null;

            public int $deliveredCount = 0;

            public function __construct()
            {
            }

            public function findByThumbnailKey(string $thumbnailKey): ?DesignStudioThumbnail
            {
                $designStudioThumbnail = new DesignStudioThumbnail();
                $designStudioThumbnail->thumbnailKey = $thumbnailKey;
                $designStudioThumbnail->contentHash = $this->contentHash;
                return $designStudioThumbnail;
            }

            public function getThumbnailContent(string $thumbnailKey, string $size = DesignStudioThumbnail::SIZE_FULL): ?string
            {
                $this->deliveredCount++;
                return 'picture';
            }
        };
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $thumbnailRequestDto = new DesignStudioThumbnailContentGetRequestDto();
        $thumbnailRequestDto->thumbnailKey = str_repeat('a', 64);
        $thumbnailRequestDto->token = 't';

        $designStudioThumbnailsService->contentHash = $contentHashesByCanvasKey['secret'];
        try {
            $controller->getThumbnail($thumbnailRequestDto, $this->createContentService(), $designStudioThumbnailsService);
            $this->fail('The thumbnail route answered for a board of a hidden canvas');
        } catch (NotFoundException) {
        }
        $this->assertSame(0, $designStudioThumbnailsService->deliveredCount);

        $designStudioThumbnailsService->contentHash = $contentHashesByCanvasKey['onboarding'];
        $controller->getThumbnail($thumbnailRequestDto, $this->createContentService(), $designStudioThumbnailsService);
        $this->assertSame(1, $designStudioThumbnailsService->deliveredCount);
    }

    /**
     * An exports service that records the pictures it is asked for and answers a PNG (or the failure set).
     */
    protected function createRecordingPictureExportsService(): DesignStudioBoardExportsService
    {
        return new class extends DesignStudioBoardExportsService {
            /** @var array<int, array{boardKey: ?string, scale: int, device: ?string, theme: ?string}> */
            public array $pictureCalls = [];

            public ?string $failureReason = null;

            public bool $isFinalFailure = false;

            /** @var bool answer a 1x picture to scale 2 when the lower scale is accepted (a renderer before 1.4.0) */
            public bool $isRendererWithoutScale = false;

            /** @var bool[] isLowerScaleAccepted of each call */
            public array $lowerScaleAcceptedCalls = [];

            public function exportBoardAsPng(
                DesignCanvasDefinition $canvasDefinition,
                DesignDirectoryBoard $designDirectoryBoard,
                ?string $themeReference,
                ?DesignBoardExportRegion $region = null,
                ?string $frameDeviceKey = null,
                int $scale = self::DEFAULT_PICTURE_SCALE,
                bool $isLowerScaleAccepted = false
            ): DesignBoardPictureExport {
                $this->pictureCalls[] = ['boardKey' => $designDirectoryBoard->boardKey, 'scale' => $scale, 'device' => $frameDeviceKey, 'theme' => $themeReference];
                $designBoardPictureExport = new DesignBoardPictureExport();
                $this->lowerScaleAcceptedCalls[] = $isLowerScaleAccepted;
                $designBoardPictureExport->scale = $this->isRendererWithoutScale && $isLowerScaleAccepted ? 1 : $scale;
                $designBoardPictureExport->isBelowRequestedScale = $designBoardPictureExport->scale < $scale;
                $designBoardPictureExport->failureReason = $this->failureReason;
                $designBoardPictureExport->isFinalFailure = $this->isFinalFailure;
                $designBoardPictureExport->png = $this->failureReason === null ? "\x89PNG\r\n\x1a\npicture" : null;
                return $designBoardPictureExport;
            }
        };
    }

    protected function createPictureRequest(string $canvasKey, string $boardKey, ?string $contentHash = null): DesignStudioBoardPictureGetRequestDto
    {
        $pictureRequestDto = new DesignStudioBoardPictureGetRequestDto();
        $pictureRequestDto->projectKey = 'app';
        $pictureRequestDto->canvasKey = $canvasKey;
        $pictureRequestDto->boardKey = $boardKey;
        $pictureRequestDto->token = 't';
        $pictureRequestDto->contentHash = $contentHash;
        return $pictureRequestDto;
    }

    public function testPictureRouteAnswers404LikeTheContentRoutesAndRendersNothing(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $refusedRequests = [
            'hidden canvas' => [$this->createPictureRequest('secret', 's.html'), new DesignStudioCanvasViewsService()],
            'board not on the canvas' => [$this->createPictureRequest('onboarding', 'missing.html'), new DesignStudioCanvasViewsService()],
            'version no longer the checkout\'s' => [$this->createPictureRequest('onboarding', 'a.html', str_repeat('0', 40)), new DesignStudioCanvasViewsService()],
            'board version on no visible canvas' => [$this->createPictureRequest('onboarding', 'a.html'), new class extends DesignStudioCanvasViewsService {
                public function isBoardContentVisibleTo(?Account $account, string $contentHash): bool
                {
                    return false;
                }
            }],
        ];
        foreach ($refusedRequests as $case => [$pictureRequestDto, $designStudioCanvasViewsService]) {
            try {
                $controller->getBoardPicture($pictureRequestDto, $this->createContentService(), $designStudioCanvasViewsService, $designStudioBoardExportsService);
                $this->fail("The picture route answered: $case");
            } catch (NotFoundException) {
            }
        }
        $invalidTokenContentService = new class extends DesignBoardContentService {
            public function authenticateContentToken(?string $contentToken): Account
            {
                throw new NotFoundException('Design content not found');
            }
        };
        try {
            $controller->getBoardPicture($this->createPictureRequest('onboarding', 'a.html'), $invalidTokenContentService, new DesignStudioCanvasViewsService(), $designStudioBoardExportsService);
            $this->fail('The picture route answered without a valid token');
        } catch (NotFoundException) {
        }
        $this->assertSame([], $designStudioBoardExportsService->pictureCalls);
    }

    public function testPictureRouteServesTheBoardAsPngAttachmentAtScale2(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $designStudioCanvasViewsService = new DesignStudioCanvasViewsService();
        $contentHash = $designStudioCanvasViewsService->getDirectoryBoard($designStudioCanvasViewsService->getCanvasDefinition('app', 'onboarding'), 'a.html')->contentHash;
        $pictureRequestDto = $this->createPictureRequest('onboarding', 'a.html', $contentHash);
        $pictureRequestDto->theme = 'brand:1:dark';

        $response = $controller->getBoardPicture($pictureRequestDto, $this->createContentService(), $designStudioCanvasViewsService, $designStudioBoardExportsService);

        $this->assertSame([['boardKey' => 'a.html', 'scale' => 2, 'device' => null, 'theme' => 'brand:1:dark']], $designStudioBoardExportsService->pictureCalls);
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=a-brand-1-dark-2x.png', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-cache', (string)$response->headers->get('Cache-Control'));
        $this->assertSame('2', $response->headers->get(DesignStudioBoardExportsService::PICTURE_SCALE_HEADER));

        $pictureRequestDto->scale = 1;
        $pictureRequestDto->theme = null;
        $response = $controller->getBoardPicture($pictureRequestDto, $this->createContentService(), $designStudioCanvasViewsService, $designStudioBoardExportsService);
        $this->assertSame(1, $designStudioBoardExportsService->pictureCalls[1]['scale']);
        $this->assertSame('attachment; filename=a.png', $response->headers->get('Content-Disposition'));
    }

    public function testPictureRouteServesThe1xPictureOfARendererWithoutScale(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $designStudioBoardExportsService->isRendererWithoutScale = true;

        $response = $controller->getBoardPicture($this->createPictureRequest('onboarding', 'a.html'), $this->createContentService(), new DesignStudioCanvasViewsService(), $designStudioBoardExportsService);

        $this->assertSame([true], $designStudioBoardExportsService->lowerScaleAcceptedCalls, 'the route accepts a lower scale');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('1', $response->headers->get(DesignStudioBoardExportsService::PICTURE_SCALE_HEADER));
        $this->assertSame('attachment; filename=a.png', $response->headers->get('Content-Disposition'), 'a 1x picture is not named 2x');
    }

    public function testThePictureUrlOfABoardViewNamesTheVersionAndTheLook(): void
    {
        $designStudioCanvasViewsService = new class extends DesignStudioCanvasViewsService {
            public function buildBoardPictureUrlForTest(...$arguments): string
            {
                return $this->buildBoardPictureUrl(...$arguments);
            }
        };
        $designDirectoryBoard = new DesignDirectoryBoard();
        $designDirectoryBoard->boardKey = 'a b.html';
        $designDirectoryBoard->contentHash = str_repeat('c', 40);
        $designAppliedTheme = new DesignAppliedTheme();
        $designAppliedTheme->themeReference = 'brand:1:dark';

        $this->assertSame(
            '/content/pictures/app/onboarding/a%20b.html?token=t&contentHash=' . str_repeat('c', 40) . '&theme=brand%3A1%3Adark',
            $designStudioCanvasViewsService->buildBoardPictureUrlForTest('/content/pictures/app/onboarding/', 'token=t', $designDirectoryBoard, $designAppliedTheme)
        );
        $this->assertStringEndsWith('&contentHash=' . str_repeat('c', 40), $designStudioCanvasViewsService->buildBoardPictureUrlForTest('/p/', 'token=t', $designDirectoryBoard, null));
    }

    public function testPictureRouteNamesTheRenderersFailure(): void
    {
        $controller = new class {
            use DesignStudioContentControllerTrait;
        };
        $designStudioBoardExportsService = $this->createRecordingPictureExportsService();
        $designStudioBoardExportsService->failureReason = 'renderer busy';
        try {
            $controller->getBoardPicture($this->createPictureRequest('onboarding', 'a.html'), $this->createContentService(), new DesignStudioCanvasViewsService(), $designStudioBoardExportsService);
            $this->fail('A failed render answered');
        } catch (BadGatewayException $badGatewayException) {
            $this->assertStringContainsString('renderer busy', $badGatewayException->getMessage());
        }
        $designStudioBoardExportsService->failureReason = DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON;
        $designStudioBoardExportsService->isFinalFailure = true;
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('scale 2 needs design-board-renderer 1.4.0');
        $controller->getBoardPicture($this->createPictureRequest('onboarding', 'a.html'), $this->createContentService(), new DesignStudioCanvasViewsService(), $designStudioBoardExportsService);
    }

    /**
     * Guards future routes: every route of the module that takes a project and canvas key resolves the canvas through
     * DesignStudioCanvasViewsService::getCanvasDefinition() (the visibility check); the comment-id routes through
     * findDesignStudioComment().
     */
    public function testEveryRouteWithACanvasOrCommentGoesThroughTheVisibilityCheck(): void
    {
        $traitDirectory = dirname(__DIR__, 2) . '/src/Presentation/Api/Admin/DesignStudio/Traits';
        $checkedRouteCount = 0;
        foreach (glob($traitDirectory . '/*ControllerTrait.php') as $traitFile) {
            $traitClassName = 'DDD\\Presentation\\Api\\Admin\\DesignStudio\\Traits\\' . basename($traitFile, '.php');
            $source = file((string)(new ReflectionClass($traitClassName))->getFileName());
            foreach ((new ReflectionClass($traitClassName))->getMethods(ReflectionMethod::IS_PUBLIC) as $reflectionMethod) {
                $attributeNames = array_map(static fn($attribute): string => $attribute->getName(), $reflectionMethod->getAttributes());
                if (!array_filter($attributeNames, static fn(string $attributeName): bool => str_starts_with($attributeName, 'DDD\\Presentation\\Base\\Router\\Routes\\'))) {
                    continue;
                }
                $body = implode('', array_slice($source, $reflectionMethod->getStartLine() - 1, $reflectionMethod->getEndLine() - $reflectionMethod->getStartLine() + 1));
                if (str_contains($body, '$requestDto->canvasKey')) {
                    $this->assertStringContainsString('getCanvasDefinition(', $body, $reflectionMethod->getName() . ' takes a canvas without the visibility check');
                    $checkedRouteCount++;
                }
                if (str_contains($body, '->designStudioCommentId')) {
                    $this->assertStringContainsString('findDesignStudioComment(', $body, $reflectionMethod->getName() . ' takes a comment without the visibility check');
                    $checkedRouteCount++;
                }
                if (str_contains($body, '->thumbnailKey')) {
                    $this->assertStringContainsString('isBoardContentVisibleTo(', $body, $reflectionMethod->getName() . ' takes a thumbnail without the visibility check');
                    $checkedRouteCount++;
                }
            }
        }
        $this->assertGreaterThan(15, $checkedRouteCount);
    }

    public function testShowSaysWhenNoCanvasIsVisibleToTheConsoleAccount(): void
    {
        $this->replaceService(DesignStudioCanvasViewsService::class, new class extends DesignStudioCanvasViewsService {
            public function getOverview(?Account $viewer = null): DesignStudioOverview
            {
                // every canvas hidden: the overview has no project
                $designStudioOverview = new DesignStudioOverview();
                $designStudioOverview->projects = new DesignStudioProjectSummaries();
                return $designStudioOverview;
            }
        });
        $commandTester = new CommandTester(new class extends DesignStudioShow {
            protected function authenticate(): void
            {
            }
        });
        $commandTester->execute([]);
        $this->assertStringContainsString('No canvas visible to the console account', $commandTester->getDisplay());
    }
}
