# syntax=docker/dockerfile:1
#
# The public website (Next.js), as a self-contained server (output: "standalone", next.config.ts).
# Built from the repository root on the server (arm64):
#
#   docker compose -f deploy/compose.yaml build web
#
# NEXT_PUBLIC_* values are written into the browser's JavaScript when the site is built, so they are
# build arguments: changing the domain or the Turnstile key needs a new build (deploy.sh does it).
# The build does not need the API: pages it cannot fill are filled when visitors ask for them.

FROM node:22-bookworm-slim AS build
WORKDIR /build
COPY apps/web/package.json apps/web/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY apps/web/ ./

ARG NEXT_PUBLIC_API_URL
ARG NEXT_PUBLIC_TURNSTILE_SITE_KEY=""
# The map squares of property and land maps (D28); empty: OpenStreetMap's (src/lib/maps/tiles.ts).
ARG NEXT_PUBLIC_MAP_TILES=""
ARG SITE_URL
ENV NEXT_PUBLIC_API_URL=${NEXT_PUBLIC_API_URL} \
    NEXT_PUBLIC_TURNSTILE_SITE_KEY=${NEXT_PUBLIC_TURNSTILE_SITE_KEY} \
    NEXT_PUBLIC_MAP_TILES=${NEXT_PUBLIC_MAP_TILES} \
    SITE_URL=${SITE_URL} \
    NEXT_OUTPUT_STANDALONE=1 \
    NEXT_TELEMETRY_DISABLED=1

RUN npx next build \
    && cp -r public .next/standalone/ \
    && cp -r .next/static .next/standalone/.next/

FROM node:22-bookworm-slim
WORKDIR /app
ENV NODE_ENV=production \
    HOSTNAME=0.0.0.0 \
    PORT=3000 \
    NEXT_TELEMETRY_DISABLED=1
COPY --from=build --chown=node:node /build/.next/standalone ./
USER node
EXPOSE 3000
CMD ["node", "server.js"]
