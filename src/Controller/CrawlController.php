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
            return new JsonResponse(['error' => 'The request body must contain valid JSON.'], 400);
        }

        if (!isset($payload['domain']) || !is_string($payload['domain'])) {
            return new JsonResponse(['error' => 'The "domain" field must contain a domain name.'], 400);
        }

        try {
            $result = $crawler->crawl('https://'.trim($payload['domain']).'/');
            $result = $storage->merge($result);

            return new JsonResponse($result);
        } catch (CrawlException $exception) {
            $storage->markFailed(strtolower(trim($payload['domain'])), $exception->getMessage(), $exception->httpStatus);
            return new JsonResponse(['error' => $exception->getMessage()], $exception->httpStatus);
        } catch (\Throwable $exception) {
            $storage->markFailed(strtolower(trim($payload['domain'])), $exception->getMessage(), 500);
            return new JsonResponse(['error' => 'The crawl could not be completed.'], 500);
        }
    }
}
