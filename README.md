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
- **Menus and copy keys (frontend)** — one context menu per board, selection, start-page item and thread (right click,
  "…", Shift+F10), and Cmd/Ctrl+C / +Shift / +Alt for links, design references and board codes; see the npm package's
  [web/README.md](web/README.md#context-menus-and-copy-keys).
- **Breadcrumb (frontend)** — Design Studio › project › group › canvas › board on the project page, the canvas page and
  in the focus view, with the same menus on right click; a host may hide it and take the trail into its own shell
  breadcrumb ([web/README.md](web/README.md#breadcrumb)).

## The model: directory versus database

The directory says what exists; the database stores only what people said.

| In the checkout (never stored) | In the database |
|---|---|
| Projects and canvases (config `DesignStudio.projects`) | Comment threads (`DesignStudioComments`) |
| Boards, their position, size, title (`canvas.json` + board files) | Board statuses (`DesignStudioBoardStatuses`) |
| Sections (title notes of `canvas.json`) | Thumbnails (`DesignStudioThumbnails`), a cache of render output |
| Board versions (computed from the file content) | Thumbnail render requests (`DesignStudioThumbnailRenderRequests`) |
| Board authors (`design-author` meta, `author` in `canvas.json`) | When the studio first saw a board version (`DesignStudioBoardVersions`) |
| Groups, descriptions, canvas status, cover boards (config, `canvas.json`) | Start page preferences and recent visits per account (`DesignStudioViewerStates`) |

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
- `mgamadeus/ddd` ^3.63.1 and `mgamadeus/ddd-argus` ^1.3.3 (installed as dependencies)
- A named store of the framework's object storage for snapshots and thumbnails (optional; see
  [Object storage](#7-object-storage))
- Imagick (optional): only for the reduced copies of a thumbnail (120 px PNG, 640 px WebP / JPEG preview, 1280 px and
  640 px WebP / JPEG covers); without it the full picture is delivered instead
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

Create the seven tables through the framework's schema diff (see the `ddd-database-schema-diff-specialist` skill in
`vendor/mgamadeus/ddd`):

- `DesignStudioComments`
- `DesignStudioBoardStatuses`
- `DesignStudioThumbnails`
- `DesignStudioThumbnailRenderRequests`
- `DesignStudioThumbnailRenderPictures`
- `DesignStudioBoardVersions` (0.13.0: when a board version was first seen; the start page's last change)
- `DesignStudioViewerStates` (0.13.0: start page preferences and recent visits, one row per account)

The studio works before the two 0.13.0 tables exist: the start page shows no board changes and the default
preferences, keeps nothing, and never fails because of them. The first failure per table and process goes to the issues
log at level `warning` (`IssuesLogService::logThrowable()`, as other modules log a pending table); an application whose
issues log keeps errors only does not see it. The dependable signal is the schema diff, which lists the missing tables.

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
                // start page (all optional):
                // 'group' => 'flows',         // a key of the project's `groups`
                // 'description' => 'From the first start to the first ride',
                // 'status' => 'in_review',    // draft, in_review, approved, built; omitted = derived from the boards
                // 'archived' => false,
                // 'coverBoards' => ['welcome.html', 'ONB-W2'],  // 1–3 board file names or codes
            ],
        ],
        // 'description' => 'Screens of the mobile app',
        // 'groups' => [
        //     ['key' => 'flows', 'label' => 'Flows', 'description' => 'Journeys from start to end'],
        //     ['key' => 'reference', 'label' => 'Reference', 'generated' => true],
        // ],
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
`config/app/Common/ObjectStorage.php` or through `PLATFORM_STORAGE_DESIGN_STUDIO_*` environment variables (credentials
come from the environment only). Any driver serves: the studio only writes, reads, deletes and checks objects
(`BasicObjectStorage`), so an application driver with the narrow contract (a gateway without listing or signed
addresses) works too. A runtime file kept for a commented state is streamed by a store with the full `ObjectStorage`
contract; a narrow store gets it in one request, so the store's request size limit bounds the runtime files a
commented state can keep (`runtimeFileMaximumBytes` allows 64 MiB):

```php
// config/app/Common/ObjectStorage.php
return [
    'stores' => [
        'design-studio' => ['driver' => 's3', 'endpoint' => 'https://objects.example.com', 'bucket' => 'design-studio'],
    ],
];
```

```env
PLATFORM_STORAGE_DESIGN_STUDIO_ACCESS_KEY_ID=...
PLATFORM_STORAGE_DESIGN_STUDIO_SECRET_ACCESS_KEY=...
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

The credentials of the second store come from `PLATFORM_STORAGE_DESIGN_STUDIO_THUMBNAILS_ACCESS_KEY_ID` / `_SECRET_ACCESS_KEY`;
the same values as `PLATFORM_STORAGE_DESIGN_STUDIO_*` work. Where uploads stall at the HTTP level, a store's
`httpVersion` (`'1.1'`) can be tried once the framework offers it. Keep the same bucket: thumbnails stored before are
looked up under the thumbnail store.

### 8. Optional: thumbnails (renderer, Messenger, worker)

Without a renderer the studio delivers no thumbnails and files no render requests; no worker is needed. To switch
thumbnails on:

**a) Configure the renderer** in the application's `config/app/DesignStudio/renderer.php` (copy the module file, keep
every key, set `enabled` to `true`). The module calls the endpoint through its Argus repo
`ArgusDesignBoardRenderedThumbnails`: a path is relative to the Argus base URL, an absolute URL is used as it is. The
token is read from the environment variable named in `tokenEnv` (default `DESIGN_STUDIO_RENDERER_TOKEN`) and sent as
`X-Render-Token`; the application's own bearer token is never sent to the renderer. The renderer service must know the
same token in `DESIGN_STUDIO_RENDERER_PRODUCTION_TOKENS` (or `…_DEVELOPMENT_TOKENS`): without any token it refuses to
start ([renderer/README.md](renderer/README.md) › "Environment").

The module posts JSON `{ "html", "width", "height", "themes": [{ "themeHash", "css" }] }` and reads `images[]` from the
answer, each with `themeHash` and a base64 PNG in `full`. A board with a code component that fails in the renderer is
answered `503` with `error` and, from renderer 1.3.1, `diagnostics`; the picture's `lastError` keeps both (see "What a
board with a code component gets").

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
| `canViewProject(?Account $account, DesignProjectDefinition $projectDefinition): bool` | see a project (start page; its canvases count as not found) | `canView()` |
| `canViewCanvas(?Account $account, DesignCanvasDefinition $canvasDefinition): bool` | see a canvas: left out of the start page, its search, recent visits and expiring threads; every route of it answers 404 — the canvas routes, the comment-id routes (reply, change, resolve, reopen, keep, delete: before the action), the board and asset routes and the thumbnails of its boards (a thumbnail shows when a board of a visible canvas has its content); the console commands follow it for the CLI account | `canView()` |
| `canComment(?Account $account): bool` | write, reply, resolve, reopen, delete comments | `canView()` |
| `canSetStatus(?Account $account): bool` | set a board status | `canView()` |
| `canDecide(?Account $account): bool` | set or clear the decision flag | `canView()` |
| `getAccountDisplayName(Account $account): string` | author name of comments and status changes | `Account <id>` |
| `getViewerRights(?Account $account): DesignStudioViewerRights` | what the canvas page offers (`viewerRights` of the canvas view: menus, status chips, comment controls greyed out otherwise); built from `canComment()`, `canSetStatus()`, `canDecide()` — override those, not this | the three answers |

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
| `description` | one line on what the project holds (start page); at most 160 characters, no line break | `null` |
| `groups` | list of canvas groups in display order: `key` (same rules as a canvas key, unique), `label` (required), `description` (one line, ≤ 160), `generated` (`true`: canvases a generator writes; the start page's type filter) | `[]` |
| `canvases[].group` | key of one of the project's `groups`; without it the canvas is listed under "Other canvases" (a project without groups lists its canvases without headings) | `null` |
| `canvases[].description` | one line on what the canvas is for; wins over `description` of `canvas.json` | `null` |
| `canvases[].status` | `draft`, `in_review`, `approved` or `built` (any case); omitted = derived from the board statuses (see below) | derived |
| `canvases[].archived` | `true`: shown as "Archived", dimmed and last in its group, counted apart from the status | `false` |
| `canvases[].coverBoards` | 1–3 board file names or board codes shown as the canvas' pictures (a tile shows three when there are three, else the first; a small tile the first); wins over `coverBoards` of `canvas.json`; a name of no board is a canvas warning | the first boards |

A configuration without any of the start page keys works as before: no groups, no descriptions, derived statuses, the
first boards as pictures.

**Derived canvas status** (a canvas without `status`), from the board statuses with the module's default keys: no
board → `DRAFT`; a board `IN_REVIEW` → `IN_REVIEW`; every board `CHOSEN` or `REJECTED` and at least one `CHOSEN` →
`APPROVED`; otherwise `DRAFT`. `BUILT` is never derived. An application with other `DesignStudio.statuses` keys sets
`status` per canvas.

An invalid or duplicate key, an unsafe folder, an unknown design system or a canvas folder that is (or lies inside) a
design system folder makes every read of the configuration fail with a `BadRequestException`; so do a group without
`label`, an unknown `group` or `status`, a description longer than 160 characters or with a line break, and
`coverBoards` that is not a list of one to three names.

### `designSystems.php` — `DesignStudio.designSystems`

A list of design systems. Default: `[]` (also when the application has no such file: the fallback
`DesignSystemDefinitionsService::DEFAULT_DESIGN_SYSTEMS`).

| Key | Meaning | Default |
|---|---|---|
| `key` | design system key; the rules of project keys; unique; the URL segment of its files | required |
| `label` | display name | the key |
| `folder` | folder relative to the project root, as canvas folders; not absolute, no `..` segment; never a canvas folder | required |
| `runtimeFolder` | the runtime of code components (`runtime.json` and the built files), relative to the project root with the rule of `folder`; may lie outside every design folder (a build folder of the application), never inside a canvas folder (a config error). See [The runtime of code components](#the-runtime-of-code-components) | `<folder>/runtime` |

```php
return [
    ['key' => 'app', 'label' => 'App', 'folder' => 'design/_systems/app', 'runtimeFolder' => 'build/design-runtime'],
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
| `componentMaximumBytes` | largest component file of a design system used (`components/<name>.html`); every use of a larger one is a marked box (fallback `DesignComponentsService::DEFAULT_COMPONENT_MAXIMUM_BYTES`) | `512 * 1024` |
| `componentMaximumDepth` | deepest nesting of components (a component's template using components); a deeper use is a marked box (fallback `DEFAULT_COMPONENT_MAXIMUM_DEPTH`) | `8` |
| `componentMaximumUses` | most component uses expanded in one board, nested uses and every placement of slot content included; every further use is a marked box (fallback `DEFAULT_COMPONENT_MAXIMUM_USES`) | `2000` |
| `componentMaximumOutputBytes` | most bytes the components of one board produce (each template expanded and each placement of slot content, also when a template repeats a slot); past it a tag is the marked box `output-limit` (fallback `DEFAULT_COMPONENT_MAXIMUM_OUTPUT_BYTES`) | `8 * 1024 * 1024` |
| `componentPropsMaximumBytes` | largest `props` of one code component tag; a larger one is a marked box (fallback `DesignRuntimeService::DEFAULT_PROPS_MAXIMUM_BYTES`) | `16 * 1024` |
| `runtimeManifestMaximumBytes` | largest `runtime.json`; a larger one means no code components, with a warning (fallback `DEFAULT_MANIFEST_MAXIMUM_BYTES`) | `1024 * 1024` |
| `runtimeFileMaximumBytes` | largest single runtime file; a larger one means no code components, with a warning (fallback `DEFAULT_FILE_MAXIMUM_BYTES`) | `64 * 1024 * 1024` |
| `runtimeMaximumBytes` | largest runtime, all files together; beyond it no code components, with a warning (fallback `DEFAULT_TOTAL_MAXIMUM_BYTES`) | `128 * 1024 * 1024` |
| `htmlExportRuntimeMaximumBytes` | largest runtime the HTML export inlines; above it `app:design-studio:export --format=html` refuses a board with a code component (fallback `DEFAULT_HTML_EXPORT_MAXIMUM_BYTES`) | `40 * 1024 * 1024` |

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

### `overview.php` — `DesignStudio.overview`

The layout of the start page's tiles. Settings: each key is read with `Config::getSetting()`, so an application file
(`config/app/DesignStudio/overview.php`) or a stage file (`config/app/@stages/<APP_STAGE>/DesignStudio/overview.php`)
names only the keys it changes; the others keep the default. A value out of its bounds falls back to its default and is
logged once per process as a warning; the page never breaks over it. The layout is one for the whole start page (no
per-project key in `projects.php`: the pinned section mixes projects). `GET /overview` answers the effective values as
`overviewLayout` (`DesignStudioOverviewLayout`: `tiles`, `smallTiles`, each a `DesignStudioTileLayout`).

| Key | Meaning | Bounds | Default |
|---|---|---|---|
| `tiles.minimumWidth` | narrowest tile in CSS pixels (a narrower page: one column as wide as it is) | 120–1200 | `340` |
| `tiles.maximumColumns` | most tiles in a row | 1–12 | `4` |
| `tiles.coverAspectRatio` | the cover mosaic as `width/height` | two positive numbers | `'16/10'` |
| `tiles.gap` | gap between tiles in CSS pixels | 0–64 | `20` |
| `smallTiles.minimumWidth` | narrowest small tile | 120–1200 | `220` |
| `smallTiles.maximumColumns` | most small tiles in a row | 1–12 | `6` |
| `smallTiles.gap` | gap between small tiles | 0–64 | `12` |

With the defaults and a 1120 px wide content area (1440 px window, 256 px navigation, 32 px padding): three tiles of
360 px with a 224 px cover; 1560 px (1880 px window): four of 375 px; 2240 px (2560 px window): four of 545 px with a
339 px cover; a 390 px phone: one column. Small tiles: four, six and six per row there, one on the phone.

```php
// config/app/DesignStudio/overview.php — larger tiles, at most three per row
return ['tiles' => ['minimumWidth' => 420, 'maximumColumns' => 3]];
```

### `storage.php` — `DesignStudio.storage`

| Key | Meaning | Default |
|---|---|---|
| `store` | name of the object store | `design-studio` |
| `thumbnailStore` | name of the object store for thumbnails (full picture, small and preview copy); `null` = `store` | `null` |
| `prefix` | key prefix inside the store | `design-studio` |

Object keys: `<prefix>/snapshots/<contentHash>.html`, the snapshot files of a commented state
(`<prefix>/snapshots/assets/<blob hash>` — asset files and design system files —, `<prefix>/snapshots/<contentHash>.assets.json`,
`<prefix>/snapshots/<contentHash>.<dependenciesHash>.assets.json`, `<prefix>/snapshots/themes/<themeHash>.html`,
`<prefix>/snapshots/designSystems/<designSystemHash>.json`, `<prefix>/snapshots/designSystems/states/<dependenciesHash>.json`
(for a board that uses components with the versions of its component files; the files themselves under `snapshots/assets/`),
`<prefix>/snapshots/themes/<themeHash>.files.json`, `<prefix>/snapshots/runtime/<sha256>` (runtime files and
manifests of a commented state, by content hash),
see [Commented states](#commented-states-what-a-thread-keeps)), `<prefix>/pictures/<pictureKey>.png` (exported board
pictures, [Exporting a board as PNG](#exporting-a-board-as-png); in the thumbnail store), `<prefix>/thumbnails/<thumbnailKey>.png` and
`<prefix>/thumbnails/<thumbnailKey>-w120.png`, and a preview for middle zoom levels, at most 640 px wide, as
`<prefix>/thumbnails/<thumbnailKey>-w640.webp` (`.jpg` where Imagick has no WebP). The canvas loads the full PNG only
when a board is drawn wider than 800 px; a thumbnail stored before previews existed gets its preview on first request.
The start page's tiles load a cover copy: the top of the picture, at most twice as high as wide, at most 1280 px wide
(`size=cover`) or 640 px wide (`size=coverMedium`; a narrower board keeps its width), as
`<prefix>/thumbnails/<thumbnailKey>-cover-w1280.webp` and `…-cover-w640.webp` (`.jpg` without WebP). The frontend
takes the medium copy when the picture's rendered width times the device pixel ratio fits in 640 px, else the large one.
A cover is cut from the stored full picture, which the renderer takes at the board's width and a device pixel ratio of
1 (a desktop board 1440 px, a phone board 390 px): it is never sharper than that, and a phone board's cover stays 390 px
wide. The thumbnail key is the same, so no thumbnail is rendered anew; a thumbnail stored before (0.13.x) gets its new
covers on first request; the 0.13.x copy (`-cover-w960`) answers while a new one cannot be made (else the full
picture), and is deleted with the thumbnail.
A thumbnail exists once its full picture is stored (the row is written then); the small, the preview and both cover
copies are stored afterwards, each on its own, and one that could not be stored is made on its first request. A full picture
that is already in the store is not uploaded again.

### `renderer.php` — `DesignStudio.renderer`

| Key | Meaning | Default |
|---|---|---|
| `enabled` | `false`: no thumbnails are requested, rendered or shown | `false` |
| `endpoint` | `POST:<absolute URL>` or `POST:<path>` relative to the Argus base URL | `POST:/designBoardRenderer/thumbnails` |
| `endpointEnv` | name of an environment variable with an absolute URL that replaces the endpoint; `null` = none | `DESIGN_STUDIO_RENDERER_URL` |
| `tokenEnv` | name of the environment variable with the caller token (`X-Render-Token`); `null` or empty variable = no header | `DESIGN_STUDIO_RENDERER_TOKEN` |
| `timeoutSeconds` | seconds one render call may take; a slower answer counts as unanswered and the picture is tried again later | `60` |
| `rendererVersion` | part of every thumbnail key; change it when the renderer's output changes and every thumbnail is rendered anew (a new default renders every thumbnail once more; fallback `DesignStudioThumbnailsService::DEFAULT_RENDERER_VERSION`) | `design-board-renderer-1.3.1` |
| `runtimeReadyTimeoutSeconds` | seconds the loader (browser, export) and the renderer wait for a board with a code component to report ready (fallback `DesignRuntimeService::DEFAULT_READY_TIMEOUT_SECONDS`) | `10` |
| `healthCacheSeconds` | seconds the renderer's health answer "contract 2 with runtimes" is trusted before it is asked again (fallback `DesignRendererRuntimeClientService::DEFAULT_HEALTH_CACHE_SECONDS`) | `60` |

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
    "description": "From the first start to the first ride",
    "coverBoards": ["welcome.html", "sign-in.html"],
    "boards": {
        "welcome.html": { "x": 100, "y": 1100, "w": 390, "h": 844, "title": "Welcome", "author": "Jane Doe" },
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
- **Start page values.** `description`: one line (whitespace collapsed); longer than 160 characters it is cut with
  "…" and a warning. `coverBoards`: board file names or codes; after the third the rest is left out with a warning; the
  configuration's `coverBoards` wins. A board's **author** is `<meta name="design-author" content="…">` in its file,
  else `author` of its entry (at most 80 characters); it names who changed the board last on the start page.
  Invisible, control and text-direction characters in it are written visibly as `<U+202E>`
  (`UnsafeNameCharacters::escapeUnsafeNameCharacters()` of Core), in the API and in the console.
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
  components/<name>.html    a drawn component (see Components); <name>.proposal.html a proposed new design
  runtime/                  the default runtime folder of code components (runtime.json; see The runtime of code components)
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
- **Later versions.** The entry `tokens` is ignored without a warning (`DesignSystemReaderService::LATER_VERSION_NAMES`);
  any other unknown entry of the folder is ignored with a warning. Dotfiles are ignored silently. `components` holds
  drawn components (see [Components](#components)), `runtime` is the default runtime folder (see
  [The runtime of code components](#the-runtime-of-code-components)).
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
as `data:` URIs. The renderer loads nothing for it (a board with a code component also gets its runtime files by hash,
renderer contract 2: [The runtime of code components](#the-runtime-of-code-components)). Such a document can be large (fonts and images as base64,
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

## Components

A design system can hold **drawn components**: HTML the studio expands into a board wherever the board writes
`<design-component name="…">`. A board keeps working without them; a canvas without a design system leaves the tag as
written (an unknown element, as before) and the canvas view warns once per board. A **template** is a drawn component
whose markup is a page frame with slots; there is no separate concept or folder.

```html
<!-- components/button.html -->
<design-component-definition label="Button">
  <style>.btn { padding: 8px 16px; background: url(../images/glow.png); }</style>
  <template variant="primary"><button class="btn btn--primary"><design-slot>Go</design-slot></button></template>
  <template variant="muted"><button class="btn btn--muted"><design-slot></design-slot></button></template>
</design-component-definition>

<!-- a board -->
<design-component name="button" variant="primary">Add file</design-component>
<design-component name="dialog">
  <span slot="title">Delete file?</span>
  <p>It is gone for good.</p>
  <design-component name="button" slot="actions">Delete</design-component>
</design-component>
```

- **Files.** `components/<name>.html` is a drawn component, `components/<name>.proposal.html` a proposed new design of
  the same name, used only with `version="proposal"`. `<name>` follows the rule of theme file names (lower-case letters,
  digits and hyphens). Every other entry of `components/` (a `.json`, a folder, a name outside the rule) is a warning of
  the design system and ignored. **Code components** are the application's real components, named by the manifest
  of the design system's runtime ([The runtime of code components](#the-runtime-of-code-components)); a drawn file and
  a code component of the same name is an error (`duplicate-source`). A code component may have a drawn
  `components/<name>.proposal.html`: its proposal is drawn, `version="proposal"` expands it like any drawn component.
- **Definition.** The root `<design-component-definition label="…">` holds one `<template variant="…">` per variant (a
  `<template>` without `variant` is the variant `default`) and optionally one `<style>` directly below it. In a template:
  any markup, `<design-slot></design-slot>` (the default slot) and `<design-slot name="…">`; the content of a
  `<design-slot>` is the fallback shown when the user of the component fills nothing in.
- **The tag.** `name` (required), `variant` (default `default`), `version="proposal"` (optional); attribute values in
  single or double quotes. Children without a `slot` attribute fill the default slot (whitespace alone does not); a
  child **element** with `slot="actions"` fills `<design-slot name="actions">` and loses the attribute. The `slot`
  attribute is read like the tag's own attributes: quoted, never found inside another attribute's value, and not
  after an unquoted attribute value (such a child keeps its attributes and fills the default slot). Content for a
  slot the variant does not have is left out with a warning. `<design-component … />` is an empty element.
  `example` and `props` belong to code components and are ignored with a warning on a drawn one. On a code component
  the tag becomes a mount point (see the runtime section); its slot content is expanded first.
- **Nothing is evaluated.** No expressions, loops, conditions or attribute interpolation: choosing a variant and filling
  slots is the whole language. Twenty rows are twenty tags, written by a generator.
- **Nesting.** A template and slot content may use components. Slot content is the board's: a component inside its own
  slot content is no cycle. A component that reaches itself is: the innermost repeated use is a marked box. Limits:
  `componentMaximumDepth` (8), `componentMaximumUses` per board (2000; each placement of slot content is a use),
  `componentMaximumBytes` per file (512 KiB), `componentMaximumOutputBytes` per board (8 MiB: a template that places
  a slot several times cannot multiply a board's bytes through nesting).
- **Where tags are found.** The board is never parsed as a whole: a small tokenizer finds the tags and only their bytes
  are replaced, so the board stays as written around them, and a board without a tag is delivered byte for byte as
  before. Tags inside the board's `<script>`, `<style>`, `<textarea>`, `<template>` and HTML comments are not expanded;
  a comment ends where a browser ends it (`<!-->`, `<!--->`, `-->`, `--!>`). Finding the component files a board
  uses (when the canvas is read) is one pass over its start tags, whatever the nesting.
- **Marked box.** An unknown component, variant, example or proposal, an unknown `version`, a duplicate source, a code
  component without a usable runtime, invalid `props`, a slot the manifest does not declare, a cycle, a limit, an unclosed tag or a tag with an unquoted attribute: the tag (with its content) becomes
  one `<span data-design-component-problem="<reason>" style="…">` with inline styles (it shows in every board and in
  the renderer) and the escaped component name and reason in English, and the canvas view lists a warning
  `Board <board>: Component "<name>": <reason>`. Reasons: `unknown-component`, `unknown-variant`, `unknown-version`,
  `missing-proposal`, `duplicate-source`, `code-component`, `unknown-example`, `invalid-props`, `undeclared-slot`, `cycle`, `depth-limit`, `use-limit`, `size-limit`, `output-limit`,
  `invalid-tag`, `unclosed-tag`, `invalid-definition`. An unclosed tag replaces only its start tag; the rest of the
  board stays as written.
- **Styles.** The `<style>` of every component a board uses (also through other components) is delivered once per
  board, at the end of the design system element, inside `@layer design-system { … }` after the system's stylesheets:
  the theme and the board's own styles still win. `</style` inside is escaped as in stylesheets.
- **Files a component references.** `src`, `href` of `<image>` / `<use>`, `srcset`, `poster` and `url(…)` (inline style,
  `<style>` of a template or of the definition) may name `../fonts/<path>` and `../images/<path>` of the design system,
  with the path rule and allow-list of stylesheet references; they are delivered like a stylesheet's: the design system
  route with the file's version in the browser, `data:` URIs for the renderer and the exports. A missing file stays as
  written with a warning. **A component cannot reference a canvas' `assets/`** (assets belong to a canvas): such a
  reference becomes `about:invalid`, with a warning. Slot content is board content and may reference the canvas'
  assets as the board does; those count for the board's assets hash.
- **Scripts.** Component files never run scripts, also on a canvas with board scripts: `<script>` elements, event
  handler attributes (`on…`), `srcdoc`, attributes that cannot be read and `javascript:` / `vbscript:` URLs are
  removed from the templates, each with a warning; comments are read as a browser reads them, so markup behind
  `<!-->` is checked like any other.
  Slot content is board content and is treated as the board is.
- **Order in a delivered board.** The board's own scripts are removed (unless its canvas runs board scripts), then its
  components are expanded, then the theme is placed first in `<head>` and the design system element (with the
  components' styles at its end) right after it; asset references of the board (and its slot content) are rewritten
  last in the browser, inlined first in a document.
- **Where it runs.** Every delivery of a board on a canvas with a design system: the board route (canvas, focus view,
  present mode, site view), a thread's "Show the commented version", the renderer's document (thumbnails), the SVG and
  the HTML export (`app:design-studio:export --format=html` writes the expanded board).
- **State.** A board that uses components has a dependencies hash that also covers the component files it uses
  (transitively, every variant of a used file) and the design system files they reference, each by its version; a
  name without a file counts too, so adding the file reloads the board. A changed component changes the dependencies
  hash, URLs, thumbnails and status hints of its users only; a board without a component keeps exactly the hash of
  before. The limits above (and `componentPropsMaximumBytes`, `runtimeReadyTimeoutSeconds`) are one more line of the
  hash of a board with components (`DesignSystemStateReference::$componentLimits`), so a changed limit gives those
  boards new URLs and thumbnails; a board without components keeps its hash. A thread keeps the component files of its state like the stylesheets (`snapshots/assets/<blob hash>`, named
  by the state's reference), so the commented version is expanded with the components as they were.
- **Canvas view.** `components` lists the design system's components: `componentName`, `label`, `kind` (`drawn` or
  `code`), `variants`, `slots`, `hasProposal`, and for a code component `examples` and `sourceReference` from the
  manifest. A board view carries `usesRuntime` for a board with a code component. `warnings` carries the problems of every board that uses
  components and of the `components/` folder; `app:design-studio:show` prints them. A board is expanded for this only
  when its summary (problems, components used) is not cached with the folder's board hashes under a key over the
  board version and the versions of the component files it uses and of the files they reference.

## The runtime of code components

A **code component** is a component of the application's own code shown inside a board. The studio knows nothing of
that code: the application builds a **runtime** (classic scripts and stylesheets plus a manifest) into a folder; the
studio delivers these files to a board that uses a code component, together with a small **loader** shipped in
[`loader/design-runtime-loader.js`](loader/design-runtime-loader.js), which mounts the components. A board without a
code component, and a canvas without a design system, are delivered byte for byte as before: document, policy,
sandbox, hashes, thumbnail keys and render request.

```html
<!-- a board -->
<design-component name="review-card" variant="compact" example="long-text" props='{"stars": 4}'>
  <p>Body text for the default slot</p>
  <span slot="footer"><design-component name="button">Reply</design-component></span>
</design-component>
```

### Where the runtime lives

The runtime folder is `runtimeFolder` of the design system in `designSystems.php` (default `<folder>/runtime`); it
comes from the config only, never from a board, a manifest or a request. It may lie in a build folder of the
application outside every design folder, never inside a canvas folder (a config error). Every file name is resolved
inside it with `DDD\Infrastructure\Untrusted\ContainedPath`; a symbolic link that leaves the folder is refused.

### The manifest: `runtime.json`

```json
{
  "contract": 1,
  "scripts": ["runtime.js"],
  "styles": ["runtime.css"],
  "components": {
    "review-card": {
      "label": "Review card",
      "variants": ["default", "compact"],
      "slots": ["default", "footer"],
      "examples": ["default", "long-text"],
      "sourceReference": "src/components/ReviewCard.tsx"
    }
  }
}
```

- `contract`: `1`. Any other number means no runtime.
- Component, variant, slot and example names: `^[a-z0-9][a-z0-9-]*$`. File names: letters, digits, `.`, `_`, `-`,
  no sub folder; scripts end in `.js`, styles in `.css`; at most 64 files.
- `scripts`: **classic** scripts, loaded in the listed order with `<script src>`. No ES modules, no dynamic
  `import()`, no workers, no `eval` / `new Function` (the board's policy allows none of them).
- `styles`: stylesheets, loaded in the listed order. They hold the application's own styles only: no theme
  definitions (the studio inserts the selected theme after them) and no `@font-face` with a URL (fonts come from the
  theme through the design system; a `data:` font is allowed).
- Limits: `runtimeManifestMaximumBytes`, `runtimeFileMaximumBytes`, `runtimeMaximumBytes`.
- **Any problem** (unreadable or too large manifest, unknown contract, a name outside the rule, a missing file, a
  file that leaves the folder, a limit) means: no code components, and one warning of the design system
  `Design system '<key>': runtime.json: <cause>; no code components`. Every use is then the marked box
  `code-component`.

### The global object

After its last script ran, the runtime has defined:

```ts
interface DesignStudioRuntime {
  contract: 1;
  mount(element: HTMLElement, request: DesignStudioMountRequest): Promise<void>;
}
interface DesignStudioMountRequest {
  name: string;                      // component name of the manifest
  variant: string | null;            // null = the component's default
  example: string | null;            // a prepared input of the application; null = the first example
  props: Record<string, unknown> | null;   // values written on the tag, merged over the example's
  slots: Record<string, DocumentFragment>; // slot content of the board; key "default" for the default slot
}
declare global { interface Window { DesignStudioRuntime?: DesignStudioRuntime } }
```

- `mount()` renders the component into `element` (it replaces the element's content) and **resolves when the
  component has rendered and settled**: its requests are answered, its lazy parts are there, no loading state is
  left. It **rejects** with an `Error` (message for a person) for an unknown name, variant or example, or when the
  component fails to render. It never throws synchronously and never leaves a promise pending for more than a few
  seconds: after its own time limit it rejects.
- Many mounts run on one page; they must not share state that makes one component change another, and a failed
  mount must not break the others.
- Slot content is given as a fragment of board markup. A component that has no slots ignores it.

### What the frame gives the runtime

- The board runs in a frame **without same-origin access and without network**: `fetch`, `XMLHttpRequest`,
  `WebSocket`, `sendBeacon`, `EventSource` reach nothing. The runtime answers its components' requests itself, from
  its examples.
- Before the first runtime script, the loader installs in-memory stand-ins for `localStorage`, `sessionStorage` and
  `document.cookie`. They are empty at the start of every board and nothing is kept. No IndexedDB, no Cache API.
- Images: `data:` and `blob:` URLs. Fonts: `data:` URLs and the design system's fonts the theme names.
- `location.origin` is a real origin wherever the board runs: the studio's content route in the frame, the file's own
  location for the HTML export, and in thumbnails and the SVG export the renderer page has origin
  https://design-board.invalid (renderer 1.3.1; the board is `https://design-board.invalid/board.html`). A runtime may
  build URLs from it (`new URL(path, location.origin)`); nothing is ever loaded from that host.
- `window.parent` must not be used. Navigation, `window.open`, forms that submit: nothing happens.

### Mount points and the loader

The studio turns each code component tag into a mount point; nothing on it is evaluated:

```html
<div data-design-component="review-card" data-design-variant="compact" data-design-example="long-text"
     data-design-props="{&quot;stars&quot;:4}"><template data-design-slot="footer">…</template><template data-design-slot="default">…</template></div>
```

Attributes the tag does not carry are not written. `data-design-props` is the tag's `props` as JSON (re-encoded,
escaped), parsed by the loader, never evaluated. One `<template data-design-slot>` per filled slot (named slots in
document order, then `default`); slot content is board content with its components expanded first. Before the tag
becomes a mount point the studio checks it against the manifest: an unknown `variant` (`unknown-variant`), an unknown
`example` (`unknown-example`), `props` that are not a JSON object or are larger than `componentPropsMaximumBytes`
(`invalid-props`), slot content for a slot the manifest does not declare (`undeclared-slot`): a marked box instead.

The loader (an inline script, allowed by its hash) 1. installs the storage stand-ins; 2. waits for the runtime's
styles and scripts; 3. calls `mount()` for every mount point with the parsed props and the slots as
`DocumentFragment`s (mount points created by a mount are mounted too, up to 8 rounds); 4. when every promise settled,
marks the board `<html data-design-board-ready="ready">` or `"failed"`. Only the loader's mark counts: the studio
removes `data-design-board-ready`, `data-design-failed-mounts` and `data-design-ready-nonce` from a board that uses the
runtime, the loader removes them again before it starts, and the renderer accepts a mark only with the nonce it gave
the loader for that job (`window.__designStudioReadyNonce`, taken and deleted by the loader before any runtime
script runs). A rejected mount shows a marked box with the
error's message at that place and the board goes on; a missing `DesignStudioRuntime`, an unknown contract or no mark
within `runtimeReadyTimeoutSeconds` fails the board. In a frame the loader posts one message to the embedding page
with its mark, `{ "type": "design-studio-board-ready", "state": "ready" | "failed" }` (target `*`; it carries nothing
else), and reads or writes nothing else of `window.parent`.

### What a board with a code component gets

- **Browser (board route).** The design system element, then the runtime's stylesheets
  (`<link rel="stylesheet" data-design-runtime-style>`), then the theme (the product's cascade: the theme wins); at
  the end of `<body>` the loader and the runtime's scripts in manifest order. Runtime files come from
  `GET <contentBasePath>/designSystems/<key>/runtime/<fileName>?token=…&v=<sha256>`. The policy: `script-src` with the
  loader's hash and the runtime route's path, nothing else (the site view adds its navigation script's hash; a canvas
  with board scripts keeps `'unsafe-inline'` and its script path, plus the runtime route); `style-src` gains the
  runtime route; `connect-src 'none'`; `sandbox allow-scripts`, never `allow-same-origin`. The board's own scripts
  are removed as before on a canvas without board scripts, so a board's own `<script src>` pointing at the runtime
  route runs nothing; handlers stay blocked. The studio frame gets `sandbox="allow-scripts"` for such a board.
- **No frames inside a board.** The policy has `default-src 'none'` and no `frame-src`: a component that draws inside
  a frame of its own (`blob:`, `data:` or any host) gets no frame; the frame stays empty and the component settles in
  its loading state or fails its mount. This is a deliberate limit, not a missing setting: a document in such a frame
  inherits the board's policy (`script-src` names the loader's hash and the runtime route, never `blob:`), so opening
  `frame-src` alone would still run nothing, and opening both would let any runtime script start code the policy never
  saw. A component draws in the board's own document (DOM, `<canvas>`, SVG); a visualization that needs its own frame
  is shown as a static stand-in (a drawn component or a picture) on the board.
- **Thumbnails and SVG export (renderer contract 2).** The document names the runtime's files by hash under the
  renderer's internal URL `https://design-studio-runtime.invalid/runtime-files/<sha256>/<fileName>` and carries
  `<meta data-design-theme-position>` after the runtime's stylesheets, where the renderer inserts each theme. The job
  carries `runtime` (`scripts`, `styles`, `readyTimeoutMilliseconds`); the files never travel in the job. The studio
  first reads the renderer's `/healthz` (cached `healthCacheSeconds`): without `"contract": 2, "runtime": true` the
  picture fails at once with "renderer too old for boards with a runtime" and is neither retried nor stored. On `409`
  the studio uploads the missing files (`PUT /runtime-files/<sha256>`, streamed from the file) and sends the job once
  more. "components failed: N" and "runtime not ready after N s" come back as `503`: a failed try with that reason,
  never a picture. From renderer 1.3.1 the `503` also carries `diagnostics` — `mountErrors` (the marked boxes),
  `pageErrors` (uncaught errors of the page), `failedRequests` (aborted or failed request URLs without query string),
  each at most 10 entries of 300 characters, no bodies or headers ([renderer README](renderer/README.md), "Ready wait
  and the two failures"). The picture's `lastError` keeps the reason and the first entries of each list
  (`DesignRendererAnswer::describeFailedJob()`, `summarizeDiagnostics()`: the `error` up to
  `DesignRendererAnswer::MAXIMUM_ERROR_LENGTH`, then `DesignRendererAnswer::DIAGNOSTICS_ENTRIES_PER_LIST` entries per
  list in the order of `DesignRendererAnswer::DIAGNOSTICS_LABELS`, each up to
  `DesignRendererAnswer::MAXIMUM_DIAGNOSTICS_ENTRY_LENGTH`; the whole reason at most
  `DesignRendererAnswer::MAXIMUM_FAILURE_REASON_LENGTH` characters, so the 1000 characters of the column still hold the
  status and the try count): `HTTP 503 components failed: 3 — page error: TypeError: …; mount: mount-failed: Component
  "review-card": …; request: https://…/pixel.png net::ERR_BLOCKED_BY_CLIENT`. A renderer without `diagnostics` gives
  the reason alone, as before. From renderer 1.3.2 a job that hits the renderer's 120 s request limit answers `504`
  with `render did not finish within 120 s (<n> s of it queued)` and the same `diagnostics` plus `pendingMounts`: the
  mount points the loader started and that had not settled (`Component "<name>"`), or `loader not started: <count>
  mount points` when the runtime script had not run yet, or `page did not answer` when the page's main thread was
  busy for 2 s. From renderer 1.3.3 `diagnostics` also carries `phases`: the phase the job was in when the limit hit,
  whether the board had reached its ready mark, and the seconds of each finished phase (`taking the picture (theme 1
  of 1) for 108.3 s, board ready after 9.1 s`, `loading the document 0.4 s`, …), so a 504 says whether the board or
  the capture took the time. From renderer 1.3.4 the wait for fonts and images before a picture makes lazy images and
  frames eager and ends after 15 s; what is not ready then is missing from the picture and named in `phases`
  (`14 images did not decode within 15 s`), so a `loading="lazy"` image out of view no longer holds the job until the
  504. `lastError` names the phase first, then the pending mounts (`HTTP 504 render did not
  finish within 120 s (3 s of it queued) — phase: waiting for the ready mark for 116.4 s, board not ready; …;
  pending: Component "chart"; …`). The loader marks a settled mount point `data-design-mounted="settled"` (a started
  one keeps `""`). The renderer serves the document at `https://design-board.invalid/board.html` (page
  origin `https://design-board.invalid`; an older renderer used `about:blank`, origin `"null"`). A board with components loses its own scripts before expansion (unless its canvas runs board
  scripts), and the renderer keeps only the loader and the runtime scripts the job names. Boards without a code
  component go through the released Argus path unchanged. A failure without an answer names the transport error;
  redirects are never followed.
- **HTML export.** The runtime's stylesheets, the loader and the scripts are inlined (`</script` escaped, line ends
  normalised to LF before hashing and writing, as the parser sees them); the file starts with `<meta charset="utf-8">`
  and the meta policy, the released `EXPORT_CONTENT_SECURITY_POLICY` with `img-src data: blob:` and `script-src`
  holding exactly the hashes of the loader and of the inlined scripts; handlers stay blocked unless the canvas runs
  board scripts. The command refuses above `htmlExportRuntimeMaximumBytes` (with the size and the limit) and for a
  runtime script that holds `<!--` and `<script` (inlined, the parser would not end its element where it should; no
  escape keeps the hash). The loader is ASCII only.
- **Live budget.** The canvas mounts at most `MAX_LIVE_BOARDS` live boards, of them at most
  `MAX_LIVE_RUNTIME_BOARDS` (3, to be measured) with a runtime.
- **Thumbnail until ready.** A live board with a runtime renders its frame underneath and keeps its thumbnail in front
  until the loader's message arrives from that frame (the check is the frame's window, the origin is opaque), `ready`
  or `failed` (a failed board then shows its marked boxes), or 120 s after the frame loaded
  (`BOARD_READY_FALLBACK_MILLISECONDS`); a board without a thumbnail shows its frame at once. Board scripts of the same
  frame could send the message early; that only shows the frame sooner.

### State, hashes and kept versions

The manifest's hash and the hash of each runtime file join the dependencies hash of every board that uses a code
component (directly or through a drawn component); a new build changes the URLs, thumbnails and status hints of those
boards only. A thread keeps the manifest and the runtime files of its state under `snapshots/runtime/<sha256>`, so
"Show the commented version" runs the runtime as it was; the runtime route serves such a kept file by its hash.

### Runtime route

`GET /designSystems/{designSystemKey}/runtime/{fileName}`; query `token` (required, checked first), `v` (the file's
SHA-256). Only files the manifest lists (never `runtime.json`), by the version asked: the checkout's when it matches,
else a kept copy that hashes to `v`; everything else 404. Answers `text/javascript` / `text/css` with `charset=utf-8`,
`nosniff`, `Cross-Origin-Resource-Policy: cross-origin` (a sandboxed frame loads them), **no**
`Access-Control-Allow-Origin`, `Cache-Control: private, max-age=31536000, immutable`, an ETag and
`Content-Security-Policy: default-src 'none'; sandbox`. The body is streamed: a pre-compressed `<file>.gz` next to a
file of the checkout's runtime folder (not older; never for a kept copy) when the client accepts gzip, else gzip on
the fly, else the file with `Content-Length`. Kept copies are downloaded into a folder of the process with a random
name and mode 0700 (removed at shutdown), never a shared, predictable path, and verified by hash.

## API routes

Paths are relative to the route prefix of the application's controllers.

### `DesignStudioCanvasesControllerTrait`

| Verb | Path | Purpose |
|---|---|---|
| GET | `/overview` | the start page of the signed-in account: projects (description, groups) with the canvases it may see (status, archive flag, description, board count, open threads, waiting decisions, changes this week, last change with its author, up to four pictures, sections, the two newest open threads, the board index for the search, warnings), the summary row, its recent visits and preferences, status keys, renderer and theme flags, retention numbers, the tile layout (`overviewLayout`: `tiles`, `smallTiles`, see [`overview.php`](#overviewphp--designstudiooverview)). Files a render request for missing cover pictures only, not again for a board version the canvas' last request could not draw. Each cover answers `pictureState` (`READY`, `RENDERING`, `FAILED`, `MISSING`, `NO_RENDERER`), `pictureError` and `isPictureOutdated` (1.2.0) |
| GET | `/viewerPreferences` | the account's start page preferences (`overviewView` TILES / SMALL_TILES / LIST, `overviewSort`, `collapsedGroupKeys`, `pinnedCanvasKeys`) and `isStored` |
| PATCH | `/viewerPreferences` | changes them; an omitted field stays; keys are `<projectKey>/<key>`, at most 200 per list |
| POST | `/canvases/{projectKey}/{canvasKey}/visits` | notes that the account opened the canvas (body without `boardKey`) or a board (`boardKey`); the same place within a minute is noted once; answers `isRecorded` |
| DELETE | `/recentVisits` | empties the account's recent visits |
| GET | `/themes` | themes of the theme provider; query `search`; with `projectKey` and `canvasKey` the themes of that canvas (the provider's, then the theme files of its design system) |
| GET | `/canvases/{projectKey}/{canvasKey}` | the canvas view; query `theme` (default: the canvas' reference theme). Carries `viewerRights` (since 0.15.0: `canComment`, `canSetStatus`, `canDecide` of the signed-in account, `DesignAccessPolicyService::getViewerRights()`), so the page greys out what the account may not do. Deletes expired threads when that has not happened within the last day |
| GET | `/canvases/{projectKey}/{canvasKey}/revision` | fingerprint of board files, asset files, design system files, positions, sections, comments and statuses and of the style of the theme the page shows, for polling; query `theme` (as for the canvas view; default: the canvas' reference theme) |
| POST | `/canvases/{projectKey}/{canvasKey}/thumbnailRenderRequests` | files or refreshes the render request for the missing thumbnails (body `theme`, `priorityBoardKeys`) and answers the canvas view; without a renderer nothing is filed |
| PATCH | `/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/status` | sets the board status (body `status`) and stores the board version and the dependencies hash it was set on |
| POST | `/canvases/{projectKey}/{canvasKey}/boards/{boardKey}/svgExports` | exports the board of the checkout as SVG through the renderer (renderer 1.2.0; body `theme`, `region` `{x, y, width, height}`, `device`); answers the SVG, its size and gzip size, the raster picture's size (WebP and PNG), the share of differing pixels and a comparison picture; nothing is stored. The board is named by file name or code |

Preferences and recent visits belong to the signed-in account: no route reads another account's. Writing a comment,
a reply, resolving, marking a decision and setting a status also put the board first in the account's recent visits
(at most 12, one per board). Console commands record no visits.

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
| GET | `/thumbnails/{thumbnailKey}` | a thumbnail; query `token` (required), `size` (`full` PNG, `small` PNG, `preview` WebP / JPEG, `cover` WebP / JPEG: the top of the board for the start page, up to 1280 px wide, `coverMedium`: the same up to 640 px) |
| GET | `/pictures/{projectKey}/{canvasKey}/{boardKey}` | the board of the checkout as full-size PNG download ([Exporting a board as PNG](#exporting-a-board-as-png)); query `token` (required), `contentHash` (a version that is no longer the checkout's: 404), `theme`, `device` (a responsive board's frame; default its first), `scale` (`1` or `2`, default `2`). Rendered on the first request within `DesignStudio.renderer.timeoutSeconds`, then kept; `attachment` with a safe file name; quota type `designStudio.boardPicture` |
| GET | `/assets/{projectKey}/{canvasKey}/{assetPath}` | an image of the canvas' `assets/` folder; query `token` (required), `v` (the file's blob hash: the checkout's file when it matches, else the copy kept with a commented version) |
| GET | `/designSystems/{designSystemKey}/runtime/{fileName}` | a file of the design system's runtime ([Runtime route](#runtime-route)); query `token` (required), `v` (SHA-256 of the file) |
| GET | `/designSystems/{designSystemKey}/{filePath}` | a stylesheet, font or image of a design system (`styles/…`, `fonts/…`, `images/…`); query `token` (required), `v` (the file's blob hash, as for asset files), `designSystemHash` (stylesheets: the state whose file versions the rewritten references name; without it the checkout's state, not immutable) |

The canvas view carries ready-made URLs (`htmlUrl`, `thumbnailUrl`, `thumbnailSmallUrl`, and with a renderer `pngUrl`:
the PNG download at scale 2 in the view's look), including the token. `htmlUrl`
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
for such an override only). With components, the override also expands the board with
`DesignComponentsService::expandBoardHtml()` (the component files of the state from
`DesignSystemDeliveryService::findComponentFilesForBoardState()`, else the checkout's from `findComponentFilesOfBoard()`),
passes those component files to `findDesignSystemStateForBoardState()`, `findAssetsHashForBoardState()` and
`computeDependenciesHash()` (new optional last parameters), puts the expansion's styles into
`buildDesignSystemStyleForBrowser()` (new optional last parameter) and reads the asset references from the board before
expansion; an override that does not is unchanged for boards without components. A board with a code component also
needs its runtime: the trait's action inserts it (`DesignRuntimeService::buildDocumentParts()` with `DELIVERY_BROWSER`, then
`insertDocumentParts()`) and
widens the CSP by the runtime route and the loader's hash (`getBoardHtmlContentSecurityPolicyDirectives()`); an override
that skips this delivers empty mount points, so follow the trait's action.

## Console commands

All commands run as the framework's account for CLI operations (Core's setting
`Common.Cli.defaultAccountIdForCliOperations`). That account must pass the access policy, and the commands follow canvas
visibility for it: a canvas or project its `canViewCanvas()` / `canViewProject()` refuses is "Design canvas not found"
(also by board code), is left out of the overview and of the threads `prune` lists as expiring soon. When the overview
is empty because of these hooks, `show` prints "No canvas visible to the console account". Deleting expired threads
(`prune`) stays system work over every canvas. Boards are the files of the checkout the command runs in.

| Command | Arguments | Options | Purpose |
|---|---|---|---|
| `app:design-studio:show` | `[project] [canvas]` | `--board=<file>`, `--open` | without both arguments: the overview (per canvas its status — `(derived)` when not configured — or `ARCHIVED`, group, counts, last change with its author, description and warnings); with them: the canvas by section (board, version, status, open threads, warnings — also the component problems of the boards; `(board changed since status)` / `(assets changed since status)` when the board file or what it pulls in — an asset file, a design system file — changed after the status was set); `--board`: one board with its threads, each thread root marked `(board changed since)` and / or `(assets or theme changed since)` (what the board pulls in, or the current style of the thread's theme, differs from the thread's state); `--open`: only boards with open threads |
| `app:design-studio:comments` | `project canvas` | list: `--open`, `--board=<file>`, `--sinceId=<id>`; new thread: `--new=<text> --board=<file> [--x --y] [--viewport=<w>x<h> [--device=<key>]] [--decision] [--theme=<reference>]` (the theme the thread is written in, as the create route: default the canvas' reference theme, also a theme file of its design system; an unknown theme counts as none); actions: `--reply=<id> --text=<text>`, `--resolve=<id> [--text=<text>]`, `--reopen=<id>`, `--keep=<id>`, `--delete=<id>`; `--as=<name>` (default `Agent`) | lists threads grouped by board (a thread root with a stored theme shows `theme <reference>`), or performs one action. Comments are written with author kind `AGENT` |
| `app:design-studio:comments-poll` | `project canvas` | `--sinceId=<id>` (default `0`), `--wait=<seconds>` (default `0`) | prints comments newer than the id, optionally waiting for one (looks every 5 seconds), then `sinceId=<newest id>` to continue from |
| `app:design-studio:decisions` | `project canvas` | — | the decisions log (decision threads with their replies) as Markdown |
| `app:design-studio:status` | `project canvas board status` | `--as=<name>` (default `Agent`) | sets the review status of a board |
| `app:design-studio:theme` | `[theme]` | `--search=<text>` | without argument: lists the themes of the provider; with a theme reference: prints its `<style>` element (theme files of design systems are not listed here) |
| `app:design-studio:thumbnails` | `project canvas` | `--theme=<reference>`, `--render` | reports how many pictures (fixed boards and device frames of responsive boards) have a thumbnail in the look and the newest render request with its failed pictures; warns when the theme provider answers a different style on each call; `--render` files a request for the missing ones |
| `app:design-studio:export` | `project canvas board` | `--format=svg\|png\|html`, `--theme=<reference>`, `--out=<file>`, `--region=x,y,width,height`, `--device=<key>`, `--scale=1\|2`, `--raster-out=<file.webp\|.png>`, `--comparison-out=<file.png>` | exports a board (file name or code) as SVG through the renderer (renderer 1.2.0) and prints the SVG's size (and gzip size) next to the raster picture's as WebP and PNG and the share of pixels that differ from the raster picture. See "Exporting a board as SVG". `--format=png` writes the board as PNG through the renderer's picture job only, at `--scale` 1 or 2 (default 2; 2 needs renderer 1.4.0), without SVG and comparison (default `<board>[-<theme>][-<device>][-<region>][-2x].png`; `--raster-out`, `--comparison-out` are refused). See "Exporting a board as PNG". `--format=html` writes the delivered board (components expanded) as one self-contained HTML file without the renderer (default `<board>[-<theme>].html`; `--region`, `--device`, `--raster-out`, `--comparison-out` are refused). `--scale` applies to png only |
| `app:design-studio:prune` | — | `--dryRun` | deletes expired comment threads (or reports them) and lists the ones expiring soon; thumbnails: `app:design-studio:prune-thumbnails` |
| `app:design-studio:prune-thumbnails` | — | `--delete`, `--graceDays=<days>` (default `7`), `--project=<key>`, `-v` | reports the thumbnails nothing shows any more (kept / prunable by reason with the bytes of their full pictures / skipped by the grace period); `--delete` deletes their pictures and rows; `-v` lists each key with its reason and status. Exit code 1 when a delete failed. See "Pruning thumbnails" |

Examples:

```bash
php bin/console app:design-studio:show app onboarding
php bin/console app:design-studio:comments app onboarding --open
php bin/console app:design-studio:comments app onboarding --new="Spacing above the button" --board=welcome.html --x=120 --y=640
php bin/console app:design-studio:comments app onboarding --resolve=42 --text="done" --as="Design agent"
php bin/console app:design-studio:status app onboarding welcome.html IN_REVIEW
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --theme=brand:1:dark --out=welcome.svg --comparison-out=welcome-comparison.png
php bin/console app:design-studio:export app onboarding welcome.html --format=html --theme=ocean
php bin/console app:design-studio:export app onboarding "APP ONB-W2" --format=png --scale=2 --theme=brand:1:dark --out=welcome@2x.png
```

### Exporting a board as HTML

`--format=html` writes the board as the studio delivers it, in one file that loads nothing: `<script>` elements removed
(unless the canvas runs board scripts), components expanded, asset files, the theme and the design system inlined
(stylesheets and component styles inside `@layer design-system { … }`, fonts and images as `data:` URIs). It needs no renderer. `--theme` defaults to the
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

### Exporting a board as PNG

`app:design-studio:export --format=png` and the content route `/pictures/{projectKey}/{canvasKey}/{boardKey}` (the
`pngUrl` of the board view, "Download PNG" in the studio) render the board of the checkout — asset files inlined, in
the theme, a responsive board in one device frame as a whole page — with the renderer's picture job (`thumbnails`, the
configured endpoint), nothing else: no SVG, no comparison.

- **Scale.** `--scale` / `scale` is the browser's device scale factor: `2` (default) gives twice the pixels in each
  direction with the same layout (a 390 px phone board becomes 780 px wide), `1` the board's own pixels. Scale 2 needs
  renderer 1.4.0 (`scale` field of the job). An older renderer answers 1x; the studio reads the PNG header and never
  upscales. The command refuses (`DesignStudioBoardExportsService::RENDERER_WITHOUT_SCALE_REASON`); the route serves
  the 1x picture (`exportBoardAsPng(…, isLowerScaleAccepted: true)`, `DesignBoardPictureExport::$isBelowRequestedScale`),
  keeps it under the scale-1 key only (never the scale-2 key, so the 2x picture is rendered once the renderer can) and
  writes one info note per process. "Download PNG" therefore works with every renderer and is sharp from 1.4.0 on.
  `--scale=1` works with every renderer.
- **Kept.** The whole picture is stored in the thumbnail store as `<prefix>/pictures/<pictureKey>.png`
  (`DesignStudioBoardExportsService::computeBoardPictureKey()`: the board's thumbnail key — board version, what it pulls
  in, theme, device frame, scripts, `rendererVersion` — with the scale) and read from there the next time; at scale 1
  the board's thumbnail is used when it exists. A board file that changed while it was read is rendered but not kept.
  Without a configured store every request renders. These objects are named by content (a changed board or theme gets
  a new key); `prune-thumbnails --delete` deletes them with the thumbnail of the same key (both scales,
  `DesignStudioBoardExportsService::computeBoardPictureKeyOfThumbnailKey()`). A picture of a look or frame that never
  had a thumbnail row (a theme exported only on the command line) is not reached by the prune.
- **Region.** `--region` (command only) is cut from the whole picture at the scale (`10,20,100,50` at scale 2: 200 ×
  100 px from 20,40); the whole picture is what is kept.
- **Route.** Access exactly as the thumbnail and board routes (content token, canvas visible to its account,
  `isBoardContentVisibleTo()`), every failure a 404; a `contentHash` that is no longer the checkout's version answers
  404 (the picture is always the checkout's). The answer is `image/png`, `Content-Disposition: attachment` with the
  file name of the command's default (letters, digits, `-`, `_`), `nosniff`, `Content-Security-Policy: default-src
  'none'; sandbox`, `private, no-cache`, and `X-Design-Studio-Picture-Scale` (`DesignStudioBoardExportsService::PICTURE_SCALE_HEADER`) with the
  picture's actual scale (`1` from a renderer before 1.4.0; the file name then has no `-2x`). A render takes at most
  `DesignStudio.renderer.timeoutSeconds` (default 60); a renderer failure answers 502 with the reason. The route is marked
  `#[Quota('designStudio.boardPicture')]` (`PICTURE_QUOTA_TYPE`): without an entry in the application's
  `config/app/Common/Quota.php` it limits nothing, and one valid content token can then make the renderer render
  every look × device frame × scale of every board its account may view (each once while a store keeps them). With an
  entry it answers 429 (format: Core's `Common.Quota`; the application file replaces Core's whole, so keep its other
  keys). Key it by IP: the route is public at the firewall (the account comes from the token inside the action), so
  `BY_ACCOUNT` finds no account when the quota is checked and lets every request through. Repeats served from the
  store count too.

  ```php
  // config/app/Common/Quota.php
  use DDD\Infrastructure\Cache\Cache;
  use DDD\Infrastructure\Quota\QuotaKeyStrategy;

  return [
      'cacheGroup' => Cache::CACHE_GROUP_REDIS,
      'sharedGroups' => [],
      'types' => [
          'designStudio.boardPicture' => [
              ['keyBy' => QuotaKeyStrategy::BY_IP, 'limits' => ['minute' => 6, 'hour' => 60]],
          ],
      ],
  ];
  ```
- **Code.** The route is `DesignStudioContentControllerTrait::getBoardPicture()` with
  `DesignStudioBoardPictureGetRequestDto`; the board view's field is `DesignStudioBoardView::$pngUrl`. The export is
  `DesignStudioBoardExportsService::exportBoardAsPng()`, answering a `DesignBoardPictureExport` (`png`, `width`,
  `height`, `scale`, `isFromStore`, `isStored`, `failureReason`, `isFinalFailure`); the scale is checked by
  `DesignStudioBoardExportsService::assertPictureScale()` against `DesignStudioBoardExportsService::PICTURE_SCALES`
  (default `DesignStudioBoardExportsService::DEFAULT_PICTURE_SCALE`), the renderer's answer by
  `DesignStudioBoardExportsService::findPictureScaleProblem()` (a board is at most
  `DesignStudioBoardExportsService::RENDERER_MAXIMUM_WIDTH` pixels wide), a region cut by
  `DesignStudioBoardExportsService::cutRegionOfPicture()`; the quota type is
  `DesignStudioBoardExportsService::PICTURE_QUOTA_TYPE`. The job's field is `DesignBoardRenderedThumbnails::$scale`.
  The store: `DesignStudioFilesService::storeBoardPicture()`, `DesignStudioFilesService::readBoardPicture()`,
  `DesignStudioFilesService::getBoardPictureObjectKey()`. The command's formats are `DesignStudioExport::FORMATS`
  (`DesignStudioExport::FORMAT_PNG`), its scale is read by `DesignStudioExport::readScale()`.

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
| dependencies hash | what the delivered board pulls in: on a canvas without a design system exactly its asset files (`assetsHash`); with one `sha1("assets <assetsHash or ->\ndesignSystem <key> <designSystemHash>")`, for a board that uses components followed by one `"\ncomponent <path>:<blob hash or ->"` per component file and file it references, in path order | `DesignStudioBoardView::$dependenciesHash`, a thread root, a status, the thumbnail key, the URL as `assetsHash` |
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
invalidated. Thumbnail rows can be deleted at any time and are rendered again on demand; the old ones stay until
`app:design-studio:prune-thumbnails` deletes them ("Pruning thumbnails").

### Pruning thumbnails

Nothing invalidates a thumbnail, so every new board version, runtime build, changed asset or design system file,
changed theme style and new `rendererVersion` leaves the old pictures behind: three objects
(`thumbnails/<key>.png`, `-w120.png`, `-w640.webp` or `.jpg`) and a row of `DesignStudioThumbnails`.
`app:design-studio:prune-thumbnails` finds and deletes them (`DesignStudioThumbnailPruneService::pruneThumbnails()`).

```bash
php bin/console app:design-studio:prune-thumbnails                    # report only (default)
php bin/console app:design-studio:prune-thumbnails -v                 # … with every key, its reason and status
php bin/console app:design-studio:prune-thumbnails --delete           # delete pictures and rows past the grace period
php bin/console app:design-studio:prune-thumbnails --delete --graceDays=0 --project=app
```

**The rule.** A row is kept when one current picture of any configured canvas of this checkout — a fixed board, a
responsive board at its own size or one of its device frames — together with the row's own theme hash gives exactly the
row's key (`DesignStudioThumbnailsService::computeThumbnailKey()`, the function every lookup of the studio uses), and
that theme hash is one the studio offers: no theme, every theme the provider lists and every theme file of a design
system, each in light and dark, and every canvas' reference theme. Every other row is prunable, with a reason:
another renderer version, a board version no canvas has any more, a theme not offered, or a current board version whose
dependencies (asset files, design system files, components, runtime), device frame or scripts setting changed. The
theme list is the union over all canvases, so the rule may keep a row too many, never delete a picture a current board
shows. The comparison costs one hash per row and board version (`DesignStudioThumbnailLiveState`,
`DesignStudioThumbnailKeySource`); no board document is built and no theme rendered. A provider whose `findThemes()`
lists only part of its themes without a search text makes the unlisted themes' pictures prunable: they are rendered
again on demand.

**Guards.**

- **Run it in the checkout the studio serves.** The boards are this checkout's files: a picture another checkout shows
  (another branch, a deployment behind or ahead) on the same database is not live here. A configured canvas whose
  `canvas.json` is not in this checkout stops the prune before a row is read (`DesignDirectoryReaderService::isCanvasInCheckout()`).
- **Grace period** (`--graceDays`, default `DesignStudioThumbnailPruneService::DEFAULT_GRACE_DAYS` = 7): a prunable
  row whose full picture was stored less than that many days ago is left alone. The age comes from the thumbnail store
  (`DesignStudioFilesService::findThumbnailLastModified()`, a head request); a store with the narrow
  `BasicObjectStorage` contract cannot tell it, so its prunable rows are "age unknown" and left alone unless
  `--graceDays=0`. The row itself has no creation time.
- Rows stored after the prune started (ids above the highest id at its start) are not looked at.
- **`--project`**: only rows whose board version is a current board of that project are candidates; whether a row is
  live is still decided against every project (the same board file may be shown elsewhere). Rows of board versions no
  current board has are not attributed to any project and are left for a run without `--project`.
- No renderer configured: the command compares nothing.

**Deleting** (`DesignStudioThumbnailsService::deleteThumbnailWithPictures()`): the exported board pictures of the same key at
scale 1 and 2 ([Exporting a board as PNG](#exporting-a-board-as-png)), the preview copy, the cover copies (1280,
640 and the 960 px copy of 0.13.x), the small copy, the
full picture (`DesignStudioFilesService::deleteThumbnailObjects()`, which deletes only the keys of that very thumbnail),
then the row. A failed object delete keeps the row and is reported with its key; the next run deletes what is left.
The exit code is then 1. Rows are read and deleted without account rights, as the thread prune does.

**Out of scope.** Objects without a row (an upload whose row was never written) are not found: the studio's store may
have no listing. Kept board snapshots, asset files, theme styles, design system states and runtime files of commented
versions (`snapshots/…`) are review state and stay. Render requests and their pictures name boards, not thumbnail
keys: a pending picture renders its board's current version and needs no handling.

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
  of the purpose `designstudio.content` (`DesignBoardContentService::CONTENT_TOKEN_PURPOSE`; Core's `JWTPayload`, key
  derived from `APP_SECURITY_JWT_SIGNING_KEY`, which must be a secret of at least 16 characters, never a public key) with the account
  id, created for the viewer of the canvas view. A login token or a token of another purpose is refused. Issue time and
  expiry are quantised to half-hour windows (a token is valid for 30 to 60 minutes and is the same for every request of
  a window, so URLs stay stable and the browser cache works). The token's account is loaded and must still pass
  `canView()`. Every failure answers 404.
- **Sandboxed delivery.** Board files are untrusted HTML. `<script>` elements are removed before delivery, repeatedly
  until none is left (so `<scr<script></script>ipt>` does not join into one), and a `<script` start tag without an
  end is dropped (a canvas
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
  refused request carries no CORS header. Runtime files are classic scripts and stylesheets (no CORS fetch) and get
  no `Access-Control-Allow-Origin`.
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
- **Components.** Component files are application-authored like boards, but never run scripts: `<script>` elements,
  `on…` attributes and `javascript:` / `vbscript:` URLs are removed from them on every canvas (with a warning), a
  reference to a canvas' `assets/` becomes `about:invalid`. They are never served by a route: their markup is expanded
  into the board, their styles go into the design system element with `</style` escaped. Component names, variants
  and slot names from a board are escaped wherever they are written into HTML; a name becomes a path only through the
  name rule (`components/<name>.html`). Boards are not parsed with a DOM parser: a tokenizer replaces the tags' bytes
  only. Every limit (file size, depth, uses) ends in a marked box and a warning, never an exception or a partial page.
- **Code components and the runtime.** **Whoever can write the runtime folder runs code in the browser of every
  viewer** (and in the renderer). When an agent or an author may write the design folder, the runtime belongs outside
  it: set `runtimeFolder` to a build folder only the application's build writes. What may run in a board with a code
  component: the runtime's files from the configured folder and the loader by its hash, nothing else; the board's own
  scripts are removed (unless its canvas runs board scripts) and handlers stay blocked. The runtime path comes from
  the config only; manifest file names are resolved with `ContainedPath` inside it. The frame has no same-origin
  access (`sandbox allow-scripts` without `allow-same-origin`) and no network (`connect-src 'none'`). The runtime
  route gives no cross-origin read (no `Access-Control-Allow-Origin`) and checks the token before anything else.
  `props` are JSON, parsed and never evaluated; names from boards are escaped wherever they are written. The renderer
  never calls the application and stores uploaded files only under their verified hash.
- **Known limits, not changed here.** The design system route (and the runtime route) check the token only, not
  whether a canvas the viewer may see uses the system; kept copies of asset files and design system files share one
  snapshot area by blob hash and are reachable through the other route with token and hash. On a canvas that runs
  board scripts, the board's own scripts run before the loader and could read the renderer's ready nonce (such a
  canvas runs its board's code anyway). The runtime-folder overlap check compares the configured paths and, when both
  exist in the checkout, their real paths; a link created after the config was read is not seen until the next read.
- **Size limits.** `boardMaximumBytes`, `canvasJsonMaximumBytes`, `assetMaximumBytes` and the component limits (see [Configuration reference](#configuration-reference)).

## Frontend

The React frontend of the studio is the npm package **`@mgamadeus/ddd-design-studio`** in [`web/`](web/README.md):
the start page (summary row, recent visits, search over canvases and boards, filters, tiles / small tiles / list,
groups, pins, hover previews), project and canvas screens, the focus view, comment threads and review statuses, built on RTK Query and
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
( cd loader && node --test )
( cd renderer && node --test "test/*.test.js" )
```

`renderer/test/real-render.manual.js` renders a board with a fake runtime in a real Chromium (Playwright from
`PLAYWRIGHT_MODULE`, the browser from `CHROMIUM_EXECUTABLE`); it is not part of the automatic tests.
`renderer/test/browser.test.js` is: it renders in a real Chromium with the same two variables and is skipped when
Playwright cannot be loaded.

The suite runs without an application kernel and without a database (`tests/bootstrap.php` installs a minimal
container and registers the module's config directory).

The frontend package has its own checks (`web/README.md`, "Development"):

```bash
cd web
pnpm install
pnpm typecheck && pnpm test && pnpm build
```
