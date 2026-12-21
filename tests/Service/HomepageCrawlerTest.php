<?php

namespace App\Tests\Service;

use App\Service\CrawlException;
use App\Service\HomepageCrawler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HomepageCrawlerTest extends TestCase
{
    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidStartUrls(string $url, int $status): void
    {
        try {
            (new HomepageCrawler())->crawl($url);
            self::fail('Expected the crawler to reject the URL.');
        } catch (CrawlException $exception) {
            self::assertSame($status, $exception->httpStatus);
        }
    }

    public static function invalidUrls(): iterable
    {
        yield 'empty URL' => ['', 400];
        yield 'unsupported scheme' => ['ftp://example.org/', 400];
        yield 'credentials' => ['https://user:pass@example.org/', 400];
        yield 'private address' => ['http://127.0.0.1/', 422];
    }
}
