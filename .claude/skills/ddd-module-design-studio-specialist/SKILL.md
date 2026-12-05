---
name: ddd-module-design-studio-specialist
description: "Installs, wires and operates ddd-design-studio, a review studio for HTML design boards. Covers canvas.json, boards and versions, assets-folder images, design systems (shared styles, fonts, theme files), board scripts, responsive boards, the site view, config files, controller traits, the token-guarded content route, commented states, object storage, the renderer and worker, access policy and theme provider, board codes (APP ONB-W2), and app:design-studio:show, comments, comments-poll, decisions, status, theme, thumbnails, export, prune. Use when installing the studio, adding a canvas, putting photos into boards, running board JavaScript, marking a board responsive, the site view, linking to a board, answering comments as an agent, setting a board status, requesting thumbnails, exporting a board as SVG or HTML, sharing styles and fonts via a design system, or debugging an empty canvas, a missing board or image, a changed theme not shown, No handler for message, missing thumbnails or a 404 on board content."
metadata:
  author: mgamadeus
  version: "0.11.0"
  module: mgamadeus/ddd-design-studio
---

# Design Studio Module Specialist

Use the `mgamadeus/ddd-design-studio` module in an application: install and wire it, configure projects, bind the
access policy and themes, work with comments, statuses and thumbnails through the console commands, and debug it.

> Base patterns: See core skills in vendor/mgamadeus/ddd.

For Argus repos see `vendor/mgamadeus/ddd-argus`. For changing the module itself see its `AGENTS.md`. The complete
configuration, route and command reference is the module's `README.md`.

## When to Use

- Installing the studio in an application or adding a project / canvas
- Working as an agent with review feedback: read threads, reply, resolve, record decisions, set statuses
- Switching thumbnails on (renderer, Messenger handler, worker)
- Restricting who may use the studio, or offering themes
- Sharing stylesheets, fonts, images and theme files between canvases (design systems)
- Exporting a board as SVG (renderer) or as one self-contained HTML file
- Debugging: empty canvas, missing board, "No handler for message", thumbnails that never appear, 404 on board content

## Mental model (read first)

The directory says what exists; the database stores only what people said.

- A **canvas** is a folder of the running checkout with `canvas.json` and one `.html` file per board. Projects and
  canvases are declared in the config `DesignStudio.projects`. None of it is stored in the database.
- A **board key** is the file name. A **board version** is the git blob hash of the file content. Compare a local file
  with what the studio shows:

  ```bash
  git hash-object design/onboarding/welcome.html
  ```

- The database holds comment threads, board statuses, thumbnails and thumbnail render requests. They name a board by
  project key, canvas key and board key, and a version by content hash.
- Every process reads **its own** file system: the web process for the canvas, the console command for its checkout,
  the worker for rendering. A board that is not in that process' checkout does not exist for it.

## Critical rules

1. **Config files are replaced as a whole**, not merged. An application file under `config/app/DesignStudio/` must
   name every key of the module file it replaces.
2. **The canvas folder must be in the deployed image** (web and worker). Otherwise the canvas is empty with the
   warning `No <folder>/canvas.json in this checkout`.
3. **The content route is public at the firewall** and must sit at `DesignStudio.api.contentBasePath`. Access comes
   only from the token in the URL. Do not put other routes under that path.
4. **The Messenger handler is not auto-registered.** Thumbnails need the `services.yaml` tag below; the console
   commands need nothing.
5. **Resolve the extension-point services by the module class id** (`DesignAccessPolicyService::class`,
   `DesignThemeProviderService::class`), never by the application subclass and never with `new`.
6. **Console commands act as the CLI account** (`CLI_DEFAULT_ACCOUNT_ID_FOR_CLI_OPERATIONS`). That account must pass
   `DesignAccessPolicyService::canView()` (default: an admin role), or lists are empty and writes are refused.

## Install and wire

