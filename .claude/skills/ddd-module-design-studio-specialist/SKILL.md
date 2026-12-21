---
name: ddd-module-design-studio-specialist
description: "Installs, wires, runs ddd-design-studio (review studio of HTML boards): canvas.json, board versions, assets, design systems (styles, fonts, themes, drawn and code components, runtime), board scripts, responsive boards, site view, config, controller traits, content routes, commented states, storage, renderer and worker, access per project and canvas, themes, board codes, the start and project page (groups, canvas status, covers, tile layout, recent visits, views), and app:design-studio:show, comments, comments-poll, decisions, status, theme, thumbnails, prune-thumbnails, export, prune. Use when installing the studio, adding or grouping a canvas, running board JavaScript, answering comments, setting a status, requesting thumbnails, exporting SVG, PNG or HTML, composing or showing components, sharing styles, or debugging piled-up thumbnails, an empty canvas or start page, a missing board or image, a stale theme, No handler for message, missing thumbnails, covers, components failed or a 504/404 on board content."
metadata:
  author: mgamadeus
  version: "1.1.1"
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
- Showing the application's real components in boards (code components, the runtime)
- Exporting a board as SVG or full-size PNG at scale 1 or 2 (renderer), or as one self-contained HTML file; the PNG
  download route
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
6. **Console commands act as the CLI account** (Core's setting `Common.Cli.defaultAccountIdForCliOperations`). That
   account must pass `DesignAccessPolicyService::canView()` (default: an admin role), or lists are empty and writes are
   refused.

## Install and wire

1. `composer require mgamadeus/ddd-design-studio`
2. Create the tables through the schema diff (`ddd-database-schema-diff-specialist`): `DesignStudioComments`,
   `DesignStudioBoardStatuses`, `DesignStudioThumbnails`, `DesignStudioThumbnailRenderRequests`,
   `DesignStudioThumbnailRenderPictures`, `DesignStudioBoardVersions`, `DesignStudioViewerStates` (the last two since
   0.13; without them the start page shows no board changes and default preferences, and logs one `warning`-level issue per process, unseen where the issues log keeps errors only). On an update, run the schema diff before the new version serves requests: new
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
   `config/app/Common/ObjectStorage.php` or `PLATFORM_STORAGE_DESIGN_STUDIO_*` environment variables. Any driver
   serves, also one with the narrow `BasicObjectStorage` contract (runtime files then pass in one request each).
8. Verify: `php bin/console app:design-studio:show` lists the projects with their board counts.

## Frontend

The studio's screens are the npm package `@mgamadeus/ddd-design-studio` (folder `web/` of the module repository, same
version as the Composer package): `npm install @mgamadeus/ddd-design-studio`. The application passes the API prefix of
its thin controllers to `createDesignStudioApi({ baseApi, apiPrefix })`, builds one `DesignStudioEnvironment` (API
hooks, router, UI primitives, session, storage, optional `texts`) for `DesignStudioProvider`, creates the pages
(overview, project, canvas) and lets Tailwind scan the package (`@source` on its `dist`). The canvas screen is the
separate entry `@mgamadeus/ddd-design-studio/canvas`: load it client-only and lazily. Full contract and a wiring
example: `web/README.md` of the module repository (the README of the npm package).

Texts: every text a user reads in the package (start page, project page, canvas, side panel, comments, focus view,
site view, reviews, menus, toasts, accessible names, placeholders, tooltips) is an entry of `DesignStudioTexts` with an
English default in `web/src/provider/texts.ts`; a host translates through `environment.texts`; plurals and parameters
are functions (0.16.2). A new visible text gets an entry there, its row in `web/README.md` › "Texts" and a CHANGELOG
line; `web/src/provider/textLiterals.test.ts` fails on an English literal in a component (allowlist with a reason).

