<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatus;
use DDD\Domain\DesignStudio\Entities\BoardStatuses\DesignStudioBoardStatuses;
use DDD\Domain\DesignStudio\Entities\Comments\DesignStudioComment;
use DDD\Domain\DesignStudio\Entities\DesignSystems\DesignSystemStateReference;
use DDD\Domain\DesignStudio\Entities\Directory\DesignDirectoryBoard;
use DDD\Domain\DesignStudio\Entities\Thumbnails\RenderRequests\DesignStudioThumbnailRenderFailure;
use DDD\Domain\DesignStudio\Services\DesignAccessPolicyService;
use DDD\Domain\DesignStudio\Services\DesignDirectoryReaderService;
use DDD\Domain\DesignStudio\Services\DesignStudioBoardStatusesService;
use DDD\Domain\DesignStudio\Services\DesignStudioCanvasViewsService;
use DDD\Domain\DesignStudio\Services\DesignStudioCommentsService;
use DDD\Domain\DesignStudio\Services\DesignStudioFilesService;
use DDD\Domain\DesignStudio\Services\DesignStudioThumbnailsService;
use DDD\Domain\DesignStudio\Services\DesignSystemDeliveryService;
use DDD\Domain\DesignStudio\Services\DesignThemeProviderService;
use DDD\Infrastructure\ObjectStorage\ObjectStorage;
use DDD\Tests\DesignStudio\Support\DesignSystemTestCase;

/**
 * 7. Resolved state: on a canvas with a design system the dependencies hash covers the asset files and the system
 * files the delivered board pulls in, and takes the place of the assets hash (URL, immutable decision, revision,
 * thread state, status, thumbnail key); a thread keeps the system files of its state and the board route delivers
 * them. A canvas without a design system keeps exactly the hashes, URLs and thumbnail keys of before.
 */
class DesignSystemResolvedStateTest extends DesignSystemTestCase
{
    protected function getDeliveryService(): DesignSystemDeliveryService
    {
        return $this->getTestContainer()->get(DesignSystemDeliveryService::class);
    }

    protected function buildBoardUrl(DesignDirectoryBoard $designDirectoryBoard): string
    {
        $designStudioCanvasViewsService = new class extends DesignStudioCanvasViewsService {
            public function buildForTest(DesignDirectoryBoard $designDirectoryBoard): string
            {
                return $this->buildBoardHtmlUrl('/content/boards/app/test/', 'token=t', $designDirectoryBoard, null);
            }
        };
        return $designStudioCanvasViewsService->buildForTest($designDirectoryBoard);
    }

