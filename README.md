# Web Graph Explorer — Backend

A minimal Symfony 7.4 LTS skeleton for the Web Graph Explorer API. The first endpoint is a basic health check; the crawler is planned as a follow-up step.

## Requirements

- PHP 8.2 or later
- Composer 2

## Run locally

```sh
composer install
php -S 127.0.0.1:8000 -t public
```

Call the health endpoint:

```sh
curl http://127.0.0.1:8000/api/health
```

Expected response: `{"status":"ok"}`.

## Homepage crawl (MVP)

`POST /api/crawl` accepts JSON containing a domain. Successful responses are also saved as an entry in `var/crawls.json`. Each record contains the complete crawl response, allowing response fields to be added later without a database schema migration. Override the storage path with `CRAWL_STORAGE_FILE`.

The start URL is automatically set to HTTPS with a root path:

```sh
curl -X POST http://127.0.0.1:8000/api/crawl \
  -H 'Content-Type: application/json' \
  -d '{"domain":"example.org"}'
```

The endpoint fetches only the homepage, follows up to five HTTP(S) redirects, and returns the seed domain as `target`, the requested and final URLs under `request`, and deduplicated referenced domains under `references`. Private and reserved destination addresses are rejected. HTML responses are limited to 2 MB.
