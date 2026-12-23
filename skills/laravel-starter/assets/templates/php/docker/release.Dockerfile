FROM php:8.4-cli-alpine AS base
RUN apk upgrade --no-cache && apk add --no-cache curl
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pcntl zip swoole \
    && php -r 'exit(extension_loaded("swoole") ? 0 : 1);'
WORKDIR /app

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache git unzip
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

FROM vendor AS assets
ARG VITE_APP_NAME=Laravel
COPY --from=node:22-alpine /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-alpine /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY . .
RUN if [ -f package.json ]; then \
        npm ci --ignore-scripts --no-audit --no-fund && \
        VITE_APP_NAME="$VITE_APP_NAME" npm run build; \
    else \
        mkdir -p public/build; \
    fi

FROM base AS release
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN rm -f .env .env.local && rm -rf .git .starter node_modules tests test-results playwright-report
ENV APP_ENV=production APP_DEBUG=false OCTANE_SERVER=swoole LOG_CHANNEL=stderr
EXPOSE 8000
CMD ["php", "artisan", "octane:start", "--server=swoole", "--host=0.0.0.0", "--port=8000", "--no-interaction"]