1. `composer require mgamadeus/ddd-design-studio`
2. Create the tables through the schema diff (`ddd-database-schema-diff-specialist`): `DesignStudioComments`,
   `DesignStudioBoardStatuses`, `DesignStudioThumbnails`, `DesignStudioThumbnailRenderRequests`,
   `DesignStudioThumbnailRenderPictures`. On an update, run the schema diff before the new version serves requests: new
   columns are nullable, rows without them behave as before (0.10: `dependenciesHash`, `themeReference`, `themeHash` on
   `DesignStudioComments`, `dependenciesHash` on `DesignStudioBoardStatuses`; take the DDL from the diff).
3. Declare projects in `config/app/DesignStudio/projects.php` (next section).
4. Make sure the canvas folders are part of the image.
5. Add three thin controllers on the application's admin base controller, one per trait from
   `DDD\Presentation\Api\Admin\DesignStudio\Traits\`:
   `DesignStudioCanvasesControllerTrait`, `DesignStudioCommentsControllerTrait`, `DesignStudioContentControllerTrait`.
   The routes are defined in the traits; the class only carries the route prefix and the tag:

   ```php
   #[Route('/designStudio/content')]
   class DesignStudioContentController extends AdminController
   {
       use DesignStudioContentControllerTrait;
   }
   ```

   The content controller's full path must equal `DesignStudio.api.contentBasePath` (default
   `/api/admin/designStudio/content`); otherwise override `config/app/DesignStudio/api.php`.
   An application that overrides the board action `getBoardHtml()` of `DesignStudioContentControllerTrait` takes the
   theme style from `DesignBoardContentService::getThemeStyleForBoardState($requestDto->theme, $requestDto->themeHash,
   $canvasDefinition)` (it delivers the style a thread kept) and passes `$requestDto->assetsHash` to
   `DesignBoardAssetsService::findAssetReferencesForBoardVersion()`; since 0.10 the action no longer takes
   `DesignThemeProviderService`. On a canvas with a design system (0.11) `assetsHash` is the dependencies hash: the
   override also inserts the design system element and widens the CSP, in the order of the trait's `getBoardHtml()`
   (README › "Overriding the board action"). An application that only uses the trait changes nothing.
6. Open the content path in `security.yaml`, above the admin rule:

   ```yaml
   - { path: ^/api/admin/designStudio/content, roles: PUBLIC_ACCESS }
   ```

7. Configure the object store named in `DesignStudio.storage.store` (default `design-studio`): a `stores` entry in
   `config/app/Common/ObjectStorage.php` or `OBJECT_STORAGE_DESIGN_STUDIO_*` environment variables.
8. Verify: `php bin/console app:design-studio:show` lists the projects with their board counts.

## Frontend

The studio's screens are the npm package `@mgamadeus/ddd-design-studio` (folder `web/` of the module repository, same
version as the Composer package): `npm install @mgamadeus/ddd-design-studio`. The application passes the API prefix of
its thin controllers to `createDesignStudioApi({ baseApi, apiPrefix })`, builds one `DesignStudioEnvironment` (API
hooks, router, UI primitives, session, storage, optional `texts`) for `DesignStudioProvider`, creates the pages
(overview, project, canvas) and lets Tailwind scan the package (`@source` on its `dist`). The canvas screen is the
separate entry `@mgamadeus/ddd-design-studio/canvas`: load it client-only and lazily. Full contract and a wiring
example: `web/README.md` of the module repository (the README of the npm package).

## Configure projects and canvases

```php
// config/app/DesignStudio/projects.php
return [
    [
        'key' => 'app',
        'label' => 'App',
        'path' => 'app',
        'code' => 'APP',                           // optional: first part of every board code
        'canvases' => [
            [
                'key' => 'onboarding',
                'label' => 'Onboarding',
                'folder' => 'design/onboarding',   // relative to the project root, no '..'
                'boards' => ['*'],                 // fnmatch patterns of board file names
                'sections' => ['*'],               // fnmatch patterns of note keys that are section titles
                'referenceTheme' => null,          // e.g. 'brand:1' or 'brand:1:dark'
                'code' => 'ONB',                   // optional: board codes `APP ONB-W2`
                'scripts' => false,                // true: the boards' own scripts run (Board scripts)
                // 'designSystem' => 'app',        // optional; the project may name one too (Design systems)
            ],
        ],
    ],
];
```

- Keys: lower-case letters, digits, hyphens; must start with a letter or digit; at most 63 characters; unique. An
  invalid key or folder fails every request with a `BadRequestException` ("Design studio config: …").
- `boards` empty = every board of `canvas.json`. Several canvases may share one folder and split it by patterns.
- `sections` empty = every note whose `kind` starts with `title`.
- `code` (project and canvas, optional): 1–12 letters and digits starting with a letter, stored in upper case. A canvas
  with a code gives its boards **board codes** `<project code> <canvas code>-<board part>` (`APP ONB-W2`). The board
  part is `code` of the board in `canvas.json`, else derived from the file name: without `.html` / `.dc.html`, split at
  `-` / `_`, a first part equal to the canvas code left out, then the parts up to and including the first one with a
  digit, in upper case (`onb-w-2-welcome.dc.html` → `W2`, `onb-s01-start.html` → `S01`). No digit → no code; two
  boards with the same board part both lose it (warning). Two canvases may not share `<project code> <canvas code>`.
  Codes are read like the rest of the directory (`DesignBoardCodesService`), never stored; renaming a file can change
  its code. Links: `<canvas page>?code=APP-ONB-W2` moves the canvas to the board and selects it; `<overview
  page>?code=APP-ONB-W2` finds the canvas first.
- Keys are part of the stored review state. Renaming a project or canvas key, or a board file, detaches existing
  comments and statuses from it.

`canvas.json`:

```json
{
    "boards": { "welcome.html": { "x": 100, "y": 1100, "w": 390, "h": 844, "title": "Welcome" } },
    "notes": { "title-start": { "x": 100, "y": 1000, "text": "Start", "kind": "title" } }
}
```

Board defaults: `x` / `y` 0, `w` 390, `h` 844, `title` = file name. A board belongs to the lowest section title with
`y <= board.y`. An entry is skipped silently when its key is not a plain `.html` file name, starts with a dot or does
not match the canvas' `boards` patterns. A missing or oversized file is left out with a warning.

## Responsive boards

A board whose layout adapts to the width is marked responsive: `"responsive": true` on the board (or on the canvas for
all boards), or `<meta name="design-responsive">` in the file. Its frames: `"devices": [...]` of the board, else of the
canvas, else `DesignStudio.devices.defaultFrameDeviceKeys` (presets in `config/app/DesignStudio/devices.php`; unknown
keys are left out). `w` / `h` do not apply then. `"route": "/pricing"` (or `<meta name="design-route" content="…">`)
names the board's page in the site view.

```json
{ "devices": ["desktop-1440", "iphone-16"],
  "boards": { "home.html": { "x": 0, "y": 0, "responsive": true, "route": "/" } } }
