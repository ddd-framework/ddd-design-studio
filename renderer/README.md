# Example thumbnail renderer

The design studio shows thumbnails on a zoomed-out canvas when a renderer is configured
(`config/app/DesignStudio/renderer.php`, `enabled`). The renderer is any HTTP service that implements the contract
below; this folder is a working example: a stateless Node + Playwright/Chromium service with no database and no
secrets besides the caller tokens. It needs **no network access** — every request a page makes is aborted, so boards
must be self-contained (fonts are bundled, see `renderer.js`). The only files it keeps are the runtime files of code
components that the studio uploads (contract 2, below). The page gets the board from the renderer itself, at the fixed
address `https://design-board.invalid/board.html` (renderer 1.3.1, see "Page origin"), in a new browser context per job.

The module calls it through `ArgusDesignBoardRenderedThumbnails` from the Messenger handler
`RenderDesignStudioThumbnailsHandler`. Without a renderer the canvas shows frames with titles when zoomed out and the
live boards when zoomed in.

## Contract

| | |
|---|---|
| Port | `8080` |
| Contract | `2`: runtime files, the theme marker and the ready wait of boards with code components |
| `GET /healthz` | `200 {"status":"ok","contract":2,"runtime":true}` once Chromium is running, `503 {"status":"starting","contract":2,"runtime":true}` before; no auth (readiness + liveness); also answered under `/designBoardRenderer/healthz` and `/api/batch/designBoardRenderer/healthz` |
| `POST /designBoardRenderer/<job>` | jobs `thumbnails` and `vector` (renderer 1.2.0); also accepted under `/api/batch/designBoardRenderer/<job>` (for a reverse-proxy route of the app) |
| `HEAD` / `PUT /runtime-files/<sha256>` | runtime files of code components (contract 2); also under both prefixes (`/designBoardRenderer/runtime-files/<sha256>`, `/api/batch/designBoardRenderer/runtime-files/<sha256>`) |
| Auth | header `X-Render-Token`; compared in constant time against `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` / `DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS`; unknown or missing → `401`. With neither variable set the renderer **refuses to start** (exit 1), unless the developer switch `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true` turns auth off for a local run |
| Concurrency | per caller class: `DESIGN_STUDIO_RENDERER_PRODUCTION_MAX_PAGES` (default 2) / `DESIGN_STUDIO_RENDERER_DEVELOPMENT_MAX_PAGES` (default 1) renders (and runtime file uploads) at once; `DESIGN_STUDIO_RENDERER_QUEUE_MAX` (default 20) waiting per class, beyond → `429` + `Retry-After: 30` |
| Limits | body ≤ 32 MB (`413`), 120 s per request incl. queueing (`504`), ≤ 50 themes per request, board ≤ 4000 × 20000 px; a runtime file ≤ `DESIGN_STUDIO_RENDERER_RUNTIME_FILE_MAX_BYTES`, ≤ 64 runtime files per job |
| Logs | JSON lines on stdout (`time`, `level`, `message`, fields) |

The two caller classes let one instance serve a production application and development environments without the
latter starving the former. A single application sets only `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS`.

### `POST /designBoardRenderer/thumbnails`

Request (JSON body):

```json
{
  "html": "<!doctype html>… the board HTML (scripts are removed, unless `scripts` is set)",
  "width": 390,
  "height": 844,
  "themes": [
    { "themeHash": "<sha256 of the theme block>", "css": "<style data-design-theme>:root{--p-500:…}</style>" }
  ]
}
```

Optional `"fullPage": true` (sent by the studio for the device frames of a responsive board, never for a fixed board):
the page is laid out at `width` × `height` (the device viewport) and photographed as a whole — the picture's height is
the page height (`document.documentElement.scrollHeight`), at least `height` and at most 20000; `width` stays. Each
image's `width` / `height` in the response are the picture's size. Without the field (or `false`) the picture is exactly
`width` × `height`, as before. A renderer that does not know the field renders `width` × `height`: the frame then shows
one screen of the page.

Optional `"scripts": true` (sent by the studio for the boards of a canvas with board scripts, renderer 1.1.0): the
board's `<script>` elements stay and run — still without network; the studio sends the canvas' script files inlined as
`data:` URLs — and the picture is taken 300 ms after the load (and after each theme swap). Without the field the
scripts are removed. A renderer that does not know the field removes them as well: the picture then shows the board
before its scripts ran.

