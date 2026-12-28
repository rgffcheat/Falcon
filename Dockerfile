FROM php:8.3-cli
WORKDIR /app
COPY . .
RUN mkdir -p data
ENV PHP_CLI_SERVER_WORKERS=4
CMD ["sh","-c","(while true; do php worker.php; sleep 2; done) & exec php -d upload_max_filesize=32M -d post_max_size=33M -S 0.0.0.0:${PORT:-8080} router.php"]
