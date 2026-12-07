# syntax=docker/dockerfile:1.7

# ---------- deps ----------
FROM node:22-alpine AS deps
WORKDIR /app
COPY package*.json ./
RUN --mount=type=cache,target=/root/.npm npm ci

# ---------- build ----------
FROM node:22-alpine AS builder
WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .
ENV NODE_ENV=production
ENV NODE_OPTIONS=--max-old-space-size=4096
# Release identity, passed by deploy-ghcr.yml (docs/global/DEPLOY.md § Releases)
# and baked into the build as public runtime config — the admin shows it. A
# plain `docker build` (build-check.yml, local) reads "dev".
ARG APP_VERSION=dev
ARG APP_RELEASE=
ARG APP_COMMIT=
ENV APP_VERSION=$APP_VERSION APP_RELEASE=$APP_RELEASE APP_COMMIT=$APP_COMMIT
RUN npm run build

# ---------- runtime ----------
FROM node:22-alpine AS runtime
WORKDIR /app

# Headless Chromium for server-side quotation PDF rendering (Nitro /api/documents route).
# Alpine's system Chromium + playwright-core (Playwright's bundled build is glibc-only).
RUN apk add --no-cache chromium nss freetype harfbuzz ca-certificates ttf-freefont

ENV NODE_ENV=production
ENV HOST=0.0.0.0
ENV PORT=3000
ENV NUXT_TELEMETRY_DISABLED=1
ENV PLAYWRIGHT_CHROMIUM_PATH=/usr/bin/chromium-browser

RUN addgroup -S nuxt && adduser -S nuxt -G nuxt
COPY --from=builder --chown=nuxt:nuxt /app/.output ./.output

USER nuxt
EXPOSE 3000

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD wget --no-verbose --tries=1 --spider http://127.0.0.1:3000 || exit 1

CMD ["node", ".output/server/index.mjs"]
