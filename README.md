# mgamadeus/ddd-design-studio

Design review studio for applications built on the [mgamadeus/ddd](https://github.com/ddd-framework/ddd) framework: it
shows the design boards of a checkout on a canvas, with comment threads, review statuses, a decisions log and optional
thumbnails.

## What it does

A design board is a self-contained HTML file. A canvas is a folder of the running checkout that holds the board files
and a `canvas.json` with their positions, sizes, titles and section notes. The studio reads these folders on every
request and joins them with the review state people (and agents) left in the database:

- **Canvas view** — sections and boards with position, size, version, review status, open thread count and delivery
  URLs for a sandboxed `<iframe>`.
- **Comment threads** — on a board or pinned to a point of it, with replies, resolve / reopen, a decision flag and an
  author kind (`USER` or `AGENT`). Each thread keeps a snapshot of the board state it was written on (board file,
  asset files, theme style).
- **Board statuses** — one configurable status per board, with a hint when the board changed after the status was set.
- **Thumbnails (optional)** — PNGs rendered by an HTTP renderer service through an Argus repo and a Messenger handler.
- **Retention** — idle threads are deleted after a configurable time; decisions are kept by default.
- **Console commands** — `app:design-studio:*`, the way agents and developers work with the studio from a checkout.

## The model: directory versus database

The directory says what exists; the database stores only what people said.

| In the checkout (never stored) | In the database |
|---|---|
| Projects and canvases (config `DesignStudio.projects`) | Comment threads (`DesignStudioComments`) |
| Boards, their position, size, title (`canvas.json` + board files) | Board statuses (`DesignStudioBoardStatuses`) |
| Sections (title notes of `canvas.json`) | Thumbnails (`DesignStudioThumbnails`), a cache of render output |
| Board versions (computed from the file content) | Thumbnail render requests (`DesignStudioThumbnailRenderRequests`) |

Review state names its board by keys: project key, canvas key and board key (the file name). Several checkouts that
share one database therefore never overwrite or delete each other's boards.

A board version is the git blob hash of the file content, computed in PHP without a `.git` directory
(`DesignDirectoryReaderService::computeContentHash()`). It equals the output of:

```bash
git hash-object path/to/board.html
```

Comments, statuses and thumbnails store that hash. A board whose file has another hash today is shown as changed since
the comment or the status.

Two kinds of files are kept in object storage: what a commented board state needs to be shown again (the board file,
content-addressed by its hash, written once, shared by every thread on that version; the asset files and design system
files it showed; the theme style it was shown in) and rendered thumbnails.

Design systems (folders of stylesheets, fonts, images and theme files that many canvases share, see
[Design systems](#design-systems)) are read from the checkout like canvases; nothing of them is stored in the
database.

## Requirements

- PHP as required by `mgamadeus/ddd` ^3.15
- `mgamadeus/ddd` ^3.15.3 and `mgamadeus/ddd-argus` ^1.3.3 (installed as dependencies)
- A named store of the framework's object storage for snapshots and thumbnails (optional; see
  [Object storage](#7-object-storage))
- Imagick (optional): only for the reduced copies of a thumbnail (120 px PNG, 640 px WebP / JPEG preview); without it
  the full picture is delivered instead
- For thumbnails: a renderer HTTP service and a Messenger worker (optional)

## Installation

### 1. Require the package

```bash
composer require mgamadeus/ddd-design-studio
```

The module registers itself through the `ddd-module` key of its `composer.json`
(`DDD\Modules\DesignStudio\DesignStudioModule`): its services in `DDD\Domain\DesignStudio\Services\` are public
container services, and its `config/app` directory is registered as the module default (application files win).

The console commands extend Symfony's `Command` and are registered automatically (`mgamadeus/ddd` >= 3.14.3); no
`services.yaml` line is needed. An application class with the same command name wins.

### 2. Create the tables

Create the five tables through the framework's schema diff (see the `ddd-database-schema-diff-specialist` skill in
`vendor/mgamadeus/ddd`):

- `DesignStudioComments`
- `DesignStudioBoardStatuses`
- `DesignStudioThumbnails`
- `DesignStudioThumbnailRenderRequests`
- `DesignStudioThumbnailRenderPictures`

On an update, run the schema diff again before the new version serves requests. New columns are nullable; rows without
them behave as before (0.10.0 adds `dependenciesHash`, `themeReference`, `themeHash` to `DesignStudioComments` and
`dependenciesHash` to `DesignStudioBoardStatuses`, no index; take the exact DDL from the diff).

### 3. Declare projects and canvases

Create `config/app/DesignStudio/projects.php` in the application. The module default declares no projects.

```php
<?php

declare(strict_types=1);

return [
    [
        'key' => 'app',                        // project key (URL segment)
        'label' => 'App',
        'path' => 'app',
        'canvases' => [
            [
                'key' => 'onboarding',         // canvas key (URL segment)
                'label' => 'Onboarding',
                'folder' => 'design/onboarding',   // relative to the project root
                'boards' => ['*'],             // file-name patterns of the boards on this canvas
                'sections' => ['*'],           // key patterns of the notes that are section titles
                'referenceTheme' => null,      // `<themeId>[:<mode>]` the canvas is designed in, or null
                'scripts' => false,            // true: the boards' own scripts run (Board scripts)
                // 'designSystem' => 'app',    // optional: a design system of DesignStudio.designSystems (Design systems)
            ],
        ],
    ],
];
```

Config files are replaced as a whole, not merged (application over module over core). An application file names every
key it wants to keep.

### 4. Ship the canvas folders in the image

The studio reads `canvas.json` and the board files from the file system of the process that answers the request (and of
the worker that renders thumbnails). The canvas folders must be part of the deployed image or checkout. A canvas whose
folder or `canvas.json` is missing is shown empty with the warning `No <folder>/canvas.json in this checkout`.

### 5. Add thin controllers

The routes are defined in three controller traits. The application provides controllers on its own admin base
controller that `use` them; base controller, route prefix, tag and request logging are the application's.

| Trait | Routes |
|---|---|
| `DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCanvasesControllerTrait` | overview, themes, canvas, revision, thumbnail render request, board status |
| `DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCommentsControllerTrait` | comment threads |
| `DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioContentControllerTrait` | delivery of board files and thumbnails |

```php
<?php

declare(strict_types=1);

namespace App\Presentation\Api\Admin\DesignStudio\Controller;

use App\Presentation\Api\Admin\Base\AdminController;   // the application's admin base controller
use DDD\Presentation\Api\Admin\DesignStudio\Traits\DesignStudioCanvasesControllerTrait;
use DDD\Presentation\Base\OpenApi\Attributes\Tag;
use DDD\Presentation\Base\Router\Routes\Route;

#[Route('/designStudio')]
#[Tag(group: 'DesignStudio', name: 'Canvases', description: 'Design studio canvases, statuses and themes')]
class DesignStudioCanvasesController extends AdminController
{
    use DesignStudioCanvasesControllerTrait;
}
```

```php
#[Route('/designStudio')]
#[Tag(group: 'DesignStudio', name: 'Comments', description: 'Design studio comment threads')]
class DesignStudioCommentsController extends AdminController
{
    use DesignStudioCommentsControllerTrait;
}
```

```php
#[Route('/designStudio/content')]
class DesignStudioContentController extends AdminController
{
    use DesignStudioContentControllerTrait;
}
```

The content controller must be reachable at the path of the config `DesignStudio.api.contentBasePath` (default
`/api/admin/designStudio/content`): the studio builds the delivery URLs of boards and thumbnails from that value. With
admin controllers mounted at `/api/admin`, the example above matches the default. If the application mounts it
elsewhere, override `config/app/DesignStudio/api.php`. Hide the content controller from the API documentation; its
routes are loaded by `<iframe src>` and `<img src>`, not by an API client.

### 6. Let the content routes through the firewall

Board files and thumbnails are loaded by `<iframe src>` / `<img src>`, which cannot send an `Authorization` header.
Access to these two routes comes only from the content token in the URL (see [Security](#security)). Make the content
path public in `security.yaml`, above the rule for the admin API:

```yaml
security:
    access_control:
        - { path: ^/api/admin/designStudio/content, roles: PUBLIC_ACCESS }
        - { path: ^/api/admin, roles: ROLE_ADMIN }
```

### 7. Object storage

Snapshots and thumbnails go to the object store named in `config/app/DesignStudio/storage.php` (default store name
`design-studio`). Configure that store in the framework's object storage, either in the application's
`config/app/Common/ObjectStorage.php` or through `OBJECT_STORAGE_DESIGN_STUDIO_*` environment variables (credentials
come from the environment only):

```php
// config/app/Common/ObjectStorage.php
return [
    'stores' => [
        'design-studio' => ['driver' => 's3', 'endpoint' => 'https://objects.example.com', 'bucket' => 'design-studio'],
    ],
];
```

```env
OBJECT_STORAGE_DESIGN_STUDIO_ACCESS_KEY=...
OBJECT_STORAGE_DESIGN_STUDIO_SECRET_KEY=...
```

Without a configured store nothing is kept: a comment is stored without a snapshot (the commented version cannot be
shown once the board changed), and thumbnails cannot be stored.

**Thumbnails with a short timeout (recommended with a renderer).** A hanging upload holds the render run until the
store client gives up — with the client's defaults several minutes per picture. Give the thumbnails a store name of
their own on the same bucket, with a short timeout and a few retries (framework object storage, `mgamadeus/ddd`
3.35.2 or later), and name it in `DesignStudio.storage.thumbnailStore`:

```php
// config/app/Common/ObjectStorage.php
return [
    'stores' => [
        'design-studio' => ['driver' => 's3', 'endpoint' => 'https://objects.example.com', 'bucket' => 'design-studio'],
        'design-studio-thumbnails' => [
            'driver' => 's3', 'endpoint' => 'https://objects.example.com', 'bucket' => 'design-studio',
            'timeoutSeconds' => 5, 'maxRetries' => 3,
        ],
    ],
];

// config/app/DesignStudio/storage.php (replaces the module file as a whole)
return ['store' => 'design-studio', 'thumbnailStore' => 'design-studio-thumbnails', 'prefix' => 'design-studio'];
```

The credentials of the second store come from `OBJECT_STORAGE_DESIGN_STUDIO_THUMBNAILS_ACCESS_KEY` / `_SECRET_KEY`;
the same values as `OBJECT_STORAGE_DESIGN_STUDIO_*` work. Where uploads stall at the HTTP level, a store's
`httpVersion` (`'1.1'`) can be tried once the framework offers it. Keep the same bucket: thumbnails stored before are
looked up under the thumbnail store.

### 8. Optional: thumbnails (renderer, Messenger, worker)

Without a renderer the studio delivers no thumbnails and files no render requests; no worker is needed. To switch
thumbnails on:

**a) Configure the renderer** in the application's `config/app/DesignStudio/renderer.php` (copy the module file, keep
every key, set `enabled` to `true`). The module calls the endpoint through its Argus repo
`ArgusDesignBoardRenderedThumbnails`: a path is relative to the Argus base URL, an absolute URL is used as it is. The
token is read from the environment variable named in `tokenEnv` and sent as `X-Render-Token`; the application's own
bearer token is never sent to the renderer.

The module posts JSON `{ "html", "width", "height", "themes": [{ "themeHash", "css" }] }` and reads `images[]` from the
answer, each with `themeHash` and a base64 PNG in `full`.

**b) Register the Messenger handlers.** They are not registered automatically. Add to `services.yaml`:

```yaml
# renders one picture
DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailHandler:
    tags:
        - { name: messenger.message_handler, from_transport: render_design_studio_thumbnails }
    bind:
        Psr\Log\LoggerInterface $messengerLogger: '@monolog.logger.messenger'
# deprecated, until the next minor release: converts shard messages of 0.8 queued at deploy time into picture messages
DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailsHandler:
    tags:
        - { name: messenger.message_handler, from_transport: render_design_studio_thumbnails }
    bind:
        Psr\Log\LoggerInterface $messengerLogger: '@monolog.logger.messenger'
```

**c) Add the transport and the routing** to `messenger.yaml`:

```yaml
framework:
    messenger:
        transports:
            render_design_studio_thumbnails: '%env(MESSENGER_TRANSPORT_DSN_RABBITMQ)%/render_design_studio_thumbnails'
        routing:
            'DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailMessage': render_design_studio_thumbnails
            # deprecated, until the next minor release (shard messages of 0.8)
            'DDD\Domain\DesignStudio\MessageHandlers\RenderDesignStudioThumbnailsMessage': render_design_studio_thumbnails
```

The handler is bound to the transport name `render_design_studio_thumbnails`; the transport must carry that name.

**d) Run a worker:**

```bash
php bin/console messenger:consume render_design_studio_thumbnails
```

Every picture is one message; each consumer process renders one picture at a time, so **the number of consumer
processes is the number of pictures rendered at once** — there is no setting for it. Run as many as the renderer
renders at once (its queue answers 429 beyond that, which only delays pictures): 2 for the example renderer on one
small machine, more for a renderer with more workers. One picture holds a consumer for at most the renderer timeout
(`timeoutSeconds`, 60 s) plus the thumbnail store's timeouts. The worker reads the boards from its own checkout, so it
needs the canvas folders too. Rebuild the container before (re)starting workers after shipping the handler
registration.

### 9. Optional: access policy and themes

Two services are extension points. Subclass the service and register the subclass under the module class' service id:

```yaml
# services.yaml
DDD\Domain\DesignStudio\Services\DesignAccessPolicyService:
    class: App\Domain\DesignStudio\Services\AppDesignAccessPolicyService
    public: true

DDD\Domain\DesignStudio\Services\DesignThemeProviderService:
    class: App\Domain\DesignStudio\Services\AppDesignThemeProviderService
    public: true
```

**`DesignAccessPolicyService`** — who may use the studio. The default lets accounts with an admin role do everything
and everyone else nothing.

| Method | Decides | Default |
|---|---|---|
| `canView(?Account $account): bool` | see canvases, boards, comments, statuses | account has an admin role |
| `canComment(?Account $account): bool` | write, reply, resolve, reopen, delete comments | `canView()` |
| `canSetStatus(?Account $account): bool` | set a board status | `canView()` |
| `canDecide(?Account $account): bool` | set or clear the decision flag | `canView()` |
| `getAccountDisplayName(Account $account): string` | author name of comments and status changes | `Account <id>` |

**`DesignThemeProviderService`** — the looks boards can be shown in. A theme is a `<style data-design-theme>` element
that the studio places first in a board's `<head>`, so CSS variables with fallbacks in the board pick it up. The
default knows no themes: boards are shown as they are.

| Method | Returns | Default |
|---|---|---|
| `findThemes(?string $searchText = null): DesignThemes` | themes offered to a theme switcher | empty set |
| `getTheme(string $themeId): ?DesignTheme` | one theme | `null` |
| `getThemeStyle(string $themeId, string $mode): ?string` | the `<style>` element, `null` = unknown theme | `null` |

A theme reference is `<themeId>` or `<themeId>:<mode>` with mode `light` or `dark` (`light` when omitted), for example
`brand:1` or `brand:1:dark`. A `DesignTheme` has `themeId`, `label` and `supportsDark`.

`getThemeStyle()` is asked often: the canvas view and the revision route (polled by every open canvas page, by default
every few seconds) ask it for the theme the page shows, and thumbnails, comments and the board route ask it as well.
The module does not cache the answer, because a changed style must reach the page at its next poll. A provider whose
styles are slow to build (a database, a remote call, compiled CSS) caches inside its subclass, keyed by theme id and
mode and invalidated when the theme changes; the answer for a reference must stay byte-identical while the theme is
unchanged.

## Configuration reference

All files live in `config/app/DesignStudio/`. An application file replaces the module file as a whole.

### `projects.php` — `DesignStudio.projects`

A list of projects. Default: `[]`.

| Key | Meaning | Default |
|---|---|---|
| `key` | project key; lower-case letters, digits and hyphens, starting with a letter or digit, at most 63 characters; unique | required |
| `label` | display name | the key |
| `path` | read into the project definition (`DesignProjectDefinition::$path`); not evaluated by the module's PHP code | the key |
| `canvases[].key` | canvas key, same rules, unique within the project | required |
| `canvases[].label` | display name | `title` of `canvas.json`, else the canvas key |
| `canvases[].folder` | folder relative to the project root; not absolute, no `..` segment | required |
| `canvases[].boards` | `fnmatch` patterns of board file names; empty = every board of `canvas.json` | `[]` |
| `canvases[].sections` | `fnmatch` patterns of note keys that are section titles; empty = every note whose `kind` starts with `title` | `[]` |
| `canvases[].referenceTheme` | theme reference used when a request names no theme | `null` |
| `canvases[].scripts` | `true`: the boards' own scripts run, sandboxed (see Board scripts) | `false` |
| `designSystem` | key of a design system of `DesignStudio.designSystems` the project's canvases are delivered with | `null` (none) |
| `canvases[].designSystem` | the canvas' design system; wins over the project's, also with `null` (= none); without the key the project's applies | the project's |

An invalid or duplicate key, an unsafe folder, an unknown design system or a canvas folder that is (or lies inside) a
design system folder makes every read of the configuration fail with a `BadRequestException`.

### `designSystems.php` — `DesignStudio.designSystems`

A list of design systems. Default: `[]` (also when the application has no such file: the fallback
`DesignSystemDefinitionsService::DEFAULT_DESIGN_SYSTEMS`).

| Key | Meaning | Default |
|---|---|---|
| `key` | design system key; the rules of project keys; unique; the URL segment of its files | required |
| `label` | display name | the key |
| `folder` | folder relative to the project root, as canvas folders; not absolute, no `..` segment; never a canvas folder | required |

```php
return [
    ['key' => 'app', 'label' => 'App', 'folder' => 'design/_systems/app'],
];
```

### `api.php` — `DesignStudio.api`

| Key | Meaning | Default |
|---|---|---|
| `contentBasePath` | path of the content routes, without a trailing slash | `/api/admin/designStudio/content` |

### `content.php` — `DesignStudio.content`

| Key | Meaning | Default |
|---|---|---|
| `boardMaximumBytes` | largest board file read; a larger file is left out with a warning | `16 * 1024 * 1024` |
| `canvasJsonMaximumBytes` | largest `canvas.json` read; a larger file is refused | `4 * 1024 * 1024` |
| `assetMaximumBytes` | largest asset file (image under `<canvas folder>/assets/`) and design system file (stylesheet, font, image, theme file) delivered; a larger file is not delivered | `5 * 1024 * 1024` |

### `statuses.php` — `DesignStudio.statuses`

A list of status keys in display order. The first is the status of a board without a stored one. Default:
`['DRAFT', 'IN_REVIEW', 'CHOSEN', 'REJECTED']`. Labels and colours belong to the frontend. A status key is stored in a
column of 32 characters.

### `retention.php` — `DesignStudio.retention`

| Key | Meaning | Default |
|---|---|---|
| `threadIdleDays` | a thread without activity is deleted after this many days | `180` |
| `expiryWarningDays` | threads expiring within this many days are listed as expiring | `14` |
| `decisionIdleDays` | idle days after which a decision thread is deleted; `null` = never | `null` |

### `storage.php` — `DesignStudio.storage`

| Key | Meaning | Default |
|---|---|---|
| `store` | name of the object store | `design-studio` |
| `thumbnailStore` | name of the object store for thumbnails (full picture, small and preview copy); `null` = `store` | `null` |
| `prefix` | key prefix inside the store | `design-studio` |

Object keys: `<prefix>/snapshots/<contentHash>.html`, the snapshot files of a commented state
(`<prefix>/snapshots/assets/<blob hash>` — asset files and design system files —, `<prefix>/snapshots/<contentHash>.assets.json`,
`<prefix>/snapshots/<contentHash>.<dependenciesHash>.assets.json`, `<prefix>/snapshots/themes/<themeHash>.html`,
`<prefix>/snapshots/designSystems/<designSystemHash>.json`, `<prefix>/snapshots/designSystems/states/<dependenciesHash>.json`,
`<prefix>/snapshots/themes/<themeHash>.files.json`,
see [Commented states](#commented-states-what-a-thread-keeps)), `<prefix>/thumbnails/<thumbnailKey>.png` and
`<prefix>/thumbnails/<thumbnailKey>-w120.png`, and a preview for middle zoom levels, at most 640 px wide, as
`<prefix>/thumbnails/<thumbnailKey>-w640.webp` (`.jpg` where Imagick has no WebP). The canvas loads the full PNG only
when a board is drawn wider than 800 px; a thumbnail stored before previews existed gets its preview on first request.
A thumbnail exists once its full picture is stored (the row is written then); the small and the preview copy are
stored afterwards, each on its own, and one that could not be stored is made on its first request. A full picture
that is already in the store is not uploaded again.

### `renderer.php` — `DesignStudio.renderer`

| Key | Meaning | Default |
|---|---|---|
| `enabled` | `false`: no thumbnails are requested, rendered or shown | `false` |
| `endpoint` | `POST:<absolute URL>` or `POST:<path>` relative to the Argus base URL | `POST:/designBoardRenderer/thumbnails` |
| `endpointEnv` | name of an environment variable with an absolute URL that replaces the endpoint; `null` = none | `DESIGN_BOARD_RENDERER_ENDPOINT` |
| `tokenEnv` | name of the environment variable with the caller token (`X-Render-Token`); `null` or empty variable = no header | `DESIGN_BOARD_RENDERER_TOKEN` |
| `timeoutSeconds` | seconds one render call may take; a slower answer counts as unanswered and the picture is tried again later | `60` |
| `rendererVersion` | part of every thumbnail key; change it when the renderer's output changes and every thumbnail is rendered anew | `playwright-1.64.1` |

### `devices.php` — `DesignStudio.devices`

| Key | Meaning | Default |
|---|---|---|
| `devices` | device presets of responsive boards, in picker order: `key` (`a-z`, digits, `-`), `label`, `width` and `height` in CSS pixels (width 240 to 3840), `kind` `DESKTOP` / `TABLET` / `PHONE` | Desktop 1920×1080 and 1440×900, Laptop 1280×800, iPad Pro 12.9" landscape / portrait, iPad 10.9" landscape / portrait, iPhone 16 Pro Max, iPhone 16 / 15, iPhone SE, Android |
| `defaultFrameDeviceKeys` | frames of a responsive board when neither the board nor the canvas lists its own `devices` | `desktop-1440`, `ipad-10-portrait`, `iphone-16` |

## Canvas folder format

A canvas folder holds `canvas.json` and one HTML file per board.

```json
{
    "title": "Onboarding",
    "boards": {
        "welcome.html": { "x": 100, "y": 1100, "w": 390, "h": 844, "title": "Welcome" },
        "sign-in.html": { "x": 600, "y": 1100, "title": "Sign in" }
    },
    "notes": {
        "title-start": { "x": 100, "y": 1000, "text": "Start", "maxW": 900, "kind": "title" }
    }
}
```

How `DesignDirectoryReaderService` reads it:

- `boards` is required and must be an object; otherwise the read fails with a `BadRequestException`, as it does for
  invalid JSON or an oversized file. `title` is used as the canvas name when the configuration has no `label`.
- **Board key** = the key in `boards` = the file name in the canvas folder. It must be a plain file name (no path), must
  not start with a dot, must end with `.html` and must match one of the canvas' `boards` patterns (when there are any).
  Other entries are skipped silently.
- **Board fields:** `x`, `y` (default `0`), `w` (default `390`), `h` (default `844`), `title` (default: the board
  key). All numbers are read as integers.
- **Responsive boards.** `"responsive": true` on a board, or on the canvas for all its boards, or
  `<meta name="design-responsive">` in the board file marks a layout that adapts to the viewport width. `"devices":
  ["desktop-1440", "iphone-16"]` on the board, else on the canvas, else `defaultFrameDeviceKeys` names its frames
  (unknown keys are left out). `w` / `h` do not apply to a responsive board. Boards without the marker stay fixed, as
  before.
- **Route.** `"route": "/pricing"` on a board, or `<meta name="design-route" content="/pricing">` in its file, names its
  page in the site view (`/` = the start page). A route is a path without query or `..`; anything else is ignored.
- A board whose file is missing or larger than `boardMaximumBytes` is left out and reported in the canvas' `warnings`.
- **Sections** come from `notes`. With `sections` patterns in the configuration, a note is a section when its key
  matches one; without patterns, when its `kind` starts with `title`. Note fields: `x`, `y` (default `0`), `text`
  (the title; default: the note key), `maxW` (default `0` = unbounded).
- A board belongs to the lowest section title that is not below it (`section.y <= board.y`); the horizontal position
  plays no part. Section titles without a board are left out. A board above every section title has no section.
- Boards are ordered top to bottom, then left to right; sections top to bottom. `displayOrder` starts at 1.
- Positions are shifted so that the smallest `x` and the smallest `y` of the selected boards and sections are `0`.
- Content hashes are cached per folder and validated against modification time and size of each file, so an unchanged
  canvas is read without opening its board files.

### Responsive boards

A responsive board is one file shown at several viewport widths:

- **Canvas.** One frame per frame device, side by side, each with the device name and width above it, the same status,
  code and comments. The toolbar switches all frames between one screen (the device height) and the whole page (the
  height the renderer measured at that width; at most 8000 px on the canvas).
- **Focus view and present mode.** A device picker (the presets), landscape / portrait, a free width by the drag handle
  at the right edge and the device frame switch. A viewport wider than the screen is scaled down. The board runs as
  on the device: one screen high, the page scrolls inside it (fixed and sticky elements, `vh` units as on the device;
  the board route's `site=1` script reports the scroll position, pins and the marked region follow it). The chosen viewport
  stays while stepping through boards (also in present mode) and is reset when the focus view closes.
- **Comments.** A pin keeps the viewport it was placed in (`viewportWidth`, `viewportHeight`, `deviceKey` on the
  comment); `x` / `y` are positions in the page at that width. A pin is shown at its width only; the thread names its
  viewport and opens it. The design reference carries `viewport <w>x<h> [<device>]`, the console prints it after the
  position, and `app:design-studio:comments … --new=… --x --y --viewport=393x852 --device=iphone-16` sets it.
- **Thumbnails.** One picture per frame: the renderer gets the device width and height with `fullPage: true` and
  photographs the whole page. The frame width is part of the thumbnail key; a fixed board keeps its key. The
  renderer contract: [`renderer/README.md`](renderer/README.md).

### Site view: a canvas as a clickable website

The boards with a route are the pages of a website; `DesignStudioSiteScreen` (npm package, route `site(…)` of the
application's paths) shows one page at a time, full width in a chosen device (the device picker, rotation, free width
and device frame of the focus view), with its own URL per page (`…/site/pricing`: shareable, browser back / forward).

- **Links.** A click on `href="/pricing"`, a relative `href="pricing"`, or `href="board:pricing.html"` opens that
  board's page; `href="#faq"` scrolls the page; a link without a page shows "No page for /x"; external links
  (`https:`, `mailto:`, `//…`) are not followed. Forms are not submitted.
- **How.** The page is the board route with `site=1`: the board's own scripts removed (a canvas with board scripts
  keeps them), the studio's navigation script added, admitted by its hash in the CSP (`script-src 'sha256-…'`,
  `sandbox allow-scripts`, no same origin): it reports clicked links, the scroll position and the page height to the
  studio page by `postMessage`; inline handlers and `javascript:` URLs stay blocked. The page keeps the device's
  viewport height and scrolls itself.
- **Comments.** Pins are placed and shown on the page as on the canvas (page positions in the viewport they were
  placed in, the same threads); they move with the page's scroll position.
- **Routes.** `"route"` in canvas.json or `<meta name="design-route">`, one board per route (a second board with the
  same route loses it, with a warning). `/` is the start page; without it the site opens at the first page.

### Board scripts

A canvas with `'scripts' => true` in `DesignStudio.projects` keeps its boards' own scripts: timed sequences, an
`IntersectionObserver`, a small state machine for an app tour. Every other canvas is unchanged: its `<script>` elements
are removed before delivery.

```html
<script>
  setInterval(() => document.querySelector('.tour').classList.toggle('step-2'), 1000);
</script>
<script src="assets/tour.js"></script>   <!-- a script file of the canvas' assets/ folder -->
```

- **Where they run.** Canvas tiles and device frames, the focus view and present mode, the site view (next to the
  navigation script: links, scroll position and height are reported as before), and the thumbnails.
- **What the CSP allows.** `script-src 'unsafe-inline' <origin><contentBasePath>/assets/<project>/<canvas>/`: inline
  `<script>` elements (inline handlers and `javascript:` URLs too) and the canvas' own script files, nothing else;
  `connect-src 'none'`, `form-action 'none'`, `default-src 'none'`, no external host. The iframe and the CSP carry
  `sandbox allow-scripts`, never `allow-same-origin`: the board runs in an opaque origin without access to the studio
  page, its cookies, its storage or its token.
- **Script files.** `assets/<path>.js` is an asset like an image (same path rules, same `assetsHash`: a new version of
  the file reloads the board and renders its thumbnails anew). Use classic scripts (`<script src>`); a `type="module"`
  script file is fetched with CORS and refused in the opaque origin (inline module scripts work, imports between files
  do not).
- **What does not work.** No network (`fetch`, XHR, WebSocket, external scripts); no storage that survives a reload
  (`localStorage` and cookies throw or are empty in the opaque origin); no forms; no navigation of the studio page.
- **Thumbnails.** The studio sends `"scripts": true` to the renderer (the canvas' script files inlined as `data:` URLs);
  renderer 1.1.0 runs the scripts and takes the picture 300 ms after the load. An older renderer removes them: the
  thumbnail shows the board before its scripts ran. Thumbnails of a canvas with board scripts have keys of their own.

### Images: the `assets/` folder

A board can load images from `<canvas folder>/assets/` instead of embedding them as data URIs, so a photo used by many
boards is one file in the repository:

```html
<img src="assets/photos/start-hero-m.webp" alt="">
<img srcset="assets/photos/hero.webp 1x, assets/photos/hero@2x.webp 2x">
<div style="background-image: url('./assets/patterns/dots.svg')"></div>
```

- A reference is `assets/<path>` or `./assets/<path>`, relative to the canvas folder, in a `src`, `href`, `poster` or
  `srcset` attribute or in a CSS `url(…)` (inline style or `<style>`). A browser that opens the board file from disk
  resolves it by itself; the studio rewrites it on delivery (`DesignBoardAssetsService`).
- File types: `webp`, `png`, `jpg` / `jpeg`, `gif`, `avif`, `svg`, and `js` (runs only on a canvas with board
  scripts). Path segments consist of letters, digits, `.`, `_`
  and `-`, and none starts with a dot (no `..`, no dotfiles). The file must resolve (symbolic links included) to a
  place inside `assets/` and be at most `assetMaximumBytes`. Anything else stays unresolved, and the image is missing.
- **Versions.** The board version stays the git blob hash of the board file. The asset files a board references have a
  version of their own, the board's assets hash; it goes into the board's dependencies hash (URL parameter `assetsHash`),
  which is part of the board's `htmlUrl` and of its thumbnail key, so
  replacing a photo reloads the boards that show it and renders their thumbnails again. Boards without assets keep the
  thumbnails they had.
- **Delivery.** In the iframe, each reference points at the asset route with the content token and the file's version
  (`…/assets/<project>/<canvas>/<path>?token=…&v=<blob hash>`). The thumbnail renderer gets the files embedded as data
  URIs; it still loads nothing from the network.
- **Commented versions.** When a thread starts, the referenced files are kept in the object store, content-addressed by
  their blob hash, with a manifest of the state's paths. The commented state is then shown with the images it had,
  also when only an image changed and the board file did not; a file the snapshot did not keep (no store configured,
  or the thread is older than this feature) is shown as it is in the checkout. See
  [Commented states](#commented-states-what-a-thread-keeps).

## Design systems

A design system is a folder of the checkout with stylesheets, fonts, images and theme files that several canvases
share. It is declared in `DesignStudio.designSystems` and named by a project or a canvas (`'designSystem'`, the canvas
wins, `null` = none). A canvas without a design system is delivered exactly as before: same URLs, revision, CSP,
dependencies hash and thumbnail keys. A design system folder is never a canvas.

```
design/_systems/app/
  design-system.json        optional: {"styles": ["tokens.css", "base.css", "components.css"]}
  styles/*.css              the stylesheets, directly in styles/
  fonts/*                   woff2, woff, ttf, otf
  images/*                  the image types of asset files (never js); subfolders allowed
  themes/<name>.css         a theme file; themes/<name>.dark.css its dark look (optional)
```

- **Order.** `design-system.json` `styles` names the stylesheets in cascade order (names relative to `styles/`).
  Without the file, or when it is not valid JSON or `styles` is not a list, every `.css` file of `styles/` counts, in
  name order (a warning names the problem). A listed name that is no plain stylesheet name or is missing is left out
  with a warning.
- **Referenced files.** A stylesheet references fonts and images as `url(../fonts/<path>)` and
  `url(../images/<path>)` (quotes optional; a query is dropped, a fragment kept). The files the stylesheets reference
  count for the board's state (design system hash); a missing or undeliverable one is a warning that names the
  referring file. Stylesheets cannot import each other: list them in `design-system.json`.
- **Files a theme needs.** A theme — a theme of the application's provider or a theme file — refers to fonts and logos
  of the design system the same way: `url(../fonts/<path>)`, `url(../images/<path>)`, subfolders allowed
  (`url(../fonts/brand-a/Inter-Regular.woff2)`, so two files of the same name from two sources can live side by side).
  On a canvas with a design system these references resolve against the folder like a board's asset references, also
  when no stylesheet names the file: in the browser they point at the design system route with the file's version,
  for the renderer, the SVG and the HTML export they are embedded as `data:` URIs. Only the files the shown theme and
  the stylesheets reference are read; never the whole `fonts/` folder. Their versions belong to the theme's state:
  the theme hash covers them (see the table under [Commented states](#commented-states-what-a-thread-keeps)), so a
  changed font of one theme gives new URLs and thumbnails for that theme only. A reference to a missing file, or to a
  path outside the rules (`..`, a dot segment, a type outside the allow-list), stays as written and is a warning on
  the canvas view (one per file and theme, read when the canvas view is built; the revision poll reads no files for
  it). A path with a character outside letters, digits, `.`, `_`, `-` and `/` (a space) is no reference at all and
  stays as written. On a canvas without a design system the theme is delivered exactly as the provider answers it.
- **Paths.** The rule of asset files: plain segments of letters, digits, `.`, `_` and `-` (a file name with a space is
  refused), no dotfile, no `..`, no symbolic link out of the folder, at most `assetMaximumBytes`; subfolders below
  `fonts/` and `images/` are allowed. `design-system.json` is limited by `canvasJsonMaximumBytes`.
- **Later versions.** The entries `components`, `runtime` and `tokens` are ignored without a warning; any other unknown
  entry of the folder is ignored with a warning. Dotfiles are ignored silently.
- **Warnings** of the folder appear with the warnings of every canvas that uses it.

**Delivery to the browser.** The board gets one element right after the theme element (which stays first in `<head>`),
before the board's own styles:

```html
<style data-design-system>@layer design-tokens, design-system;
@import url("<contentBasePath>/designSystems/app/styles/base.css?token=…&v=<blob hash>&designSystemHash=<hash>") layer(design-system);
</style>
```

The board's own rules are outside any layer and therefore win over the design system's. The layer `design-tokens` is
declared first and stays empty in this version. The stylesheet route rewrites `url(../fonts|images/…)` to the design
system route with the file's version. The CSP of a board on a canvas with a design system adds exactly
`<origin><contentBasePath>/designSystems/<key>/` to `style-src`, `font-src` and `img-src`.

**Delivery to the renderer and exports.** Thumbnails, the SVG export and the HTML export get one self-contained
document: each stylesheet inlined as `@layer design-system { … }` inside the same `<style data-design-system>`, fonts
and images the stylesheets reference as `data:` URIs, and the theme the renderer receives with the files it references
as `data:` URIs. The renderer is unchanged and loads nothing. Such a document can be large (fonts and images as base64,
about 4/3 of their size): a renderer of the application's own must accept the request body (the bundled one takes up
to 32 MB, [renderer/README.md](renderer/README.md)) and, when it looks for the theme element, keep finding it by
`style[data-design-theme]` (the design system element follows it).

**Themes from files.** `themes/<name>.css` is a theme with the id `<name>` (lower case, digits, `-`, `_`; label = id),
`themes/<name>.dark.css` its dark look (`<name>:dark`; without it the dark mode shows the light file). The themes route
with `projectKey` and `canvasKey` lists the provider's themes first, then the theme files of the canvas' design system.
When a theme file has the id of a provider theme, the provider's theme is used and the canvas view shows a warning.
The style of a theme file is `<style data-design-theme>` with the file's content (`</style` escaped); its references
follow the rule of every theme (Files a theme needs above), its theme hash is computed as for provider themes. `hasThemes` of the overview stays the provider's; the canvas view's
`hasThemes` is true when the provider offers themes or the canvas' design system has theme files.

**State.** On a canvas with a design system every board's dependencies hash covers its asset files and the design
system files it is delivered with (stylesheets in order, referenced fonts and images); see
[Commented states](#commented-states-what-a-thread-keeps). Changing a stylesheet, a referenced file or the order reloads
the open page and gives new thumbnails; a theme file and the files a theme references are covered by the theme hash.

## API routes

Paths are relative to the route prefix of the application's controllers.

### `DesignStudioCanvasesControllerTrait`

| Verb | Path | Purpose |
|---|---|---|
| GET | `/overview` | projects with canvases (board count, open threads, decisions), status keys, renderer and theme flags, retention numbers |
| GET | `/themes` | themes of the theme provider; query `search`; with `projectKey` and `canvasKey` the themes of that canvas (the provider's, then the theme files of its design system) |
| GET | `/canvases/{projectKey}/{canvasKey}` | the canvas view; query `theme` (default: the canvas' reference theme). Deletes expired threads when that has not happened within the last day |
| GET | `/canvases/{projectKey}/{canvasKey}/revision` | fingerprint of board files, asset files, design system files, positions, sections, comments and statuses and of the style of the theme the page shows, for polling; query `theme` (as for the canvas view; default: the canvas' reference theme) |
| POST | `/canvases/{projectKey}/{canvasKey}/thumbnailRenderRequests` | files or refreshes the render request for the missing thumbnails (body `theme`, `priorityBoardKeys`) and answers the canvas view; without a renderer nothing is filed |
| PATCH | `/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/status` | sets the board status (body `status`) and stores the board version and the dependencies hash it was set on |
| POST | `/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/svgExports` | exports the board of the checkout as SVG through the renderer (renderer 1.2.0; body `theme`, `region` `{x, y, width, height}`, `device`); answers the SVG, its size and gzip size, the raster picture's size (WebP and PNG), the share of differing pixels and a comparison picture; nothing is stored. The board is named by file name or code |

### `DesignStudioCommentsControllerTrait`

| Verb | Path | Purpose |
|---|---|---|
| GET | `/canvases/{projectKey}/{canvasKey}/comments` | thread roots and replies of the canvas, oldest first; query `onlyOpenThreads`, `sinceId`. Includes threads on boards that are not in the checkout |
| GET | `/comments/expiring` | thread roots that expire within the warning time |
| POST | `/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/comments` | starts a thread (body `text`, optional `x`, `y`, `viewportWidth`, `viewportHeight`, `deviceKey`, `isDecision`, `theme`: the theme the commenter sees, default the canvas' reference theme) and keeps the commented state (board file, asset files, theme style) |
| POST | `/comments/{designStudioCommentId}/replies` | adds a reply (body `text`) |
| PATCH | `/comments/{designStudioCommentId}` | changes the text (author only) and / or the decision flag |
| POST | `/comments/{designStudioCommentId}/resolve` | resolves the thread, optionally after a last reply (body `replyText`) |
| POST | `/comments/{designStudioCommentId}/reopen` | reopens the thread |
| POST | `/comments/{designStudioCommentId}/keep` | counts as activity: the thread's expiry starts again |
| DELETE | `/comments/{designStudioCommentId}` | deletes a comment; a thread root with its replies |

Comments written through the API have the author kind `USER`. A comment text has at most 10,000 characters.

### `DesignStudioContentControllerTrait`

| Verb | Path | Purpose |
|---|---|---|
| GET | `/boards/{projectKey}/{canvasKey}/{boardKey}` | the board HTML for the sandboxed iframe in the state the URL names; query `token` (required), `contentHash`, `assetsHash`, `theme`, `themeHash`, `site=1` (the site view: with the navigation script), `scripts=1` (set by the canvas view for a board whose scripts run; keeps cached copies apart) |
| GET | `/thumbnails/{thumbnailKey}` | a thumbnail; query `token` (required), `size` (`full` PNG, `small` PNG, `preview` WebP / JPEG) |
| GET | `/assets/{projectKey}/{canvasKey}/{assetPath}` | an image of the canvas' `assets/` folder; query `token` (required), `v` (the file's blob hash: the checkout's file when it matches, else the copy kept with a commented version) |
| GET | `/designSystems/{designSystemKey}/{filePath}` | a stylesheet, font or image of a design system (`styles/…`, `fonts/…`, `images/…`); query `token` (required), `v` (the file's blob hash, as for asset files), `designSystemHash` (stylesheets: the state whose file versions the rewritten references name; without it the checkout's state, not immutable) |

The canvas view carries ready-made URLs (`htmlUrl`, `thumbnailUrl`, `thumbnailSmallUrl`), including the token. `htmlUrl`
carries `assetsHash` for a board that pulls in files and `theme` with `themeHash` when a theme applies; a board without
asset files and without a theme, on a canvas without a design system, has the parameters it had before. The parameter
keeps the name `assetsHash` but carries the board's **dependencies hash** (`dependenciesHash` of the board view): on a
canvas without a design system that is exactly the assets hash, on a canvas with one it also covers the design system
files. A URL with another `assetsHash` or `themeHash` (a thread's state) is answered with what the thread kept
([Commented states](#commented-states-what-a-thread-keeps)).

**Overriding the board action.** An application that overrides `getBoardHtml()` of the trait delivers the state its URL
names the same way: the theme style from `DesignBoardContentService::getThemeStyleForBoardState($requestDto->theme,
$requestDto->themeHash, $canvasDefinition)` (not `getThemeStyleForReference()`), the asset files from
`DesignBoardAssetsService::findAssetReferencesForBoardVersion(…, $requestDto->assetsHash)`, and the cache decision from
the trait's `isBoardHtmlImmutable()`. On a canvas with a design system the requested `assetsHash` is a dependencies
hash: the override takes the design system state from `DesignSystemDeliveryService::findDesignSystemStateForBoardState()`
and the assets hash inside it from `findAssetsHashForBoardState()`, inserts the element of
`buildDesignSystemStyleForBrowser()` and passes the design system path to the CSP; the trait's `getBoardHtml()` shows
the order. Since 0.10.0 the action no longer takes `DesignThemeProviderService` (breaking
for such an override only).

## Console commands

All commands run as the framework's account for CLI operations (`CLI_DEFAULT_ACCOUNT_ID_FOR_CLI_OPERATIONS`). That
account must pass the access policy. Boards are the files of the checkout the command runs in.

| Command | Arguments | Options | Purpose |
|---|---|---|---|
| `app:design-studio:show` | `[project] [canvas]` | `--board=<file>`, `--open` | without both arguments: the overview; with them: the canvas by section (board, version, status, open threads, warnings; `(board changed since status)` / `(assets changed since status)` when the board file or what it pulls in — an asset file, a design system file — changed after the status was set); `--board`: one board with its threads, each thread root marked `(board changed since)` and / or `(assets or theme changed since)` (what the board pulls in, or the current style of the thread's theme, differs from the thread's state); `--open`: only boards with open threads |
| `app:design-studio:comments` | `project canvas` | list: `--open`, `--board=<file>`, `--sinceId=<id>`; new thread: `--new=<text> --board=<file> [--x --y] [--viewport=<w>x<h> [--device=<key>]] [--decision] [--theme=<reference>]` (the theme the thread is written in, as the create route: default the canvas' reference theme, also a theme file of its design system; an unknown theme counts as none); actions: `--reply=<id> --text=<text>`, `--resolve=<id> [--text=<text>]`, `--reopen=<id>`, `--keep=<id>`, `--delete=<id>`; `--as=<name>` (default `Agent`) | lists threads grouped by board (a thread root with a stored theme shows `theme <reference>`), or performs one action. Comments are written with author kind `AGENT` |
| `app:design-studio:comments-poll` | `project canvas` | `--sinceId=<id>` (default `0`), `--wait=<seconds>` (default `0`) | prints comments newer than the id, optionally waiting for one (looks every 5 seconds), then `sinceId=<newest id>` to continue from |
| `app:design-studio:decisions` | `project canvas` | — | the decisions log (decision threads with their replies) as Markdown |
| `app:design-studio:status` | `project canvas board status` | `--as=<name>` (default `Agent`) | sets the review status of a board |
| `app:design-studio:theme` | `[theme]` | `--search=<text>` | without argument: lists the themes of the provider; with a theme reference: prints its `<style>` element (theme files of design systems are not listed here) |
| `app:design-studio:thumbnails` | `project canvas` | `--theme=<reference>`, `--render` | reports how many pictures (fixed boards and device frames of responsive boards) have a thumbnail in the look and the newest render request with its failed pictures; warns when the theme provider answers a different style on each call; `--render` files a request for the missing ones |
| `app:design-studio:export` | `project canvas board` | `--format=svg\|html`, `--theme=<reference>`, `--out=<file>`, `--region=x,y,width,height`, `--device=<key>`, `--raster-out=<file.webp\|.png>`, `--comparison-out=<file.png>` | exports a board (file name or code) as SVG through the renderer (renderer 1.2.0) and prints the SVG's size (and gzip size) next to the raster picture's as WebP and PNG and the share of pixels that differ from the raster picture. See "Exporting a board as SVG". `--format=html` writes the delivered board as one self-contained HTML file without the renderer (default `<board>[-<theme>].html`; `--region`, `--device`, `--raster-out`, `--comparison-out` are refused) |
| `app:design-studio:prune` | — | `--dryRun` | deletes expired threads (or reports them) and lists the ones expiring soon |

Examples:

```bash
php bin/console app:design-studio:show app onboarding
php bin/console app:design-studio:comments app onboarding --open
php bin/console app:design-studio:comments app onboarding --new="Spacing above the button" --board=welcome.html --x=120 --y=640
php bin/console app:design-studio:comments app onboarding --resolve=42 --text="done" --as="Design agent"
php bin/console app:design-studio:status app onboarding welcome.html IN_REVIEW
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --theme=brand:1:dark --out=welcome.svg --comparison-out=welcome-comparison.png
php bin/console app:design-studio:export app onboarding welcome.html --format=html --theme=ocean
```

### Exporting a board as HTML

`--format=html` writes the board as the studio delivers it, in one file that loads nothing: `<script>` elements removed
(unless the canvas runs board scripts), asset files, the theme and the design system inlined (stylesheets inside
`@layer design-system { … }`, fonts and images as `data:` URIs). It needs no renderer. `--theme` defaults to the
canvas' reference theme (also a theme file of its design system); the default file name is `<board>[-<theme>].html`.
The command prints the file's size and the design system. On a canvas without board scripts the file starts its
`<head>` with a `<meta http-equiv="Content-Security-Policy">` (`DesignStudioBoardExportsService::EXPORT_CONTENT_SECURITY_POLICY`:
only inline styles and `data:` images, fonts and media), so inline event handlers and `javascript:` URLs that stay in
the markup do not run when the file is opened from disk, and nothing is loaded from outside it. A canvas that runs
board scripts exports them without that policy; such a file is untrusted HTML like the board file itself.

### Exporting a board as SVG

`app:design-studio:export` (and the "SVG" button of the focus view) sends the board of the checkout — asset files
inlined, in the theme, optionally a region and the device frame of a responsive board — to the renderer's `vector`
job (renderer 1.2.0; `renderer/README.md`). Chromium prints the board as a PDF of exactly its size, `pdftocairo`
converts it to SVG.

- The file needs nothing outside itself and shows in an `<img src="….svg">`: text is drawn as glyph outlines (no font
  needed, not selectable), pictures are embedded, `width` / `height` are the board's (or the region's) pixels.
- What a PDF cannot hold is lost or simplified: `backdrop-filter` (glass), some blend modes and filters; edges can sit
  1–2 px apart. The command prints the share of pixels whose colour differs from the raster picture of the same
  version; `--comparison-out` writes raster | SVG | differing pixels in red.
- Photos, maps and gradients stay raster inside the SVG: such a board's SVG is larger than its WebP. The command prints
  both sizes (and the SVG's gzip size, as a web server sends it) so the reader picks SVG or WebP per board;
  `--raster-out` writes the raster picture of the same version.
- The SVG carries no element ids of the board (the PDF path loses the document structure): parts cannot be addressed
  for animation by the board's ids.
- The endpoint is the configured thumbnails endpoint with `/thumbnails` replaced by `/vector`; an older renderer answers
  404 ("it needs renderer 1.2.0").

## Review state and retention

**Threads.** A thread root names project, canvas, board and the content hash of the board version (and, since 0.10.0,
its dependencies hash and theme: [Commented states](#commented-states-what-a-thread-keeps)); replies point to their
root. Resolving, reopening and the decision flag live on the root. Deleting a root deletes its replies (database
cascade) and its snapshot when no other thread uses it. Only the author's account may change a comment's text.

**Statuses.** One row per board that has a status other than the default. A stored status that is no longer in the
configured list is shown as the default status. The canvas view reports `hasChangedSinceStatus` when the board file has
another hash than at the time the status was set, and `hasDependenciesChangedSinceStatus` when the board's
dependencies hash (its asset files and, on a canvas with a design system, its design system files) differs from the
one stored with the status. A status stored without a
dependencies hash (no asset files then, or set by an earlier version) never raises the second flag.

### Commented states: what a thread keeps

A board as delivered is more than its file: the asset files it loads and the theme it is shown in. Three hashes name
that state:

| Hash | What it covers | Where |
|---|---|---|
| board version (`contentHash`) | the board file (git blob hash) | every comment and status, the URL |
| dependencies hash | what the delivered board pulls in: on a canvas without a design system exactly its asset files (`assetsHash`); with one `sha1("assets <assetsHash or ->\ndesignSystem <key> <designSystemHash>")` | `DesignStudioBoardView::$dependenciesHash`, a thread root, a status, the thumbnail key, the URL as `assetsHash` |
| design system hash | the design system files a board is delivered with: SHA-1 over the stylesheets in cascade order and the referenced fonts and images (path and blob hash) | the stylesheet URLs as `designSystemHash`, a kept manifest |
| theme hash | the theme's `<style>` element (`DesignThemeProviderService::computeThemeHash()`); on a canvas with a design system, when the style references files of it, `sha256(<style> + "\n" + one "<path>:<blob hash or ->" line per referenced file, in path order)` (`DesignCanvasThemesService::computeThemeHashOfFiles()`); without such references exactly the style's hash | `DesignStudioCanvasView::$themeHash`, a thread root (with `themeReference`), the URL as `themeHash` |

- **A theme's files.** On a canvas with a design system the theme a thread keeps includes the design system files its
  style references: the blobs (`snapshots/assets/<blob hash>`) and their versions
  (`snapshots/themes/<themeHash>.files.json`), stored only when all of them could be kept. "Show the commented version"
  then delivers the commented fonts and logos after they changed in the checkout.
- **Starting a thread** stores the three on the root (`contentHash`, `dependenciesHash`, `themeReference`, `themeHash`)
  and keeps, when a store is configured: the board file (`snapshots/<contentHash>.html`), each asset file
  (`snapshots/assets/<blob hash>`), the manifest of the state (`snapshots/<contentHash>.<dependenciesHash>.assets.json`,
  written by the first thread on that state, only when the files read then still are that state), the manifest of the
  board version as before (`snapshots/<contentHash>.assets.json`, written once per version) and the theme style
  (`snapshots/themes/<themeHash>.html`, once per style). The create route takes the theme the commenter sees in `theme`
  (default: the canvas' reference theme; an unknown theme counts as none). On a canvas with a design system it also
  keeps each stylesheet and referenced file (`snapshots/assets/<blob hash>`, shared with asset files), the manifest of
  the design system state (`snapshots/designSystems/<designSystemHash>.json`) and the reference from the dependencies
  hash to it (`snapshots/designSystems/states/<dependenciesHash>.json`), only when the files read then still are that
  state.
- **Delivering a state.** The board route answers the state its URL names. A `contentHash` that is not the checkout's
  comes from the board snapshot. An `assetsHash` that is not the checkout's current one takes the asset files from the
  manifest of that state, else from the manifest of the board version (threads written by an earlier version), else from the
  checkout — also when the board file itself is unchanged. A `themeHash` that is not the current style's delivers the
  style kept under it when there is one, else the current style. On a canvas with a design system an `assetsHash` that
  is not the checkout's dependencies hash delivers the design system state kept under it (its stylesheet URLs carry
  that `designSystemHash`, and the stylesheet route rewrites references to the kept file versions); without a kept
  state the checkout's design system is delivered. A state that cannot be delivered completely is answered, but not as
  immutable.
- **The page** shows on a thread "Board changed since" (another board version) and, separately, "Assets or theme
  changed since" (another dependencies hash or theme hash), and offers "Show the commented version": the board's URL
  with the thread's values. A thread without the new values (no asset files or theme then, or written by an earlier version)
  is never flagged for them; its commented version keeps the current look.
- **Deleting** the last thread of a state deletes the state's manifest; the last thread of a board version deletes the
  board snapshot and the version's manifest. Asset files, design system files and manifests, and theme styles stay: they are content-addressed and may be
  shown by other states.
- **Revision.** The canvas revision includes each board's dependencies hash (its assets hash on a canvas without a
  design system) and the hash of the theme the page shows (the
  revision route takes `theme` like the canvas route; only that theme is asked for), so a replaced image or a changed
  theme style reloads an open page. A canvas without asset files and without a theme has the revision it had before.

**Activity and expiry.** `lastActivityAt` on the thread root is the clock. Starting a thread, a reply, a text or
decision change, resolve, reopen and keep set it. A thread idle longer than `threadIdleDays` is deleted. A decision
thread is never deleted while `decisionIdleDays` is `null`; with a number it is deleted after that many idle days.

**When expiry runs.** Opening a canvas (the canvas view) deletes expired threads when that has not happened within the
last 24 hours (a cache marker), so no scheduled job is needed. `app:design-studio:prune` does the same on demand. The
prune runs without account rights.

**Thumbnails.** A thumbnail belongs to a board version in a look: its key is the SHA-256 of content hash, theme hash and
renderer version. A changed board, changed theme CSS or a new renderer version simply has no thumbnail yet; nothing is
invalidated. Thumbnail rows can be deleted at any time and are rendered again on demand.

**Render requests: one message per picture.** At most one open request per canvas and theme hash. Filing a request
lists its pictures — every fixed board and every device frame of a responsive board without a thumbnail, the boards on
screen first — in `DesignStudioThumbnailRenderPictures` (one row each) and dispatches one
`RenderDesignStudioThumbnailMessage` per picture in that order. Each consumer process renders one picture at a time; no
picture waits for another. A picture reads its board from the worker's checkout: a board changed since the request was
filed is rendered in its current version, a board that is gone is skipped.

**A failing picture never blocks the others.** A failed try — the renderer busy or unreachable (401, 404, 429, 502 to
504, transport, no answer within `timeoutSeconds`), a render or store that throws or times out, an answer that is no
image — is dispatched again with a delay (30 s, 60 s, 120 s, 240 s, plus up to 10 s jitter) for at most 5 tries; a
busy renderer shows the request as `WAITING_FOR_RENDERER` meanwhile. After the last try, or at once when the renderer
refuses the picture (e.g. HTTP 400), the picture is `FAILED` with its reason: on its row, in the request's
`failedBoards` (one line per picture) and in `lastError` (`k picture(s) failed: <board>: <error>; …`). Each picture
reaches its final status exactly once (compare-and-set; a redelivered or duplicate message changes nothing).

**The request closes when its pictures add up:** done, failed and skipped against the total. It is `DONE` when it
stored a picture or ended without an error, `FAILED` when it ends with an error and stored none. The canvas view
carries `thumbnailPictureCount`, `renderRequestFailedBoards` (failed pictures still missing, with their errors) and
`isThemeStyleUnstable`; the canvas shows progress while the request runs, "n of m, k failed" with the reason per
picture afterwards, and files no new request on its own after a failed or incomplete one. Its retry button and
`app:design-studio:thumbnails --render` file a new request, which dispatches only the pictures still missing — the
failed ones (and boards changed since).

**Theme provider that answers another style on each call** (an embedded picture with its encode time, a random id):
every call names another look, so no thumbnail ever matches. The canvas view (`isThemeStyleUnstable`,
`renderRequestError` "the theme returns different styles on each call"), the canvas and `app:design-studio:thumbnails`
(a warning) name it; no request is filed. A worker that sees it on a filed request ends the request `FAILED` with that
reason; a theme whose style really changed since the request was filed ends it with "the theme changed since the
request was filed".

**Where a picture stands.** Each picture row keeps its tries (`attempts`), the reason of the last failed one
(`lastError`) and when its next try is due (`nextAttemptAt`, set with the delayed retry). `app:design-studio:thumbnails`
lists every queued or failed picture with these and `k picture(s) waiting for a retry until <time>`. Every check of a
picture (its board, its existing thumbnail, the existence check, upload and copies in the thumbnail store) belongs to
its try: a throw is that picture's failed try.

**Pictures no consumer took.** A picture still `QUEUED` without any try 120 s after it was written (dispatched while the
workers restarted, routed to a transport no consumer reads, or lost) is dispatched again once by the console status and
by a look at the canvas; the console names it.

**Lost requests.** Every picture message (a retry too) and every stored thumbnail writes the request (its modified
time); an open request without any write for 5 minutes counts as lost: opening the canvas closes it as `FAILED` and
files a new one.

## Security

- **Access.** Every API action asks `DesignAccessPolicyService::canView()` and answers 403 otherwise. The database
  repositories apply the same rule as read rights (which also gate writes), so an account that may not view the studio
  gets no row. Comment, status and decision rights are checked by the services.
- **Content token.** The two content routes are public at the firewall. They require the `token` query parameter: a JWT
  with the scope `designStudioContent` and the account id, created for the viewer of the canvas view. Issue time and
  expiry are quantised to half-hour windows (a token is valid for 30 to 60 minutes and is the same for every request of
  a window, so URLs stay stable and the browser cache works). The token's account is loaded and must still pass
  `canView()`. Every failure answers 404.
- **Sandboxed delivery.** Board files are untrusted HTML. `<script>` elements are removed before delivery (a canvas
  with board scripts keeps them: `script-src 'unsafe-inline'` plus its own asset path, `sandbox allow-scripts`, see
  Board scripts), and the answer carries a Content Security Policy: `default-src 'none'`, `script-src 'none'`, `connect-src 'none'`,
  `form-action 'none'`, `base-uri 'none'`, `frame-ancestors 'self'`, `sandbox`, styles inline and from
  `https://fonts.googleapis.com`, fonts from `https://fonts.gstatic.com` and `data:`, images as `data:` / `blob:` and from
  the application itself (`'self'` and the request's origin: the asset route). Thumbnails are sent with
  `default-src 'none'; sandbox`, asset files with `default-src 'none'; style-src 'unsafe-inline'; img-src data:;
  sandbox` (an SVG opened directly runs and loads nothing). All carry `X-Content-Type-Options: nosniff` and
  `Referrer-Policy: no-referrer`; boards and thumbnails `Cross-Origin-Resource-Policy: same-origin`, asset files
  `cross-origin` (they are loaded by the sandboxed iframe, whose origin is opaque).
- **Caching.** A board URL with a `contentHash` is answered with `Cache-Control: private, max-age=31536000, immutable`
  only when it names what is delivered: for a board that pulls in files (asset files, design system files) together with the dependencies hash (parameter
  `assetsHash`) of what is delivered,
  with a `theme` only together with the `themeHash` of the style delivered (a theme without `themeHash`, or a state
  whose files or style were not kept, is answered `private, no-cache`). Every thumbnail URL and an asset URL with `v`
  are immutable as well; other board and asset URLs are `private, no-cache`. Both carry an ETag.
- **Path restrictions.** Project and canvas keys are validated against a fixed pattern. A canvas folder must be
  relative, must not contain `..`, and must resolve (symbolic links included) to a place inside the project root. A
  board key must be a plain `.html` file name of the canvas. A requested version must be 40 hex characters; a snapshot
  is only delivered when its content hashes to the requested version. Snapshot and thumbnail object keys are checked
  against the module's own key shapes before the store is read: a requested `assetsHash` must be 40 hex characters
  before a state manifest is looked up, a `themeHash` 64 hex characters before a kept style is read; a kept style is
  only delivered when it hashes to the requested `themeHash`, and only with a `theme` in the URL. A kept style is a
  style the studio itself stored from the theme provider when a thread started; any viewer who may view the studio
  may request it by its hash, as any theme of the provider.
- **Asset paths.** Only image types, plain segments without a leading dot, resolved inside the canvas' `assets/`
  folder; a requested `v` must be 40 hex characters, and a kept copy is only delivered when it hashes to it.
- **Design system files.** Design system files are untrusted, like board files. Only `styles/<name>.css`,
  `fonts/<path>` (woff2, woff, ttf, otf) and `images/<path>` (the image types of asset files, never `js`) are served,
  with the path rule of asset files (plain segments, no dotfile, no `..`, resolved inside the design system folder,
  symbolic links included, at most `assetMaximumBytes`); `design-system.json`, theme files and every other entry are
  never served. The media type comes from the file extension through an allow-list (stylesheets
  `text/css; charset=utf-8`, fonts `font/*`, images the asset types), always with `nosniff` and
  `default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox`.
- **Cross-origin reads of design system files.** Only this route, and on it only stylesheets and fonts, answer with
  `Access-Control-Allow-Origin: *` and `Cross-Origin-Resource-Policy: cross-origin`: the board's sandboxed iframe has
  an opaque origin and fetches fonts in CORS mode. There is never an `Access-Control-Allow-Credentials` header; nothing
  of the answer depends on a cookie or a session; access comes from the content token in the URL alone. Images of a
  design system are answered as the asset route answers images (`Cross-Origin-Resource-Policy: cross-origin`, no
  `Access-Control-Allow-Origin`). Without a valid token the route answers 404 before any header of it is set, so a
  refused request carries no CORS header. A runtime script of a later version will be a classic script (no CORS
  fetch) and will get no `Access-Control-Allow-Origin`.
- **Design system versions.** A requested `v` must be 40 hex characters and a kept copy is only
  delivered when it hashes to it; a `designSystemHash` must be 40 hex characters, a kept manifest must hash to its name
  and name the requested design system. The URL is immutable when it carries `v` (a stylesheet also needs a resolved
  state); otherwise `private, no-cache`. Every failure answers 404.
- **Theme references to design system files.** A theme's `url(../fonts/<path>)` / `url(../images/<path>)` is resolved
  only for a path of the rule above with a type of the folder's allow-list (fonts: woff2, woff, ttf, otf; images: the
  asset image types, never `js`), resolved inside the design system folder (no symbolic link out of it); anything else
  stays as written, is limited by the board's CSP and is named in a canvas warning. The route delivers such a file by
  its path and version like any design system file; a kept version only when the stored copy hashes to `v`. A kept
  theme is delivered only when its style and the kept file versions hash to the requested `themeHash`.
- **Design system CSP.** A board on a canvas with a design system gets `style-src`, `font-src` and `img-src` widened by
  exactly `<origin><contentBasePath>/designSystems/<key>/`; `script-src`, `connect-src` and the sandbox stay. A canvas
  without a design system keeps its policy byte for byte.
- **No escape from a style element.** A stylesheet or theme file is placed inside a `<style>` element only with every
  `</style` written as `<\/style`, so its text cannot end the element and add markup. A stylesheet can still end its
  own `@layer` block early (that changes the cascade only). References in stylesheets are rewritten only for files of
  the design system's state; every other `url()` stays as written and is limited by the board's CSP.
- **Size limits.** `boardMaximumBytes`, `canvasJsonMaximumBytes` and `assetMaximumBytes` (see [Configuration reference](#configuration-reference)).

## Frontend

The React frontend of the studio is the npm package **`@mgamadeus/ddd-design-studio`** in [`web/`](web/README.md):
overview, project and canvas screens, the focus view, comment threads and review statuses, built on RTK Query and
`@mgamadeus/ddd-web`. It carries the same version number as this Composer package.

```bash
npm install @mgamadeus/ddd-design-studio
```

The application hands it its API client, router, UI primitives, session and texts through one provider and creates the
pages; the API prefix of the controllers from [step 5](#5-add-thin-controllers) is passed to
`createDesignStudioApi({ baseApi, apiPrefix })`. Installation, the provider contract, the Tailwind setup and a wiring
example: [`web/README.md`](web/README.md).

## Thumbnail renderer example

[`renderer/`](renderer/README.md) is a working example of the optional thumbnail renderer (a stateless Node service)
with the HTTP contract the module expects. Every release tag publishes it as
`ghcr.io/ddd-framework/ddd-design-board-renderer:<version>` (linux/amd64, workflow `.github/workflows/renderer-image.yml`).

## Tests

```bash
composer install
vendor/bin/phpunit
```

The suite runs without an application kernel and without a database (`tests/bootstrap.php` installs a minimal
container and registers the module's config directory).

The frontend package has its own checks (`web/README.md`, "Development"):

```bash
cd web
pnpm install
pnpm typecheck && pnpm test && pnpm build
```
