# 7. Le jeton d'écriture

## Ce que c'est

Un **jeton d'accès** (access token) est un texte secret que le client envoie à chaque requête, dans l'en-tête `Authorization` :

```text
Authorization: Bearer 3f9c…
```

`Bearer` veut dire « porteur » : qui présente le jeton a les droits qui vont avec, sans autre preuve. Ce schéma est défini par la [RFC 6750](https://www.rfc-editor.org/rfc/rfc6750).

Ici, il n'y a **qu'un jeton**, sans utilisateur : la valeur de la variable d'environnement `API_WRITE_TOKEN`. Il ouvre les écritures, et la lecture des emprunts.

## Pourquoi ça existe

Une API n'a pas de formulaire de connexion ni de session : son client est un programme, pas un navigateur. Il ne garde pas de cookie entre deux appels, ou ne devrait pas avoir à le faire. Chaque requête porte donc sa preuve. Un jeton unique est la forme la plus simple de cette preuve : assez pour protéger le catalogue d'une écriture anonyme, et pour montrer le mécanisme de Symfony avant les vrais comptes du niveau suivant.

## Où le voir dans ce projet

- [config/packages/security.yaml](../../config/packages/security.yaml) : le pare-feu `api` et les règles d'accès.
- [src/Security/StaticTokenHandler.php](../../src/Security/StaticTokenHandler.php) : la comparaison du jeton.
- [src/Security/ProblemAuthenticationResponder.php](../../src/Security/ProblemAuthenticationResponder.php) : les deux 401.
- [.env](../../.env) et [.env.test](../../.env.test) : un jeton vide, et le jeton des tests.
- [compose.yaml](../../compose.yaml) : le jeton donné au conteneur.
- [tests/Api/AuthenticationTest.php](../../tests/Api/AuthenticationTest.php) : sans jeton, mauvais jeton, jeton vide, aucun cookie, `loginUser()`.

## Comment lire ce code

### Le pare-feu

```yaml
security:
    providers:
        api_writer:
            memory:
                users:
                    api-writer: { roles: [ROLE_WRITER] }

    firewalls:
        api:
            pattern: ^/api(/|$)
            stateless: true
            provider: api_writer
            entry_point: App\Security\ProblemAuthenticationResponder
            access_token:
                token_handler: App\Security\StaticTokenHandler
                failure_handler: App\Security\ProblemAuthenticationResponder
```

- **`pattern: ^/api(/|$)`** : le pare-feu couvre `/api` et tout ce qui est en dessous, mais pas `/apiculture`, ni `/openapi.yaml`.
- **`stateless: true`** : **sans état**. Symfony n'ouvre aucune session et n'envoie aucun cookie. Un client authentifié une fois ne l'est pas à la requête suivante : il renvoie son jeton à chaque fois. `testReadIsPublicAndStateless` vérifie qu'aucune réponse n'a d'en-tête `Set-Cookie`.
- **`provider: api_writer`** : un fournisseur d'utilisateurs `memory`, avec un seul utilisateur, `api-writer`, sans mot de passe, qui a le rôle `ROLE_WRITER`.
- **`access_token`** : l'authentificateur de Symfony qui lit l'en-tête `Authorization: Bearer …` et confie le jeton au `token_handler`.

### La comparaison du jeton

```php
public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
{
    if ('' === $this->expectedToken || !hash_equals($this->expectedToken, $accessToken)) {
        throw new BadCredentialsException('Invalid credentials.');
    }

    return new UserBadge('api-writer');
}
```

Trois détails :

- **Un jeton configuré vide refuse tout.** Sans ce test, `API_WRITE_TOKEN=` vide et un en-tête `Authorization: Bearer ` vide seraient égaux. `testEmptyConfiguredTokenRefusesEverything` le vérifie.
- **`hash_equals()` compare en temps constant.** `===` s'arrête au premier caractère différent : en mesurant le temps de réponse, un attaquant pourrait deviner le jeton caractère par caractère. `hash_equals()` prend le même temps quel que soit l'endroit de la différence.
- **`#[\SensitiveParameter]`** cache la valeur du jeton dans les traces d'erreur de PHP.

Le jeton accepté donne l'utilisateur `api-writer`, que le fournisseur `memory` charge avec son rôle.

### Les règles d'accès

```yaml
    access_control:
        - { path: ^/api/loans(/|$), roles: ROLE_WRITER }
        - { path: ^/api(/|$), methods: [POST, PUT, DELETE], roles: ROLE_WRITER }
```

Symfony lit les règles dans l'ordre, et applique **la première** qui correspond. La première règle couvre toutes les méthodes des emprunts ; la seconde, les écritures du reste. Une lecture d'auteur ou de livre ne correspond à aucune règle : elle est publique.

### Les emprunts se lisent avec le jeton

`GET /api/loans` et `GET /api/loans/{id}` exigent le jeton, alors que les auteurs et les livres se lisent librement. **C'est un choix délibéré, pas une limite.** Un emprunt contient le nom et l'email de l'emprunteur : ce sont des **données personnelles**. Le RGPD demande de ne les montrer qu'à ceux qui en ont besoin. Le catalogue, lui, n'a rien de personnel : il reste public.

Le contrat [openapi.yaml](../openapi.yaml) le dit : ces deux opérations ont `security: [bearerAuth]` et une réponse 401, et [ErrorCatalogTest](../../tests/Api/ErrorCatalogTest.php) a un cas pour chacune.

Avec un seul jeton, quiconque peut écrire peut aussi lire tous les emprunts. Des droits plus fins (un emprunteur ne voit que ses emprunts) demandent des comptes : c'est pour le niveau suivant.

### 401 et `WWW-Authenticate`

| Cas | `detail` | `WWW-Authenticate` | Produit par |
|---|---|---|---|
| Pas d'en-tête `Authorization`, sur une route protégée | `Jeton d'accès requis.` | `Bearer` | `start()`, le **point d'entrée** du pare-feu |
| Un jeton refusé | `Jeton d'accès invalide.` | `Bearer error="invalid_token"` | `onAuthenticationFailure()`, le **gestionnaire d'échec** |

L'en-tête `WWW-Authenticate` est exigé par HTTP avec un 401 : il dit au client quel schéma utiliser. `error="invalid_token"` (RFC 6750) précise que le jeton a été vu, mais refusé.

Par défaut, Symfony rend ces 401 en `text/plain`, sans passer par le rendu d'erreur de [la fiche 5](05-erreurs-problem-json.md). [ProblemAuthenticationResponder](../../src/Security/ProblemAuthenticationResponder.php) implémente les deux interfaces (`AuthenticationEntryPointInterface` et `AuthenticationFailureHandlerInterface`), et construit le même corps `problem+json` que les autres erreurs.

### Un mauvais jeton sur une lecture

`GET /api/books` avec un jeton faux répond **401**, alors que la même requête sans jeton répond 200. L'authentificateur `access_token` tourne dès que l'en-tête `Authorization` est présent, même sur une route publique, et un échec arrête la requête.

Ce comportement est gardé, et documenté dans le contrat (chaque lecture publique a une réponse 401). Il a un avantage : un client qui envoie un jeton périmé l'apprend tout de suite, au lieu de croire qu'il est authentifié. `testBadTokenOnAPublicReadIs401` le vérifie.

### `loginUser()` sur un pare-feu sans état (8.2)

```php
$this->client->loginUser(new InMemoryUser('api-writer', null, ['ROLE_WRITER']), 'api');
$this->request('POST', '/api/authors', ['name' => 'Colette']);
$this->assertResponseStatusCodeSame(201);
```

Dans un test, `loginUser()` authentifie le client sans passer par le jeton. Jusqu'à Symfony 8.1, il ne marchait qu'avec une session ; **depuis 8.2, il marche aussi sur un pare-feu sans état**. Une condition : le fournisseur d'utilisateurs doit connaître l'utilisateur, car Symfony le recharge à chaque requête. C'est le cas ici, grâce au fournisseur `memory`. Les autres tests envoient simplement l'en-tête, avec le jeton de [.env.test](../../.env.test).

### D'où vient le jeton

| Où | Le jeton | Qui le choisit |
|---|---|---|
| [.env](../../.env), commité | Vide : toute écriture est refusée | Personne |
| Docker | `API_WRITE_TOKEN=… docker compose up -d`, voir [docker.md](../docker.md#le-jeton-décriture) | Vous, au démarrage |
| Symfony CLI | `.env.local`, ignoré par Git | Vous |
| Tests | `jeton-de-test`, dans [.env.test](../../.env.test), et imposé par [phpunit.dist.xml](../../phpunit.dist.xml) même si la machine a une autre valeur | Le dépôt : il ne protège rien |
| CI | `jeton-de-la-ci`, dans [ci.yml](../../.github/workflows/ci.yml) | Le dépôt : la machine est jetable |

**Aucun vrai jeton n'est commité.** Un secret écrit dans `.env` serait public dès que le dépôt l'est, et le resterait dans l'historique de Git même après sa suppression.

### Ce que JWT apportera en Junior++ Nv1

Ce jeton unique a les limites d'un mot de passe partagé :

- **pas d'utilisateur** : impossible de savoir qui a écrit, ni de donner des droits différents ;
- **pas d'expiration** : un jeton volé marche jusqu'à ce qu'on change la variable et qu'on redémarre le serveur ;
- **pas de révocation ciblée** : changer le jeton coupe tous les clients d'un coup.

Le niveau suivant, [symfony-junior-plus-plus-nv1](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv1) (à venir), remplace ce jeton par des **JWT** : un jeton par utilisateur, signé par le serveur, qui contient l'identité et une date d'expiration, et se vérifie sans consulter la base. Il ajoute un jeton de rafraîchissement, avec rotation et révocation, et des droits par opération. Le mécanisme de Symfony reste le même : un pare-feu sans état, et un authentificateur qui lit `Authorization: Bearer`.

## À essayer

1. Écrivez sans jeton, puis avec un faux jeton, et comparez `WWW-Authenticate` :

   ```bash
   curl -i -X POST http://localhost:8080/api/authors -H 'Content-Type: application/json' -d '{"name":"Colette"}'
   curl -i -X POST http://localhost:8080/api/authors -H 'Authorization: Bearer faux' -H 'Content-Type: application/json' -d '{"name":"Colette"}'
   ```

2. Lisez les livres avec un faux jeton : 401. Puis sans jeton : 200.
3. Lisez les emprunts sans jeton, puis avec le vôtre.
4. Vérifiez qu'aucun cookie n'est envoyé : `curl -si http://localhost:8080/api/books | grep -i set-cookie` n'affiche rien.
5. Redémarrez le conteneur sans jeton (`docker compose up -d`, sans `API_WRITE_TOKEN=…`) : toutes les écritures répondent 401. Redémarrez-le avec votre jeton.
6. Lancez `symfony console debug:firewall api` pour voir l'authentificateur et le point d'entrée du pare-feu.

## Commandes officielles utilisées

```bash
composer require symfony/security-bundle
symfony console debug:firewall api
symfony console debug:config security
```

La recette crée `config/packages/security.yaml`, réécrit ensuite pour l'API. Documentation officielle : [l'authentification par jeton d'accès](https://symfony.com/doc/8.2/security/access_token.html) et [les règles d'accès](https://symfony.com/doc/8.2/security/access_control.html).

## À retenir

- Le pare-feu `api` est sans état : chaque requête porte `Authorization: Bearer <jeton>`, et aucun cookie n'est envoyé.
- `access_token` confie le jeton à un `token_handler` ; ici, `hash_equals()` le compare à `API_WRITE_TOKEN`, et un jeton vide refuse tout.
- Les deux 401 ont chacun leur `WWW-Authenticate` : `Bearer`, ou `Bearer error="invalid_token"`.
- Un mauvais jeton fait échouer même une lecture publique.
- Les emprunts contiennent des données personnelles : leur lecture exige le jeton. C'est un choix, pas une limite.
- Aucun vrai jeton n'est dans le dépôt. JWT apportera les utilisateurs et l'expiration.
