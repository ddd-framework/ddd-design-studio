# Knowledge check 0.12.1

Version: 0.12.1
Since: v0.12.0

## Changelog entries

- **Fixed: the studio works with an object store whose driver has the narrow contract** (`BasicObjectStorage`;
  `DesignStudioFilesService::getObjectStorage()` / `getThumbnailObjectStorage()` return `?BasicObjectStorage`, runtime
  files stream on a full `ObjectStorage`, else one request). — CHANGELOG.md; README.md section "7. Object storage"
  (any driver serves, the narrow store's request size bounds kept runtime files); SKILL.md installation step 7.
- **Requires `mgamadeus/ddd` ^3.46.0.** — CHANGELOG.md; `composer.json`.

## New symbols

None.

## Knowledge pass (a session that did not build the change)

- Checked by: the maintainer session, which ingested the change built by an application session; read
  `git diff v0.12.0` (DesignStudioFilesService, the new test and test store, composer.json) and grepped README.md,
  AGENTS.md, SKILL.md and its references for object storage statements.
- Stale knowledge removed: none found; no text claimed the full `ObjectStorage` contract was required.
- Skills new or updated, their `description` triggers: no new skill; SKILL.md step 7 names the narrow contract;
  triggers unchanged.
- Findings: the Core floor had to rise to ^3.46.0 (the interface did not exist in 3.40.1). Version: 0.12.1 (a fix).
- Trigger questions:
  1. "Storing the thumbnail failed: its driver implements only BasicObjectStorage; this consumer needs ObjectStorage"
     → `ddd-module-design-studio-specialist` (object store, step 7); fixed in 0.12.1.
  2. "Can the design studio use our gateway store without listing or signed URLs?" →
     `ddd-module-design-studio-specialist`; yes, runtime files then pass in one request each.

## Open points

- Thumbnails and snapshots are never pruned (rows and objects of changed or deleted boards stay); a prune command is
  a proposal, not built.
