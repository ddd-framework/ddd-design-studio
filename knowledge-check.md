# Knowledge check 0.12.4

Version: 0.12.4
Since: v0.12.3

## Changelog entries

- **Added: the console command `app:design-studio:prune-thumbnails`** (report only by default; `--delete`,
  `--graceDays=<days>` default 7, `--project=<key>`, `-v` lists the keys; exit code 1 when a delete failed). —
  README.md command table and "Pruning thumbnails"; SKILL.md (section after "Request thumbnails / export", description
  names `prune-thumbnails` and "pruning thumbnails" / "old thumbnails piling up"); references/thumbnails-and-exports.md
  "Prune old thumbnails". The command table now says `app:design-studio:prune` is for comment threads only and points
  to the new command (kept separate on purpose).
- **The rule** (a row is kept when a current picture of any configured canvas with the row's own theme hash reproduces
  its key through `DesignStudioThumbnailsService::computeThumbnailKey()`, and the theme hash is offered, union over all
  canvases; reasons; a canvas missing from the checkout stops the prune; rows stored after the start are skipped;
  `--project` limits only the candidates). — README.md "Pruning thumbnails" › "The rule." and "Guards."; AGENTS.md
  "Thumbnail prune" invariant (any new key input must reach `DesignStudioThumbnailKeySource` and `buildLiveState()` in
  the same change); references/thumbnails-and-exports.md "Kept" / "Guards".
- **Grace period** (default 7 days from the store's object age; a store with the narrow `BasicObjectStorage` contract
  answers no age: its rows are "age unknown" and left alone unless `--graceDays=0`; no creation-time column). —
  README.md "Guards." (`DesignStudioThumbnailPruneService::DEFAULT_GRACE_DAYS`,
  `DesignStudioFilesService::findThumbnailLastModified()`, "The row itself has no creation time"); SKILL.md section
  and troubleshooting row "Thumbnail store keeps growing; prune-thumbnails reports only age unknown";
  references/thumbnails-and-exports.md "Guards".
- **Deleting** (previews, small copy, full picture, then the row; a failed object delete keeps the row, reported, the
  next run deletes the rest). — README.md "Deleting" (`deleteThumbnailWithPictures()`, `deleteThumbnailObjects()`);
  AGENTS.md invariant; references/thumbnails-and-exports.md "Deleting".
- **New symbols** (`DesignStudioThumbnailPruneService` with `pruneThumbnails()`, `findPruneReason()`,
  `buildLiveState()`; the value objects under `Entities/Thumbnails/Pruning/`; new methods of
  `DesignStudioThumbnailsService`, `DesignStudioFilesService`, `DesignDirectoryReaderService`). — AGENTS.md folder tree,
  entity table and service table (all methods listed); README.md "Pruning thumbnails".
- **No schema change, no new dependency, no config key.** — README.md "Pruning thumbnails" names no config key; the
  config table is unchanged.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `DesignStudioThumbnailKeySource` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailKeySource.php | AGENTS.md, README.md |
| `DesignStudioThumbnailKeySources` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailKeySources.php | AGENTS.md |
| `DesignStudioThumbnailLiveState` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailLiveState.php | AGENTS.md, README.md |
| `DesignStudioThumbnailPruneCandidate` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailPruneCandidate.php | AGENTS.md |
| `DesignStudioThumbnailPruneCandidates` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailPruneCandidates.php | AGENTS.md |
| `DesignStudioThumbnailPruneReport` | src/Domain/DesignStudio/Entities/Thumbnails/Pruning/DesignStudioThumbnailPruneReport.php | AGENTS.md |
| `DesignStudioThumbnailPruneService` | src/Domain/DesignStudio/Services/DesignStudioThumbnailPruneService.php | AGENTS.md, README.md |

New methods on existing services (`findMaximumThumbnailId()`, `findThumbnailsAfterId()`, `deleteThumbnailWithPictures()`,
`getThumbnailObjectKey()`, `getSmallThumbnailObjectKey()`, `hasThumbnailStore()`, `deleteThumbnailObjects()`,
`findThumbnailLastModified()`, `isCanvasInCheckout()`) are named in the AGENTS.md service table; the protected seam
`deleteThumbnailRow()` in the changelog.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked by: a session that did not build the change; read `git diff v0.12.3..HEAD` (command, prune service, value
  objects, the new service methods, tests) and README.md, AGENTS.md, SKILL.md, references/thumbnails-and-exports.md;
  grepped for "never pruned", "prune is announced", "nothing is invalidated", `design-studio:prune`, `keepAllThemes`,
  confirmation flags and creation time. Verified against the code: `DEFAULT_GRACE_DAYS = 7`, options `--delete`,
  `--graceDays`, `--project` (no switch to keep all themes, no confirmation flag), `REASON_*` and `STATUS_*` including
  `AGE_UNKNOWN`; every method the changelog names exists.
- Skills new or updated, their `description` triggers: no new skill. `ddd-module-design-studio-specialist` gains the
  prune section and a troubleshooting row; the description names `prune-thumbnails`, "requesting or pruning thumbnails"
  and "old thumbnails piling up" (1014 characters, no '#').
- References and READMEs updated: references/thumbnails-and-exports.md "Prune old thumbnails"; README.md command table
  and "Pruning thumbnails". In this pass: the command table row of `app:design-studio:prune` says comment threads and
  points to `prune-thumbnails`; the "Thumbnails." paragraph says the old ones stay until `prune-thumbnails`; the
  AGENTS.md entity table spells out `DesignStudioThumbnailKeySources` and `DesignStudioThumbnailPruneCandidates`
  (were only named as `…(s)`, which the gate does not match).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the open point
  "thumbnails and snapshots are never pruned; their prune is announced" is done and removed. "Nothing is invalidated"
  (AGENTS.md thumbnail key, README.md, SKILL.md) still holds: the prune is a separate command, keys are not
  invalidated. No other statement says thumbnails are never deleted. No renamed or removed symbol.
- Findings: SKILL.md `metadata.version` still says `0.12.3` — bump with the release (version field, not changed here).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  1. "The design studio's thumbnail bucket keeps growing with old board versions, how do I clean it up safely?" →
     `ddd-module-design-studio-specialist` (`app:design-studio:prune-thumbnails`, report first, then `--delete`).
  2. "prune-thumbnails reports every prunable row as age unknown and deletes nothing" →
     `ddd-module-design-studio-specialist` (troubleshooting row: narrow store contract, `--graceDays=0` when no other
     checkout renders into the same database).

## Open points

- Snapshots of commented versions (`snapshots/…`) and objects without a row are out of the thumbnail prune's scope by
  design (README.md "Out of scope").
