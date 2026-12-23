<?php

namespace App\Tests\Controller;

use App\Controller\CrawlsController;
use App\Service\JsonCrawlStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CrawlsControllerTest extends TestCase
{
    private string $directory;
    private JsonCrawlStorage $storage;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/nettterra-tests-'.bin2hex(random_bytes(8));
        $this->storage = new JsonCrawlStorage($this->directory.'/crawls.json');
        $this->storage->merge(['target' => 'example.org', 'references' => []]);
        $this->storage->merge(['target' => 'docs.example.com', 'references' => []]);
    }

    protected function tearDown(): void
    {
        unlink($this->directory.'/crawls.json');
        rmdir($this->directory);
    }

    public function testListsAllCrawls(): void
    {
        $response = (new CrawlsController())(Request::create('/api/crawls'), $this->storage);

        $body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(2, count($body['items']));
        self::assertSame(2, $body['total']);
    }

    public function testFiltersTargetsCaseInsensitivelyWithQueryParameter(): void
    {
        $response = (new CrawlsController())(Request::create('/api/crawls?q=EXAMPLE.ORG'), $this->storage);
        $body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertCount(1, $body['items']);
        self::assertSame(1, $body['total']);
        self::assertSame('example.org', $body['items'][0]['target']);
    }

    public function testPaginatesFilteredResults(): void
    {
        $request = Request::create('/api/crawls?q=example&limit=1&offset=1');
        $response = (new CrawlsController())($request, $this->storage);
        $body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertCount(1, $body['items']);
        self::assertSame(2, $body['total']);
        self::assertSame(1, $body['limit']);
        self::assertSame(1, $body['offset']);
        self::assertSame('docs.example.com', $body['items'][0]['target']);
    }
}
