<?php

namespace App\Tests\Api;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Appelle directement le normaliseur de problèmes du conteneur, comme le fait le rendu d'erreur.
 * En test, kernel.debug vaut true : sans le décorateur, le corps aurait class, trace et le message brut.
 */
final class ProblemNormalizerTest extends KernelTestCase
{
    public function testBodyIsTheSameWithOrWithoutDebug(): void
    {
        $exception = new NotFoundHttpException('Auteur introuvable.');

        $withDebug = $this->normalize($exception, debug: true);
        $withoutDebug = $this->normalize($exception, debug: false);

        $this->assertSame($withoutDebug, $withDebug);
        $this->assertSame(
            ['type' => 'about:blank', 'title' => 'Ressource introuvable', 'status' => 404, 'detail' => 'Auteur introuvable.'],
            $withDebug,
        );
    }

    public function testServerErrorHidesItsMessage(): void
    {
        $this->assertSame(
            ['type' => 'about:blank', 'title' => 'Erreur interne', 'status' => 500, 'detail' => 'Erreur interne.'],
            $this->normalize(new \RuntimeException('secret'), debug: true),
        );
    }

    public function testRouterMessageIsNotLeaked(): void
    {
        $exception = new NotFoundHttpException(
            'No route found for "GET http://localhost/api/nope"',
            new ResourceNotFoundException('No routes found for "/api/nope/".'),
        );

        $this->assertSame('Ressource introuvable.', $this->normalize($exception, debug: true)['detail']);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalize(\Throwable $exception, bool $debug): array
    {
        self::bootKernel();
        $this->assertTrue(static::getContainer()->getParameter('kernel.debug'));
        $normalizer = static::getContainer()->get('serializer.normalizer.problem');
        $this->assertInstanceOf(NormalizerInterface::class, $normalizer);

        $data = $normalizer->normalize(FlattenException::createFromThrowable($exception), 'json', ['exception' => $exception, 'debug' => $debug]);
        $this->assertIsArray($data);

        /* @var array<string, mixed> $data */
        return $data;
    }
}