    protected function startThread(DesignDirectoryBoard $designDirectoryBoard): DesignStudioComment
    {
        $designStudioCommentsService = new class extends DesignStudioCommentsService {
            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }

            protected function requireMayComment(bool $withDecision): void
            {
            }
        };
        return $designStudioCommentsService->createThread(
            $this->createCanvasDefinition(),
            $designDirectoryBoard,
            'Tighter, please',
            null,
            null,
            false,
            DesignStudioComment::AUTHOR_KIND_USER,
            'Reviewer'
        );
    }

    // --- unchanged without a design system ---------------------------------------------------------------------------

    public function testACanvasWithoutADesignSystemKeepsHashesUrlsAndThumbnailKeys(): void
    {
        $this->writeDesignSystem();
        $plainBoard = $this->readBoard(null, '<p>plain</p>');
        $designStudioThumbnailsService = new DesignStudioThumbnailsService();
        $themeHash = DesignThemeProviderService::computeThemeHash(null);

        // a board without asset files: no dependencies hash, the URL and the thumbnail key it had before design systems
        $this->assertNull($plainBoard->dependenciesHash);
        $this->assertSame('/content/boards/app/test/a.html?token=t&contentHash=' . $plainBoard->contentHash, $this->buildBoardUrl($plainBoard));
        $this->assertSame(
            hash('sha256', $plainBoard->contentHash . ':' . $themeHash . ':' . $designStudioThumbnailsService->getRendererVersion()),
            $designStudioThumbnailsService->computeThumbnailKeyForBoard($plainBoard, $themeHash)
        );
        $this->assertSame($plainBoard->contentHash . ':', DesignStudioThumbnailRenderFailure::computeBoardVersion($plainBoard));

        // a board with asset files: the dependencies hash is the assets hash, as before design systems
        $this->writeCanvasFile('assets/hero.webp', 'photo');
        $boardWithAssets = $this->readBoard(null, '<img src="assets/hero.webp">');
        $this->assertNotNull($boardWithAssets->assetsHash);
        $this->assertSame($boardWithAssets->assetsHash, $boardWithAssets->dependenciesHash);
        $this->assertSame(
            '/content/boards/app/test/a.html?token=t&contentHash=' . $boardWithAssets->contentHash . '&assetsHash=' . $boardWithAssets->assetsHash,
            $this->buildBoardUrl($boardWithAssets)
        );
        $this->assertSame(
            hash('sha256', $boardWithAssets->contentHash . ':' . $themeHash . ':' . $designStudioThumbnailsService->getRendererVersion() . ':' . $boardWithAssets->assetsHash),
            $designStudioThumbnailsService->computeThumbnailKeyForBoard($boardWithAssets, $themeHash)
        );
    }

    // --- the dependencies hash ---------------------------------------------------------------------------------------

    public function testTheDependenciesHashCoversTheSystemFilesTheBoardPullsIn(): void
    {
        $this->writeDesignSystem();
        $first = $this->readBoard();
        $this->assertNotNull($first->dependenciesHash, 'every board of a canvas with a design system pulls in the system');
        $this->assertNull($first->assetsHash);
        $designSystemState = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition());
        $designSystemStateReference = new DesignSystemStateReference();
        $designSystemStateReference->designSystemKey = 'app';
        $designSystemStateReference->designSystemHash = $designSystemState->computeDesignSystemHash();
        $this->assertSame($designSystemStateReference->computeDependenciesHash(), $first->dependenciesHash);

        $this->writeSystemFile('fonts/unused.woff2', 'not referenced');
        $this->assertSame($first->dependenciesHash, $this->readBoard()->dependenciesHash, 'a file nothing references is not pulled in');
        $this->writeSystemFile('themes/ocean.css', ':root{--accent:#0000fe;--logo:url(../images/wave.png)}');
        $this->assertSame($first->dependenciesHash, $this->readBoard()->dependenciesHash, 'a theme file is covered by the theme hash');

        $this->writeSystemFile('fonts/inter.woff2', 'new font bytes');
        $afterFont = $this->readBoard();
        $this->assertNotSame($first->dependenciesHash, $afterFont->dependenciesHash, 'a referenced font');
        $this->writeSystemFile('images/wave.png', 'new png bytes');
        $afterThemeImage = $this->readBoard();
        $this->assertSame($afterFont->dependenciesHash, $afterThemeImage->dependenciesHash, 'a file only a theme references is covered by the theme hash');
        $this->writeSystemFile('design-system.json', '{"styles": ["base.css", "components.css"]}');
        $afterOrder = $this->readBoard();
        $this->assertNotSame($afterThemeImage->dependenciesHash, $afterOrder->dependenciesHash, 'the order of the stylesheets');
        $this->writeSystemFile('styles/base.css', 'body{margin:0}');
        $this->assertNotSame($afterOrder->dependenciesHash, $this->readBoard()->dependenciesHash, 'a stylesheet');

        // asset files and system files together
        $this->writeCanvasFile('assets/hero.webp', 'photo');
        $withAssets = $this->readBoard('app', '<img src="assets/hero.webp">');
        $this->assertNotSame($withAssets->assetsHash, $withAssets->dependenciesHash);
        $this->assertSame(
            $this->getDeliveryService()->computeDependenciesHash($withAssets->assetsHash, $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition())),
            $withAssets->dependenciesHash
        );
    }

    public function testUrlThumbnailKeyRevisionAndStatusTakeTheDependenciesHash(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();
        $designStudioThumbnailsService = new DesignStudioThumbnailsService();
        $themeHash = DesignThemeProviderService::computeThemeHash(null);

        $this->assertSame(
            '/content/boards/app/test/a.html?token=t&contentHash=' . $designDirectoryBoard->contentHash . '&assetsHash=' . $designDirectoryBoard->dependenciesHash,
            $this->buildBoardUrl($designDirectoryBoard)
        );
        $this->assertSame(
            $designStudioThumbnailsService->computeThumbnailKey((string)$designDirectoryBoard->contentHash, $themeHash, $designDirectoryBoard->dependenciesHash),
            $designStudioThumbnailsService->computeThumbnailKeyForBoard($designDirectoryBoard, $themeHash)
        );
        $this->assertSame($designDirectoryBoard->contentHash . ':' . $designDirectoryBoard->dependenciesHash, DesignStudioThumbnailRenderFailure::computeBoardVersion($designDirectoryBoard));

        $designStudioCanvasViewsService = new class extends DesignStudioCanvasViewsService {
            protected function getDesignStudioCommentsService(): DesignStudioCommentsService
            {
                return new class extends DesignStudioCommentsService {
                    public function getCanvasFingerprint(string $projectKey, string $canvasKey): string
                    {
                        return '0';
                    }
                };
            }

            protected function getDesignStudioBoardStatusesService(): DesignStudioBoardStatusesService
            {
                return new class extends DesignStudioBoardStatusesService {
                    public function findForCanvas(string $projectKey, string $canvasKey): DesignStudioBoardStatuses
                    {
                        return new DesignStudioBoardStatuses();
                    }
                };
            }
        };
        $revision = $designStudioCanvasViewsService->getRevision($this->createCanvasDefinition());
        $this->writeSystemFile('fonts/inter.woff2', 'new font bytes');
        $this->assertNotSame($revision, $designStudioCanvasViewsService->getRevision($this->createCanvasDefinition()), 'a changed system file reloads an open page');

        $designStudioBoardStatusesService = new class extends DesignStudioBoardStatusesService {
            public function findForBoard(string $projectKey, string $canvasKey, string $boardKey): ?DesignStudioBoardStatus
            {
                return null;
            }

            public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
            {
                return $entity;
            }
        };
        $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, new class extends DesignAccessPolicyService {
            public function canSetStatus(?Account $account): bool
            {
                return true;
            }
        });
        try {
            $designStudioBoardStatus = $designStudioBoardStatusesService->setStatus($this->createCanvasDefinition(), $designDirectoryBoard, 'IN_REVIEW', 'Reviewer');
        } finally {
            $this->getTestContainer()->setTestInstance(DesignAccessPolicyService::class, null);
        }
        $this->assertSame($designDirectoryBoard->dependenciesHash, $designStudioBoardStatus->dependenciesHash);
        $this->assertTrue($designStudioBoardStatus->hasDependenciesChangedSince($this->readBoard()->dependenciesHash));
    }

    // --- a thread keeps the system files of its state ----------------------------------------------------------------

    public function testAThreadKeepsTheSystemFilesOfItsStateAndTheBoardRouteDeliversThem(): void
    {
        $this->writeDesignSystem();
        $commentedBoard = $this->readBoard();
        $commentedState = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition());

        $designStudioComment = $this->startThread($commentedBoard);

        $this->assertSame($commentedBoard->dependenciesHash, $designStudioComment->dependenciesHash);
        $designStudioFilesService = $this->getTestContainer()->get(DesignStudioFilesService::class);
        $this->assertSame($commentedState->computeDesignSystemHash(), $designStudioFilesService->readDesignSystemStateReference((string)$commentedBoard->dependenciesHash)?->designSystemHash);
        $this->assertSame('font bytes', $designStudioFilesService->readAssetSnapshot(DesignDirectoryReaderService::computeContentHash('font bytes')));

        // the system changes, the board file does not
        $this->writeSystemFile('fonts/inter.woff2', 'new font bytes');
        $this->writeSystemFile('styles/base.css', 'body{font-family:Inter;src:url(../fonts/inter.woff2)}');
        $this->assertNotSame($commentedBoard->dependenciesHash, $this->readBoard()->dependenciesHash);

        $response = $this->requestBoard(
            $this->createCanvasDefinition(),
            $this->createBoardRequest($commentedBoard->contentHash, $designStudioComment->dependenciesHash)
        );
        $html = (string)$response->getContent();
        $oldBaseVersion = (string)$commentedState->stylesheets->getByFilePath('styles/base.css')?->contentHash;
        $this->assertStringContainsString('styles/base.css?token=t&v=' . $oldBaseVersion . '&designSystemHash=' . $commentedState->computeDesignSystemHash(), $html);
        $this->assertTrue($response->headers->hasCacheControlDirective('immutable'), 'the URL names exactly what was delivered');

        // the kept stylesheet points at the kept font, which the route still delivers
        $stylesheet = (string)$this->requestSystemFile('styles/base.css', $oldBaseVersion, $commentedState->computeDesignSystemHash())->getContent();
        $oldFontVersion = DesignDirectoryReaderService::computeContentHash('font bytes');
        $this->assertStringContainsString('fonts/inter.woff2?token=t&v=' . $oldFontVersion, $stylesheet);
        $this->assertSame('font bytes', $this->requestSystemFile('fonts/inter.woff2', $oldFontVersion, null)->getContent());

        // the current URL delivers the checkout's state
        $currentBoard = $this->readBoard();
        $currentHtml = (string)$this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($currentBoard->contentHash, $currentBoard->dependenciesHash))->getContent();
        $this->assertStringContainsString('styles/base.css?token=t&v=' . DesignDirectoryReaderService::computeContentHash('body{font-family:Inter;src:url(../fonts/inter.woff2)}'), $currentHtml);
    }

    public function testAStateThatWasNotKeptIsDeliveredAsTheCheckoutsAndNotImmutable(): void
    {
        $this->writeDesignSystem();
        $designDirectoryBoard = $this->readBoard();

        $response = $this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest($designDirectoryBoard->contentHash, str_repeat('e', 40)));

        $this->assertTrue($response->headers->hasCacheControlDirective('no-cache'));
        $this->assertStringContainsString(
            '&designSystemHash=' . $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition())->computeDesignSystemHash(),
            (string)$response->getContent()
        );
        // a URL without a content hash follows the checkout
        $this->assertTrue($this->requestBoard($this->createCanvasDefinition(), $this->createBoardRequest(null, null))->headers->hasCacheControlDirective('no-cache'));
    }

    public function testWithoutAStoreNothingIsKept(): void
    {
        $this->writeDesignSystem();
        $this->getTestContainer()->setTestInstance(DesignStudioFilesService::class, new class extends DesignStudioFilesService {
            protected function getObjectStorage(): ?ObjectStorage
            {
                return null;
            }
        });

        $designStudioComment = $this->startThread($this->readBoard());

        $this->assertNotNull($designStudioComment->dependenciesHash);
        $this->assertSame([], glob($this->storageDirectory . '/*') ?: []);
    }

    public function testKeptStatesHaveKeysOfTheirOwnShapeAndMustHashToTheirNames(): void
    {
        $this->writeDesignSystem();
        $designStudioFilesService = $this->getTestContainer()->get(DesignStudioFilesService::class);
        $designSystemState = $this->getDeliveryService()->readDesignSystemStateOfCanvas($this->createCanvasDefinition());
        $designSystemHash = $designSystemState->computeDesignSystemHash();

        $this->assertSame('design-studio/snapshots/designSystems/' . $designSystemHash . '.json', $designStudioFilesService->getDesignSystemManifestObjectKey($designSystemHash));
        $this->assertSame(
            'design-studio/snapshots/designSystems/states/' . str_repeat('d', 40) . '.json',
            $designStudioFilesService->getDesignSystemStateReferenceObjectKey(str_repeat('d', 40))
        );
        $designStudioFilesService->storeDesignSystemManifest($designSystemState);
        $this->assertSame($designSystemHash, $designStudioFilesService->readDesignSystemManifest($designSystemHash)?->computeDesignSystemHash());
        foreach (['../x', str_repeat('a', 39), str_repeat('A', 40), str_repeat('a', 64)] as $malformedHash) {
            $this->assertNull($designStudioFilesService->readDesignSystemManifest($malformedHash));
            $this->assertNull($designStudioFilesService->readDesignSystemStateReference($malformedHash));
        }
        // a reference is only stored under the dependencies hash it makes up
        $designSystemStateReference = new DesignSystemStateReference();
        $designSystemStateReference->designSystemKey = 'app';
        $designSystemStateReference->designSystemHash = $designSystemHash;
        $this->assertNull($designStudioFilesService->storeDesignSystemStateReference(str_repeat('d', 40), $designSystemStateReference));
        // a manifest stored under another hash than its own is not delivered as that state
        $this->writeFile(
            $this->storageDirectory . '/design-studio/snapshots/designSystems/states/' . str_repeat('f', 40) . '.json',
            (string)json_encode(['designSystemKey' => 'app', 'designSystemHash' => $designSystemHash, 'assetsHash' => null])
        );
        $this->assertNull($this->getDeliveryService()->readKeptDesignSystemState($this->createCanvasDefinition(), str_repeat('f', 40)));
        // a state of another design system is never delivered for this canvas
        $designSystemStateReference->designSystemKey = 'other';
        $designStudioFilesService->storeDesignSystemStateReference($designSystemStateReference->computeDependenciesHash(), $designSystemStateReference);
        $this->assertNull($this->getDeliveryService()->readKeptDesignSystemState($this->createCanvasDefinition(), $designSystemStateReference->computeDependenciesHash()));
    }
}
