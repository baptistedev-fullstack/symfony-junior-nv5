# Arborescence du projet

Chaque dossier et fichier du projet, avec son rôle et son origine. La colonne « Origine » indique qui l'a créé : **écrit** veut dire écrit pour ce projet, **recette** veut dire créé par une [recette Flex](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md), **généré** veut dire créé par un outil. Un nom de commande, comme `make:entity`, dit laquelle. **Repris** veut dire copié d'un niveau précédent.

```text
Junior-Nv5/
├── .github/workflows/    Intégration continue
├── bin/                  Exécutables du projet
├── config/               Configuration de Symfony
├── docs/                 Documentation de formation, et le contrat OpenAPI
├── public/               Le point d'entrée du serveur web
├── src/                  Code PHP de l'application
├── tests/                Tests automatisés et scripts de contrôle
├── translations/         Deux messages du Serializer en français
├── var/                  Cache et couverture (non versionné)
└── vendor/               Dépendances PHP (non versionné)
```

Il n'y a pas de dossier `templates/` ni `assets/` : l'API ne sert aucune page HTML.

## Racine

| Fichier | Rôle | Origine |
|---|---|---|
| [README.md](../README.md) | Présentation du niveau et démarrage | Écrit |
| [AGENTS.md](../AGENTS.md) | Consignes pour les assistants de code | Recette |
| [LICENSE](../LICENSE) | Licence MIT | Écrit |
| [composer.json](../composer.json) | Les dépendances PHP demandées | Généré, puis complété |
| [composer.lock](../composer.lock) | Les versions exactes installées | Généré par Composer |
| [symfony.lock](../symfony.lock) | Les recettes appliquées | Généré par Flex |
| [Dockerfile](../Dockerfile) | L'image de développement, voir [docker.md](docker.md) | Repris, puis réduit |
| [compose.yaml](../compose.yaml) | Les services `app` et `database`, et le jeton d'écriture | Recette pour `database`, écrit pour le reste |
| [compose.override.yaml](../compose.override.yaml) | Le port de la base publié sur votre machine seulement | Recette, puis modifié |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans l'image, dont `.env.local` | Repris |
| [.env](../.env) | Les variables par défaut : la base, et un jeton d'écriture **vide** | Recette, puis modifié |
| [.env.dev](../.env.dev) | Les variables de `dev`, dont un `APP_SECRET` public | Recette |
| [.env.test](../.env.test) | Les variables de `test`, dont le jeton `jeton-de-test` | Recette, puis complété |
| [.gitignore](../.gitignore) | Ce que Git ne suit pas. La règle des clés de déchiffrement reste en dernière ligne | Recette, puis complété |
| [.editorconfig](../.editorconfig) | Le format des fichiers pour les éditeurs | Recette |
| [.symfony.local.yaml](../.symfony.local.yaml) | Les réglages du serveur local de la Symfony CLI | Recette |
| [phpunit.dist.xml](../phpunit.dist.xml) | La configuration de PHPUnit : échec sur toute dépréciation, l'extension qui annule les écritures, et `jeton-de-test` imposé | Recette, puis complété |
| [phpstan.dist.neon](../phpstan.dist.neon) | La configuration de PHPStan, au niveau 8 | Repris |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Les règles de mise en forme | Recette |

Les fichiers `.env.local`, `.env.local.php` et `.env.*.local` sont personnels : Git les ignore. Avec la Symfony CLI, `.env.local` contient votre jeton d'écriture.

## `.github/workflows/`

| Fichier | Rôle |
|---|---|
| [ci.yml](../.github/workflows/ci.yml) | La CI GitHub Actions, voir [ci-cd.md](ci-cd.md) |

## `bin/`

| Fichier | Rôle | Origine |
|---|---|---|
| [console](../bin/console) | Point d'entrée des commandes Symfony | Recette |
| [phpunit](../bin/phpunit) | Lanceur des tests | Recette |

## `config/`

