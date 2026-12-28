FROM php:8.3-cli
WORKDIR /app
COPY . .
RUN mkdir -p data
ENV PHP_CLI_SERVER_WORKERS=4
CMD ["sh","-c","php -S 0.0.0.0:${PORT:-8080} router.php"]
