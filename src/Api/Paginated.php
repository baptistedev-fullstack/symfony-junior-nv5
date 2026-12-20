<?php

namespace App\Api;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Réponse d'une liste paginée : corps {items, page, limit, total}, en-têtes X-Total-Count et Link.
 */
final readonly class Paginated
{
    public function __construct(
        private SerializerInterface $serializer,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @template T of object
     *
     * @param Paginator<T>         $paginator   requête déjà limitée à la page demandée
     * @param array<string, mixed> $routeParams paramètres de la route de la liste, hors page et limit
     * @param list<string>         $groups      groupes de sérialisation des éléments
     */
    public function response(Paginator $paginator, PaginationQuery $query, string $route, array $routeParams, array $groups): JsonResponse
    {
        $total = \count($paginator);
        $lastPage = max(1, (int) ceil($total / $query->limit));

        $links = ['first' => 1];
        if ($query->page > 1) {
            $links['prev'] = $query->page - 1;
        }
        if ($query->page < $lastPage) {
            $links['next'] = $query->page + 1;
        }
        $links['last'] = $lastPage;

        $link = implode(', ', array_map(
            fn (string $rel, int $page): string => \sprintf('<%s>; rel="%s"', $this->urlGenerator->generate(
                $route,
                ['page' => $page, 'limit' => $query->limit] + $routeParams,
                UrlGeneratorInterface::ABSOLUTE_URL,
            ), $rel),
            array_keys($links),
            $links,
        ));

        $body = [
            'items' => iterator_to_array($paginator, false),
            'page' => $query->page,
            'limit' => $query->limit,
            'total' => $total,
        ];

        return new JsonResponse(
            $this->serializer->serialize($body, 'json', ['groups' => $groups, 'json_encode_options' => JsonResponse::DEFAULT_ENCODING_OPTIONS]),
            JsonResponse::HTTP_OK,
            ['X-Total-Count' => (string) $total, 'Link' => $link],
            json: true,
        );
    }
}
