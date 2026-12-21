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

`POST /api/crawl` erwartet JSON mit einer Domain. Erfolgreiche Antworten werden zusätzlich als Eintrag in `var/crawls.json` gespeichert. Der Datensatz enthält jeweils die vollständige Crawl-Antwort; dadurch können später weitere Response-Felder ergänzt werden, ohne ein Datenbankschema migrieren zu müssen. Der Speicherpfad kann über `CRAWL_STORAGE_FILE` überschrieben werden.

Die Start-URL wird automatisch als HTTPS-URL mit Wurzelpfad gesetzt:

```sh
curl -X POST http://127.0.0.1:8000/api/crawl \\
  -H 'Content-Type: application/json' \\
  -d '{"domain":"example.org"}'
```

Der Endpoint ruft nur die Startseite ab, folgt maximal fünf HTTP(S)-Weiterleitungen und gibt die Seed-Domain als `target`, angeforderte und finale URL unter `request` sowie deduplizierte referenzierte Domains unter `references` zurück. Private und reservierte Zieladressen werden abgelehnt. HTML-Antworten sind auf 2 MB begrenzt.
# netterra