| Fichier | Rôle | Origine |
|---|---|---|
| [bundles.php](../config/bundles.php) | Les bundles actifs par environnement | Flex |
| [routes.yaml](../config/routes.yaml) | Le chargement des routes par attributs | Recette |
| [routes/framework.yaml](../config/routes/framework.yaml) | L'aperçu des pages d'erreur, en `dev` | Recette |
| [services.yaml](../config/services.yaml) | Les classes de `src/` comme services | Recette |
| [preload.php](../config/preload.php) | Une optimisation de `prod`, inutilisée ici | Recette |
| [reference.php](../config/reference.php) et [schema.json](../config/schema.json) | La description de toutes les options, à ne pas modifier | Généré |
| [packages/security.yaml](../config/packages/security.yaml) | **Le pare-feu `api`, sans état, et les règles d'accès**, voir [la fiche 7](formations/07-jeton-d-ecriture.md) | Recette, puis réécrit |
| [packages/framework.yaml](../config/packages/framework.yaml) | Le secret, la langue française et le mode test | Recette, puis complété |
| [packages/doctrine.yaml](../config/packages/doctrine.yaml) | La connexion, les entités et le suffixe `_test` | Recette |
| [packages/doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Le dossier des migrations | Recette |
| [packages/routing.yaml](../config/packages/routing.yaml) | L'adresse des liens hors d'une requête, `DEFAULT_URI` | Recette |
| [packages/translation.yaml](../config/packages/translation.yaml) | Le dossier des traductions | Recette |
| [packages/cache.yaml](../config/packages/cache.yaml) et [packages/validator.yaml](../config/packages/validator.yaml) | Les réglages par défaut du cache et de la validation, en commentaire | Recette |

## `docs/`

| Fichier | Rôle |
|---|---|
| [openapi.yaml](openapi.yaml) | **Le contrat de l'API**, écrit à la main, servi sur `/openapi.yaml` et vérifié par les tests |
| [api.md](api.md) | Toutes les routes, un exemple par ressource, le contrat dans une visionneuse |
| [arborescence.md](arborescence.md) | Ce document |
| [versions.md](versions.md) | Les versions et les paquets |
| [base-de-donnees.md](base-de-donnees.md) | Les auteurs, les livres, les emprunts, et le schéma |
| [docker.md](docker.md) | Les deux conteneurs, le jeton et le contrôle en production |
| [ci-cd.md](ci-cd.md) | La CI expliquée étape par étape |
| [formations/index.md](formations/index.md) | L'ordre de lecture et le parcours d'un emprunt dans le code |
| [formations/01-rest-verbes-et-codes.md](formations/01-rest-verbes-et-codes.md) | Ressources, verbes, codes, idempotence, concurrence |
| [formations/02-serializer-et-groupes.md](formations/02-serializer-et-groupes.md) | `$this->json()`, groupes, dates, `LoanView` |
| [formations/03-entrees-mappayload.md](formations/03-entrees-mappayload.md) | DTO, `#[MapRequestPayload]`, 400, 415 et 422 |
| [formations/04-object-mapper.md](formations/04-object-mapper.md) | Création, mise à jour, enums, relation, sous-objet |
| [formations/05-erreurs-problem-json.md](formations/05-erreurs-problem-json.md) | RFC 9457, le piège de la prod, le catalogue |
| [formations/06-pagination-et-filtres.md](formations/06-pagination-et-filtres.md) | `Paginator`, `Link`, `skip_invalid_attributes` |
| [formations/07-jeton-d-ecriture.md](formations/07-jeton-d-ecriture.md) | Pare-feu sans état, `access_token`, 401 |
| [formations/08-contrat-openapi.md](formations/08-contrat-openapi.md) | Le contrat écrit à la main et vérifié |

`docs/` entre dans l'image Docker : l'API y lit `openapi.yaml` pour le servir.

## `public/`

| Fichier | Rôle | Origine |
|---|---|---|
| [index.php](../public/index.php) | Le contrôleur frontal. En mode worker, FrankenPHP le lance une fois, puis `symfony/runtime` lui passe les requêtes | Recette |

## `src/`

| Fichier | Rôle | Origine |
|---|---|---|
| [Kernel.php](../src/Kernel.php) | Le cœur de l'application. Fixe le fuseau de PHP à UTC | Recette, puis complété |
| [Controller/AuthorController.php](../src/Controller/AuthorController.php) | Les cinq routes des auteurs | `make:controller --no-template`, puis réécrit |
| [Controller/BookController.php](../src/Controller/BookController.php) | Les cinq routes des livres, le contrôle de l'ISBN, la suppression sous verrou | Écrit |
| [Controller/LoanController.php](../src/Controller/LoanController.php) | Les quatre routes des emprunts | Écrit |
| [Controller/OpenApiController.php](../src/Controller/OpenApiController.php) | Sert `docs/openapi.yaml` sur `/openapi.yaml` | `make:controller --no-template`, puis réécrit |
| [Api/ProblemNormalizer.php](../src/Api/ProblemNormalizer.php) | **Le corps de toutes les erreurs**, en français, identique en dev, en test et en prod | Écrit |
| [Api/ApiFormatListener.php](../src/Api/ApiFormatListener.php) | Fixe le format `json` sous `/api`, avant le routeur | Écrit |
| [Api/MapJsonPayload.php](../src/Api/MapJsonPayload.php) | `#[MapRequestPayload]` réglé une fois pour toutes les écritures | Écrit |
| [Api/PaginationQuery.php](../src/Api/PaginationQuery.php) | `page` et `limit`, avec leurs bornes | Écrit |
| [Api/Paginated.php](../src/Api/Paginated.php) | La réponse d'une liste : corps, `X-Total-Count` et `Link` | Écrit |
| [Api/AuthorIdTransformer.php](../src/Api/AuthorIdTransformer.php) | Transformateur de l'ObjectMapper : `authorId` devient un `Author`, ou 422 | Écrit |
| [Api/BookFinder.php](../src/Api/BookFinder.php) | Trouve le livre d'un `bookId`, ou 422 | Écrit |
| [Dto/AuthorInput.php](../src/Dto/AuthorInput.php), [Dto/BookInput.php](../src/Dto/BookInput.php), [Dto/LoanInput.php](../src/Dto/LoanInput.php) et [Dto/BorrowerInput.php](../src/Dto/BorrowerInput.php) | Les corps reçus, avec leurs contraintes | Écrit |
| [Dto/BookFilter.php](../src/Dto/BookFilter.php) et [Dto/LoanFilter.php](../src/Dto/LoanFilter.php) | Les filtres des listes, lus dans l'adresse | Écrit |
| [Dto/LoanView.php](../src/Dto/LoanView.php) | Un emprunt tel que l'API le rend, avec son statut calculé | Écrit |
| [Entity/Author.php](../src/Entity/Author.php), [Entity/Book.php](../src/Entity/Book.php) et [Entity/Loan.php](../src/Entity/Loan.php) | Les trois entités | `make:entity`, puis réécrit |
| [Entity/Borrower.php](../src/Entity/Borrower.php) | L'emprunteur, objet intégré à l'emprunt (`#[ORM\Embeddable]`) | Écrit |
| [Library/LoanService.php](../src/Library/LoanService.php) | **L'emprunt et le retour, sous verrou** | Écrit |
| [Library/NoCopyAvailable.php](../src/Library/NoCopyAvailable.php) | L'exception « aucun exemplaire », rendue en 409 par `#[WithHttpStatus]` | Écrit |
| [Library/Genre.php](../src/Library/Genre.php) et [Library/LoanStatus.php](../src/Library/LoanStatus.php) | Les deux énumérations : genre d'un livre, statut d'un emprunt | Écrit |
| [Repository/AuthorRepository.php](../src/Repository/AuthorRepository.php), [Repository/BookRepository.php](../src/Repository/BookRepository.php) et [Repository/LoanRepository.php](../src/Repository/LoanRepository.php) | Les listes paginées, les filtres, le verrou d'un livre, le comptage des emprunts | `make:entity`, puis complété |
| [Repository/IntegerIdRepository.php](../src/Repository/IntegerIdRepository.php) et [Repository/Int4.php](../src/Repository/Int4.php) | Un identifiant hors de la colonne `integer` donne « introuvable », et non une erreur 500 | Écrit |
| [Security/StaticTokenHandler.php](../src/Security/StaticTokenHandler.php) | Compare le jeton reçu à `API_WRITE_TOKEN`, avec `hash_equals` | Écrit |
| [Security/ProblemAuthenticationResponder.php](../src/Security/ProblemAuthenticationResponder.php) | Les 401 en `problem+json`, avec `WWW-Authenticate` | Écrit |
| [DataFixtures/AppFixtures.php](../src/DataFixtures/AppFixtures.php) | 4 auteurs, 10 livres et 3 emprunts de démonstration | Recette, puis réécrit |
| [Migrations/Version20261220191325.php](../src/Migrations/Version20261220191325.php) | La création des trois tables | `make:migration` |

## `translations/`

| Fichier | Rôle | Origine |
|---|---|---|
| [validators.fr.yaml](../translations/validators.fr.yaml) | Deux messages du Serializer que Symfony ne traduit pas encore, voir [la fiche 3](formations/03-entrees-mappayload.md) | Écrit |

## `tests/`

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Le démarrage des tests (recette) |
| [TrustedHostsTest.php](../tests/TrustedHostsTest.php) | Un hôte inconnu est refusé, les deux noms locaux sont acceptés |
| [object-manager.php](../tests/object-manager.php) | Ce que PHPStan lance pour connaître les types de Doctrine |
| [LibraryTrait.php](../tests/LibraryTrait.php) | Crée auteurs, livres et emprunts pour les tests qui ne passent pas par l'API |
| [Api/ApiTestCase.php](../tests/Api/ApiTestCase.php) | **La base des tests d'API** : requête JSON, forme d'une erreur, comparaison au contrat |
| [Api/ErrorCatalogTest.php](../tests/Api/ErrorCatalogTest.php) | **Chaque erreur documentée dans le contrat, avec une vraie requête** |
| [Api/OpenApiContractTest.php](../tests/Api/OpenApiContractTest.php) | Le contrat est servi, et il décrit exactement les routes |
| [Api/ProblemNormalizerTest.php](../tests/Api/ProblemNormalizerTest.php) | Le même corps avec ou sans debug ; une 500 cache son message |
| [Api/ErrorFormatTest.php](../tests/Api/ErrorFormatTest.php) | Route inconnue, 405, JSON mal formé, 415, champ inconnu, erreur de type |
| [Api/ApiFormatListenerTest.php](../tests/Api/ApiFormatListenerTest.php) | L'écouteur tourne avant le routeur |
| [Api/AuthenticationTest.php](../tests/Api/AuthenticationTest.php) | Sans jeton, mauvais jeton, jeton vide, aucun cookie, `loginUser()` |
| [Api/AuthorIdTransformerTest.php](../tests/Api/AuthorIdTransformerTest.php) | Le transformateur de `authorId` |
| [Api/OutOfRangeIntegerTest.php](../tests/Api/OutOfRangeIntegerTest.php) | Les entiers au-delà de la colonne `integer` : jamais une 500 |
| [Controller/AuthorControllerTest.php](../tests/Controller/AuthorControllerTest.php), [BookControllerTest.php](../tests/Controller/BookControllerTest.php) et [LoanControllerTest.php](../tests/Controller/LoanControllerTest.php) | Chaque route, ses succès et ses erreurs |
| [Controller/ConcurrentDeletionTest.php](../tests/Controller/ConcurrentDeletionTest.php) | Un auteur supprimé pendant qu'un livre s'écrit pour lui : 409 ou 422, jamais une 500 |
| [Library/LoanServiceTest.php](../tests/Library/LoanServiceTest.php) | L'emprunt, le retour, et **quatre tests de concurrence** |
| [Library/ConcurrentRequest.php](../tests/Library/ConcurrentRequest.php) et [Library/concurrent-request.php](../tests/Library/concurrent-request.php) | Une requête jouée dans un second processus PHP, qui peut attendre un verrou |
| [Entity/BookTest.php](../tests/Entity/BookTest.php) et [Entity/LoanTest.php](../tests/Entity/LoanTest.php) | Les genres en français ; l'échéance et le statut d'un emprunt |
| [Repository/BookRepositoryTest.php](../tests/Repository/BookRepositoryTest.php) et [Repository/LoanRepositoryTest.php](../tests/Repository/LoanRepositoryTest.php) | L'index unique de l'ISBN, le comptage des emprunts |
| [KernelTest.php](../tests/KernelTest.php) | Les dates relues en UTC |
| [Config/DatabaseConfigTest.php](../tests/Config/DatabaseConfigTest.php) | Le garde-fou : PostgreSQL, et la base `app_test` |
| [DataFixtures/AppFixturesTest.php](../tests/DataFixtures/AppFixturesTest.php) | Les données de démonstration |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | La cohérence de cette documentation avec le code et le contrat |
| [verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Les contrôles de l'API en marche, dont dix emprunts simultanés. PHPUnit ne le lance pas |
| [verifier-api.sh](../tests/verifier-api.sh) | Les erreurs de l'API en production, dans le même worker. PHPUnit ne le lance pas |
| [verifier-couverture.php](../tests/verifier-couverture.php) | Le seuil de couverture. PHPUnit ne le lance pas |

## Dossiers générés

Ces dossiers n'existent pas sur GitHub : ils sont recréés sur chaque machine et ignorés par Git.

| Dossier ou fichier | Contenu | Recréé par |
|---|---|---|
| `vendor/` | Le code des dépendances PHP | `composer install` |
| `var/cache/` | La configuration compilée, par environnement | Symfony |
| `var/coverage/` | Le rapport de couverture | `bin/phpunit --coverage-clover` |
| `.phpunit.cache/` et `.php-cs-fixer.cache` | Les caches de ces deux outils | Les outils |

Avec Docker, `vendor/` et `var/` sont propres au conteneur, voir [docker.md](docker.md#le-montage-du-projet-et-les-volumes-anonymes). Les données de PostgreSQL vivent dans le volume Docker `database_data`.