Menus and copy keys (0.15.0): a board (right click on its frame or title row, "…" in its header, Shift+F10), a
selection of boards, a start-page item and a comment thread each have one menu (head line, lucide icons, the key on the
right, greyed-out entries with the reason), and Cmd/Ctrl+C / +Shift+C / +Alt+C copy the link, design reference and
board code of the focused or selected thing (never with text selected, in a field or in a board iframe; a toast says
what was copied). The keys find a click-selected board also through the canvas engine's node wrapper and, with the
focus on the canvas, through the selection (`web/src/canvas/boardKeyTarget.ts`, 0.16.1). Status names: `label` of
`environment.statuses`, else the text `boardStatus(status)`, the same in chips, badge, filter and "Set status"
(`boardStatusLabel()`). Set status and Comment here / Resolve follow the canvas view's `viewerRights` from
`DesignAccessPolicyService::getViewerRights()` and `useCanWrite`. Key table, entries and texts: `web/README.md` ›
"Context menus and copy keys". Breadcrumb (0.15.0): Design Studio › project › group › canvas › board on the project
page, the canvas page and the focus view; a host hides it and takes the trail with `environment.breadcrumb`
(`isHidden`, `onTrailChange`; `DesignStudioTrailLevel`): `web/README.md` › "Breadcrumb".

## Start page

`GET /overview` answers per account: projects (description, groups) with the canvases it may see (status, archive
flag, description, covers, figures, last change with its author, newest open threads, the board index for the search),
a summary row, its recent visits and its view preference. The keys `description`, `groups`, `group`, `status`,
`archived`, `coverBoards` in `projects.php`, `description` / `coverBoards` / board `author` in `canvas.json` and the
meta `design-author` in a board fill it; all optional, an old config keeps working. The tile layout (minimum width,
most columns, gap, cover aspect ratio of tiles and small tiles) is `config/app/DesignStudio/overview.php`, read key by
key (an application or stage file names only what it changes) and answered as `overviewLayout`. The project page shows
its canvases with the same component (`DesignStudioCanvasBrowser`). Each cover carries a picture state (ready,
rendering, failed with the reason, no renderer); both pages poll while a cover renders and keep a changed board's
earlier picture until the new one is there. Rules, degrade behaviour and the frontend:
[references/start-page.md](references/start-page.md).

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

## Design systems, components and code components

