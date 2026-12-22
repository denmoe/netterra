<?php

namespace App\Controller;

use App\Service\JsonCrawlStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class StatsController
{
    #[Route('/api/stats', name: 'api_stats', methods: ['GET'])]
    public function __invoke(JsonCrawlStorage $storage): JsonResponse
    {
        return new JsonResponse($storage->stats());
    }
}
