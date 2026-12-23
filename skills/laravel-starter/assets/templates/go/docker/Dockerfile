FROM golang:1.23-alpine AS build
WORKDIR /app
COPY go.mod go.sum ./
RUN go mod download
COPY . .
RUN CGO_ENABLED=0 go build -o /usr/local/bin/laravel-app ./cmd/server

FROM alpine:3.21 AS runtime
RUN apk add --no-cache ca-certificates curl
WORKDIR /app
COPY --from=build /usr/local/bin/laravel-app /usr/local/bin/laravel-app
EXPOSE 8000
CMD ["/usr/local/bin/laravel-app", "serve", "--addr=:8000"]
