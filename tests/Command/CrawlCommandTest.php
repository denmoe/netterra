<?php

namespace App\Tests\Command;

use App\Command\CrawlCommand;
use App\Service\CrawlException;
use App\Service\CrawlerInterface;
use App\Service\CrawlStorageInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CrawlCommandTest extends TestCase
{
    public function testContinuesWithQueuedDomainsAfterCrawlFailure(): void
    {
        $crawler = $this->createMock(CrawlerInterface::class);
        $crawler->expects(self::exactly(3))
            ->method('crawl')
            ->willReturnCallback(static function (string $url): array {
                if ($url === 'https://broken.example/') {
                    throw new CrawlException('Connection failed');
                }

                return [
                    'target' => 'start.example',
                    'references' => ['broken.example', 'later.example'],
                ];
            });

        $storage = $this->createMock(CrawlStorageInterface::class);
        $storage->expects(self::exactly(2))
            ->method('merge')
            ->willReturnCallback(static fn (array $result): array => $result);

        $command = new CrawlCommand($crawler, $storage);
        $tester = new CommandTester($command);
        $status = $tester->execute([
            'domain' => 'start.example',
            '--crawl-references' => true,
            '--max-references' => 2,
        ]);

        self::assertSame(0, $status);
        self::assertStringContainsString('Failed to crawl https://broken.example/', $tester->getDisplay());
        self::assertStringContainsString('Crawled start.example', $tester->getDisplay());
        self::assertStringContainsString('Completed 3 crawl(s)', $tester->getDisplay());
    }
}
