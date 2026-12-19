# Knowledge check 1.1.1

Version: 1.1.1
Since: v1.1.0

A renderer-image-only patch release (renderer service 2.1.1): the image runs on Node 24 LTS instead of the Node of its
Playwright base image. No PHP change, no service code change, no new symbol, no route, no npm package change,
`rendererVersion` unchanged.

## Changelog entries

- **Renderer image on Node 24 LTS** (a `node:24-trixie-slim` stage pinned by digest installs the npm packages; the final
  Playwright image takes its `node` binary and `node_modules`; the image's `nodejs` package, npm and yarn are removed;
  the build fails unless `node --version` is 24; pictures and `rendererVersion` unchanged; a host redeploys the
  renderer image of this release). — `renderer/README.md` "Build and run" (the `Node:` bullet beside the `Dockerfile`
  bullet: which Node, why not the base image's, no npm at run time, the version check, moving the digest, the
  native-addon caveat of installing on Debian and running on Ubuntu). SKILL.md and the references do not name the
  image's Node and need no change; SKILL.md's "deploy the module's renderer image of this version" stays true.

## New symbols

None (coverage since v1.1.0: 0 new symbols). The Node stage of the `Dockerfile` is image-internal, not part of the
Composer or npm package API.

## Trigger questions

- "Which Node does the design board renderer image run on, and is npm available in the running container?" →
  `ddd-module-design-studio-specialist` (SKILL.md "Thumbnails and exports (optional)" → `renderer/README.md` "Build and run": Node 24
  LTS from `node:24-trixie-slim`, the base image's Node, npm and yarn removed, no npm at run time).
- "We build our own copy of the renderer image and want a newer Node 24 patch release — what do we change?" →
  `ddd-module-design-studio-specialist` (`renderer/README.md` "Build and run": move the digest of the
  `node:24-trixie-slim` stage; the build refuses a Node that is not 24; `rendererVersion` stays).

## Knowledge pass (a fresh session, not the one that built the change)

Reviewed the net diff `v1.1.0..039d7db`.

- **Dockerfile vs docs.** The README bullet matches the `Dockerfile`: a first stage `node:24-trixie-slim` (digest
  pinned, Node 24.24.0) runs `npm install --omit=dev` with `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1`; the final stage stays
  on `mcr.microsoft.com/playwright:v1.64.1-noble` (digest unchanged), purges `nodejs`, removes `/usr/lib/node_modules`
  and the global yarn, copies `/usr/local/bin/node` and `/app/node_modules` from the first stage and fails the build
  unless `node --version` starts with `v24.`. `pwuser`, `CMD ["node", "server.js"]`, the service files, fonts and
  poppler are unchanged.
- **Gap fixed: a changelog sentence read as a new feature.** "The renderer checks the caller token before it reads a
  request body" sat in the entry as if this release added it; `app.js` has refused unknown callers with `401` before
  the body since earlier releases and the diff does not touch it. Reworded as unchanged behaviour checked on the new
  image.
- **Gap fixed: native addons.** The `node_modules` are installed on Debian trixie and run on Ubuntu noble. True for
  today's only dependency (`playwright`, plain JavaScript) but a trap for an own copy that adds a native addon; one
  sentence added to the README `Node:` bullet.
- **Stale knowledge.** No statement about the image's Node, the base image's Node or npm in the container elsewhere:
  README.md, AGENTS.md, SKILL.md and its references do not name them. `renderer/package.json` `engines.node` `>=22`
  stays true (the "Without Docker" run and `npm test` use the host's Node). The `Dockerfile` bullet (Playwright image
  tag = npm `playwright` version) still holds: both stages install the same `package.json`. No other package links to
  this section.
- **At release:** `metadata.version` in SKILL.md to 1.1.1; `renderer/package.json` to 2.1.1 (the image changes, the
  changelog names renderer service 2.1.1; the image is rebuilt from the tag); `rendererVersion` stays
  `design-board-renderer-1.3.1`.

## Tests

`renderer/`: `npm test` 45 pass, 6 skipped (browser tests without Playwright) on the host's Node. The image built
locally: `node --version` in the container v24.24.0; thumbnail and vector jobs rendered with `200`; an unauthenticated
`POST` answered `401` before the body was read. No PHP, loader or web change.
