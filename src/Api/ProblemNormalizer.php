<?php

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Corps des erreurs (RFC 9457), en français et identique en dev, en test et en prod.
 *
 * Décore le normaliseur de Symfony, que SerializerErrorRenderer appelle pour toute exception :
 * on lui demande un corps sans débogage (ni class ni trace), puis on fixe type, title et detail.
 */
#[AsDecorator('serializer.normalizer.problem')]
final readonly class ProblemNormalizer implements NormalizerInterface, SerializerAwareInterface
{
    private const array TITLES = [
        400 => 'Requête invalide',
        401 => 'Authentification requise',
        403 => 'Accès refusé',
        404 => 'Ressource introuvable',
        405 => 'Méthode non autorisée',
        409 => 'Conflit',
        415 => 'Type de contenu non supporté',
        422 => 'Données invalides',
    ];

    public function __construct(
        #[AutowireDecorated]
        private NormalizerInterface&SerializerAwareInterface $inner,
    ) {
    }

    public function setSerializer(SerializerInterface $serializer): void
    {
        $this->inner->setSerializer($serializer);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof FlattenException);
        $problem = $this->inner->normalize($data, $format, ['debug' => false] + $context);
        \assert(\is_array($problem));
        $status = $data->getStatusCode();
        $title = self::TITLES[$status] ?? ($status >= 500 ? 'Erreur interne' : 'Erreur');

        $problem['type'] = 'about:blank';
        $problem['title'] = $title;
        if (!isset($problem['violations'])) {
            $exception = $context['exception'] ?? null;
            $problem['detail'] = $this->isMessageForTheClient($exception, $status) ? $exception->getMessage() : $title.'.';
        }
        // Le hint (valeurs d'enum, noms de classes) et le gabarit anglais n'ont rien à faire chez le client.
        foreach ($problem['violations'] ?? [] as $i => $violation) {
            unset($problem['violations'][$i]['parameters']['hint'], $problem['violations'][$i]['template']);
        }

        return $problem;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof FlattenException;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [FlattenException::class => true];
    }

    /**
     * Seul le message d'une erreur client levée pour le client est montré : celui d'une 500 peut contenir un secret,
     * et ceux du routeur, du décodage JSON ou du Content-Type sont des messages techniques en anglais.
     *
     * @phpstan-assert-if-true HttpExceptionInterface $exception
     */
    private function isMessageForTheClient(mixed $exception, int $status): bool
    {
        return $exception instanceof HttpExceptionInterface
            && $status < 500
            && !$exception instanceof UnsupportedMediaTypeHttpException
            && !$exception->getPrevious() instanceof RoutingException
            && !$exception->getPrevious() instanceof SerializerException;
    }
}
