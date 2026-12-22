<?php

namespace App\Service;

use Symfony\Component\Uid\Uuid;

/** Stores one merged crawl result per target, without constraining payload fields. */
final class JsonCrawlStorage implements CrawlStorageInterface
{
    public function __construct(private readonly string $filePath)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        if (!is_file($this->filePath)) {
            return [];
        }

        $contents = file_get_contents($this->filePath);
        if (false === $contents || '' === trim($contents)) {
            return [];
        }

        $records = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($records) || !array_is_list($records)) {
            throw new \RuntimeException('Crawl storage must contain a JSON array.');
        }

        return $records;
    }

    public function nextPendingTarget(): ?string
    {
        foreach ($this->all() as $record) {
            if (is_array($record) && 'pending' === ($record['status'] ?? null) && is_string($record['target'] ?? null)) {
                return $record['target'];
            }
        }

        return null;
    }

    /** @return array{crawled: int, pending: int, failed: int, total: int} */
    public function stats(): array
    {
        $stats = ['crawled' => 0, 'pending' => 0, 'failed' => 0];
        foreach ($this->all() as $record) {
            $status = $record['status'] ?? null;
            if (is_string($status) && array_key_exists($status, $stats)) {
                ++$stats[$status];
            }
        }
        $stats['total'] = array_sum($stats);

        return $stats;
    }

    /** @param array<string, mixed> $result */
    public function merge(array $result): array
    {
        if (!isset($result['target']) || !is_string($result['target'])) {
            throw new \InvalidArgumentException('Crawl result must contain a target domain.');
        }
        $directory = dirname($this->filePath);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Could not create storage directory "%s".', $directory));
        }

        $handle = fopen($this->filePath, 'c+');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Could not open crawl storage file "%s".', $this->filePath));
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Could not lock crawl storage file.');
            }
            $contents = stream_get_contents($handle);
            $records = '' === $contents ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($records) || !array_is_list($records)) {
                throw new \RuntimeException('Crawl storage must contain a JSON array.');
            }
            $index = null;
            foreach ($records as $i => $record) {
                if (is_array($record) && ($record['target'] ?? null) === $result['target']) {
                    $index = $i;
                    break;
                }
            }
            // Ensure the record being merged has an ID before resolving references.
            if (null === $index) {
                $result = ['id' => Uuid::v4()->toRfc4122(), 'status' => 'crawled', ...$result];
            } else {
                $result['id'] = $records[$index]['id'] ?? Uuid::v4()->toRfc4122();
                $result['status'] = 'crawled';
            }

            // Create pending records for newly discovered domains so every reference has an ID.
            foreach ($this->referenceDomains($result['references'] ?? []) as $domain) {
                $known = false;
                foreach ($records as $record) {
                    if (is_array($record) && ($record['target'] ?? null) === $domain) {
                        $known = true;
                        break;
                    }
                }
                if (!$known && $domain !== $result['target']) {
                    $records[] = [
                        'id' => Uuid::v4()->toRfc4122(),
                        'target' => $domain,
                        'status' => 'pending',
                        'references' => [],
                    ];
                }
            }

            $referenceTargets = [];
            foreach ($records as $record) {
                if (is_array($record) && isset($record['target'], $record['id']) && is_string($record['target']) && is_string($record['id'])) {
                    $referenceTargets[$record['target']] = $record['id'];
                }
            }
            $referenceTargets[$result['target']] = $result['id'];
            $referenceDomains = $this->referenceDomains($result['references'] ?? []);
            $references = [];
            foreach ($referenceDomains as $domain) {
                $references[] = [
                    'targetId' => $referenceTargets[$domain] ?? null,
                    'target' => $domain,
                ];
            }

            if (null === $index) {
                $result['references'] = $references;
                $records[] = $result;
            } else {
                $existing = $records[$index];
                $mergedDomains = array_values(array_unique([
                    ...$this->referenceDomains($existing['references'] ?? []),
                    ...$referenceDomains,
                ]));
                sort($mergedDomains, SORT_STRING);
                $result = [...$existing, ...$result, 'references' => array_map(static fn (string $domain): array => [
                    'targetId' => $referenceTargets[$domain] ?? null,
                    'target' => $domain,
                ], $mergedDomains)];
                $records[$index] = $result;
            }

            // A target may have acquired an ID in a later crawl; refresh all inbound references.
            $referenceTargets[$result['target']] = $result['id'];
            foreach ($records as &$record) {
                if (!is_array($record) || !is_array($record['references'] ?? null)) {
                    continue;
                }
                foreach ($record['references'] as &$reference) {
                    if (is_string($reference)) {
                        $reference = ['targetId' => $referenceTargets[$reference] ?? null, 'target' => $reference];
                    } elseif (is_array($reference) && isset($reference['target']) && is_string($reference['target'])) {
                        $reference['targetId'] = $referenceTargets[$reference['target']] ?? ($reference['targetId'] ?? null);
                    }
                }
                unset($reference);
            }
            unset($record);
            $encoded = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded)) {
                throw new \RuntimeException('Could not write crawl storage file.');
            }
            fflush($handle);
            flock($handle, LOCK_UN);

            return $result;
        } finally {
            fclose($handle);
        }
    }

    /** @return array<string, mixed> */
    public function markFailed(string $target, string $error, int $httpStatus): array
    {
        $records = $this->all();
        foreach ($records as $record) {
            if (($record['target'] ?? null) === $target) {
                $record['status'] = 'failed';
                $record['request'] = [...($record['request'] ?? []), 'errorMessage' => $error, 'httpStatus' => $httpStatus];
                unset($record['error']);
                return $this->replaceRecord($record);
            }
        }

        return $this->merge([
            'target' => $target,
            'status' => 'failed',
            'request' => ['errorMessage' => $error, 'httpStatus' => $httpStatus],
            'references' => [],
        ]);
    }

    /** @param array<string, mixed> $updated @return array<string, mixed> */
    private function replaceRecord(array $updated): array
    {
        $handle = fopen($this->filePath, 'c+');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Could not open crawl storage file "%s".', $this->filePath));
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Could not lock crawl storage file.');
            }
            rewind($handle);
            $contents = stream_get_contents($handle);
            $records = '' === $contents ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            foreach ($records as &$record) {
                if (($record['target'] ?? null) === $updated['target']) {
                    $record = $updated;
                    break;
                }
            }
            unset($record);
            $encoded = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded)) {
                throw new \RuntimeException('Could not write crawl storage file.');
            }
            fflush($handle);

            return $updated;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return list<string> */
    private function referenceDomains(mixed $references): array
    {
        if (!is_array($references)) {
            return [];
        }
        $domains = [];
        foreach ($references as $reference) {
            $domain = is_string($reference) ? $reference : (is_array($reference) ? ($reference['target'] ?? null) : null);
            if (is_string($domain) && '' !== $domain) {
                $domains[$domain] = true;
            }
        }
        $result = array_keys($domains);
        sort($result, SORT_STRING);

        return $result;
    }
}
