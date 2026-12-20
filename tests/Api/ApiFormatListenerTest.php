<?php

namespace App\Tests\Api;

use App\Api\ApiFormatListener;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Les tests d'ErrorFormatTest passeraient même avec un écouteur placé après le routeur : la 404 ou la 405 est rendue
 * dans une sous-requête où l'écouteur tourne à nouveau. On vérifie donc l'ordre lui-même : le format doit être fixé
 * avant que le routeur ne lève quoi que ce soit, pour que la requête principale soit déjà en json.
 */
final class ApiFormatListenerTest extends KernelTestCase
{
    public function testFormatIsSetBeforeTheRouter(): void
    {
        self::bootKernel();
        $dispatcher = static::getContainer()->get(EventDispatcherInterface::class);

        $priorities = [];
        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            $object = \is_array($listener) ? $listener[0] : $listener;
            if ($object instanceof ApiFormatListener || $object instanceof RouterListener) {
                $priorities[$object::class] = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            }
        }

        $this->assertArrayHasKey(ApiFormatListener::class, $priorities);
        $this->assertArrayHasKey(RouterListener::class, $priorities);
        $this->assertGreaterThan($priorities[RouterListener::class], $priorities[ApiFormatListener::class]);
    }
}
