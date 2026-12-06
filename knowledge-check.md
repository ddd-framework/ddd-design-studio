# Knowledge check 0.12.7

Version: 0.12.7
Since: v0.12.6

## Changelog entries

- **Changed: the content token of the board and asset URLs is a purpose JWT of Core** (purpose `designstudio.content`,
  key derived from `JWT_HASH_KEY`, claims and half-hour windows unchanged, new `findAccountIdOfContentToken()`,
  `CONTENT_TOKEN_SCOPE` deprecated). — CHANGELOG.md (`## Unreleased`; host steps: Core 3.59.0 or later,
  `JWT_HASH_KEY` a secret of at least 16 characters and never a public key, host code that read the token itself,
  open canvases answer 404 until a reload or for up to 60 minutes); README.md "Content token" (purpose, key, the key
  rule, a login token or a token of another purpose is refused); AGENTS.md service table (`createContentToken()` with
  the purpose, `findAccountIdOfContentToken()`); `ddd-module-design-studio-specialist` SKILL.md troubleshooting row
  "Board iframe or thumbnail answers 404" (not a content token, URLs opened before the update, the key as a
  configuration error).

## New symbols

None counted by the tool. By hand: `DesignBoardContentService::CONTENT_TOKEN_PURPOSE` (README.md "Content token";
CHANGELOG.md) and `DesignBoardContentService::findAccountIdOfContentToken()` (AGENTS.md service table; CHANGELOG.md),
both in src/Domain/DesignStudio/Services/DesignBoardContentService.php. Deprecated: `CONTENT_TOKEN_SCOPE`. No config
key, route, renderer or web export changed (the web canvas reads `expiresAt`, which the purpose token keeps; renderer
stays 1.3.4, `rendererVersion` stays `design-board-renderer-1.3.1`). Required Core floor raised to `^3.59.0`; the test
bootstrap sets `JWT_HASH_KEY` and `JWT_HASH_METHOD`.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a session that did not build the change; read `git diff v0.12.6..HEAD` (`DesignBoardContentService`,
  `DesignBoardContentTokenTest`, `tests/bootstrap.php`) against Core's `ddd-standards` (references/signed-tokens.md),
  the content controller trait, `DesignStudioCanvasViewsService` (mint) and `web/src/canvas/stableContentUrl.ts`
  (reads `expiresAt`); grepped for `designStudioContent`, `scope`, `JWTPayload`, `APP_SECRET`, `hash_hmac`,
  `JWT_HASH`.
- Standard: the purpose name follows `<package>.<area>.<what>` and the pattern; reading uses
  `getParametersFromJWT()` with the purpose (expired and forged both answer 404 on purpose: the route tells nothing);
  no own HMAC, no `APP_SECRET` and no secret of its own left.
- Skills new or updated, their `description` triggers: no new skill, no description change; the description already
  routes "a 404" of boards and thumbnails.
- References and READMEs updated in this pass: README.md "Content token" (the key rule); AGENTS.md service table
  (`findAccountIdOfContentToken()` was missing); CHANGELOG.md (host steps as a list; host code that read the token
  itself; the npm side needs no change). web/README.md needs no change (the token is opaque to the host's frontend).
- Stale knowledge removed: the scope `designStudioContent` is named nowhere outside the deprecated constant and the
  changelog.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "After updating ddd-design-studio every board iframe and thumbnail of an open canvas answers 404; what changed
     and when does it heal?" → `ddd-module-design-studio-specialist` (troubleshooting row "Board iframe or thumbnail
     answers 404") and CHANGELOG.md (reload, or up to 60 minutes).
  2. "The design studio content routes fail with a configuration error after the update; what does `JWT_HASH_KEY`
     need?" → `ddd-module-design-studio-specialist` (troubleshooting row) and README.md "Content token" (a secret of
     at least 16 characters, never a public key).
- Findings: no code finding. Version fields to bump at release: composer.json `version`, web/package.json `version`,
  SKILL.md `metadata.version` (all `0.12.6`).

## Open points

- `src/Domain/DesignStudio/Services/DesignBoardContentService.php:77`: `CONTENT_TOKEN_SCOPE` is kept deprecated;
  remove it with the next minor.
- `vendor/bin/phpunit` passes (249 tests); the web test suite was not run (no web change).
