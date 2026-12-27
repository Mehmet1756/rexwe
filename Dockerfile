FROM php:8.3-cli

RUN apt-get update && apt-get install -y \
    libsqlite3-dev \
    pkg-config \
    && docker-php-ext-install pdo_sqlite sqlite3 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY . .

RUN mkdir -p tmp data uploads storage

EXPOSE 10000

CMD ["sh", "start-render.sh"]
