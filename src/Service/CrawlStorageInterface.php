<?php

namespace App\Service;

interface CrawlStorageInterface
{
    /** @param array<string, mixed> $result
     *  @return array<string, mixed>
     */
    public function merge(array $result): array;
}
