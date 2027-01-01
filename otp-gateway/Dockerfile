# OpenWA-OTP (MIT, https://github.com/UmangSattawan/OpenWA-OTP) at one reviewed commit, plus Al Bahar's send-message endpoint.
# To update: read the upstream changes, change OPENWA_COMMIT, build. The build stops if the patch no longer fits.
FROM node:22-alpine AS build
RUN apk add --no-cache git && npm install -g pnpm@10.28.0
WORKDIR /app
ARG OPENWA_COMMIT=1e86b6e94bcb0a54bfc06c017af1869918f36def
RUN git init -q . \
 && git fetch -q --depth 1 https://github.com/UmangSattawan/OpenWA-OTP.git "$OPENWA_COMMIT" \
 && git checkout -q FETCH_HEAD
COPY send-message.patch /tmp/
RUN git apply /tmp/send-message.patch
COPY send-message.js src/
RUN pnpm install --frozen-lockfile && pnpm build && CI=true pnpm prune --prod && rm -rf .git

FROM node:22-alpine
ENV NODE_ENV=production PORT=3000
WORKDIR /app
COPY --from=build /app /app
# data = apps, key hashes, settings, logs; auth_info = the linked WhatsApp session. Both must outlive the container.
RUN mkdir -p data auth_info && chown node:node data auth_info
USER node
EXPOSE 3000
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s CMD wget -qO- http://127.0.0.1:3000/health >/dev/null || exit 1
CMD ["node", "src/index.js"]
