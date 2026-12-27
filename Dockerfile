FROM php:8.3-cli

RUN docker-php-ext-install pdo_sqlite sqlite3

WORKDIR /app

COPY . .

RUN mkdir -p tmp data uploads storage

EXPOSE 10000

CMD ["sh", "start-render.sh"]
