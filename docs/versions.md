# Versions

Les versions de ce niveau. [tests/Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) compare ce document à [composer.lock](../composer.lock), [composer.json](../composer.json), au [Dockerfile](../Dockerfile) et à [compose.yaml](../compose.yaml) : le test échoue si une version ne correspond plus.

Pour lire une contrainte comme `8.2.*` ou `^3.8`, voir [la fiche sur Composer](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md).

## Socle

| Élément | Version | Rôle |
|---|---|---|
| PHP | 8.5.14 | Le langage. Version de l'image Docker. `composer.json` exige 8.5.12 au minimum |
| Symfony | `8.2.*` | Le framework. Les composants Symfony sont limités à cette branche |
| FrankenPHP | 1.14.3 | Le serveur web et PHP, voir [docker.md](docker.md) |
| PostgreSQL | 16 | La base de données, image `postgres:16-alpine` lancée par [compose.yaml](../compose.yaml) |
| OpenAPI | 3.1.0 | Le format du contrat [openapi.yaml](openapi.yaml) |

La CI demande PHP `8.5` : elle reçoit la dernière version disponible de cette branche.

Le numéro majeur de PostgreSQL apparaît aussi dans [.env](../.env) et dans [ci.yml](../.github/workflows/ci.yml). [DatabaseConfigTest](../tests/Config/DatabaseConfigTest.php) compare `.env` à `compose.yaml`. Rien ne vérifie la CI : en changeant de version, pensez-y.

**Un paquet du système n'a pas de version figée : `linux-libc-dev`.** Il vient de l'image de base et contient des fichiers du noyau Linux, utiles à la compilation. Des failles y ont été corrigées après la construction de cette image. Le `Dockerfile` installe donc la version la plus récente, celle du jour de la construction. La ligne est à retirer quand une image de base plus récente contient la correction.

**Des failles connues restent dans l'image de PostgreSQL.** Relevé du 2 janvier 2027, avec Trivy : des failles graves y sont signalées, alors que c'est la version la plus récente de cette image. Pour PostgreSQL, presque toutes viennent de `gosu`, un petit outil qui ne sert qu'au démarrage. Il faut attendre que leurs auteurs publient une image corrigée, puis la mettre à jour ici.

## Ce que ce niveau utilise de nouveau