```

- Canvas: one frame per device side by side; toolbar switch one screen / whole page. Focus view and present mode:
  device picker, rotate, free width (drag handle), device frame; the viewport stays while stepping.
- Thumbnails: one per frame, rendered with `fullPage: true` at the device width (the renderer must support the field,
  `renderer/README.md`; without it a frame shows one screen). The frame width is part of the thumbnail key.
- Comments: a pin keeps its viewport (`viewportWidth`, `viewportHeight`, `deviceKey`; three nullable columns of
  `DesignStudioComments`, no index) and shows at that width only. An agent pins on a responsive board with
  `app:design-studio:comments <project> <canvas> --new="…" --board=home.html --x=120 --y=640 --viewport=393x852
  --device=iphone-16`; the design reference and the console print `viewport 393x852 iphone-16`.

## Site view (a canvas as a website)

Boards with a route are pages; `DesignStudioSiteScreen` shows them one at a time in a device, one URL per page
(`paths.site(projectKey, canvasKey, route)` in the application's provider; without it no "Open as website"). Links in a
page: `/path`, relative `path` and `board:<file>` open that page, `#x` scrolls, external links are not followed, a link
without a page says "No page for /x". Write board links as such paths so the site navigates; one board per route. The
board route's `site=1` adds the studio's navigation script (CSP hash, `sandbox allow-scripts`). Comments work there as on
the canvas.

