# Thumbnails and exports

Part of the skill `ddd-module-design-studio-specialist`. Complete reference: the module README.

## Thumbnails (optional)

Off by default (`DesignStudio.renderer.enabled` = `false`): the canvas view then carries no thumbnail URLs.

1. Application `config/app/DesignStudio/renderer.php`: copy the module file, set `enabled` to `true`, keep every key.
   `endpoint` is `POST:<path>` (relative to the Argus base URL) or `POST:<absolute URL>`; the environment variable named
   in `endpointEnv` (default `DESIGN_STUDIO_RENDERER_URL`) replaces it; the one named in `tokenEnv` (default
   `DESIGN_STUDIO_RENDERER_TOKEN`) is sent as `X-Render-Token`. Before 1.0.0 the defaults were
   `DESIGN_BOARD_RENDERER_ENDPOINT` / `DESIGN_BOARD_RENDERER_TOKEN`; the old names are not read (`renames.json`,
   `vendor/bin/ddd-renames`).
2. `services.yaml` (both handlers; the second only until the next minor release):

   ```yaml
   DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailHandler:     # one picture
       tags:
           - { name: messenger.message_handler, from_transport: render_design_studio_thumbnails }
       bind:
           Psr\Log\LoggerInterface $messengerLogger: '@monolog.logger.messenger'
   DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailsHandler:    # deprecated: converts 0.8 shard messages
       tags:
           - { name: messenger.message_handler, from_transport: render_design_studio_thumbnails }
       bind:
           Psr\Log\LoggerInterface $messengerLogger: '@monolog.logger.messenger'
   ```

3. `messenger.yaml`:

   ```yaml
   framework:
       messenger:
           transports:
               render_design_studio_thumbnails: '%env(MESSENGER_TRANSPORT_DSN_RABBITMQ)%/render_design_studio_thumbnails'
           routing:
               'DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailMessage': render_design_studio_thumbnails
               'DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailsMessage': render_design_studio_thumbnails   # deprecated
   ```

4. Rebuild the container, then run consumers: `php bin/console messenger:consume render_design_studio_thumbnails`.
   One message per picture: **pictures rendered at once = consumer processes** (no setting). Run as many as the
   renderer renders at once (2 for the example renderer on one small machine). One picture holds a consumer for at
   most `DesignStudio.renderer.timeoutSeconds` (60) plus the thumbnail store's timeouts. Worker setup and the
   stale-container trap: `ddd-message-handler-specialist`.
5. Check and request:

   ```bash
   php bin/console app:design-studio:thumbnails app onboarding                    # "N of M pictures have a thumbnail" + newest request: done / failed / skipped / queued; per queued / failed picture its try, next try time and reason; "k waiting for a retry until <time>"; re-dispatches pictures no consumer took
   php bin/console app:design-studio:thumbnails app onboarding --render           # files a request: one message per missing picture (after a failure: only those)
   php bin/console app:design-studio:thumbnails app onboarding --theme=brand:1:dark --render
   ```

