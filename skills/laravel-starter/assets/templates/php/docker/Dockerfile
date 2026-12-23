FROM php:8.4-cli-bookworm AS runtime
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pcntl zip swoole \
    && php -r 'exit(extension_loaded("swoole") ? 0 : 1);'
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN printf 'upload_max_filesize=10M\npost_max_size=12M\n' > /usr/local/etc/php/conf.d/uploads.ini
WORKDIR /app

FROM runtime AS generator
ARG TARGETARCH
RUN set -eu; \
    case "$TARGETARCH" in \
        arm64) arch=aarch64; sha=032b38c0cc226d64faa34801f3b9fd6ee5214fb12bb56060b4674603b251c8bd ;; \
        amd64) arch=x86_64; sha=750aaaa190845d528318dee1dc12ad4d8aa1add65fd98761040e148b1861fa4c ;; \
        *) echo "Unsupported CPU $TARGETARCH" >&2; exit 1 ;; \
    esac; \
    apt-get update && apt-get install -y --no-install-recommends git unzip xz-utils && rm -rf /var/lib/apt/lists/*; \
    name="laravel-cli-$arch-unknown-linux-gnu"; \
    curl -fsSL --retry 3 "https://github.com/laravel/cli/releases/download/v0.2.7/$name.tar.xz" -o /tmp/cli.tar.xz; \
    echo "$sha  /tmp/cli.tar.xz" | sha256sum -c -; \
    tar -xJf /tmp/cli.tar.xz --strip-components=1 -C /usr/local/bin "$name/laravel"; \
    rm /tmp/cli.tar.xz; \
    laravel --version

FROM generator AS web-generator
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
