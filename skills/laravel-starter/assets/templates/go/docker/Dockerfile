FROM golang:1.26-bookworm AS build
ENV GOTOOLCHAIN=auto
WORKDIR /app
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY go.mod go.sum* ./
RUN go mod download
COPY . .
RUN if [ -f package.json ]; then if [ -f package-lock.json ]; then npm ci --ignore-scripts --no-audit --no-fund; else npm install --ignore-scripts --no-audit --no-fund; fi && npm run build; fi
RUN CGO_ENABLED=0 go build -o /usr/local/bin/laravel-app .

FROM alpine:3.21 AS runtime
RUN apk add --no-cache ca-certificates curl
WORKDIR /app
COPY --from=build /usr/local/bin/laravel-app /usr/local/bin/laravel-app
COPY --from=build /app/public ./public
RUN mkdir -p storage/app/private storage/app/public storage/framework/sessions storage/logs
EXPOSE 8000
CMD ["sh", "-ec", "/usr/local/bin/laravel-app migrate --no-interaction && exec /usr/local/bin/laravel-app serve --host 0.0.0.0 --port 8000"]
