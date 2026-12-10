# Knowledge check 1.0.0

Version: 1.0.0
Since: v0.16.2

A major release of the env-name cut: every env variable of the studio and of its renderer service has a new name, the
old names are not read (no alias, no fallback); the renderer refuses to start without a caller token. Requires
`mgamadeus/ddd` 4.0 and `mgamadeus/ddd-argus` 2.0. No new PHP symbol, no route, no npm change.

## Changelog entries

- **Studio env defaults renamed** (`DESIGN_BOARD_RENDERER_ENDPOINT` → `DESIGN_STUDIO_RENDERER_URL`,
  `DESIGN_BOARD_RENDERER_TOKEN` → `DESIGN_STUDIO_RENDERER_TOKEN`, the defaults of `DesignStudio.renderer.endpointEnv` /
  `tokenEnv`). — `config/app/DesignStudio/renderer.php`; README "Renderer" config table and section 8 a);
  `references/thumbnails-and-exports.md` "Thumbnails" step 1 (defaults and the old names).
- **Renderer env renamed** (`RENDER_*` → `DESIGN_STUDIO_RENDERER_*`: tokens, page and queue limits, runtime file
  store). — `renderer/README.md` table "Environment", "Auth" / "Concurrency" / "Limits" rows, docker example;
  `references/thumbnails-and-exports.md` "Renderer" paragraph.
- **Renderer fails closed** (no token → exit 1, log `startup refused`; developer switch
  `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true` for a local run). — `renderer/README.md` "Auth" row and "Environment";
  README section 8 a); `references/thumbnails-and-exports.md`; SKILL.md troubleshooting row "Renderer pod crash-loops".
- **Renames shipped in `renames.json`** (10 × `envVar`, notes on the renderer-side names; `ddd-renames validate`:
  0 problems). — CHANGELOG "What a host does"; reference step 1.
- **Core 4.0 names in the docs** (`PLATFORM_STORAGE_DESIGN_STUDIO_*`, `APP_SECURITY_JWT_SIGNING_KEY`, setting
  `Common.Cli.defaultAccountIdForCliOperations`). — README storage, content token and console sections; SKILL.md
  install step 7, rule 6 and troubleshooting rows; `config/app/DesignStudio/storage.php` docblock.

## New symbols

None (coverage since v0.16.2: 0 new symbols). Renderer-internal: `AUTH_DISABLED_ENV_NAME` exported from
`renderer/app.js` (not part of the Composer or npm package API).

## Trigger questions

- "After the update the design-board-renderer pod crash-loops with `startup refused`, what is missing?" →
  `ddd-module-design-studio-specialist` (troubleshooting row, `references/thumbnails-and-exports.md`).
- "Which env variable holds the token the studio sends to the renderer since 1.0?" →
  `ddd-module-design-studio-specialist` (reference step 1: `DESIGN_STUDIO_RENDERER_TOKEN`, named by `tokenEnv`).

## Knowledge pass (a fresh session, not the one that built the change)

Reviewed the net diff `v0.16.2..c25a0b9`.

- **No old name read.** `src/`, `config/`, `renderer/` (app.js, server.js, Dockerfile), `loader/`, `web/src/` and the
  workflows read none of the old names; they remain only in the CHANGELOG history, `renames.json` and the negative case
  of `renderer/test/app.test.js`. Every reader takes one name (no chain): the PHP side reads the variable named by
  `endpointEnv` / `tokenEnv` through `Config::getEnv()`; the renderer reads each `DESIGN_STUDIO_RENDERER_*` once.
- **Fails closed, tested.** `renderer/test/app.test.js` covers no env, blank tokens, switch `1` (not `true`) and an
  old name (all refuse), the switch `true` (auth off) and a token beside the switch (auth on). Checked by hand:
  `env -i node server.js` logs `startup refused` and exits 1.
- **Image:** the Dockerfile sets no renderer variable and needs no change; the image is rebuilt from the tag
  (`renderer-image.yml`, tag = composer version) because `app.js` / `server.js` changed.
- **Standards:** no own token format; the content token stays `JWTPayload` with a purpose. The renderer token is a
  shared secret of a separate service from the secret manager, not a setting.
- **Gaps filled by this pass:** the skill and its reference named neither the default env names nor the renderer's
  variables or its fail-closed start; README section 8 a) did not say the renderer must hold the same token. Added
  (reference steps, SKILL.md troubleshooting row, README).
- **At release:** `metadata.version` in SKILL.md set to 1.0.0; `renderer/package.json` 2.0.0 (a major: the renderer
  refuses to start without tokens); its picture output is unchanged, so `rendererVersion` stays.

## Tests

`vendor/bin/phpunit`: 355 OK. `loader/`: 19 pass. `renderer/`: 50 pass (with the Chromium headless shell installed).
`web/`: typecheck OK, 216 pass. `ddd-renames validate`: 10 renames, 0 problems. SKILL.md description 1,023 characters,
quoted, no `#`.
