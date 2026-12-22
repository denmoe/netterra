<?php

namespace App\Service;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HomepageCrawler implements CrawlerInterface
{
    private const MAX_REDIRECTS = 5;
    private const MAX_HTML_BYTES = 2_000_000;

    private HttpClientInterface $client;

    public function __construct()
    {
        $this->client = HttpClient::create([
            'headers' => ['User-Agent' => 'WebGraphExplorer/0.1 (+controlled homepage link analysis)'],
            'max_redirects' => 0,
            'timeout' => 10,
            'max_duration' => 20,
        ]);
    }

    /** @return array{
     *      target: string,
     *      request: array{
     *          requestedUrl: string,
     *          finalUrl: string,
     *          httpStatus: int,
     *      },
     *      meta: array{requestedAt: string, refCount: int},
     *      references: list<string>
     *  }
     */
    public function crawl(string $requestedUrl): array
    {
        $requestedAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM);
        $currentUrl = $this->normalizeHttpUrl($requestedUrl);
        $visited = [];
        $redirects = 0;

        while (true) {
            $this->assertPublicDestination($currentUrl);
            if (isset($visited[$currentUrl])) {
                throw new CrawlException('The page contains a redirect loop.', 422);
            }
            $visited[$currentUrl] = true;

            try {
                $response = $this->client->request('GET', $currentUrl);
                $status = $response->getStatusCode();
                $headers = $response->getHeaders(false);
            } catch (\Throwable $exception) {
                throw new CrawlException('The homepage could not be fetched.', 502);
            }

            if ($status >= 300 && $status < 400 && isset($headers['location'][0])) {
                if ($redirects >= self::MAX_REDIRECTS) {
                    throw new CrawlException('The page exceeded the limit of five redirects.', 422);
                }
                $currentUrl = $this->normalizeHttpUrl($this->resolveUrl($currentUrl, $headers['location'][0]));
                ++$redirects;
                continue;
            }

            if ($status < 200 || $status >= 300) {
                throw new CrawlException(sprintf('The homepage responded with HTTP %d.', $status), 502);
            }

            $contentType = strtolower($headers['content-type'][0] ?? '');
            if (!str_contains($contentType, 'text/html') && !str_contains($contentType, 'application/xhtml+xml')) {
                throw new CrawlException('The start URL did not return an HTML document.', 422);
            }

            $html = $this->readLimitedBody($response);
            break;
        }

        $sourceDomain = $this->domainFromUrl($currentUrl);
        $domains = [];
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($document->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));
            if ('' === $href || str_starts_with($href, '#')) {
                continue;
            }

            try {
                $targetUrl = $this->normalizeHttpUrl($this->resolveUrl($currentUrl, $href));
                $targetDomain = $this->domainFromUrl($targetUrl);
            } catch (CrawlException) {
                continue;
            }

            if ($targetDomain !== $sourceDomain) {
                $domains[$targetDomain] = true;
            }
        }

        $references = array_keys($domains);
        sort($references, SORT_STRING);

        return [
            'target' => $sourceDomain,
            'request' => [
                'requestedUrl' => $requestedUrl,
                'finalUrl' => $currentUrl,
                'httpStatus' => $status,
            ],
            'meta' => [
                'requestedAt' => $requestedAt,
                'refCount' => count($references),
            ],
            'references' => $references,
        ];
    }

    private function normalizeHttpUrl(string $url): string
    {
        $url = trim($url);
        if ('' === $url || preg_match('/[\x00-\x20\\\\]/', $url)) {
            throw new CrawlException('Please provide a valid HTTP or HTTPS URL.', 400);
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            throw new CrawlException('Please provide a valid HTTP or HTTPS URL without credentials.', 400);
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if ('' === $host || strlen($host) > 253) {
            throw new CrawlException('The URL does not contain a valid hostname.', 400);
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return strtolower($parts['scheme']).'://'.$host.$port.('' === $path ? '/' : $path).$query;
    }

    private function domainFromUrl(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return strtolower(rtrim((string) $host, '.'));
    }

    private function assertPublicDestination(string $url): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(gethostbynamel($host) ?: [], array_map(
            static fn (array $record): string => $record['ipv6'],
            dns_get_record($host, DNS_AAAA) ?: [],
        ));

        if ([] === $addresses) {
            throw new CrawlException('The hostname could not be resolved.', 422);
        }

        foreach (array_unique($addresses) as $address) {
            if (false === filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new CrawlException('Destinations in private or reserved networks cannot be fetched.', 422);
            }
        }
    }

    private function readLimitedBody(\Symfony\Contracts\HttpClient\ResponseInterface $response): string
    {
        $stream = $this->client->stream($response);
        $body = '';
        foreach ($stream as $chunk) {
            if ($chunk->isTimeout()) {
                throw new CrawlException('A timeout occurred while reading the homepage.', 502);
            }
            $body .= $chunk->getContent();
            if (strlen($body) > self::MAX_HTML_BYTES) {
                throw new CrawlException('The homepage exceeds the 2 MB size limit.', 422);
            }
        }

        return $body;
    }

    private function resolveUrl(string $baseUrl, string $reference): string
    {
        $reference = trim($reference);
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $reference)) {
            return $reference;
        }
        $base = parse_url($baseUrl);
        if (str_starts_with($reference, '//')) {
            return $base['scheme'].':'.$reference;
        }
        $origin = $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '');
        if (str_starts_with($reference, '#')) {
            return $baseUrl;
        }
        if (str_starts_with($reference, '?')) {
            return $origin.($base['path'] ?? '/').$reference;
        }
        if (str_starts_with($reference, '/')) {
            return $origin.$reference;
        }
        $path = $base['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);
        $joined = $directory.$reference;
        $segments = [];
        foreach (explode('/', $joined) as $segment) {
            if ('..' === $segment) {
                array_pop($segments);
            } elseif ('.' !== $segment) {
                $segments[] = $segment;
            }
        }

        return $origin.implode('/', $segments);
    }
}