## Board scripts

`'scripts' => true` on a canvas keeps its boards' inline `<script>` elements and script files of its `assets/` folder
(`<script src="assets/tour.js">`, classic scripts only; `type="module"` files are refused in the opaque origin). They
run in canvas tiles, device frames, focus view, present mode, the site view (next to its navigation script) and
thumbnails (renderer 1.1.0: 300 ms after load; an older renderer shows the state before the scripts). Default `false`:
`<script>` is removed.

- CSP: `script-src 'unsafe-inline' <origin><contentBasePath>/assets/<project>/<canvas>/`, `connect-src 'none'`,
  `form-action 'none'`; `sandbox allow-scripts`, never `allow-same-origin`.
- Not available: network (fetch, XHR, external scripts), storage across reloads, forms, navigating the studio page.

## Images in boards: `assets/`

Put images into `<canvas folder>/assets/` and reference them relative to the canvas folder; do not embed them as
base64 (every board would carry every photo, and each regeneration adds megabytes of new git objects):

```html
<img src="assets/photos/start-hero-m.webp" alt="">
<img srcset="assets/photos/hero.webp 1x, assets/photos/hero@2x.webp 2x">
<section style="background-image: url('./assets/photos/team.webp')"></section>
```

- Recognised in `src`, `href`, `poster`, `srcset` and CSS `url(…)`; `assets/<path>` or `./assets/<path>`.
- Types `webp`, `png`, `jpg`, `jpeg`, `gif`, `avif`, `svg`, `js` (runs only with board scripts); at most `DesignStudio.content.assetMaximumBytes` (5 MiB by
  default; the application's `content.php` must then name all three keys). Segments: letters, digits, `.`, `_`, `-`; no
  dotfiles, no `..`, no symbolic link out of `assets/`.
- The board file stays unchanged; the studio rewrites the references on delivery (token and file version in the URL).
  Opened from disk (a local render script, a browser) the relative paths work as they are.
- Replacing a photo changes the board's dependencies hash (URL parameter `assetsHash`): the boards that show it reload and get new thumbnails; the board
  version (`git hash-object`) does not change.
- A thread keeps the referenced files with its snapshot (a manifest per state: board version and dependencies hash), so the
  commented version shows its old images, also when only an image changed and the board file did not.
- The `assets/` folder must be deployed with the canvas folder (web and worker image).

## Design systems: shared styles, fonts and theme files

Declare a folder in `config/app/DesignStudio/designSystems.php` and name it on a project or canvas:

```php
// designSystems.php
return [['key' => 'app', 'label' => 'App', 'folder' => 'design/_systems/app']];
// projects.php: 'designSystem' => 'app' on the project; a canvas may name another one or null (= none)
```

```
design/_systems/app/
  design-system.json   {"styles": ["tokens.css", "base.css"]}   (cascade order; else every styles/*.css by name)
  styles/*.css         fonts/* (woff2, woff, ttf, otf)   images/* (no js)
  themes/<name>.css    themes/<name>.dark.css
```

- Reference fonts and images from stylesheets as `url(../fonts/…)` / `url(../images/…)`. Stylesheets cannot `@import`
  each other: list them in `design-system.json`.
- A theme (provider theme or theme file) refers to the files it needs the same way, subfolders allowed
  (`url(../fonts/brand-a/Inter-Regular.woff2)`); no stylesheet has to name them. The browser loads them from the
  design system route, the renderer and the exports get them embedded as `data:` URIs; only the files the shown theme
  references are read. A changed font changes that theme's hash (new thumbnails for it only), never the dependencies
  hash. Missing or refused files stay as written and show as a canvas warning. File names with a space are refused.
- The board gets `<style data-design-system>` right after the theme: `@layer design-tokens, design-system;` plus one
  `@import … layer(design-system)` per stylesheet. The board's own CSS is unlayered and wins.
- Theme files appear in the switcher after the application's themes; an id the provider already has loses (warning).
- Changing a stylesheet, a referenced file or the order changes every board's dependencies hash: open pages reload,
  thumbnails render anew, threads show "Assets or theme changed since" and keep the old files.
- A canvas without a design system is delivered exactly as before. A canvas folder may not lie inside a design system
  folder. `components/`, `runtime/`, `tokens/` are ignored (later versions); other entries give a warning.
- Deploy the design system folder with the canvas folders (web and worker image).
- Renderer documents get everything inlined (base64, about 4/3 of the files' size): a renderer of the application's
  own must accept the body (bundled one: 32 MB) and find the theme by `style[data-design-theme]`.

## Operate through the console commands

Arguments are the project key and the canvas key. Run the commands in the checkout whose boards are meant.

### Look

```bash
php bin/console app:design-studio:show                                  # projects, canvases, counts
php bin/console app:design-studio:show app onboarding                   # boards by section: version, status, open threads
php bin/console app:design-studio:show app onboarding --open            # only boards with open threads
php bin/console app:design-studio:show app onboarding --board=welcome.html   # one board with its threads
php bin/console app:design-studio:show --board="APP ONB-W2"            # one board by its code (project and canvas found by it)
```

Warnings of the directory read are printed at the end of the canvas listing.

### Comments

```bash
# list (grouped by board, replies below their thread root)
php bin/console app:design-studio:comments app onboarding --open
php bin/console app:design-studio:comments app onboarding --board=welcome.html --sinceId=120

# start a thread (optionally pinned, optionally a decision)
php bin/console app:design-studio:comments app onboarding --new="Spacing above the button" --board=welcome.html --x=120 --y=640
php bin/console app:design-studio:comments app onboarding --new="We keep variant B" --board=welcome.html --decision

# act on a thread by the id of any of its comments
php bin/console app:design-studio:comments app onboarding --reply=42 --text="Changed, please check"
php bin/console app:design-studio:comments app onboarding --resolve=42 --text="done"
php bin/console app:design-studio:comments app onboarding --reopen=42
php bin/console app:design-studio:comments app onboarding --keep=42
php bin/console app:design-studio:comments app onboarding --delete=42
```

- `--as="<name>"` sets the author name shown in the studio (default `Agent`). Console comments always have the author
  kind `AGENT`.
- One action per call. `--new` needs `--board`; `--reply` needs `--text`; the comment must be on the named canvas.
- `--delete` on a thread root deletes its replies too.
- A new thread is written on the board version of this checkout and keeps a snapshot of it (board file, asset files,
  `dependenciesHash`). Commit or sync the board first if the comment should refer to the version other people see. A
  thread stores the look it was written in and keeps that style: in the studio the theme it was shown in, at the
  console `--theme=<reference>` (default the canvas' reference theme, also a theme file of the design system; an
  unknown theme counts as none). Thread lines of `comments` show the stored theme as `theme <reference>`.
- `show … --board=<file>` marks each thread `(board changed since)` (another board file) and `(assets or theme changed
  since)` (an asset file, a design system file or the thread's theme changed), and the status `(board changed since
  status)` / `(assets changed since status)`. The canvas listing shows the status marks as well.

### Wait for feedback

```bash
php bin/console app:design-studio:comments-poll app onboarding --sinceId=0 --wait=300
```

Prints the comments with a larger id (waiting up to `--wait` seconds for the first one, looking every 5 seconds), then
`sinceId=<newest id>`. Pass that value to the next call.

### Typical agent loop

1. `comments … --open` to read the open threads; `show … --board=<file>` marks threads whose board, assets, design
   system files or theme changed since.
2. Change the board file.
3. `comments … --resolve=<id> --text="<what was done>"` (or `--reply` when a question remains).
4. `status … <board> IN_REVIEW` when the board is ready to be looked at again.

### Statuses, decisions, themes, retention

```bash
php bin/console app:design-studio:status app onboarding welcome.html IN_REVIEW --as="Design agent"
php bin/console app:design-studio:decisions app onboarding          # decisions log as Markdown
php bin/console app:design-studio:theme                             # list the provider's themes (--search=<text>)
php bin/console app:design-studio:theme brand:1:dark                # print the theme's <style> element
php bin/console app:design-studio:prune --dryRun                    # expired threads + threads expiring soon
```

- Status keys come from `DesignStudio.statuses` (default `DRAFT`, `IN_REVIEW`, `CHOSEN`, `REJECTED`); the first is the
  status of a board without a stored one. An unknown key is refused with the configured list.
- A thread without activity for `DesignStudio.retention.threadIdleDays` (default 180) is deleted; decisions never,
  unless `decisionIdleDays` is set. Reply, resolve, reopen and `--keep` count as activity. Opening a canvas runs the
  deletion at most once a day; `prune` runs it on demand.

## Thumbnails (optional)

Off by default (`DesignStudio.renderer.enabled` = `false`): the canvas view then carries no thumbnail URLs.

1. Application `config/app/DesignStudio/renderer.php`: copy the module file, set `enabled` to `true`, keep every key.
   `endpoint` is `POST:<path>` (relative to the Argus base URL) or `POST:<absolute URL>`; the environment variable named
   in `endpointEnv` replaces it; the one named in `tokenEnv` is sent as `X-Render-Token`.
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
`renderer/` (`renderer/README.md`).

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

## Export a board as SVG (renderer 1.2.0)

```bash
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --theme=brand:1:dark --out=welcome.svg
php bin/console app:design-studio:export app onboarding home.html --device=iphone-16 --region=0,560,393,200 \
    --raster-out=home.webp --comparison-out=home-comparison.png
```

- Needs the renderer config (as thumbnails) and renderer 1.2.0 (job `vector`; an older one answers 404). The board is
  the file of this checkout, asset files inlined; `--theme` defaults to the canvas' reference theme.
- The SVG shows in an `<img>` without anything else: text as outlines, pictures embedded. Glass (`backdrop-filter`),
  some blend modes and filters are lost, edges can sit 1–2 px apart: the command prints the share of differing pixels;
  `--comparison-out` shows where.
- It prints the SVG's size (and gzip size) next to the same picture as WebP and PNG: boards with photos or maps are
  usually smaller as WebP. The SVG carries no element ids of the board.
- In the studio: the "SVG" button of the focus view (shown when the renderer is configured) exports the board in the
  canvas' look, the marked region when one is marked, and offers the download with the same numbers and comparison.

Export the delivered board as one self-contained HTML file (no renderer needed; design system, assets and theme inlined):

```bash
php bin/console app:design-studio:export app onboarding welcome.html --format=html --theme=ocean
```

- `--theme` defaults to the canvas' reference theme (a theme file of its design system too); default file
  `<board>[-<theme>].html`; `--region`, `--device`, `--raster-out`, `--comparison-out` are refused.
- `<script>` elements are removed unless the canvas runs board scripts. Without board scripts the file starts its
  `<head>` with a `<meta>` CSP (`DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY`: inline styles,
  `data:` images, fonts and media only), so handlers and `javascript:` URLs left in the markup never run from disk. A
  canvas that runs board scripts exports them without it: treat that file as untrusted HTML.

## Bind the access policy and themes

Subclass, register the subclasses as public services **and** alias the module's service ids to them:

```yaml
# the application's own classes, public (a resource block of the namespace is enough)
App\Domain\DesignStudio\Services\:
    resource: '../src/Domain/DesignStudio/Services/'
    public: true

DDD\Domain\DesignStudio\Services\DesignAccessPolicyService:
    class: App\Domain\DesignStudio\Services\AppDesignAccessPolicyService
    public: true

DDD\Domain\DesignStudio\Services\DesignThemeProviderService:
    class: App\Domain\DesignStudio\Services\AppDesignThemeProviderService
    public: true
```

Without the public registration of the subclasses themselves the console commands fail with `The
"App\…\AppDesignAccessPolicyService" service or alias has been removed or inlined when the container was compiled`:
the framework's service lookup also asks for the concrete class. The module itself always resolves the module class id.

```php
class AppDesignAccessPolicyService extends DesignAccessPolicyService
{
    public function canView(?Account $account): bool
    {
        return parent::canView($account) && /* the application's own rule */ true;
    }

    public function getAccountDisplayName(Account $account): string
    {
        return 'Account ' . $account->id;   // replace with the application's name of an account
    }
}
```

- Policy methods: `canView()`, `canComment()`, `canSetStatus()`, `canDecide()` (the last three default to `canView()`),
  `getAccountDisplayName()`. `canView()` also gates every database row of the module and the content token.
- Theme provider methods to override: `findThemes(?string $searchText)`, `getTheme(string $themeId)`,
  `getThemeStyle(string $themeId, string $mode)`. `getThemeStyle()` returns a complete `<style data-design-theme>`
  element (CSS variables); it is placed first in the board's `<head>`. A reference is `<themeId>` or
  `<themeId>:<mode>`, mode `light` or `dark`. Returning `null` means "unknown theme": the board is shown as it is.
- Themes with identical CSS share their thumbnails (the theme hash is the SHA-256 of the style element; on a canvas
  with a design system it also covers the versions of the design system files the style references).
- `getThemeStyle()` is asked on every canvas poll (revision route) and by thumbnails, comments and the board route; the
  module does not cache it. A slow provider caches inside its subclass (by theme id and mode, invalidated when the theme
  changes) and answers byte-identical styles for an unchanged theme.
- The theme hash is part of every board URL (`themeHash`) and of the canvas revision: a changed style reaches an open
  canvas at its next poll. A thread stores the theme it was written in (`themeReference`, `themeHash`) and keeps its
  style, so "Show the commented version" shows the old look; the thread says "Assets or theme changed since". The
  provider is asked only for the theme a page shows.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `The "App\…\App…Service" service or alias has been removed or inlined` | The access policy / theme subclass is only aliased; register the subclass itself as a public service (Bind the access policy and themes) |
| A board script does not run | The canvas lacks `'scripts' => true`; a script file is not `assets/<path>.js` or is `type="module"`; it uses the network or storage (blocked in the sandbox) |
| Console shows "Blocked script execution in …/content/boards/…" | Not from the module: on a canvas without board scripts the delivered board has no `<script>` (removed, and the CSP says `script-src 'none'`). Browser extensions that inject scripts into every frame trigger it in the sandboxed iframe; harmless |
| Canvas is empty, warning `No <folder>/canvas.json in this checkout` | The folder is not in the image / checkout of the answering process, the `folder` value is wrong, or it resolves outside the project root (symbolic link). Check the folder on the server, not locally |
| `show` works locally but the studio page is empty | Different checkouts. The web process reads its own file system; deploy the canvas folder |
| A board of `canvas.json` is missing, no warning | Its key is not a plain `.html` file name, starts with a dot, or does not match the canvas' `boards` patterns |
| Warning `Board file <name> of canvas.json is missing` / `is too large` | The file is absent, or larger than `DesignStudio.content.boardMaximumBytes` (16 MiB by default) |
| 400 `… is not valid JSON` / `has no "boards" object` / `is too large` | Fix `canvas.json` (limit: `canvasJsonMaximumBytes`) |
| Every studio request fails with `Design studio config: …` | Invalid or duplicate key, or unsafe folder in `DesignStudio.projects` |
| Board iframe or thumbnail answers 404 | By design every failure is a 404: content route not public at the firewall or not at `contentBasePath`; token missing or expired (reload the canvas view for new URLs); the account lost `canView()`; requested version neither in the checkout nor kept as a snapshot |
| Board iframe answers 401 / 403 | The firewall still protects the content path; add the `PUBLIC_ACCESS` rule above the admin rule |
| An image of a board is missing | The reference is not `assets/…` / `./assets/…` in `src`, `href`, `poster`, `srcset` or `url()`; the type is not an image type; the path has a dot segment or other characters; the file is larger than `assetMaximumBytes`, resolves outside `assets/`, or is not in the deployed image |
| Old version of a commented board cannot be shown | No object store was configured when the thread started (no snapshot), or the snapshot object is gone |
| The commented version shows today's images or theme | The thread is older than the state values (no `dependenciesHash` / `themeHash`), or no store was configured when it started; such a URL is answered `no-cache`, not immutable |
| `No handler for message "…RenderDesignStudioThumbnailMessage"` (or `…ThumbnailsMessage`) | The handler tag is missing in `services.yaml`, or the worker runs a container built before it was added. Add both handler tags, rebuild the container, restart the workers |
| Thumbnails arrive one at a time / slowly | One consumer process renders one picture at a time: run as many consumers on `render_design_studio_thumbnails` as the renderer renders at once (`concurrency` is gone since 0.9) |
| Picture `queued: … try 1 of 5, not taken by a consumer yet` | No consumer took its message (dispatched during a worker restart, routing to another transport, lost). The console status re-dispatches it once after 120 s; if it stays, check the consumers of `render_design_studio_thumbnails` and the routing line |
| Render request stays `QUEUED` | No consumer on `render_design_studio_thumbnails`, transport or routing missing, or the message's account fails `canView()` in the worker. After 5 minutes without a write the next request replaces it |
| Render request `WAITING_FOR_RENDERER` | See `lastError` (`app:design-studio:thumbnails …`): endpoint not reachable (404), token missing or wrong (401), renderer busy (429) |
| Request `DONE` but thumbnails are missing | No object store configured (thumbnails cannot be stored), or single pictures failed: `app:design-studio:thumbnails` lists them with their errors; the canvas retry button files a new request |
| Request `FAILED` with "the theme returns different styles on each call", or the canvas never shows thumbnails nor a loading state | The theme provider answers another `<style>` on every call (a timestamp or random part): make `getThemeStyle()` deterministic for a reference |
| Render runs hang on one board | The thumbnail upload hangs: give the thumbnails a store with `timeoutSeconds: 5`, `maxRetries: 3` (`DesignStudio.storage.thumbnailStore`) |
| `Design studio config: unknown design system '…'` or `… lies in the folder of design system '…'` | The project / canvas names a key missing from `designSystems.php`, or a canvas folder is inside a design system folder |
| Fonts of a design system missing in the board, warning `… is missing or cannot be delivered` | The referenced file is absent, larger than `assetMaximumBytes`, a symbolic link out of the folder, or not referenced as `url(../fonts/…)` |
| `app:design-studio:export` fails with `unknown job "vector"` / status 404 | The renderer is older than 1.2.0, or the endpoint does not end in `/thumbnails` (the export replaces that segment by `/vector`) |
| `app:design-studio:thumbnails` prints `No renderer is configured` | `DesignStudio.renderer.enabled` is `false` in the effective config (an application file replaces the module file as a whole) |
| Console lists nothing / "may not" errors | `CLI_DEFAULT_ACCOUNT_ID_FOR_CLI_OPERATIONS` is unset or its account fails the access policy |
| `Comment #<id> is not on this canvas` | Wrong project / canvas arguments for that comment id, or the comment was deleted |
| A setting of the module default disappeared | The application file for that config does not name the key; config files are not merged |

## Checklist (new installation)

- [ ] Package required, five tables created (later updates: schema diff for new columns)
- [ ] `config/app/DesignStudio/projects.php` declares the projects; canvas folders are in the image
- [ ] Three thin controllers use the three traits; content controller at `DesignStudio.api.contentBasePath`
- [ ] Content path is `PUBLIC_ACCESS` in `security.yaml`
- [ ] Object store `design-studio` configured
- [ ] `app:design-studio:show` lists projects and board counts
- [ ] With thumbnails: renderer config, handler tag, transport, routing, consumers, container rebuilt
- [ ] Optional bindings registered under the module's service ids
- [ ] With design systems: `designSystems.php` declares them, the folders are in the image (web and worker)

## Cross-Reference

- Schema diff and table creation: `ddd-database-schema-diff-specialist`
- Messenger transports, workers, stale container: `ddd-message-handler-specialist`
- Controllers and DTOs: `ddd-endpoint-specialist`
- Object storage: `ddd-service-specialist`
- Argus configuration (base URL of a relative renderer endpoint): `ddd-module-argus-specialist`
