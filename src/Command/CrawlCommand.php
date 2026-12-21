<?php

namespace App\Command;

use App\Service\CrawlException;
use App\Service\HomepageCrawler;
use App\Service\JsonCrawlStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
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
        $this->addOption('crawl-references', null, InputOption::VALUE_NONE, 'Also crawl domains found on the homepage');
        $this->addOption('max-references', null, InputOption::VALUE_REQUIRED, 'Maximum number of discovered domains to crawl', '10');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $domain = trim((string) $input->getArgument('domain'));

        $maxReferences = filter_var($input->getOption('max-references'), FILTER_VALIDATE_INT);
        if ($maxReferences === false || $maxReferences < 0) {
            $io->error('The --max-references option must be a non-negative integer.');

            return Command::INVALID;
        }

        $queue = ['https://'.$domain.'/'];
        $visited = [];
        $referencesCrawled = 0;
        $crawlReferences = (bool) $input->getOption('crawl-references');

        while ($queue !== []) {
            $url = array_shift($queue);
            try {
                $result = $this->storage->merge($this->crawler->crawl($url));
            } catch (CrawlException $exception) {
                $io->error(sprintf('Failed to crawl %s: %s', $url, $exception->getMessage()));
                return Command::FAILURE;
            } catch (\Throwable $exception) {
                $io->error('The crawl result could not be stored: '.$exception->getMessage());
                return Command::FAILURE;
            }

            $visited[$result['target']] = true;
            $io->writeln(sprintf('Crawled %s; found %d referenced domains.', $result['target'], count($result['references'])));

            if (!$crawlReferences || $referencesCrawled >= $maxReferences) {
                continue;
            }

            foreach ($result['references'] as $reference) {
                $reference = is_array($reference) ? ($reference['target'] ?? null) : $reference;
                if (!is_string($reference)) {
                    continue;
                }
                if (isset($visited[$reference])) {
                    continue;
                }
                $visited[$reference] = true;
                $queue[] = 'https://'.$reference.'/';
                ++$referencesCrawled;
                if ($referencesCrawled >= $maxReferences) {
                    break;
                }
            }
        }

        $io->success(sprintf('Completed %d crawl(s), including %d referenced domain(s).', count($visited), $referencesCrawled));

        return Command::SUCCESS;
    }
}
