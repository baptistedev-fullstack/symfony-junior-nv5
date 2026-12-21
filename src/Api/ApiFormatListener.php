<?php

namespace App\Api;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Fixe le format json sous /api avant le routeur (RouterListener, priorité 32) : une route inconnue (404)
 * ou une mauvaise méthode (405), levées avant qu'une route soit trouvée, sortent aussi en application/problem+json,
 * quel que soit l'en-tête Accept.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 64)]
final class ApiFormatListener
{
    public function __invoke(RequestEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if ('/api' === $path || str_starts_with($path, '/api/')) {
            $event->getRequest()->setRequestFormat('json');
        }
    }
}