| Nouveauté | Depuis | Où |
|---|---|---|
| Les erreurs du Serializer servies en `application/problem+json` | 8.2 | [ProblemNormalizer.php](../src/Api/ProblemNormalizer.php), [la fiche 5](formations/05-erreurs-problem-json.md#le-rendu-natif-de-symfony-82) |
| `skip_invalid_attributes` : une valeur inutilisable est traitée comme absente | 8.2 | [BookController.php](../src/Controller/BookController.php), [la fiche 6](formations/06-pagination-et-filtres.md#skip_invalid_attributes--un-filtre-inutilisable-est-ignoré-82) |
| L'ObjectMapper convertit seul une énumération en scalaire, et l'inverse | 8.2 | [BookInput.php](../src/Dto/BookInput.php), [la fiche 4](formations/04-object-mapper.md#la-conversion-des-énumérations-82) |
| L'ObjectMapper n'est plus expérimental | 7.4 | [la fiche 4](formations/04-object-mapper.md) |
| `loginUser()` sur un pare-feu sans état | 8.2 | [AuthenticationTest.php](../tests/Api/AuthenticationTest.php), [la fiche 7](formations/07-jeton-d-ecriture.md#loginuser-sur-un-pare-feu-sans-état-82) |
| Chaque composant configuré à sa propre racine (`translation:`, `router:`), et non plus sous `framework:` | 8.2 | [config/packages/](../config/packages/) |

## Paquets de production (`require`)

| Paquet | Version | Rôle |
|---|---|---|
| `doctrine/doctrine-bundle` | 3.4.2 | L'intégration de Doctrine dans Symfony, et la remise à zéro de l'EntityManager entre deux requêtes d'un worker |
| `doctrine/doctrine-migrations-bundle` | 4.0.1 | Les migrations |
| `doctrine/orm` | 3.8.0 | L'ORM : les entités, leurs dépôts, l'`EntityManager` et le `Paginator` |
| `phpdocumentor/reflection-docblock` | 6.0.3 | Lit les types écrits dans les commentaires `@var`, pour le Serializer |
| `phpstan/phpdoc-parser` | 2.6.1 | Le même rôle, avec la syntaxe de PHPStan |
| `symfony/clock` | v8.2.3 | L'heure courante, que les tests peuvent fixer, et le type `DatePoint` |
| `symfony/console` | v8.2.3 | Les commandes `bin/console` |
| `symfony/dotenv` | v8.2.3 | La lecture des fichiers `.env` |
| `symfony/flex` | v2.12.0 | Le plugin Composer qui applique les recettes |
| `symfony/framework-bundle` | v8.2.3 | Le cœur de Symfony, dont `#[MapRequestPayload]` et `#[MapQueryString]` |
| `symfony/object-mapper` | v8.2.3 | **La copie des DTO dans les entités**, voir [la fiche 4](formations/04-object-mapper.md) |
| `symfony/property-access` | v8.2.3 | La lecture et l'écriture des propriétés, pour le Serializer et l'ObjectMapper |
| `symfony/property-info` | v8.2.3 | Le type de chaque propriété, pour le Serializer |
| `symfony/runtime` | v8.2.1 | Le démarrage de l'application depuis `public/index.php`, mode worker compris |
| `symfony/security-bundle` | v8.2.3 | **Le pare-feu et le jeton d'écriture**, voir [la fiche 7](formations/07-jeton-d-ecriture.md) |
| `symfony/serializer` | v8.2.3 | **Les entrées et les sorties en JSON, et le corps des erreurs**, voir [la fiche 2](formations/02-serializer-et-groupes.md) |
| `symfony/translation` | v8.2.3 | Les messages de validation en français |
| `symfony/uid` | v8.2.3 | Installé par la commande de création. Aucun code de ce niveau ne s'en sert |
| `symfony/validator` | v8.2.3 | Les contraintes des DTO |
| `symfony/yaml` | v8.2.3 | La lecture des fichiers YAML, dont le contrat dans les tests |

## Paquets de développement (`require-dev`)

| Paquet | Version | Rôle |
|---|---|---|
| `dama/doctrine-test-bundle` | v8.8.0 | L'annulation des écritures en base après chaque test |
| `doctrine/doctrine-fixtures-bundle` | 4.3.1 | La commande `doctrine:fixtures:load`, qui **vide les tables des entités** avant de les remplir |
| `friendsofphp/php-cs-fixer` | v3.96.2 | La mise en forme du code |
| `osteel/openapi-httpfoundation-testing` | v0.15 | **La comparaison de chaque réponse des tests au contrat**, voir [la fiche 8](formations/08-contrat-openapi.md) |
| `phpstan/extension-installer` | 1.4.4 | Le chargement automatique des extensions de PHPStan |
| `phpstan/phpstan` | 2.4.1 | L'analyse du code sans l'exécuter |
| `phpstan/phpstan-doctrine` | 2.1.10 | Ce que PHPStan doit savoir de Doctrine |
| `phpstan/phpstan-symfony` | 2.1.3 | Ce que PHPStan doit savoir de Symfony |
| `phpunit/phpunit` | 13.5.7 | Le lancement des tests |
| `symfony/browser-kit` | v8.2.3 | Le client HTTP simulé des tests |
| `symfony/css-selector` | v8.2.3 | Installé par `symfony/test-pack`. Inutile pour une API sans HTML |
| `symfony/maker-bundle` | 1.68.0 | Les commandes `make:*` |

`pcov`, qui mesure la couverture, est une extension de PHP. Le [Dockerfile](../Dockerfile) l'installe dans l'image. Dans la CI, `setup-php` l'installe pour le job `quality`.

## Comment le projet a été créé

```bash
symfony new Junior-Nv5 --version=8.2
cd Junior-Nv5
composer config extra.symfony.docker true
composer config allow-plugins.phpstan/extension-installer true
composer require symfony/orm-pack symfony/serializer-pack symfony/validator symfony/object-mapper symfony/security-bundle symfony/translation symfony/clock symfony/uid
composer require --dev symfony/test-pack symfony/maker-bundle orm-fixtures dama/doctrine-test-bundle osteel/openapi-httpfoundation-testing phpstan/phpstan phpstan/extension-installer phpstan/phpstan-symfony phpstan/phpstan-doctrine friendsofphp/php-cs-fixer
```

`symfony/serializer-pack` installe le Serializer avec `property-access`, `property-info` et les deux lecteurs de commentaires. Les contrôleurs et les entités viennent de `make:controller --no-template` et de `make:entity`, puis ont été réécrits. Il n'y a ni Twig ni AssetMapper : l'API ne sert aucune page.

## Durée de vie

`php bin/console about` indique la fin de maintenance de Symfony 8.2, en juillet 2027 : ce n'est pas une version à support long. PostgreSQL 16 est maintenu [jusqu'en novembre 2028](https://www.postgresql.org/support/versioning/).
