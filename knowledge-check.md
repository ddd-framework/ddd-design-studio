# Knowledge check 0.12.2

Version: 0.12.2
Since: v0.12.1

## Changelog entries

- **Fixed: a runtime that builds URLs from `location.origin` failed in thumbnails and the SVG export** (renderer serves
  the board at `https://design-board.invalid/board.html`). — CHANGELOG.md; renderer/README.md "Page origin" and
  Contract 2; README.md runtime contract section; references/design-systems-components-runtime.md.
- **Added: `diagnostics` in the renderer's 503 of a runtime job** (`mountErrors`, `pageErrors`, `failedRequests`,
  capped) and their first lines in a picture's `lastError` (`DesignRendererAnswer::describeFailedJob()`,
  `summarizeDiagnostics()`). — CHANGELOG.md; renderer/README.md; README.md thumbnails section;
  references/thumbnails-and-exports.md; SKILL.md troubleshooting row "HTTP 503 components failed".
- **Changed: `rendererVersion` default and `DesignStudioThumbnailsService::DEFAULT_RENDERER_VERSION`
  `design-board-renderer-1.3.1`** (thumbnails re-render once). — CHANGELOG.md; config/app/DesignStudio/renderer.php.

## New symbols

None (new constants and methods on the existing `DesignRendererAnswer` are named in README.md and the reference).

## Knowledge pass (a session that did not build the change)

- Checked by: the maintainer session, which ingested the change built by an application session; read
  `git diff v0.12.1` (renderer.js, app.js, tests, DesignRendererAnswer, the renderer client, config) and the
  documentation changes; grepped README.md, AGENTS.md, SKILL.md, its references and renderer/README.md for
  `about:blank`, `setContent` and `origin`.
- Stale knowledge removed: the renderer and runtime docs no longer say the page is `about:blank`; the older behaviour is
  named only as the behaviour before 1.3.1.
- Skills new or updated, their `description` triggers: no new skill; one troubleshooting row; triggers unchanged.
- Findings: none. Version: 0.12.2 (fixes; renderer 1.3.1).
- Trigger questions:
  1. "Thumbnails fail with HTTP 503 components failed: 3, how do I see why?" → `ddd-module-design-studio-specialist`
     (troubleshooting row; the picture's `lastError` holds the diagnostics with renderer 1.3.1).
  2. "Our runtime works in the studio but throws Invalid base URL in the renderer" →
     `ddd-module-design-studio-specialist` (page origin `https://design-board.invalid` since renderer 1.3.1).

## Open points

- Thumbnails and snapshots are never pruned; a prune command is announced as a diff by the application session.
