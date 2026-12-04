FROM php:8.2-cli

RUN docker-php-ext-install pdo_mysql mysql

WORKDIR /app
COPY . .

CMD php -S 0.0.0.0 :$ {PORT:-8080} -t .