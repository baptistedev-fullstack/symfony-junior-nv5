<?php

namespace App\Api;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

/**
 * #[MapRequestPayload] réglé une fois pour toutes les écritures de l'API :
 * JSON seulement (sinon 415), champ inconnu refusé en 422 au lieu d'être ignoré, validation en échec en 422.
 * Sans collect_extra_attributes_errors, allow_extra_attributes: false donnerait une 500.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapJsonPayload extends MapRequestPayload
{
    public function __construct()
    {
        parent::__construct(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