Renderer: the example service of `renderer/` is published per release as
`ghcr.io/ddd-framework/ddd-design-board-renderer:<package version>` (linux/amd64; pin it by digest), or built from
`renderer/` (`renderer/README.md`). Its variables are `DESIGN_STUDIO_RENDERER_*` (from 1.0.0; before `RENDER_*`, not
read any more): the caller tokens `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` / `DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS`
(the studio's `tokenEnv` value must be one of them), the page and queue limits and the runtime file store. The renderer
fails closed: without a token it refuses to start (exit 1, log `startup refused`); only a local run sets the developer
switch `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true` (auth off), never a server.

Request statuses: `QUEUED`, `RUNNING`, `WAITING_FOR_RENDERER` (the renderer was busy or unreachable for a picture; its
retry is scheduled, the others go on), `DONE` (stored a picture, or nothing went wrong), `FAILED` (ended with an error
and stored none, or replaced after 5 minutes without a sign of life). The pictures are rows of
`DesignStudioThumbnailRenderPictures` (`QUEUED` → `DONE` / `FAILED` / `SKIPPED`, exactly once); the request closes when
they add up. A failed try (renderer busy / unreachable / no answer, a render or store that throws or times out, no
image) is dispatched again after 30 / 60 / 120 / 240 s, at most 5 tries; then, or at once for a renderer 400, the
picture is `FAILED` with its reason (row, request `failedBoards`, `lastError` `k picture(s) failed: …`). The row keeps
`attempts`, `lastError` and `nextAttemptAt` (0.9.1, nullable DATETIME: when the delayed retry is due). Every check of a
picture (board lookup, thumbnail row, object-store existence check, upload, copies — all in the thumbnail store) is
part of its try. A picture `QUEUED` with no try 120 s after it was written is dispatched again once (console status,
canvas look). The canvas
shows progress, then "n of m, k failed" with the reason per picture; its retry and `--render` dispatch only the
pictures still missing. A board changed since filing is rendered in its current version; a board that is gone is
skipped. A theme provider that answers another style on each call is named by the canvas, the console (warning) and
the request (`FAILED`, "the theme returns different styles on each call"); fix the provider. Thumbnail store with a
short timeout: `DesignStudio.storage.thumbnailStore` naming a store on the same bucket with `timeoutSeconds: 5`,
`maxRetries: 3` (`mgamadeus/ddd` 3.35.2; 3.35.3 adds an optional `httpVersion` per store for uploads that stall). A
thumbnail key is derived from content hash, theme hash, `rendererVersion` and, when the board pulls in files, its
dependencies hash (asset files, design system files): changing `rendererVersion` makes every thumbnail render anew.

Boards with a code component (the runtime): the module default `rendererVersion` is `design-board-renderer-1.3.1`
(1.3.0 since 0.12.0; every new default renders every thumbnail once more unless the application sets its own). Such a
board goes through
`DesignRendererRuntimeClientService` and needs renderer contract 2 (`/healthz` reports `"contract": 2, "runtime": true`,
checked and cached for `DesignStudio.renderer.healthCacheSeconds`); the runtime files are uploaded on a `409` and the
job is sent once more. An older renderer fails the picture at once ("renderer too old for boards with a runtime",
`DesignBoardRenderedThumbnails::$isFinalFailure`: never retried, never stored); "components failed: N" and "runtime not
ready after N s" (`runtimeReadyTimeoutSeconds`) are ordinary failed tries. Renderer 1.3.1 adds `diagnostics` to that
`503` (the marked boxes, the page's uncaught errors, the blocked or failed request URLs without query string); the
picture's `lastError` then reads `HTTP 503 components failed: 3 — page error: …; mount: …; request: …`
(`DesignRendererAnswer::describeFailedJob()`), shown by `app:design-studio:thumbnails`. Renderer 1.3.2 answers a job
that hits its 120 s request limit `504` with `diagnostics` and `pendingMounts` (the mount points still running, or
`loader not started: N mount points`, or `page did not answer`); renderer 1.3.3 adds `phases` (the phase the job was
in when the limit hit, `board ready after N s` or `board not ready`, then the seconds of each finished phase).
`lastError` then reads `HTTP 504 render did not finish within 120 s (3 s of it queued) — phase: taking the picture
(theme 1 of 1) for 108.3 s, board ready after 9.1 s; phase: loading the document 0.4 s; pending: …`. All lists empty
except `phases` and the board ready: the capture took the time, not the board. Renderer 1.3.4 makes lazy images and
frames eager before a picture and bounds the wait for fonts and images at 15 s (a `loading="lazy"` image out of view
held the job until the 504 before); what did not load in time is missing from the picture and named in `phases`
(`14 images did not decode within 15 s`, `fonts did not load within 15 s`), for thumbnails and the vector export.
Pictures of 1.3.2 to 1.3.4 equal 1.3.1's, so `rendererVersion` stays `design-board-renderer-1.3.1`. Renderer 2.1.0
takes every picture with reduced motion (`prefers-reduced-motion: reduce`, so a board's own reduced-motion rules apply)
and finishes every finite animation before the picture: a board whose parts fade in with an `animation-delay` and
`animation-fill-mode: both` no longer gets a nearly empty thumbnail. An endless animation keeps running (any frame);
a board with motion gives its finished state under `@media (prefers-reduced-motion: reduce)`. Only boards with motion
look different, so `rendererVersion` stays as well: an existing picture of such a board stays (`--render` requests
only missing pictures) until the board file changes; to take every picture anew, an application sets its own
`rendererVersion` in `config/app/DesignStudio/renderer.php` (every thumbnail renders once more). A runtime that builds URLs from
`location.origin` needs renderer 1.3.1: it serves the board from `https://design-board.invalid/board.html`, an older
renderer from `about:blank` (origin `"null"`: "Failed to construct 'URL': Invalid base URL"). An application that overrides
`DesignStudioThumbnailRenderRequestsService::startRender()` gets `?DesignBoardRenderedThumbnails` (no Argus object for
such a board) and overrides `prepareRenderDocument()` / `buildDesignSystemDocumentForRender()` to change the document
(`readBoardContentForRender()` / `applyDesignSystemForRender()` no longer do).

## Prune old thumbnails

```bash
php bin/console app:design-studio:prune-thumbnails -v                         # report: kept, prunable by reason (bytes), skipped by the grace period
php bin/console app:design-studio:prune-thumbnails --delete                   # pictures (exports, previews, small, full), then the row
php bin/console app:design-studio:prune-thumbnails --delete --graceDays=0 --project=app
```

- **Kept:** a row whose key one current picture (board, responsive board, device frame) of any configured canvas
  reproduces with the row's own theme hash (`DesignStudioThumbnailsService::computeThumbnailKey()`), when that theme
  hash is offered (no theme, every listed provider theme and design system theme file in light and dark, every
  canvas' reference theme; union over all canvases). Everything else is prunable: other renderer version, board version
  gone, theme not offered, dependencies / frame / scripts changed (a new runtime build). Only keys are compared.
- **Guards:** a configured canvas missing from the checkout stops the prune; rows stored after it started are not read;
  `--graceDays` (default 7) leaves young pictures alone, and pictures of unknown age (a store with the narrow
  contract of put, get, delete and exists cannot answer a head request); `--project` limits the candidates, not the liveness
  check. Run it in the checkout the studio serves.
- **Deleting:** a failed object delete keeps the row (reported, exit code 1); the next run deletes the rest. Objects
  without a row and the `snapshots/` of commented versions are out of scope.

## Export a board as SVG (renderer 1.2.0)

```bash
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --theme=brand:1:dark --out=welcome.svg
php bin/console app:design-studio:export app onboarding home.html --device=iphone-16 --region=0,560,393,200 \
    --raster-out=home.webp --comparison-out=home-comparison.png
```

- Needs the renderer config (as thumbnails) and renderer 1.2.0 (job `vector`; an older one answers 404); a board with
  a code component needs renderer contract 2. The board is
  the file of this checkout, asset files inlined; `--theme` defaults to the canvas' reference theme.
- The SVG shows in an `<img>` without anything else: text as outlines, pictures embedded. Glass (`backdrop-filter`),
  some blend modes and filters are lost, edges can sit 1–2 px apart: the command prints the share of differing pixels;
  `--comparison-out` shows where.
- It prints the SVG's size (and gzip size) next to the same picture as WebP and PNG: boards with photos or maps are
  usually smaller as WebP. The SVG carries no element ids of the board.
- In the studio: the "SVG" button of the focus view (shown when the renderer is configured) exports the board in the
  canvas' look, the marked region when one is marked, and offers the download with the same numbers and comparison.

## Export a board as PNG (scale 2: renderer 1.4.0)

```bash
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --format=png --theme=brand:1:dark      # scale 2 (default)
php bin/console app:design-studio:export app onboarding home.html --format=png --scale=1 --device=iphone-16 --region=0,560,393,200
```

- Only the renderer's picture job (`thumbnails`, the configured endpoint): no SVG step, no comparison, no diff.
  `--region`, `--device`, `--theme`, `--out` as for SVG; default file `<board>[-<theme>][-<device>][-<region>][-2x].png`.
  `--raster-out` / `--comparison-out` are refused for png, `--scale` for svg and html; a scale other than 1 or 2 too.
- `--scale` is the browser's device scale factor (default 2): twice the pixels, same layout. The job carries `scale`
  only above 1 (thumbnails keep their request). Renderer 1.4.0 knows the field; an older one answers 1x, the studio
  reads the PNG header and the command refuses with "the renderer renders at scale 1 only: scale 2 needs
  design-board-renderer 1.4.0 …" (`DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON`). Never upscaled.
- The whole picture is kept in the thumbnail store as `<prefix>/pictures/<pictureKey>.png`
  (`computeBoardPictureKey()`: thumbnail key + scale) and read the next time (the output says "kept from an earlier
  render"); at scale 1 the board's thumbnail serves when it exists. A region is cut from the whole picture.
  `prune-thumbnails --delete` deletes the `pictures/` objects with the thumbnail of the same key (both scales); a
  picture of a look or frame without a thumbnail row is not reached.
- The studio's "Download PNG" uses the content route `GET <contentBasePath>/pictures/{projectKey}/{canvasKey}/{boardKey}`
  (`pngUrl` of the board view; query `token`, `contentHash`, `theme`, `device`, `scale`): access as the thumbnail
  route (404 for everything refused, a stale `contentHash` included), `attachment` with a safe file name, 502 on a
  renderer failure; a renderer before 1.4.0 gets its 1x picture served (header `X-Design-Studio-Picture-Scale: 1`, kept
  under the scale-1 key only, one info note per process), quota type `designStudio.boardPicture` (key it `BY_IP`: the route is public at the firewall).
  A frontend before 0.16.0 keeps downloading the thumbnail; a backend before 0.16.0 sends no `pngUrl`.

Export the delivered board as one self-contained HTML file (no renderer needed; design system, assets and theme inlined):

```bash
php bin/console app:design-studio:export app onboarding welcome.html --format=html --theme=ocean
```

- `--theme` defaults to the canvas' reference theme (a theme file of its design system too); default file
  `<board>[-<theme>].html`; `--region`, `--device`, `--scale`, `--raster-out`, `--comparison-out` are refused.
- `<script>` elements are removed unless the canvas runs board scripts. Without board scripts the file starts its
  `<head>` with a `<meta>` CSP (`DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY`: inline styles,
  `data:` images, fonts and media only), so handlers and `javascript:` URLs left in the markup never run from disk. A
  canvas that runs board scripts exports them without it: treat that file as untrusted HTML.
