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

        if (!isset($payload['url']) || !is_string($payload['url'])) {
            return new JsonResponse(['error' => 'Das Feld "url" muss eine HTTP- oder HTTPS-URL enthalten.'], 400);
        }

        try {
            return new JsonResponse($crawler->crawl($payload['url']));
        } catch (CrawlException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->httpStatus);
        }
    }
}
