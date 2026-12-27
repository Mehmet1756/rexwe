FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       libsqlite3-dev \
       pkg-config \
       gcc \
       make \
    && docker-php-ext-install -j"$(nproc)" pdo_sqlite sqlite3 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY . .

RUN mkdir -p tmp data uploads storage

EXPOSE 10000

CMD ["sh", "start-render.sh"]
