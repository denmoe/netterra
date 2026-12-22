<?php

namespace App\Command;

use App\Service\CrawlerInterface;
use App\Service\CrawlException;
use App\Service\CrawlStorageInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:crawl',
    description: 'Crawl a domain homepage or resume with the next pending target.',
)]
final class CrawlCommand extends Command
{
    public function __construct(
        private readonly CrawlerInterface $crawler,
        private readonly CrawlStorageInterface $storage,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('domain', InputArgument::OPTIONAL, 'Domain name to crawl (for example: example.org)');
        $this->addOption('resume', null, InputOption::VALUE_NONE, 'Crawl the next pending target from storage');
        $this->addOption('crawl-references', null, InputOption::VALUE_NONE, 'Also crawl domains found on the homepage');
        $this->addOption('max-references', null, InputOption::VALUE_REQUIRED, 'Maximum number of discovered domains to crawl', '10');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $domain = trim((string) $input->getArgument('domain'));
        $resume = (bool) $input->getOption('resume');
        if ($resume && '' !== $domain) {
            $io->error('Do not provide a domain when using --resume.');

            return Command::INVALID;
        }
        if ($resume) {
            try {
                $domain = $this->storage->nextPendingTarget() ?? '';
            } catch (\Throwable $exception) {
                $io->error('Could not read pending crawl targets: '.$exception->getMessage());

                return Command::FAILURE;
            }
            if ('' === $domain) {
                $io->error('No pending crawl targets found. Provide a domain to start a crawl.');

                return Command::INVALID;
            }
            $io->note(sprintf('Resuming with pending target %s.', $domain));
        } elseif ('' === $domain) {
            $io->error('Provide a domain or use --resume to crawl the next pending target.');

            return Command::INVALID;
        }

        $maxReferences = filter_var($input->getOption('max-references'), FILTER_VALIDATE_INT);
        if (false === $maxReferences || $maxReferences < 0) {
            $io->error('The --max-references option must be a non-negative integer.');

            return Command::INVALID;
        }

        $queue = ['https://'.$domain.'/'];
        $visited = [];
        $referencesCrawled = 0;
        $crawlReferences = (bool) $input->getOption('crawl-references');

        while ([] !== $queue) {
            $url = array_shift($queue);
            try {
                $crawlResult = $this->crawler->crawl($url);
                // A redirect may change the crawler's final host. Keep the requested
                // target as the storage key so a resumed pending record is completed.
                $requestedTarget = strtolower((string) parse_url($url, PHP_URL_HOST));
                $crawlResult['target'] = $requestedTarget;
                $result = $this->storage->merge($crawlResult);
            } catch (CrawlException $exception) {
                $failedTarget = strtolower((string) parse_url($url, PHP_URL_HOST));
                $this->storage->markFailed($failedTarget, $exception->getMessage(), $exception->httpStatus);
                $io->error(sprintf('Failed to crawl %s: %s', $url, $exception->getMessage()));
                continue;
            } catch (\Throwable $exception) {
                $failedTarget = strtolower((string) parse_url($url, PHP_URL_HOST));
                $this->storage->markFailed($failedTarget, $exception->getMessage(), 500);
                $io->error('The crawl result could not be stored: '.$exception->getMessage());
                continue;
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
