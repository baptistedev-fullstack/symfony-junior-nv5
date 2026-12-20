<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sert le contrat docs/openapi.yaml, écrit à la main et vérifié par les tests.
 */
final class OpenApiController extends AbstractController
{
    #[Route('/openapi.yaml', name: 'api_openapi', methods: ['GET'])]
    public function __invoke(#[Autowire('%kernel.project_dir%/docs/openapi.yaml')] string $contract): Response
    {
        return new Response((string) file_get_contents($contract), Response::HTTP_OK, ['Content-Type' => 'application/yaml']);
    }
}
