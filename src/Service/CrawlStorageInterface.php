<?php

namespace App\Service;

interface CrawlStorageInterface
{
    /** Return the next target waiting to be crawled, or null when none remain. */
    public function nextPendingTarget(): ?string;

    /** @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public function merge(array $result): array;

    /** @return array<string, mixed> */
    public function markFailed(string $target, string $error, int $httpStatus): array;
}
