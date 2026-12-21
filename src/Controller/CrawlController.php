<?php

namespace App\Controller;

use App\Service\CrawlException;
use App\Service\HomepageCrawler;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CrawlController
{
    #[Route('/api/crawl', name: 'api_crawl', methods: ['POST'])]
    public function __invoke(Request $request, HomepageCrawler $crawler): JsonResponse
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
            return new JsonResponse($crawler->crawl('https://'.trim($payload['domain']).'/'));
        } catch (CrawlException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->httpStatus);
        }
    }
}
