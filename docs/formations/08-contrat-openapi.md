# 8. Le contrat OpenAPI

## Ce que c'est

Un **contrat OpenAPI** décrit une API dans un fichier YAML ou JSON : ses routes, les paramètres et les corps acceptés, les réponses possibles avec leur code et la forme de leur corps. La spécification [OpenAPI 3.1](https://spec.openapis.org/oas/v3.1.0) fixe le format ; les schémas des corps s'y écrivent en [JSON Schema](https://json-schema.org/).

Le contrat de ce projet est [docs/openapi.yaml](../openapi.yaml), écrit à la main. L'API le sert aussi à l'adresse `/openapi.yaml`.

```yaml
  /api/books/{id}:
    get:
      responses:
        '200':
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/Book'
        '404':
          $ref: '#/components/responses/NotFound'
```

## Pourquoi ça existe

Un client doit savoir quoi envoyer et quoi attendre, sans lire le code PHP. Le contrat le lui dit, dans un format que les outils comprennent : une visionneuse en fait une page lisible ([api.md](../api.md#lire-le-contrat-dans-une-visionneuse)), un générateur en tire un client dans un autre langage, un outil de test l'utilise pour vérifier les réponses.

Mais un contrat écrit à côté du code a un défaut : rien ne l'empêche de **mentir**. Une route ajoutée et pas documentée, un champ renommé dans l'entité, une erreur nouvelle… Le contrat vieillit sans bruit. Ce projet le traite donc comme du code : des tests échouent dès qu'il ne décrit plus exactement l'API.

## Où le voir dans ce projet

- [docs/openapi.yaml](../openapi.yaml) : le contrat, en OpenAPI 3.1.0.
- [src/Controller/OpenApiController.php](../../src/Controller/OpenApiController.php) : la route `GET /openapi.yaml`.
- [tests/Api/ApiTestCase.php](../../tests/Api/ApiTestCase.php) : `assertMatchesContract()`, avec osteel.
- [tests/Api/OpenApiContractTest.php](../../tests/Api/OpenApiContractTest.php) : `testEveryRouteIsDocumented`.
- [tests/Api/ErrorCatalogTest.php](../../tests/Api/ErrorCatalogTest.php) : `testEveryDocumentedErrorHasACase`.
- [tests/Docs/DocsConsistencyTest.php](../../tests/Docs/DocsConsistencyTest.php) : le tableau de [api.md](../api.md) comparé au contrat.

## Comment lire ce code

### Écrire le contrat à la main

Symfony n'a pas de générateur de contrat. Ce projet l'écrit donc à la main, en trois parties :

- **`paths`** : une entrée par route, une sous-entrée par méthode, avec ses paramètres, son corps et ses réponses.
- **`components`** : ce qui se répète, écrit une fois et repris par `$ref`. Les schémas (`Author`, `Book`, `Loan`, `Problem`, `ValidationProblem`…), les réponses d'erreur (`NotFound`, `InvalidToken`…), les paramètres (`page`, `limit`), les en-têtes (`X-Total-Count`, `Link`) et le schéma de sécurité `bearerAuth`.
- **`security`** : les opérations qui exigent le jeton portent `security: [bearerAuth]`.

Quelques choix rendent le contrat strict, et donc utile aux tests :

- **`additionalProperties: false`** sur chaque objet : un champ en trop dans une réponse est une erreur. Un champ ajouté à l'entité, et sorti par un groupe sans être documenté, fait échouer les tests.
- **`required`** liste chaque champ toujours présent ; `type: [integer, 'null']` (OpenAPI 3.1) marque un champ qui peut valoir `null`, comme `birthYear`.
- **`enum`** donne les valeurs possibles de `genre` et `status`.
- **chaque réponse d'erreur** est documentée, opération par opération, avec le schéma `Problem` et le type `application/problem+json`.

Écrire le contrat à la main oblige à décider de l'API avant de la coder, et à relire chaque réponse. C'est plus long qu'un contrat généré, mais tout ce qu'il dit a été choisi.

### Valider chaque réponse avec osteel

[osteel/openapi-httpfoundation-testing](https://github.com/osteel/openapi-httpfoundation-testing) (version 0.15) valide une `Response` de Symfony contre un contrat OpenAPI 3.1 :

```php
protected function assertMatchesContract(string $path, string $method): void
{
    self::$contract ??= ValidatorBuilder::fromYamlFile(\dirname(__DIR__, 2).'/docs/openapi.yaml')->getValidator();

    self::assertTrue(self::$contract->validate($this->client->getResponse(), $path, $method));
}
```

Après une requête, un test appelle `$this->assertMatchesContract('/api/books/{id}', 'get')`. osteel cherche l'opération dans le contrat, puis la réponse documentée pour le code reçu, et compare : type de contenu, en-têtes déclarés, et corps contre le schéma. À la moindre différence, il lève une `ValidationException` qui dit où :

```text
Osteel\OpenApi\Testing\Exceptions\ValidationException: Body does not match schema for content-type "application/json"
for Response [get /api/authors/{id} 200]: Value expected to be 'string', but 'integer' given. Field: books.0.year
```

Un code de réponse absent du contrat échoue aussi : l'API ne peut pas répondre 500 là où le contrat ne promet que 200 et 404.

osteel valide la **réponse** seulement. Les tests le font sur chaque succès (un appel par test de contrôleur) et sur chaque erreur du catalogue. Avant de le retenir, il a été essayé sur un écart introduit exprès (une année en chaîne de caractères au lieu d'un entier) : il l'a signalé. L'exercice 2 plus bas refait cet essai.

### Chaque route est documentée

`testEveryRouteIsDocumented` lit toutes les routes de Symfony, avec leurs méthodes, et toutes les opérations du contrat, puis exige que les deux listes soient **identiques**. Une route ajoutée sans être documentée fait échouer le test ; une opération documentée qui n'existe plus aussi. Le test exige aussi que chaque route fixe ses méthodes : une route sans `methods:` accepterait tout, et le contrat ne pourrait pas le décrire.

### Chaque erreur documentée a son cas

```php
public function testEveryDocumentedErrorHasACase(): void
{
    // Toutes les réponses de code 400 ou plus du contrat : « GET /api/books/{id} 404 »…
    // Tous les cas de documentedErrors() : la même forme.
    $this->assertSame($documented, $cases);
}
```

[ErrorCatalogTest](../../tests/Api/ErrorCatalogTest.php) a un fournisseur de données, `documentedErrors()`, avec une ligne par erreur : méthode, chemin, corps, jeton, code et `detail` attendus. `testDocumentedError` joue chaque ligne avec une vraie requête, vérifie le corps exact, puis le valide contre le contrat.

`testEveryDocumentedErrorHasACase` compare la liste des erreurs du contrat et la liste des cas, dans les deux sens :

- une erreur documentée sans cas : le contrat promet une réponse que personne n'a jamais vue ;
- un cas sans erreur documentée : l'API produit une erreur que le contrat cache.

Les deux échouent. Les erreurs 403 et 500 ne sont pas dans le contrat : un jeton valide a tous les droits, et une 500 n'est jamais promise.

### Le contrat et la doc

Le tableau des routes de [api.md](../api.md) est comparé au contrat par `testApiTableMatchesTheContract` de [DocsConsistencyTest](../../tests/Docs/DocsConsistencyTest.php) : une route du tableau qui n'est pas dans le contrat, ou l'inverse, fait échouer le test. Les trois listes (routes de Symfony, contrat, tableau de la doc) restent donc les mêmes.

### Comparaison : NelmioApiDocBundle

[NelmioApiDocBundle](https://github.com/nelmio/NelmioApiDocBundle) **génère** le contrat à partir du code : les routes, les DTO de `#[MapRequestPayload]`, les groupes de sérialisation, et des attributs `#[OA\Response]` ajoutés sur les actions pour le reste. Essayé pendant la préparation de ce niveau, en version 5.14 :

- il s'installe, mais sa recette Flex est ignorée : la configuration et la route sont à écrire à la main ;
- il produit de l'OpenAPI 3.0, et non 3.1 : `null` s'écrit autrement (`nullable: true`) ;
- il ne voit pas les erreurs : chaque 401, 404, 409, 415 ou 422, avec son schéma `Problem`, serait à déclarer par un attribut sur chaque action.

| | Contrat écrit à la main (ici) | NelmioApiDocBundle |
|---|---|---|
| Qui écrit le contrat | Le développeur, en YAML | Le bundle, depuis le code et ses attributs |
| Ce qu'il dit | Ce que l'API **doit** faire | Ce que le code **semble** faire |
| Les erreurs | Décrites une fois, reprises par `$ref` | Un attribut par erreur et par action |
| Ce qui le garde juste | Les tests : osteel, routes, catalogue | Sa génération, mais un attribut faux reste faux |
| Version | OpenAPI 3.1 | OpenAPI 3.0 |

Un contrat généré n'est pas forcément vrai : il suit le code, y compris ses erreurs, et ses attributs peuvent mentir comme un fichier écrit à la main. Il faut des tests dans les deux cas.

### Comparaison : ce qu'API Platform générera

Au niveau suivant, [API Platform](https://api-platform.com/) remplace les contrôleurs de ce projet : on déclare une ressource avec `#[ApiResource]`, et il fournit les routes, la sérialisation, la validation, la pagination, les filtres, les erreurs en `problem+json`… et le contrat OpenAPI, généré à partir de tout cela, avec sa page Swagger UI. Ce que ce niveau a écrit à la main (contrôleurs, `Paginated`, `ProblemNormalizer`, `openapi.yaml`), API Platform le fait en configuration.

L'intérêt de ce niveau est de savoir ce qu'il y a dessous : quand API Platform rend une 422 ou un lien `next`, vous savez ce qu'est un DTO validé, une erreur RFC 9457 et un en-tête `Link`. Et les tests de contrat restent utiles : un contrat généré peut changer sans prévenir quand on renomme une propriété.

## À essayer

1. Ouvrez le contrat dans Swagger UI, comme l'explique [api.md](../api.md#lire-le-contrat-dans-une-visionneuse).
2. Dans `openapi.yaml`, dans le schéma `BookSummary`, changez le `type` de `year` en `string`, et lancez `symfony php bin/phpunit --filter testShowIncludesBookSummaries` : osteel signale `Field: books.0.year`. Remettez le fichier en place (`git checkout docs/openapi.yaml`).
3. Retirez la réponse `'409'` de `DELETE /api/books/{id}` dans le contrat (ses sept lignes), et lancez `symfony php bin/phpunit tests/Api/ErrorCatalogTest.php` : `testEveryDocumentedErrorHasACase` et le cas `DELETE /api/books/{id} 409` échouent. Remettez le fichier en place.
4. Ajoutez une action avec `#[Route('/api/ping', methods: ['GET'])]` dans un contrôleur, et lancez `symfony php bin/phpunit --filter testEveryRouteIsDocumented`. Retirez-la.
5. Téléchargez le contrat servi par l'API : `curl -s http://localhost:8080/openapi.yaml | head`.

## Commandes officielles utilisées

```bash
composer require --dev osteel/openapi-httpfoundation-testing
symfony console debug:router
```

`debug:router` liste les routes, avec leurs méthodes : la même liste que celle comparée au contrat. Documentation officielle : [la spécification OpenAPI 3.1](https://spec.openapis.org/oas/v3.1.0) et [le dépôt d'osteel](https://github.com/osteel/openapi-httpfoundation-testing).

## À retenir

- Un contrat OpenAPI décrit l'API pour ses clients et pour les outils ; ici, il est écrit à la main, en 3.1.
- Un contrat non testé finit par mentir. osteel valide chaque réponse des tests contre lui.
- `testEveryRouteIsDocumented` compare les routes et le contrat ; `testEveryDocumentedErrorHasACase` compare les erreurs du contrat et les cas joués.
- `additionalProperties: false` rend le contrat strict : un champ non documenté fait échouer les tests.
- NelmioApiDocBundle et API Platform génèrent le contrat depuis le code ; il faut quand même le tester.
