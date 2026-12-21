<?php

namespace App\Service;

interface CrawlerInterface
{
    /** @return array{target: string, request: array, references: list<string>} */
    public function crawl(string $requestedUrl): array;
}
