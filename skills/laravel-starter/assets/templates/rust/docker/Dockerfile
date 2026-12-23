FROM rust:1.83-alpine AS build
RUN apk add --no-cache musl-dev
WORKDIR /app
COPY Cargo.toml Cargo.lock ./
COPY src ./src
RUN cargo build --release

FROM alpine:3.21 AS runtime
RUN apk add --no-cache ca-certificates curl
WORKDIR /app
COPY --from=build /app/target/release/laravel-app /usr/local/bin/laravel-app
EXPOSE 8000
CMD ["/usr/local/bin/laravel-app", "serve", "--addr=:8000"]
