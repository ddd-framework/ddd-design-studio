<?php

declare(strict_types=1);

namespace DDD\Tests\DesignStudio\Services;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\DesignStudio\Services\DesignBoardContentService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\JWTPayload;
use PHPUnit\Framework\TestCase;

/**
 * The content token of the delivery URLs: a JWT of the purpose `designstudio.content` that names the account, the
 * same for every request of a half-hour window; a login token, a token of another purpose, a forged or an expired
 * token names no account.
 */
class DesignBoardContentTokenTest extends TestCase
{
    public function testAContentTokenNamesItsAccountAndIsAPurposeToken(): void
    {
        $designBoardContentService = new DesignBoardContentService();
        $contentToken = $designBoardContentService->createContentToken($this->buildAccount(42));

        $this->assertSame(42, $designBoardContentService->findAccountIdOfContentToken($contentToken));
        $claims = JWTPayload::getParametersFromJWTIgnoringExpiry($contentToken, DesignBoardContentService::CONTENT_TOKEN_PURPOSE);
        $this->assertIsArray($claims);
        $this->assertArrayNotHasKey('scope', $claims);
        $this->assertFalse(JWTPayload::getParametersFromJWT($contentToken), 'a content token never reads as a login token');
    }

    public function testTheTokenIsTheSameWithinAWindowAndExpiresAtTheWindowBoundary(): void
    {
        $designBoardContentService = new DesignBoardContentService();
        $firstToken = $designBoardContentService->createContentToken($this->buildAccount(42));
        $secondToken = $designBoardContentService->createContentToken($this->buildAccount(42));
        $claims = JWTPayload::getParametersFromJWTIgnoringExpiry($firstToken, DesignBoardContentService::CONTENT_TOKEN_PURPOSE);

        // two tokens of one window are the same (a window boundary between the two calls is the rare exception)
        if ($claims['time'] === JWTPayload::getParametersFromJWTIgnoringExpiry($secondToken, DesignBoardContentService::CONTENT_TOKEN_PURPOSE)['time']) {
            $this->assertSame($firstToken, $secondToken);
        }
        $this->assertSame(0, $claims['time'] % DesignBoardContentService::CONTENT_TOKEN_QUANTUM_SECONDS);
        $this->assertSame($claims['time'] + DesignBoardContentService::CONTENT_TOKEN_VALIDITY_SECONDS, $claims['expiresAt']);
    }

    public function testALoginTokenATokenOfAnotherPurposeAForgedAndAnExpiredTokenNameNoAccount(): void
    {
        $designBoardContentService = new DesignBoardContentService();
        $contentToken = $designBoardContentService->createContentToken($this->buildAccount(42));
        [$header, $claims, $signature] = explode('.', $contentToken);

        $foreignTokens = [
            'no token' => null,
            'an empty token' => '',
            'a login token' => JWTPayload::createJWTFromParameters(['accountId' => 42], 600),
            'a login token with the former scope' => JWTPayload::createJWTFromParameters(
                ['accountId' => 42, 'scope' => DesignBoardContentService::CONTENT_TOKEN_SCOPE],
                600
            ),
            'a token of another purpose' => JWTPayload::createJWTFromParameters(['accountId' => 42], 600, purpose: 'clouddrive.content'),
            'a changed signature' => $header . '.' . $claims . '.' . strrev($signature),
            'an expired token' => JWTPayload::createJWTFromParameters(
                ['accountId' => 42],
                expiresAt: DateTime::fromTimestamp(time() - 60),
                purpose: DesignBoardContentService::CONTENT_TOKEN_PURPOSE
            ),
            'a token without an account' => JWTPayload::createJWTFromParameters(['time' => 0], 600, purpose: DesignBoardContentService::CONTENT_TOKEN_PURPOSE),
        ];
        foreach ($foreignTokens as $description => $foreignToken) {
            $this->assertNull($designBoardContentService->findAccountIdOfContentToken($foreignToken), $description);
        }
    }

    protected function buildAccount(int $accountId): Account
    {
        $account = new Account();
        $account->id = $accountId;
        return $account;
    }
}
