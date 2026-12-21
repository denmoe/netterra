<?php

namespace App\Controller;

use App\Service\CrawlException;
use App\Service\HomepageCrawler;
use App\Service\JsonCrawlStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CrawlController
{
    #[Route('/api/crawl', name: 'api_crawl', methods: ['POST'])]
    public function __invoke(Request $request, HomepageCrawler $crawler, JsonCrawlStorage $storage): JsonResponse
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'Der Request-Body muss gültiges JSON enthalten.'], 400);
        }

        if (!isset($payload['domain']) || !is_string($payload['domain'])) {
            return new JsonResponse(['error' => 'Das Feld "domain" muss einen Domainnamen enthalten.'], 400);
        }

        try {
            $result = $crawler->crawl('https://'.trim($payload['domain']).'/');
            $storage->append($result);

            return new JsonResponse($result);
        } catch (CrawlException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->httpStatus);
        }
    }
}
