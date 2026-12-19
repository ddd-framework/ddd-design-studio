# design-board-renderer — Playwright's image (Chromium + fonts + deps), version = the npm playwright in package.json.
# Node runs on the 24 LTS line, not on the Node the Playwright image ships: the npm packages are installed in a Node 24
# stage and that Node's binary replaces the image's own (the image's nodejs package and npm are removed).
# Pinned by digest: node:24-trixie-slim (multi-arch index digest, Node 24.24.0, 2026-12-19).
FROM node:24-trixie-slim@sha256:fc3d17e5f2086c620cceb5410af6a7b1e44e6e3079865fbd991101784c896fe6 AS node-deps
ENV NODE_ENV=production PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1
WORKDIR /app
COPY package.json ./
RUN npm install --omit=dev --no-audit --no-fund && npm cache clean --force

# Pinned by digest: mcr.microsoft.com/playwright:v1.64.1-noble (multi-arch index digest).
FROM mcr.microsoft.com/playwright:v1.64.1-noble@sha256:2f05f8a734509a7b3f26a912639488ee08f58a7b292d14d62271bcff9038768f

ENV NODE_ENV=production \
    PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 \
    PLAYWRIGHT_BROWSERS_PATH=/ms-playwright \
    HOME=/tmp \
    XDG_CONFIG_HOME=/tmp/.chromium \
    XDG_CACHE_HOME=/tmp/.chromium

# pdftocairo (poppler) converts the PDF Chromium prints into the SVG of the vector job; the image's own Node (nodejs
# package, npm, global yarn) goes, the Node 24 binary takes its place
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && apt-get purge -y nodejs \
    && rm -rf /var/lib/apt/lists/* /usr/lib/node_modules /usr/bin/yarn /usr/bin/yarnpkg
COPY --from=node-deps /usr/local/bin/node /usr/local/bin/node
RUN case "$(node --version)" in v24.*) ;; *) echo "expected Node 24, got $(node --version)" >&2; exit 1 ;; esac

WORKDIR /app
COPY package.json ./
COPY --from=node-deps /app/node_modules ./node_modules
COPY server.js app.js jobs.js renderer.js runtime-files.js ./
COPY fonts ./fonts

# non-root; works with readOnlyRootFilesystem as long as /tmp is a writable emptyDir (Chromium profile, crash dumps,
# the runtime file store's default directory /tmp/design-board-runtime-files)
USER pwuser
EXPOSE 8080
CMD ["node", "server.js"]