Optional `"scale": 2` (renderer 1.4.0; sent by the studio only for the PNG export, never for a thumbnail): the
browser context's device scale factor. The layout is the same (`width`, `height`, `fullPage` in CSS pixels, and each
image's `width` / `height` in the response too), the PNG has twice the pixels in each direction; each image answers
`"scale"`. Allowed: `1` (default, also for `null`) and `2`; anything else is a `400`. A renderer that does not know the
field renders 1x; the studio reads the PNG's size and never upscales: its command refuses such an answer for scale 2,
its download route serves it as 1x. A long
page at scale 2 is a large picture: 20000 CSS pixels high become 40000 pixels.

The board is loaded **once**; each theme is applied by replacing the `<style data-design-theme>` element (first in
`<head>`, exactly where the studio's content route injects it) — no reload. `css` may also be plain CSS (it is
wrapped). An empty `themes` list renders the board as authored.

Response (Argus batch envelope):

```json
{ "status": 200, "data": { "images": [ { "themeHash": "…", "full": "<PNG base64>", "width": 390, "height": 844 } ] } }
```

Errors: `{ "status": <code>, "error": "<message>" }` with the same HTTP status (400 invalid body, 401, 404 unknown job,
409 missing runtime files, 413, 429, 500, 503 runtime not ready / components failed — with `diagnostics` since 1.3.1,
see "Ready wait and the two failures" —, 504 — with `diagnostics` and `pendingMounts` since 1.3.2, `phases` since
1.3.3, see "A job that runs out of time"). The studio treats 401 / 429 / 502 / 504 and transport errors as "try again later" (thumbnails
stay as they are). The reduced thumbnail is derived by the studio from `full`.

### `POST /designBoardRenderer/vector`

One board in one theme as a vector graphic (renderer 1.2.0). Chromium prints the board as a one-page PDF exactly as large
as the board (screen media, backgrounds on); `pdftocairo` (poppler-utils, installed in the image) converts it to SVG.

Request (JSON body): `html`, `width`, `height`, `fullPage`, `scripts` as for `thumbnails`; `theme` (optional, one
`{ "themeHash", "css" }`); `region` (optional, `{ "x", "y", "width", "height" }` in board pixels, clamped to the board —
the part of the board the SVG shows).

Response:

```json
{ "status": 200, "data": {
  "themeHash": "…", "svg": "<SVG base64>", "png": "<PNG base64: the raster picture of the same region>",
  "comparison": "<PNG base64: raster | SVG as an <img> shows it | differing pixels in red>",
  "differingPixelRatio": 0.0533, "width": 390, "height": 844 } }
```

The SVG needs nothing outside itself, so it shows in an `<img>`: text is drawn as glyph outlines (no font needed, not
selectable), pictures are embedded, the root carries `width` / `height` in CSS pixels and a `viewBox` in points (the
region). What a PDF cannot hold is lost or simplified — `backdrop-filter` (glass), some blend modes and filters; edges
can sit 1–2 px apart from the raster picture. Conic gradients are drawn as pictures (2×) before the print (renderer
1.2.1): as PDF shadings they made the conversion wrap the whole page into a compositing filter that browsers draw with
light boxes and edge lines. A rectangle in the colour of the board's edge lies under everything, so a hairline the
print leaves uncovered does not show white on a dark board. A picture shown far smaller than it is (a 320 px photo in a 42 px
circle) is scaled to twice its shown size before the print (renderer 1.2.2) — JPEG without transparency, else PNG —
so the SVG does not embed it at its own size as PNG. `differingPixelRatio` is the share of pixels whose colour differs by more
than 48 (sum over R, G, B) between the raster picture and the SVG; the comparison picture shows where. Photos, maps and
gradients stay raster inside the SVG: such a board's SVG is larger than its PNG or WebP. The SVG carries no element ids
of the board (the PDF path loses the document structure).

## Contract 2: boards with code components

A board that uses a code component carries the studio's loader (an inline script) and references the files of the
application's runtime (classic scripts and stylesheets). These files can be tens of megabytes, so they never travel in
a render request: the renderer keeps them on disk by content hash, and a job only names them. A job **without**
`runtime` renders exactly as before contract 2 (same network blocking, scripts removed unless `scripts`, theme first
in `<head>`, no wait).

### Health

`GET /healthz` keeps `status` and its status codes and adds `"contract": 2` and `"runtime": true` (also on the `503`
"starting" answer). The studio reads it (cached for a short time) before it sends a board with a runtime; a renderer
that does not report it gets no such board: the picture fails with "renderer too old for boards with a runtime" and is
not stored.

