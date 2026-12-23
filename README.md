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

Get the current number of domains in each crawl state with `GET /api/stats`:

```sh
curl http://127.0.0.1:8000/api/stats
```

The JSON response contains `crawled`, `pending`, and `failed` counts, plus `total`, their sum. A missing crawl storage file returns zero for each count.

List stored crawl records with `GET /api/crawls`. Use the optional `q` query parameter to filter targets by a case-insensitive substring. Pagination uses `limit` (default 20, maximum 100) and `offset` (default 0):

```sh
curl 'http://127.0.0.1:8000/api/crawls?q=example.org&limit=20&offset=0'
```

The response contains an `items` array of crawl records, plus `total` (number matching `q` before pagination), `limit`, and `offset`.

`POST /api/crawl` accepts JSON containing a domain. Successful responses are saved in `var/crawls.json`, with one record per normalized target domain. Each record has a stable `id`. Its `references` list contains objects with the referenced domain in `target` and that domain record's ID in `targetId`. `targetId` is `null` until that domain has been crawled and stored; a later crawl fills in the ID. Repeated crawls merge references by target domain. Override the storage path with `CRAWL_STORAGE_FILE`.

The start URL is automatically set to HTTPS with a root path:

```sh
curl -X POST http://127.0.0.1:8000/api/crawl \
  -H 'Content-Type: application/json' \
  -d '{"domain":"example.org"}'
```

The endpoint fetches only the homepage, follows up to five HTTP(S) redirects, and returns the seed domain as `target`, the requested and final URLs under `request`, and deduplicated references under `references`. Each reference has the form `{ "targetId": "…", "target": "example.org" }`; `targetId` is `null` if the referenced domain has no stored crawl record yet. Private and reserved destination addresses are rejected. HTML responses are limited to 2 MB.

Run the same crawl from the command line:

```sh
php bin/console app:crawl example.org
```

To continue from the crawl storage, pass `--resume`. The command picks the first target with `pending` status:

```bash
php bin/console app:crawl --resume
```

The command merges the result into the same `var/crawls.json` storage used by the API (or the path configured by `CRAWL_STORAGE_FILE`). Crawl or storage failures are printed to the command output and the command continues with any remaining queued domains.

To also crawl domains discovered in each homepage, enable `--crawl-references`. `--max-references` limits how many discovered domains are crawled (default: 10):

```sh
php bin/console app:crawl example.org --crawl-references --max-references=25
```

The limit applies across the command run, and domains are only queued once. Each crawled result is saved as it completes.

## Tests

Install the project dependencies, including the development dependencies:

```sh
composer install
```

Run the PHPUnit suite with:

```sh
php bin/phpunit
```

The tests are in `tests/`. They cover crawler URL validation and storage behavior, including reference merging and target ID resolution.

## Code style

Check PHP formatting with PHP-CS-Fixer:

```sh
composer cs:check
```

Apply the configured Symfony coding standard:

```sh
composer cs:fix
```
