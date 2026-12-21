<?php

namespace App\Service;

use Symfony\Component\Uid\Uuid;

/** Stores one merged crawl result per target, without constraining payload fields. */
final class JsonCrawlStorage
{
    public function __construct(private readonly string $filePath)
    {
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
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Could not open crawl storage file "%s".', $this->filePath));
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new \RuntimeException('Could not lock crawl storage file.');
            }
            $contents = stream_get_contents($handle);
            $records = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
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
            if ($index === null) {
                $result = ['id' => Uuid::v4()->toRfc4122(), ...$result];
                $records[] = $result;
            } else {
                $existing = $records[$index];
                $references = array_values(array_unique([
                    ...(is_array($existing['references'] ?? null) ? $existing['references'] : []),
                    ...(is_array($result['references'] ?? null) ? $result['references'] : []),
                ]));
                $result = [...$existing, ...$result, 'id' => $existing['id'] ?? Uuid::v4()->toRfc4122(), 'references' => $references];
                $records[$index] = $result;
            }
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
}
