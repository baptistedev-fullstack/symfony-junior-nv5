<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Compare le jeton reçu à API_WRITE_TOKEN. Un jeton configuré vide refuse tout.
 */
final readonly class StaticTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        #[Autowire(env: 'API_WRITE_TOKEN')]
        #[\SensitiveParameter]
        private string $expectedToken,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        // hash_equals : temps constant, pour ne pas laisser deviner le jeton caractère par caractère.
        if ('' === $this->expectedToken || !hash_equals($this->expectedToken, $accessToken)) {
            throw new BadCredentialsException('Invalid credentials.');
        }

        // L'utilisateur est chargé par le fournisseur memory du pare-feu (rôle ROLE_WRITER).
        return new UserBadge('api-writer');
    }
}
