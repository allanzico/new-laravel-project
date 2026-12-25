FROM rust:1-bookworm AS build
ENV CARGO_REGISTRIES_CRATES_IO_PROTOCOL=sparse
WORKDIR /app
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY . .
RUN if [ -f package.json ]; then if [ -f package-lock.json ]; then npm ci --ignore-scripts --no-audit --no-fund; else npm install --ignore-scripts --no-audit --no-fund; fi && npm run build; fi
RUN cargo build --release && cp "/app/target/release/$(sed -n 's/^name *= *"\([^"]*\)"/\1/p' Cargo.toml | head -n 1)" /usr/local/bin/laravel-app

FROM debian:bookworm-slim AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl libssl3 && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY --from=build /usr/local/bin/laravel-app /usr/local/bin/laravel-app
COPY --from=build /app/public ./public
COPY --from=build /app/resources/views ./resources/views
RUN mkdir -p storage/app/private storage/app/public storage/framework/sessions storage/logs
EXPOSE 8000
CMD ["sh", "-ec", "/usr/local/bin/laravel-app migrate --force && exec /usr/local/bin/laravel-app serve --host=0.0.0.0 --port=8000"]
