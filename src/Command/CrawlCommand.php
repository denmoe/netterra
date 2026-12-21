<?php

namespace App\Command;

use App\Service\CrawlException;
use App\Service\HomepageCrawler;
use App\Service\JsonCrawlStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:crawl',
    description: 'Crawl a domain homepage and store its referenced domains.',
)]
final class CrawlCommand extends Command
{
    public function __construct(
        private readonly HomepageCrawler $crawler,
        private readonly JsonCrawlStorage $storage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('domain', InputArgument::REQUIRED, 'Domain name to crawl (for example: example.org)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $domain = trim((string) $input->getArgument('domain'));

        try {
            $result = $this->storage->merge($this->crawler->crawl('https://'.$domain.'/'));
        } catch (CrawlException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        } catch (\Throwable $exception) {
            $io->error('The crawl result could not be stored: '.$exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Crawled %s; found %d referenced domains.', $result['target'], count($result['references'])));
        $io->listing($result['references']);

        return Command::SUCCESS;
    }
}
