<?php

namespace App\Tests\Api;

/**
 * Sous /api, toute erreur sort en application/problem+json, même levée avant le contrôleur et quel que soit Accept.
 */
final class ErrorFormatTest extends ApiTestCase
{
    // Pas de assertMatchesContract() ici : ni /api/nope ni PATCH n'existent dans le contrat, qui ne décrit que des opérations réelles.
    public function testUnknownRouteIsAJsonProblem(): void
    {
        $this->request('GET', '/api/nope', headers: ['Accept' => 'text/html']);

        $this->assertProblem(404, 'Ressource introuvable.');
    }

    public function testWrongMethodIsAJsonProblemWithAllow(): void
    {
        $this->request('PATCH', '/api/authors/1');

        $this->assertProblem(405, 'Méthode non autorisée.');
        $this->assertSame('GET, PUT, DELETE', $this->client->getResponse()->headers->get('Allow'));
    }

    public function testMalformedJsonIs400(): void
    {
        $this->client->request('POST', '/api/authors', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.self::writeToken(),
        ], content: '{"name":');

        $this->assertProblem(400, 'Requête invalide.');
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testMissingContentTypeIs415(): void
    {
        $this->client->request('POST', '/api/authors', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.self::writeToken(),
        ], content: '{"name":"Colette"}');

        $this->assertProblem(415, 'Type de contenu non supporté.');
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testUnknownFieldIs422(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'X', 'nickname' => 'Y'], auth: true);

        $this->assertProblem(422);
        $this->assertSame(['nickname' => 'Ce champ n\'était pas attendu.'], $this->violations());
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testWrongTypeIs422InFrench(): void
    {
        $this->request('POST', '/api/authors', ['name' => 42], auth: true);

        $this->assertProblem(422);
        $this->assertSame(['name' => 'Cette valeur doit être de type string.'], $this->violations());
        $this->assertMatchesContract('/api/authors', 'post');
    }
}