### Runtime files: `HEAD` / `PUT /runtime-files/<sha256>`

`<sha256>` is the SHA-256 of the file content, 64 lower-case hex digits (else `400`). Same authentication as the jobs
(`X-Render-Token`, caller classes) and same lanes: a `PUT` takes a slot of the caller's lane (and may answer `429`),
a `HEAD` answers without a slot.

- `HEAD` → `200` with `Content-Length` when the file is stored, `404` when not.
- `PUT` → the body is streamed to a temporary file in the store directory while it is hashed (never held in memory
  whole). Larger than `DESIGN_STUDIO_RENDERER_RUNTIME_FILE_MAX_BYTES` → `413` (a declared `Content-Length` beyond it is refused before
  reading); content whose hash is not `<sha256>` → `422`; the temporary file is removed in both cases. Success → `201`
  (`200` when the file was already stored): `{ "status": 201, "data": { "sha256": "…", "size": 1234 } }`.

Files are only ever stored under their verified hash; the renderer never calls the application (it only answers
it), and a page reaches a stored file only when its job lists it. The store (`DESIGN_STUDIO_RENDERER_RUNTIME_FILES_DIR`) has a total size cap
(`DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES`): after each new file the least recently used files are removed until the store fits
(a render or a repeated upload counts as use); never the file just written and never a file a running render uses. A
removed file is simply uploaded again on the next `409`.

### The `runtime` field of a job

Both `thumbnails` and `vector` accept:

```json
"runtime": {
  "scripts": [ { "sha256": "<64 hex>", "fileName": "runtime.js" } ],
  "styles":  [ { "sha256": "<64 hex>", "fileName": "runtime.css" } ],
  "readyTimeoutMilliseconds": 10000
}
```

`fileName` matches `^[A-Za-z0-9._-]+$` and ends with `.js` (scripts) or `.css` (styles); at most 64 files together;
`readyTimeoutMilliseconds` defaults to 10000 and is clamped to 1000 … 120000. Anything else → `400`.

