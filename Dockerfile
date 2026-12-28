FROM php:8.3-cli
WORKDIR /app
RUN apt-get update \
 && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
 && docker-php-ext-install pdo_sqlite curl \
 && rm -rf /var/lib/apt/lists/*
COPY . .
RUN mkdir -p data && chmod 700 data
ENV PHP_CLI_SERVER_WORKERS=4
CMD ["sh","-c","php -d upload_max_filesize=32M -d post_max_size=33M -S 0.0.0.0:${PORT:-8080} router.php"]
