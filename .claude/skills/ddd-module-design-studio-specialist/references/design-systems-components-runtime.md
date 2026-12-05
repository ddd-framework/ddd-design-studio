# Design systems, components and the runtime of code components

Part of the skill `ddd-module-design-studio-specialist`. Complete reference: the module README.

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
  folder. `components/` holds drawn components (next section), `runtime/` the default runtime folder (last
  section); `tokens/` is ignored (a later version); other entries give a warning.
- Deploy the design system folder with the canvas folders (web and worker image).
- Renderer documents get everything inlined (base64, about 4/3 of the files' size): a renderer of the application's
  own must accept the body (bundled one: 32 MB) and find the theme by `style[data-design-theme]`.

## Components: compose boards from drawn parts

A drawn component is `components/<name>.html` of the design system; a board (or a generator writing one) uses it by
name. Nothing is evaluated: a variant is chosen and slots are filled. A template (page frame) is just a component with
slots.

```html
<!-- design/_systems/app/components/button.html -->
<design-component-definition label="Button">
  <style>.btn { padding: 8px 16px }</style>
  <template variant="primary"><button class="btn btn--primary"><design-slot>Go</design-slot></button></template>
  <template><button class="btn"><design-slot></design-slot></button></template>   <!-- variant "default" -->
</design-component-definition>

<!-- in a board -->
<design-component name="button" variant="primary">Add file</design-component>
<design-component name="dialog"><span slot="title">Delete?</span><p>Body</p></design-component>
<design-component name="button" version="proposal">Try the new look</design-component>
```

- `name` required, `variant` default `default`, `version="proposal"` uses `components/<name>.proposal.html`. Quote
  every attribute value. A child element with `slot="x"` fills `<design-slot name="x">`; the rest fills the default slot;
  an empty slot shows its fallback (the `<design-slot>` content).
- Components nest (depth 8, 2000 uses per board with every placement of slot content counted, 512 KiB per file,
  8 MiB of component output per board: `DesignStudio.content.componentMaximum*`; the limits are part of the hash of a
  board with components); a box `output-limit` means a template repeats a slot that nesting multiplies; a cycle,
  an unknown component / variant / proposal, a code component without a usable runtime, an unclosed tag or a limit renders a red dashed box
  (`data-design-component-problem="<reason>"`) and a canvas warning `Board <board>: Component "<name>": …`
  (`app:design-studio:show` prints it). Never an exception.
- Component styles go into the design system element, layer `design-system`, once per board: the theme and the
  board's own CSS still win.
- A component references design system files as `../fonts/…` / `../images/…` (src, srcset, poster, href of
  `<image>`/`<use>`, `url()`); never a canvas' `assets/` (becomes `about:invalid`). Slot content may use `assets/`.
- Component files never run scripts (removed with `on…` handlers, `srcdoc` and `javascript:` URLs, also on a script
  canvas; comments end where a browser ends them, so `<!-->` hides nothing).
- A changed component changes the dependencies hash of the boards that use it only: they reload, get new thumbnails,
  threads keep the old component files. Boards without a tag keep their hash and bytes.
- Tags inside `<script>`, `<style>`, `<textarea>`, `<template>` or comments of the board are not expanded. On a canvas
  without a design system the tag stays as written (warning per board).
- `app:design-studio:export --format=html` writes the expanded board; the canvas view lists the components
  (`components`: name, label, kind, variants, slots, hasProposal).

## Code components and the runtime

A **code component** is a component of the application's own code, mounted in a board by the application's
**runtime** (classic scripts and stylesheets plus `runtime.json`). Full contract: the module README, "The runtime of
code components".

```php
// designSystems.php: the runtime outside the design folder when agents or authors may write that folder
['key' => 'app', 'folder' => 'design/_systems/app', 'runtimeFolder' => 'build/design-runtime'],   // default <folder>/runtime
```

```json
{ "contract": 1, "scripts": ["runtime.js"], "styles": ["runtime.css"],
  "components": { "review-card": { "label": "Review card", "variants": ["default", "compact"], "slots": ["default", "footer"],
                                   "examples": ["default", "long-text"], "sourceReference": "src/components/ReviewCard.tsx" } } }
```

```html
<design-component name="review-card" variant="compact" example="long-text" props='{"stars": 4}'>
  <p>default slot</p><span slot="footer">footer slot</span>
</design-component>
```

- The runtime defines `window.DesignStudioRuntime = { contract: 1, mount(element, {name, variant, example, props, slots}) }`;
  `mount()` resolves when the component settled, rejects with a message otherwise. No network, no same-origin access,
  in-memory `localStorage` / `sessionStorage` / `document.cookie`, images `data:` / `blob:`, no `window.parent`.
- Scripts are classic (no ES modules, no `eval`); styles hold no theme and no `@font-face` with a URL; names
  `^[a-z0-9][a-z0-9-]*$`; files `.js` / `.css`, no sub folders, at most 64.
- Any manifest problem: no code components, one warning `Design system '<key>': runtime.json: <cause>; no code
  components`; uses become the box `code-component`. A tag checked against the manifest: `unknown-variant`,
  `unknown-example`, `invalid-props` (not a JSON object, > 16 KiB), `undeclared-slot`. A rejected mount is a box at
  its place; the board goes on.
- **Security: whoever can write the runtime folder runs code in every viewer's browser.** Only the runtime's files
  and the loader (by hash) run; the board's own scripts are still removed on a canvas without board scripts.
- A new build changes the dependencies hash (and thumbnails) of the boards that use a code component only; threads
  keep the runtime of their state (`snapshots/runtime/<sha256>`).
- Only the loader marks a board ready: a board's own `data-design-board-ready` is removed, and the renderer accepts
  the mark only with its per-job nonce. The HTML export refuses a runtime script holding `<!--` and `<script`.
- Thumbnails and SVG need renderer contract 2 (`/healthz` with `"contract": 2, "runtime": true`); an older renderer
  fails such pictures at once with "renderer too old for boards with a runtime". "components failed: N" and
  "runtime not ready after N s" are failed tries with that reason; from renderer 1.3.1 the picture's `lastError` adds the
  first lines of the renderer's `diagnostics` (page errors, marked boxes, blocked requests); a job past the
  renderer's 120 s limit (`504`, renderer 1.3.2) also names the mount points still pending, and from renderer 1.3.3
  first the phase it was in and whether the board was ready (`phase: …`; thumbnails-and-exports.md). The renderer page has the
  origin `https://design-board.invalid` (1.3.1; before it `about:blank`, where `new URL(path, location.origin)` throws).
  The HTML export inlines the runtime (refused above
  `htmlExportRuntimeMaximumBytes`, 40 MiB).
- In a frame the loader posts `{ type: 'design-studio-board-ready', state }` to the embedding page with its mark
  (nothing else of the parent); the canvas keeps a runtime board's thumbnail in front until then (fallback 120 s).
- No frames inside a board: the policy has no `frame-src`, so a component that draws in its own `blob:` / `data:` /
  host frame gets an empty frame and settles in its loading state. Deliberate (the frame would inherit the board's
  `script-src` anyway); a component draws in the board's document (DOM, `<canvas>`, SVG).
- Debugging: `app:design-studio:show` prints the runtime warning and the boxes; the canvas view lists code components
  (`kind: code`, `examples`, `sourceReference`) and `usesRuntime` per board; at most 3 such boards are live at once.
