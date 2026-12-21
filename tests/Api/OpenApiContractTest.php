<?php

namespace App\Tests\Api;

use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Le contrat docs/openapi.yaml est servi, et il décrit exactement les routes de l'application.
 */
final class OpenApiContractTest extends ApiTestCase
{
    private const array HTTP_METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    public function testContractIsServed(): void
    {
        $this->request('GET', '/openapi.yaml');

        $this->assertResponseIsSuccessful();
        $this->assertSame('application/yaml', $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertStringStartsWith('openapi: 3.1.0', (string) $this->client->getResponse()->getContent());
        $this->assertMatchesContract('/openapi.yaml', 'get');
    }

    public function testEveryRouteIsDocumented(): void
    {
        $routes = [];
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, '_')) {
                continue; // routes internes de Symfony (aucune en test)
            }
            $this->assertNotSame([], $route->getMethods(), \sprintf('La route %s doit fixer ses méthodes.', $name));
            foreach ($route->getMethods() as $method) {
                $routes[] = $method.' '.$route->getPath();
            }
        }

        $documented = [];
        $contract = Yaml::parseFile(\dirname(__DIR__, 2).'/docs/openapi.yaml');
        $this->assertIsArray($contract);
        $this->assertIsArray($contract['paths'] ?? null);
        foreach ($contract['paths'] as $path => $operations) {
            $this->assertIsArray($operations);
            foreach (array_intersect(array_keys($operations), self::HTTP_METHODS) as $method) {
                $documented[] = strtoupper($method).' '.$path;
            }
        }

        sort($routes);
        sort($documented);
        $this->assertSame($routes, $documented);
    }
}