A design system (`designSystems.php`: `key`, `folder`, optional `runtimeFolder`; a project or canvas names it with
`'designSystem'`) shares stylesheets, fonts, images and theme files between canvases, holds drawn components
(`components/<name>.html`, used in a board as `<design-component name="…" variant="…">` with slots) and the runtime of
**code components** (the application's real components, mounted by its runtime; `runtime.json` names them). Whoever
can write the runtime folder runs code in every viewer's browser: keep it outside folders agents or authors write.
Folder layout, cascade, components, the runtime contract, hashes and debugging:
[references/design-systems-components-runtime.md](references/design-systems-components-runtime.md).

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

## Thumbnails and exports (optional)

Thumbnails are off by default (`DesignStudio.renderer.enabled`). Switching them on: renderer config, the Messenger
handler and transport, consumers (one picture per message; pictures at once = consumer processes), then
`app:design-studio:thumbnails <project> <canvas> [--theme=…] --render`. `app:design-studio:export` writes a board as
SVG (renderer job `vector`), with `--format=png --scale=1|2` as PNG through the picture job only (no SVG, no diff;
scale 2 needs renderer 1.4.0: the command refuses a 1x answer, the download serves it as 1x; never upscaled), or with `--format=html` as one self-contained
file (no renderer). The content route `/pictures/{projectKey}/{canvasKey}/{boardKey}` (`pngUrl` of the board view)
serves the same PNG as download, kept in the thumbnail store by version, look, frame and scale. Boards with a code
component need renderer contract 2. Steps, request statuses, retries, thumbnail keys and the export options:
[references/thumbnails-and-exports.md](references/thumbnails-and-exports.md). A board with motion (CSS animations,
`animation-delay`) gives its finished state under `@media (prefers-reduced-motion: reduce)`: renderer 2.1.0 takes
every picture with reduced motion and finishes finite animations, an older one shows the first frame.

Old thumbnails are never invalidated; `app:design-studio:prune-thumbnails` (report only; `--delete`, `--graceDays`
default 7, `--project`, `-v` for the keys) deletes the ones no current board of any canvas shows in any offered theme.
Run it in the checkout the studio serves: a picture of another checkout on the same database counts as dead here. The
rule, the grace period (a narrow store cannot tell an object's age: "age unknown", left alone unless `--graceDays=0`)
and the delete order are in the same reference.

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

- Policy methods: `canView()`, `canViewProject()`, `canViewCanvas()`, `canComment()`, `canSetStatus()`, `canDecide()`
  (all but `canView()` default to `canView()`), `getAccountDisplayName()`. `getViewerRights()` (0.15.0) answers the
  last three as `DesignStudioViewerRights` in the canvas view (`DesignStudioCanvasView::$viewerRights`), so the page
  greys out what the account may not do; override the three hooks, not it. A canvas failing `canViewCanvas()` (or its
  project failing `canViewProject()`) is left out of the start page, its search, recent visits and expiring threads, and is a 404 on
  every route: canvas routes, comment-id routes (before the action), board, asset and thumbnail content; the console commands
  follow it for the CLI account (`show` prints "No canvas visible to the console account" when that empties the overview). `canView()` also gates every database row of the module and the content token.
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
| Board iframe or thumbnail answers 404 | By design every failure is a 404: content route not public at the firewall or not at `contentBasePath`; token missing, expired or not a content token (a JWT of the purpose `designstudio.content`; a URL opened before the update to the purpose token, a login token; reload the canvas view for new URLs); `APP_SECURITY_JWT_SIGNING_KEY` shorter than 16 characters or a public key fails as a configuration error, not a 404; the account lost `canView()`; requested version neither in the checkout nor kept as a snapshot |
| Board iframe answers 401 / 403 | The firewall still protects the content path; add the `PUBLIC_ACCESS` rule above the admin rule |
| An image of a board is missing | The reference is not `assets/…` / `./assets/…` in `src`, `href`, `poster`, `srcset` or `url()`; the type is not an image type; the path has a dot segment or other characters; the file is larger than `assetMaximumBytes`, resolves outside `assets/`, or is not in the deployed image |
| Old version of a commented board cannot be shown | No object store was configured when the thread started (no snapshot), or the snapshot object is gone |
| The commented version shows today's images or theme | The thread is older than the state values (no `dependenciesHash` / `themeHash`), or no store was configured when it started; such a URL is answered `no-cache`, not immutable |
| `No handler for message "…RenderDesignStudioThumbnailMessage"` (or `…ThumbnailsMessage`) | The handler tag is missing in `services.yaml`, or the worker runs a container built before it was added. Add both handler tags, rebuild the container, restart the workers |
| Thumbnails arrive one at a time / slowly | One consumer process renders one picture at a time: run as many consumers on `render_design_studio_thumbnails` as the renderer renders at once (`concurrency` is gone since 0.9) |
| Picture `queued: … try 1 of 5, not taken by a consumer yet` | No consumer took its message (dispatched during a worker restart, routing to another transport, lost). The console status re-dispatches it once after 120 s; if it stays, check the consumers of `render_design_studio_thumbnails` and the routing line |
| Render request stays `QUEUED` | No consumer on `render_design_studio_thumbnails`, transport or routing missing, or the message's account fails `canView()` in the worker. After 5 minutes without a write the next request replaces it |
| Renderer pod crash-loops, log `startup refused` / `No caller token configured` | The renderer (1.0.0) fails closed: set `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` (or `…_DEVELOPMENT_TOKENS`); the old `RENDER_TOKENS_*` are not read. A local run without auth: `DEV_DESIGN_STUDIO_RENDERER_AUTH_DISABLED=true`, never on a server (`references/thumbnails-and-exports.md`) |
| Render request `WAITING_FOR_RENDERER` | See `lastError` (`app:design-studio:thumbnails …`): endpoint not reachable (404), token missing or wrong (401), renderer busy (429) |
| Request `DONE` but thumbnails are missing | No object store configured (thumbnails cannot be stored), or single pictures failed: `app:design-studio:thumbnails` lists them with their errors; the canvas retry button files a new request |
| Request `FAILED` with "the theme returns different styles on each call", or the canvas never shows thumbnails nor a loading state | The theme provider answers another `<style>` on every call (a timestamp or random part): make `getThemeStyle()` deterministic for a reference |
| Render runs hang on one board | The thumbnail upload hangs: give the thumbnails a store with `timeoutSeconds: 5`, `maxRetries: 3` (`DesignStudio.storage.thumbnailStore`) |
| `Design studio config: unknown design system '…'` or `… lies in the folder of design system '…'` | The project / canvas names a key missing from `designSystems.php`, or a canvas folder is inside a design system folder |
| Fonts of a design system missing in the board, warning `… is missing or cannot be delivered` | The referenced file is absent, larger than `assetMaximumBytes`, a symbolic link out of the folder, or not referenced as `url(../fonts/…)` |
| A red dashed box in a board, warning `Board …: Component "…": …` | The reason is in the warning and in `data-design-component-problem`: no `components/<name>.html`, no such variant, no proposal file, an unquoted attribute or missing end tag, a cycle or a limit (`componentMaximumBytes`, `componentMaximumDepth`, `componentMaximumUses`) |
| `<design-component>` shows as plain text / nothing happens | The canvas names no design system (warning `… names no design system`), or the tag sits inside a `<template>`, `<script>`, `<style>`, `<textarea>` or comment of the board |
| Code component shows the box `code-component`, or warning `Design system '…': runtime.json: …; no code components` | No usable runtime: `runtime.json` missing or invalid, a listed file missing or over a limit, or `runtimeFolder` not in the image. Fix the manifest; other boxes (`unknown-example`, `invalid-props`, `undeclared-slot`) name the tag's mistake (references/design-systems-components-runtime.md) |
| Thumbnails of boards with a code component fail `HTTP 503 components failed: N` or `runtime not ready after N s` | The board's runtime failed in the renderer. Renderer 1.3.1 names the cause after the reason in the picture's `lastError` (`app:design-studio:thumbnails …`): `page error:` (an uncaught error of the runtime), `mount:` (a marked box), `request:` (a blocked request; the renderer has no network). `Failed to construct 'URL': Invalid base URL` from an older renderer: the board page was `about:blank`; renderer 1.3.1 serves it from `https://design-board.invalid` |
| Thumbnails of boards with a code component fail `HTTP 504 render did not finish within 120 s` | The job hit the renderer's 120 s request limit (queueing included). Renderer 1.3.3 names the phase first in `lastError` (`phase: taking the picture … for N s, board ready after N s` = the capture took the time; `phase: waiting for the ready mark …, board not ready` = the board never finished); 1.3.2 names what it waited for: `pending: Component "<name>"` (a mount point that never settled), `loader not started: N mount points` (the runtime script had not run) or `page did not answer` (a busy main thread). `no render slot within 120 s`: the renderer is saturated. A 504 is retried later; an older renderer answers `aborted` alone. All lists empty and `phase: fonts and images … board ready`: before renderer 1.3.4 a `loading="lazy"` image out of view held the job — 1.3.4 makes lazy images eager and bounds the wait at 15 s |
| Thumbnails of boards with a code component fail "renderer too old for boards with a runtime" | The renderer does not report contract 2 on `/healthz`: deploy the module's renderer image of this version (or update an own copy, `renderer/README.md`) |
| A component's image or font is missing | It is referenced as `assets/…` (refused in components) or not as `../images/…` / `../fonts/…`, or the file is missing or outside the allow-list |
| `app:design-studio:export` fails with `unknown job "vector"` / status 404 | The renderer is older than 1.2.0, or the endpoint does not end in `/thumbnails` (the export replaces that segment by `/vector`) |
| `export --format=png` fails with "the renderer renders at scale 1 only: scale 2 needs design-board-renderer 1.4.0", or "Download PNG" saves a blurry picture (`X-Design-Studio-Picture-Scale: 1`) | The renderer ignores the job's `scale` field (before 1.4.0) and answered 1x; the command refuses, the download serves the 1x picture, neither upscales. Roll out the module's renderer image of this version (an own copy: take over `jobs.js`, `renderer.js`, `app.js` of 1.4.0), or use `--scale=1` |
| "Download PNG" answers 502 / takes a minute | The first download renders (at most `DesignStudio.renderer.timeoutSeconds`); 502 names the renderer's failure (busy, unreachable, the board failed). The picture is then kept in the thumbnail store (`<prefix>/pictures/`): without a configured store every download renders |
| Thumbnail store keeps growing; `prune-thumbnails` reports only "age unknown" | The thumbnail store has the narrow contract (no head request, so no age): run `--graceDays=0` when no other checkout renders into the same database. A stop with `no <folder>/canvas.json in this checkout`: run it where every configured canvas is deployed |
| `app:design-studio:thumbnails` prints `No renderer is configured` | `DesignStudio.renderer.enabled` is `false` in the effective config (an application file replaces the module file as a whole) |
| Console lists nothing / "may not" errors | `Common.Cli.defaultAccountIdForCliOperations` is unset or its account fails the access policy |
| `Comment #<id> is not on this canvas` | Wrong project / canvas arguments for that comment id, or the comment was deleted |
| Start page: "No change history yet", every canvas without a board change | `DesignStudioBoardVersions` does not exist yet (run the schema diff, which lists it; the one `warning` per process is unseen where the issues log keeps errors only), or the studio saw the canvas for the first time: its first versions are the baseline, changes count from the next one |
| Start page forgets the view, pins and recent visits | `DesignStudioViewerStates` does not exist yet (`isStored` false on `GET /viewerPreferences`); the page keeps the view in the URL until then |
| `Design studio config: … group …` / `status` / `description` / `coverBoards` | An unknown `group`, a group without `label`, a status other than draft / in_review / approved / built, a description over 160 characters or with a line break, `coverBoards` not 1–3 names |
| A canvas shows the wrong derived status | Derivation uses the module's default board status keys (IN_REVIEW, CHOSEN, REJECTED); with other `DesignStudio.statuses` keys set `status` per canvas |
| A setting of the module default disappeared | The application file for that config does not name the key; config files are not merged (except `overview.php`, read key by key) |
| Start page tiles too small or too large, too many per row | `DesignStudio.overview` (`tiles.minimumWidth`, `tiles.maximumColumns`, `tiles.gap`, `tiles.coverAspectRatio`, the same for `smallTiles`); a value out of its bounds is its default, with one warning `Design studio setting DesignStudio.overview.… is …` per process |
| Tile covers blurry | The thumbnail is older than 0.14.0 and its full picture cannot be read (the 960 px copy answers), or the board is narrower than the tile (a 390 px phone board is never sharper than 390 px) |

## Checklist (new installation)

- [ ] Package required, seven tables created (later updates: schema diff for new tables and columns)
- [ ] `config/app/DesignStudio/projects.php` declares the projects; canvas folders are in the image
- [ ] Three thin controllers use the three traits; content controller at `DesignStudio.api.contentBasePath`
- [ ] Content path is `PUBLIC_ACCESS` in `security.yaml`
- [ ] Object store `design-studio` configured
- [ ] `app:design-studio:show` lists projects and board counts
- [ ] With thumbnails: renderer config, handler tag, transport, routing, consumers, container rebuilt
- [ ] Optional bindings registered under the module's service ids
- [ ] With design systems: `designSystems.php` declares them, the folders are in the image (web and worker)
- [ ] With code components: `runtimeFolder` outside writable design folders, built into the image; renderer on contract 2

## Cross-Reference

- Schema diff and table creation: `ddd-database-schema-diff-specialist`
- Messenger transports, workers, stale container: `ddd-message-handler-specialist`
- Controllers and DTOs: `ddd-endpoint-specialist`
- Object storage: `ddd-service-specialist`
- Argus configuration (base URL of a relative renderer endpoint): `ddd-module-argus-specialist`
