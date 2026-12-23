<?php

namespace App\Controller;

use App\Service\JsonCrawlStorage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CrawlsController
{
    #[Route('/api/crawls', name: 'api_crawls', methods: ['GET'])]
    public function __invoke(Request $request, JsonCrawlStorage $storage): JsonResponse
    {
        $query = trim($request->query->getString('q'));
        $records = $storage->all();

        if ('' !== $query) {
            $needle = mb_strtolower($query);
            $records = array_values(array_filter($records, static fn (array $record): bool =>
                is_string($record['target'] ?? null) && str_contains(mb_strtolower($record['target']), $needle)
            ));
        }

        $total = count($records);
        $limit = max(1, min(100, $request->query->getInt('limit', 20)));
        $offset = max(0, $request->query->getInt('offset', 0));

        return new JsonResponse([
            'items' => array_slice($records, $offset, $limit),
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}
