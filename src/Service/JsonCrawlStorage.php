<?php

namespace App\Service;

use Symfony\Component\Uid\Uuid;

/** Stores crawl results as an append-only JSON array, without constraining payload fields. */
final class JsonCrawlStorage
{
    public function __construct(private readonly string $filePath)
    {
    }

    /** @param array<string, mixed> $result */
    public function append(array $result): void
    {
        // Keep the storage identifier separate from the crawler response payload.
        $result = ['id' => Uuid::v4()->toRfc4122(), ...$result];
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
            $records[] = $result;
            $encoded = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded)) {
                throw new \RuntimeException('Could not write crawl storage file.');
            }
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
