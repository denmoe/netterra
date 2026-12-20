# Web Graph Explorer — Backend

Minimales Symfony-7.4-LTS-Skeleton für die API des Web Graph Explorers. Der erste Endpunkt dient als einfacher Verfügbarkeitscheck; der Crawler wird in einem folgenden Schritt ergänzt.

## Voraussetzungen

- PHP 8.2 oder neuer
- Composer 2

## Lokal starten

```sh
composer install
php -S 127.0.0.1:8000 -t public
```

Aufruf des Health-Endpunkts:

```sh
curl http://127.0.0.1:8000/api/health
```

Erwartete Antwort: `{"status":"ok"}`.

## Startseiten-Crawl (MVP)

`POST /api/crawl` erwartet JSON mit einer `url`:

```sh
curl -X POST http://127.0.0.1:8000/api/crawl \\
  -H 'Content-Type: application/json' \\
  -d '{"url":"https://example.org"}'
```

Der Endpoint ruft nur die Startseite ab, folgt maximal fünf HTTP(S)-Weiterleitungen und gibt finale URL, Seed-Domain sowie deduplizierte externe Domains und Verbindungen zurück. Private und reservierte Zieladressen werden abgelehnt. HTML-Antworten sind auf 2 MB begrenzt.
# netterra
