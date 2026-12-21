<?php

namespace App\Tests\Service;

use App\Service\JsonCrawlStorage;
use PHPUnit\Framework\TestCase;

final class JsonCrawlStorageTest extends TestCase
{
    private string $directory;
    private JsonCrawlStorage $storage;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/nettterra-tests-'.bin2hex(random_bytes(8));
        $this->storage = new JsonCrawlStorage($this->directory.'/crawls.json');
    }

    protected function tearDown(): void
    {
        $file = $this->directory.'/crawls.json';
        if (is_file($file)) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testCreatesRecordAndDeduplicatesSortedReferences(): void
    {
        $record = $this->storage->merge([
            'target' => 'source.example',
            'references' => ['z.example', 'a.example', 'z.example'],
        ]);

        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $record['id']);
        self::assertSame([
            ['targetId' => null, 'target' => 'a.example'],
            ['targetId' => null, 'target' => 'z.example'],
        ], $record['references']);
        self::assertSame([$record], json_decode(file_get_contents($this->directory.'/crawls.json'), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testMergesReferencesKeepsIdAndResolvesInboundTargetIds(): void
    {
        $source = $this->storage->merge(['target' => 'source.example', 'references' => ['target.example']]);
        $target = $this->storage->merge(['target' => 'target.example', 'references' => []]);
        $updated = $this->storage->merge(['target' => 'source.example', 'references' => ['other.example']]);

        self::assertSame($source['id'], $updated['id']);
        self::assertSame([
            ['targetId' => null, 'target' => 'other.example'],
            ['targetId' => $target['id'], 'target' => 'target.example'],
        ], $updated['references']);

        $records = json_decode(file_get_contents($this->directory.'/crawls.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(2, $records);
        self::assertSame($target['id'], $records[0]['references'][1]['targetId']);
    }

    public function testRequiresTargetDomain(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->storage->merge(['references' => []]);
    }
}