The board's document references the files under the fixed internal URL
`https://design-studio-runtime.invalid/runtime-files/<sha256>/<fileName>`: `<link rel="stylesheet">` in `<head>`,
`<script src>` after the inline loader at the end of `<body>`. The page's request interception answers exactly the
files the job lists (by hash and name, from the store, `text/javascript; charset=utf-8` / `text/css; charset=utf-8`);
every other request stays aborted. Without `scripts` (a canvas without board scripts) the renderer keeps exactly the
last `<script data-design-runtime-loader data-design-ready-timeout="…">` and the `<script src>` elements of the job's
own runtime scripts and removes every other script (the studio already removed the board's own; this keeps it so).
Script removal repeats until nothing changes and drops a `<script` start tag without an end, for every job.

**`409` and the retry.** Before the job takes a render slot the renderer checks that every listed file is stored. If
one is not, it answers

```json
{ "status": 409, "error": "missing runtime files", "missing": ["<sha256>", "…"] }
```

and renders nothing. The caller uploads each missing file with `PUT /runtime-files/<sha256>` and sends the same job
once more (within the same try).

### Theme position

When the document contains an element with the attribute `data-design-theme-position` (the studio writes
`<meta data-design-theme-position>` after the runtime's stylesheets), each theme is inserted right **after** that
element (the previous theme element removed first) — for `thumbnails` at every theme swap, for `vector` in the document.
Without the marker the theme goes first in `<head>`, as before.

### Ready wait and the two failures

For a job with `runtime`, the renderer gives the page a fresh nonce per job before any of it runs
(`window.__designStudioReadyNonce`, through an init script); the loader takes it, deletes the global and writes it back
as `data-design-ready-nonce` together with its mark. After the load the renderer waits until `<html>` carries
`data-design-board-ready` **with that nonce** (a mark the board wrote itself counts as no mark), at most
`readyTimeoutMilliseconds` from the load; after each theme swap it checks again that the board still carries the
loader's `ready`. Then:

- `ready` → the picture is taken;
- `failed` → the job fails with `components failed: <data-design-failed-mounts>`;
- no mark in time → the job fails with `runtime not ready after <N> s`.

Both failures answer `503 { "status": 503, "error": "<reason>", "diagnostics": { … } }` and return no image. The
studio treats `503` as a failed try that may be repeated and never stores a picture from it.

`diagnostics` (renderer 1.3.1) says what the page reported, in three lists of texts, each at most 10 entries (the
first ones, without repeats) of at most 300 characters:

```json
"diagnostics": {
  "mountErrors": ["mount-failed: Component \"review-card\": no DesignStudioRuntime"],
  "pageErrors": ["TypeError: Failed to construct 'URL': Invalid base URL (at <anonymous> (https://design-studio-runtime.invalid/runtime-files/<sha256>/runtime.js:1:1))"],
  "failedRequests": ["https://example.com/pixel.png net::ERR_BLOCKED_BY_CLIENT"]
}
```

- `mountErrors`: the marked boxes of the board (`[data-design-component-problem]`, read when the job fails),
  `<reason>: <text>` — the loader's failed mounts (`mount-failed`) and the studio's own boxes;
- `pageErrors`: the page's uncaught errors (`pageerror`), `<name>: <message>` and the first stack frame;
- `failedRequests`: requests that were aborted or failed (`requestfailed`), the URL without query string and fragment
  (a `data:` URL only up to its media type) and the browser's reason.

No request or response body, no header and no query string is reported. The same object is written to the renderer's
log line `render failed`. The `503` status and the `error` text are the same as before 1.3.1, so a studio that does
not read `diagnostics` keeps working; the studio released with renderer 1.3.1 puts their first lines into the
picture's `lastError`.

A runtime that blocks the page's main thread (an endless loop in a script) does not end as "runtime not ready": the
page never reaches `load`, so the job fails with the load error of the board document (its 60 s limit) or the
request's own time limit (`504`), whichever comes first.

### A job that runs out of time (`504`)

The request's own limit is 120 s, queueing included; the board's `readyTimeoutMilliseconds` may be as long, so a slow
runtime can hit it before the loader marks the board. The answer (1.3.2) is

```json
{ "status": 504, "error": "render did not finish within 120 s (3 s of it queued)", "diagnostics": { … } }
```

(`no render slot within 120 s` when the job never left the queue; that answer has no `diagnostics`). For a runtime job
that had a page, `diagnostics` holds the three lists above and `pendingMounts`, read from the still open page before
its context closes:

- `Component "<name>"` per mount point the loader started that has not settled (`data-design-mounted=""`; the loader
  writes `settled` when a mount resolves, a failed one becomes a marked box);
- `loader not started: <count> mount points` when the board has mount points and the loader touched none (the
  runtime's script was still loading or never ran);
- `page did not answer` when the page did not answer within 2 s (a busy main thread); the lists then hold what the
  page reported up to then and no boxes.

From 1.3.3 `diagnostics` also holds `phases`: where the time went. The first entry is the phase the job was in when the
limit hit and whether the board had reached the loader's ready mark, then each finished phase with its seconds:

```json
"phases": ["taking the picture (theme 1 of 2) for 108.3 s, board ready after 9.1 s",
           "loading the document 0.4 s", "waiting for the ready mark 8.7 s", "fonts and images (theme 1 of 2) 2.1 s"]
```

Phases of a picture: `loading the document`, `waiting for the ready mark`, `fonts and images (theme i of n)` (theme
applied, lazy images made eager, fonts and images at most 15 s, finite animations finished, two frames, the script settle time), `taking the picture (theme i of n)` (measuring the page
and the PNG capture with its encoding). A vector job: `loading the document`, `waiting for the ready mark`, `fonts and
images`, `taking the picture`, `preparing the print`, `printing the PDF`, `converting the PDF to SVG`, `comparing the
SVG with the picture`. Every mount settled, nothing failed and `taking the picture … board ready after N s` means the
board was done and the capture took the time (a very tall full-page document, for instance); `waiting for the ready
mark …, board not ready` means the board never finished.

Same limits as above (10 entries of 300 characters per list). The `504` status is unchanged, so the studio still
treats it as "try again later"; the picture's `lastError` names `phase: …` (studio released with 1.3.3) and
`pending: …` (1.3.2) first. The pictures of 1.3.2 to 1.3.4 are the same as 1.3.1's (1.3.4 only adds pictures of
boards that never finished before), so the studio keeps `rendererVersion` `design-board-renderer-1.3.1` (no thumbnail
is rendered anew for these updates).

### Fonts and images before a picture

Before each picture (1.3.4) the renderer makes every `loading="lazy"` image and frame of the board eager — a lazy
image out of view never starts loading, and the wait for its decode never ended (before 1.3.4 such a board ran into
the `504` with every mount settled) — then waits for the fonts and the decode of every image not yet complete, at most
15 s (`SETTLE_PICTURE_MILLISECONDS`), and two animation frames. What is not ready by then stays missing from the
picture; a job that later runs out of time names it in `phases` (`14 images did not decode within 15 s`, `fonts did
not load within 15 s`). This holds for every job, with or without a runtime, and for the vector export (also after
it downscales oversized pictures).

### Motion before a picture

A picture shows a board at rest, not the first frame of its motion (renderer 2.1.0). Every job runs with reduced
motion (`prefers-reduced-motion: reduce`), so a board's own `@media (prefers-reduced-motion: reduce)` rules apply:
a board with motion provides its finished state there. After fonts and images the renderer also finishes every finite
animation of the page (`document.getAnimations()`, `finish()`): a CSS animation with an `animation-delay` and
`animation-fill-mode: both` no longer shows its parts hidden. An endless animation (`infinite`) keeps running and is
photographed at whatever frame it is in; give it a still state under reduced motion. Thumbnails, the PNG export and
the vector export alike.

### Page origin

The board document is answered by the page's own request interception at `https://design-board.invalid/board.html`
(renderer 1.3.1; before it the page was `about:blank` with the origin `"null"`). The renderer page has origin
`https://design-board.invalid`: `location.origin` is that string and `new URL('/x', location.origin)` works, as in the
studio's frame and the HTML export. The address lies on the reserved top-level domain `.invalid` and is never resolved;
every other request to it is aborted. Every job, with or without `runtime`, is served this way, and the document is byte
for byte the one before 1.3.1. A board without scripts renders the same picture; a board whose scripts run (`scripts`)
now has `localStorage`, `sessionStorage` and cookies of that origin (on `about:blank` they threw). Each job gets a new
browser context, so nothing a job stores is seen by the next. A runtime job keeps the loader's in-memory stand-ins for
storage and cookies. A `<meta http-equiv="Content-Security-Policy">` in the document (the HTML export carries one)
applies as before: the loader runs by its hash, other inline scripts do not.

### An application with its own renderer copy

An application that runs its own copy of this folder instead of the published image must, to render boards with code
components:

1. take over `app.js`, `jobs.js`, `runtime-files.js`, the changed `renderer.js` and `server.js` (the entry point is
   still `node server.js` with the same flags) and the `COPY` line of the `Dockerfile`;
2. report `"contract": 2, "runtime": true` on `/healthz` — the studio sends no board with a runtime otherwise;
3. give the store directory a writable place (default below the system's temporary directory, i.e. `/tmp` in the
   image, which must be a writable `emptyDir` with a read-only root filesystem) and size it for
   `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES`;
4. bump `rendererVersion` in the studio's `renderer.php` so thumbnails are rendered anew.

A copy that stays on contract 1 keeps working for boards without code components. A copy of contract 2 from before
1.3.1 keeps working with a newer studio: it answers without `diagnostics` (the picture's `lastError` then holds the
`error` alone) and serves the board from `about:blank`, where a runtime that builds URLs from `location.origin` fails.
To get both, take over `renderer.js` and `app.js` of 1.3.1 and bump `rendererVersion`. A copy before 1.3.2 answers a
timed-out job `504 aborted` without `diagnostics`; for the pending mount points take over `renderer.js` and `app.js`
of 1.3.2 and the loader of the same studio version (it writes `data-design-mounted="settled"`; no `rendererVersion`
bump, the pictures are the same). For `phases` take over `renderer.js` of 1.3.3 (no `rendererVersion` bump either); a
copy without it answers the `504` without `phases`, and `lastError` reads as with 1.3.2. For lazy images take over
`renderer.js` of 1.3.4 (no `rendererVersion` bump): a copy before it waits for the decode of every image without a
limit, so a board with a `loading="lazy"` image out of view runs into the `504` with every mount settled. For the PNG
export at scale 2 take over `jobs.js`, `renderer.js` and `app.js` of 1.4.0 (no `rendererVersion` bump: thumbnails never
send `scale`, their pictures are the same); a copy without it answers 1x: the studio's command refuses `--scale=2`, its download saves 1x pictures.

## Environment

| Variable | Default | |
|---|---|---|
| `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` | — | comma-separated tokens of the production caller(s) |
| `DESIGN_STUDIO_RENDERER_DEVELOPMENT_TOKENS` | — | comma-separated tokens of development callers |
| `DESIGN_STUDIO_RENDERER_PRODUCTION_MAX_PAGES` | 2 | parallel renders for production callers |
| `DESIGN_STUDIO_RENDERER_DEVELOPMENT_MAX_PAGES` | 1 | parallel renders for development callers |
| `DESIGN_STUDIO_RENDERER_QUEUE_MAX` | 20 | waiting requests per class before 429 |
| `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_DIR` | `<os.tmpdir()>/design-board-runtime-files` | directory of the runtime file store (created at start) |
| `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES` | 1073741824 (1 GiB) | total size of the store; least recently used files are removed beyond it |
| `DESIGN_STUDIO_RENDERER_RUNTIME_FILE_MAX_BYTES` | 67108864 (64 MiB) | largest runtime file a `PUT` accepts (`413` beyond) |
| `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED` | — | developer switch of one local process: `true` starts the renderer without tokens, auth off (every caller is a development caller). Never on a server; without it and without a token the renderer refuses to start |

Nothing else; no secrets in the image.

## Build and run

A built image is published per release: `ghcr.io/ddd-framework/ddd-design-board-renderer:<package version>`
(linux/amd64; workflow `.github/workflows/renderer-image.yml`, on the release tag or by hand for an existing tag). Pin
it by digest. To build it yourself:

```bash
docker build -t design-board-renderer renderer/
docker run --rm -p 8080:8080 -e DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS=<token> --tmpfs /tmp design-board-renderer
curl -s localhost:8080/healthz
```

- `Dockerfile`: `mcr.microsoft.com/playwright:v1.64.1-noble`, pinned by digest; the npm `playwright` version in
  `package.json` must match the image tag (bump both together, and change `rendererVersion` in the studio's
  `renderer.php` so every thumbnail is rendered anew).
- Node: the service runs on Node 24 LTS (`node:24-trixie-slim`, pinned by digest), not on the Node the Playwright image
  ships (Node 26 there): a first stage installs the npm packages with Node 24, the final image takes that stage's `node`
  binary and `node_modules`, and the image's own `nodejs` package, npm and yarn are removed (no npm at run time). The
  build fails when `node --version` is not 24. A new Node 24 release is taken by moving the digest. The `node_modules`
  are installed on Debian (the Node stage) and run on Ubuntu (the Playwright image): fine while the dependencies are
  plain JavaScript (`playwright` is); a dependency with a native addon would have to be built in the final image.
- Runs as `pwuser` (non-root); works with a read-only root filesystem when `/tmp` is writable (Chromium profile and
  crash files; `HOME` / `XDG_*` point there; the runtime file store's default directory
  `/tmp/design-board-runtime-files`). Size the `/tmp` volume for `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_MAX_BYTES`, or point
  `DESIGN_STUDIO_RENDERER_RUNTIME_FILES_DIR` at a volume of its own. The image needs nothing else new; its `COPY` line lists the
  service's modules (`server.js`, `app.js`, `jobs.js`, `renderer.js`, `runtime-files.js`).
- Resources: about 1–2 CPU and a 2–3 GB memory limit for three parallel pages; `/dev/shm` is not needed
  (`--disable-dev-shm-usage`).
- Egress: none. Ingress: only the application (its workers call the endpoint).
- Chromium crashing ends the process (exit 1) so the orchestrator restarts it.

Without Docker (Playwright installed, e.g. `npm install` in this folder and an installed Google Chrome):

```bash
DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true node server.js --port=18080 --channel=chrome   # auth off, no tokens
```

Tests (`node:test`, no Chromium needed): `npm test` (= `node --test "test/*.test.js"`). `test/browser.test.js` renders
in a real Chromium (page origin, meta policy and loader hash, diagnostics, a new context per job) when Playwright can
be loaded (`PLAYWRIGHT_MODULE=<path of playwright>`, optionally `CHROMIUM_EXECUTABLE=<browser binary>`); without it
its tests are skipped. A real render of a tiny fake runtime through `renderer.js` (needs an installed Playwright and
Chromium):

```bash
PLAYWRIGHT_MODULE=<path of playwright> [CHROMIUM_EXECUTABLE=<browser binary>] node test/real-render.manual.js <out.png>
```

## Wiring in the application

`config/app/DesignStudio/renderer.php` (an application file replaces the module default as a whole): `enabled` true,
`endpoint` (`POST:<absolute URL>` or a path relative to the Argus base URL), `tokenEnv` (name of the environment
variable holding the token), `timeoutSeconds`, `rendererVersion`. Pictures rendered at once = consumer processes of
the render transport. See the module README for the Messenger transport and
the worker.
