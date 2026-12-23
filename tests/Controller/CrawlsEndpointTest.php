<?php

namespace App\Tests\Controller;

use App\Kernel;
use App\Service\JsonCrawlStorage;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CrawlsEndpointTest extends WebTestCase
{
    private string $storageFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageFile = sys_get_temp_dir().'/nettterra-api-tests-'.bin2hex(random_bytes(8)).'/crawls.json';
        $_SERVER['CRAWL_STORAGE_FILE'] = $this->storageFile;
        $_ENV['CRAWL_STORAGE_FILE'] = $this->storageFile;

        $storage = new JsonCrawlStorage($this->storageFile);
        $storage->merge(['target' => 'example.org', 'references' => []]);
        $storage->merge(['target' => 'docs.example.com', 'references' => []]);
    }

    protected function tearDown(): void
    {
        $directory = dirname($this->storageFile);
        if (is_file($this->storageFile)) {
            unlink($this->storageFile);
        }
        if (is_dir($directory)) {
            rmdir($directory);
        }
        unset($_SERVER['CRAWL_STORAGE_FILE'], $_ENV['CRAWL_STORAGE_FILE']);

        parent::tearDown();
    }

    public function testListsFilteredAndPaginatedRecordsThroughHttpKernel(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/crawls?q=EXAMPLE&limit=1&offset=1');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/json');
        $body = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(2, $body['total']);
        self::assertSame(1, $body['limit']);
        self::assertSame(1, $body['offset']);
        self::assertCount(1, $body['items']);
        self::assertSame('docs.example.com', $body['items'][0]['target']);
        self::assertSame('crawled', $body['items'][0]['status']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $body['items'][0]['id']);
    }
}
