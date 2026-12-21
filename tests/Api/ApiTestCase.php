<?php

namespace App\Tests\Api;

use App\DataFixtures\AppFixtures;
use App\Entity\Author;
use Doctrine\ORM\EntityManagerInterface;
use Osteel\OpenApi\Testing\ValidatorBuilder;
use Osteel\OpenApi\Testing\ValidatorInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base des tests d'API : envoi de requêtes JSON, lecture du corps, forme des erreurs et respect du contrat OpenAPI.
 * Chaque test part des données de démonstration (4 auteurs, 10 livres, 3 emprunts), annulées à la fin par DAMA.
 */
abstract class ApiTestCase extends WebTestCase
{
    // Recopiés des contraintes du projet, et non lus dans le code : le test vérifie le code.
    private const TITLES = [
        400 => 'Requête invalide',
        401 => 'Authentification requise',
        403 => 'Accès refusé',
        404 => 'Ressource introuvable',
        405 => 'Méthode non autorisée',
        409 => 'Conflit',
        415 => 'Type de contenu non supporté',
        422 => 'Données invalides',
        500 => 'Erreur interne',
    ];

    private static ?ValidatorInterface $contract = null;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        (new AppFixtures())->load($this->entityManager());
        $this->entityManager()->clear();
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Identifiant d'un auteur des données de démonstration : les séquences avancent d'un test à l'autre.
     */
    protected function authorId(string $name): int
    {
        $author = $this->entityManager()->getRepository(Author::class)->findOneBy(['name' => $name]);
        self::assertNotNull($author, \sprintf('Auteur « %s » absent des données de démonstration.', $name));

        return (int) $author->getId();
    }

    /**
     * @param array<mixed>|string|null $json    corps envoyé en JSON (un texte est envoyé tel quel), avec l'en-tête Content-Type: application/json
     * @param array<string, string>    $headers en-têtes HTTP supplémentaires, par nom (« Accept », « Authorization », « Content-Type »)
     */
    protected function request(string $method, string $uri, array|string|null $json = null, bool $auth = false, array $headers = []): Response
    {
        $server = [];
        if (null !== $json) {
            $server['CONTENT_TYPE'] = 'application/json';
        }
        if ($auth) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.self::writeToken();
        }
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server['CONTENT_TYPE' === $key ? $key : 'HTTP_'.$key] = $value;
        }

        $this->client->request($method, $uri, server: $server, content: \is_array($json) ? json_encode($json, \JSON_THROW_ON_ERROR) : $json);

        return $this->client->getResponse();
    }

    /**
     * @return array<mixed>
     */
    protected function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    protected function assertProblem(int $status, ?string $detail = null): void
    {
        $response = $this->client->getResponse();
        self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        $body = $this->json();
        self::assertSame('about:blank', $body['type'] ?? null);
        self::assertSame(self::TITLES[$status] ?? null, $body['title'] ?? null);
        self::assertSame($status, $body['status'] ?? null);
        self::assertIsString($body['detail'] ?? null);
        if (null !== $detail) {
            self::assertSame($detail, $body['detail']);
        }
        self::assertArrayNotHasKey('class', $body);
        self::assertArrayNotHasKey('trace', $body);
        self::assertArrayNotHasKey('hint', $body);
        self::assertArrayNotHasKey('template', $body);
        foreach ($body['violations'] ?? [] as $violation) {
            self::assertIsArray($violation);
            self::assertArrayNotHasKey('template', $violation);
            self::assertIsArray($violation['parameters'] ?? []);
            self::assertArrayNotHasKey('hint', $violation['parameters'] ?? []);
        }
    }

    /**
     * Un corps JSON valide qui n'est pas un objet est une 422 en français, jamais une 500, conforme au contrat.
     */
    protected function assertNonObjectBodiesAre422(string $path): void
    {
        foreach (['"abc"', 'null', '[1]', '42'] as $raw) {
            $this->client->request('POST', $path, server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.self::writeToken(),
            ], content: $raw);

            $this->assertLessThan(500, $this->client->getResponse()->getStatusCode(), $raw);
            $this->assertProblem(422);
            foreach ($this->violations() as $message) {
                $this->assertStringNotContainsString('This ', $message, $raw);
            }
            $this->assertMatchesContract($path, 'post');
        }
    }

    /**
     * Valide la dernière réponse contre docs/openapi.yaml ; lève une exception à la moindre différence.
     */
    protected function assertMatchesContract(string $path, string $method): void
    {
        self::$contract ??= ValidatorBuilder::fromYamlFile(\dirname(__DIR__, 2).'/docs/openapi.yaml')->getValidator();

        self::assertTrue(self::$contract->validate($this->client->getResponse(), $path, $method));
    }

    /**
     * @return array<string, string> propertyPath => message, triés par propertyPath
     */
    protected function violations(): array
    {
        $violations = [];
        foreach ($this->json()['violations'] ?? [] as $violation) {
            self::assertIsArray($violation);
            $violations[(string) $violation['propertyPath']] = (string) $violation['title'];
        }
        ksort($violations);

        return $violations;
    }

    protected static function writeToken(): string
    {
        $token = $_SERVER['API_WRITE_TOKEN'] ?? '';
        self::assertIsString($token);
        self::assertNotSame('', $token, 'API_WRITE_TOKEN doit être défini dans .env.test.');

        return $token;
    }
}
