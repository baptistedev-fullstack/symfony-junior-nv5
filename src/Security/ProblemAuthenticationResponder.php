<?php

namespace App\Security;

use App\Api\ProblemNormalizer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Rend le 401 au format problème, au lieu du text/plain par défaut :
 * jeton absent (point d'entrée du pare-feu) ou jeton refusé (échec d'authentification).
 */
final class ProblemAuthenticationResponder implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->problem('Jeton d\'accès requis.', 'Bearer');
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->problem('Jeton d\'accès invalide.', 'Bearer error="invalid_token"');
    }

    private function problem(string $detail, string $challenge): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => ProblemNormalizer::TITLES[Response::HTTP_UNAUTHORIZED], 'status' => Response::HTTP_UNAUTHORIZED, 'detail' => $detail],
            Response::HTTP_UNAUTHORIZED,
            ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => $challenge],
        );
    }
}
