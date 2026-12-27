FROM php:8.3-cli

WORKDIR /app

COPY . .

RUN mkdir -p tmp data uploads storage

EXPOSE 10000

CMD ["sh", "start-render.sh"]
