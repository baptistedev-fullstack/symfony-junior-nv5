<?php

namespace App\Tests\Api;

use App\Security\StaticTokenHandler;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Lecture publique, écriture avec « Authorization: Bearer <API_WRITE_TOKEN> », sans session.
 */
final class AuthenticationTest extends ApiTestCase
{
    public function testWriteWithoutTokenIs401(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'Colette']);

        $this->assertProblem(401, 'Jeton d\'accès requis.');
        $this->assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testWriteWithBadTokenIs401(): void
    {
        $this->request('POST', '/api/authors', ['name' => 'Colette'], headers: ['Authorization' => 'Bearer mauvais-jeton']);

        $this->assertProblem(401, 'Jeton d\'accès invalide.');
        $this->assertSame('Bearer error="invalid_token"', $this->client->getResponse()->headers->get('WWW-Authenticate'));
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testBadTokenOnAPublicReadIs401(): void
    {
        // L'authentificateur tourne dès que l'en-tête est présent, même sur une lecture publique.
        $this->request('GET', '/api/authors', headers: ['Authorization' => 'Bearer mauvais-jeton']);

        $this->assertProblem(401, 'Jeton d\'accès invalide.');
        $this->assertMatchesContract('/api/authors', 'get');
    }

    public function testEmptyConfiguredTokenRefusesEverything(): void
    {
        $handler = new StaticTokenHandler('');

        foreach (['', 'jeton-quelconque'] as $token) {
            try {
                $handler->getUserBadgeFrom($token);
                $this->fail(\sprintf('Le jeton « %s » a été accepté alors qu\'aucun jeton n\'est configuré.', $token));
            } catch (BadCredentialsException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testReadIsPublicAndStateless(): void
    {
        $this->request('GET', '/api/authors');

        $this->assertResponseIsSuccessful();
        $this->assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
        $this->assertMatchesContract('/api/authors', 'get');

        $this->request('POST', '/api/authors', ['name' => 'Colette'], auth: true);

        $this->assertResponseStatusCodeSame(201);
        $this->assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
        $this->assertMatchesContract('/api/authors', 'post');
    }

    public function testLoginUserWorksOnTheStatelessFirewall(): void
    {
        $this->client->loginUser(new InMemoryUser('api-writer', null, ['ROLE_WRITER']), 'api');

        $this->request('POST', '/api/authors', ['name' => 'Colette']);

        $this->assertResponseStatusCodeSame(201);
        $this->assertMatchesContract('/api/authors', 'post');
    }
}
