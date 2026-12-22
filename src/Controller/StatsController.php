<?php

namespace App\Controller;

use App\Service\JsonCrawlStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StatsController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return new Response((string) file_get_contents(dirname(__DIR__, 2).'/public/index.html'), headers: ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    #[Route('/api/stats', name: 'api_stats', methods: ['GET'])]
    public function __invoke(JsonCrawlStorage $storage): JsonResponse
    {
        return new JsonResponse($storage->stats());
    }
}
