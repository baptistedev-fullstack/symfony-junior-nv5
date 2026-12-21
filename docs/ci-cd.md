# CI/CD

## L'essentiel

L'**intégration continue**, ou CI, vérifie automatiquement chaque changement sur une machine propre. Le **déploiement continu**, ou CD, publie ensuite le résultat : ce niveau n'en a pas.

**GitHub Actions** exécute un **workflow** décrit dans [.github/workflows/ci.yml](../.github/workflows/ci.yml). Il contient deux **jobs**, des groupes d'étapes qui tournent en parallèle, chacun sur sa machine : `quality` et `docker`.

Le déclenchement, le service PostgreSQL et le seuil de couverture sont expliqués dans [le document de Junior-Nv1](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/ci-cd.md).

Deux règles s'appliquent à toutes les actions : chacune est **épinglée par son SHA complet** (le commentaire donne la version), et `checkout` reçoit `persist-credentials: false`. Aucune étape ne masque un échec.

## Ce qui a changé depuis Junior-Nv4

| Job | Changement | Pourquoi |
|---|---|---|
| `quality` | Plus de `gd` ni d'`exif`, plus d'étape « Vérifier GD » | Ce niveau ne reçoit aucune image |
| `quality` | `lint:yaml` lit aussi `docs/openapi.yaml` | Une faute de YAML dans le contrat casserait tous les tests qui le lisent |
| `quality` | Plus de lint Twig ni de comparaison du Scheduler | Pas de template, pas de tâche planifiée |
| `quality` | Les tests de concurrence lancent un second processus PHP | Il hérite du `DATABASE_URL` du job, voir [plus bas](#les-tests-de-concurrence-dans-la-ci) |
| `docker` | Un jeton d'écriture, `jeton-de-la-ci`, pour tout le job | L'API et les scripts en ont besoin |
| `docker` | Plus de service `scheduler`, ni du contrôle de son arrêt | Voir [docker.md](docker.md) |
| `docker` | `verifier-api.sh` remplace `verifier-fichiers.sh` | Vérifier les erreurs de l'API **en production** |

## Le job `quality`

Il vérifie le code directement sur un **runner**, la machine temporaire prêtée par GitHub.

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Installer PHP | PHP 8.5, `intl`, `pdo_pgsql`, Composer et `pcov` | Version ou extension indisponible |
| Repérer, puis restaurer le cache Composer | Réutilise les paquets déjà téléchargés | Composer n'est pas utilisable |
| Valider composer.json | `composer validate --strict` | Fichier invalide, ou `composer.lock` pas à jour |
| Installer les dépendances | `composer install` | Paquet introuvable |
| Linter la configuration YAML et le contrat OpenAPI | `lint:yaml config docs/openapi.yaml` | Erreur de syntaxe dans `config/` ou dans le contrat |
| Linter le conteneur | `lint:container` | Une valeur injectée n'a pas le bon type |
| Vérifier le style du code | PHP-CS-Fixer, sans rien modifier | Un fichier est mal mis en forme |
| Chauffer le cache | `cache:warmup` | La configuration est invalide |
| Analyser le code avec PHPStan | PHPStan au niveau 8, avec 512 Mo | Une erreur de type, sans lancer le code |
| Créer la base de test | `doctrine:database:create --env=test` | PostgreSQL ne répond pas |
| Appliquer les migrations | `doctrine:migrations:migrate --env=test` | SQL refusé par PostgreSQL |
| Valider le schéma contre PostgreSQL | `doctrine:schema:validate --env=test` | Une entité a changé sans migration |
| Lancer les tests avec la couverture | PHPUnit, avec `pcov` | Un test échoue, ou une réponse ne suit pas le contrat |
| Vérifier le seuil de couverture | [tests/verifier-couverture.php](../tests/verifier-couverture.php) | Moins de 90 % des lignes de `src/` sont exécutées |
| Auditer les dépendances PHP | `composer audit` | Une faille connue touche un paquet |

Le contrat est vérifié par les tests eux-mêmes : chaque test d'API compare sa réponse à `docs/openapi.yaml`, et deux tests comparent le contrat aux routes et au catalogue des erreurs. Voir [la fiche 8](formations/08-contrat-openapi.md).

### Les tests de concurrence dans la CI

Trois tests de [LoanServiceTest](../tests/Library/LoanServiceTest.php) prouvent les verrous : deux emprunts du dernier exemplaire, un emprunt et une suppression, deux retours. Chacun lance une requête dans **un second processus PHP**, qui doit attendre le verrou que le test tient. Ce processus reçoit les variables d'environnement du job, dont `DATABASE_URL` : il parle à la même base `app_test`. Aucun test n'est exclu de la CI. Le détail est dans [la fiche 1](formations/01-rest-verbes-et-codes.md#deux-emprunts-du-dernier-exemplaire).

## Le job `docker`

Il vérifie que l'API marche dans les conteneurs décrits par [Dockerfile](../Dockerfile) et [compose.yaml](../compose.yaml), avec le vrai PHP de l'image. Le job fixe `API_WRITE_TOKEN: jeton-de-la-ci` : `compose.yaml` le donne au service `app`, et les deux scripts l'envoient. Ce jeton n'a rien de secret : la machine est détruite à la fin.

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Démarrer la base et l'API | Construit l'image, attend que les deux services soient prêts | Erreur dans le `Dockerfile`, ou base qui ne démarre pas |
| Appliquer les migrations | Crée les tables dans la base `app` | SQL refusé |
| Vérifier le schéma contre PostgreSQL | `doctrine:schema:validate`, puis `doctrine:migrations:up-to-date` | Une migration manque |
| Charger les fixtures dans PostgreSQL | **Vide `author`, `book` et `loan`**, puis crée 4 auteurs, 10 livres et 3 emprunts | Une donnée refusée |
| Vérifier l'API contre PostgreSQL | [tests/verifier-postgresql.sh](../tests/verifier-postgresql.sh) | L'API ne fait pas ce qui est attendu |
| Vérifier les erreurs de l'API en prod | [tests/verifier-api.sh](../tests/verifier-api.sh) | Une erreur n'a pas le même corps en production |
| Préparer la base de test dans le conteneur | Crée `app_test` et ses tables | La base ne répond pas |
| Lancer les tests dans le conteneur | Les mêmes tests, dans l'image | Différence entre l'image et le runner |
| Vérifier que les contrôles n'ont pas touché la base de l'application | 4 auteurs, 10 livres, 3 emprunts | Un script ou un test a écrit au mauvais endroit |
| Afficher les journaux en cas d'échec | Seulement si une étape a échoué | Sans effet sur le code |
| Arrêter les conteneurs | Toujours, avec les volumes | Sans effet sur le code |

## Les deux contrôles de l'API

Ces scripts parlent à l'API avec `curl`, comme un vrai client. PHPUnit ne les lance pas : ils ont besoin de l'API démarrée dans Docker. Ils demandent `curl` 7.71 ou plus et `jq`, et le jeton du conteneur dans `API_WRITE_TOKEN`.

### Le contrôle contre PostgreSQL

```bash
API_WRITE_TOKEN=mon-jeton-de-dev bash tests/verifier-postgresql.sh http://localhost:8080
```

| Partie | Ce qui est exigé |
|---|---|
| Liste | `GET /api/books?limit=2` répond 200, avec un en-tête `Link` |
| Auteur et livre | 201, et la `Location` du livre |
| Emprunt et retour | 201 `ongoing`, lecture avec le jeton, retour 200 `returned`, `returned_at` rempli en base |
| Dix emprunts simultanés | Du dernier exemplaire d'un livre : exactement un 201 et neuf 409, le message des refus, une seule ligne en base |
| Schéma | Le mapping et le schéma de PostgreSQL s'accordent |

**La course des dix emprunts est probabiliste.** Les dix `curl` partent ensemble, mais rien ne garantit qu'ils arrivent au serveur au même instant. Sans verrou, la course a fait échouer le script trois fois sur trois, sur une machine de développement. Sur un runner lent, les requêtes pourraient arriver l'une après l'autre, et le script passerait même sans verrou. **Un passage au vert ne prouve donc pas le verrou.** La preuve déterministe est le test PHPUnit `testConcurrentBorrowsOfTheLastCopy`, qui tient le verrou lui-même et vérifie que la seconde requête l'attend : voir [la fiche 1](formations/01-rest-verbes-et-codes.md#deux-emprunts-du-dernier-exemplaire). Le script montre que le verrou marche aussi sur le vrai serveur, avec de vrais clients.

### Le contrôle des erreurs en production

```bash
API_WRITE_TOKEN=mon-jeton-de-dev bash tests/verifier-api.sh
```

C'est **la preuve du niveau**. Les tests PHPUnit tournent avec `kernel.debug` vrai. Or le corps des erreurs de Symfony dépend de `kernel.debug` : sans le normaliseur du projet, une 404 dirait `"detail":"Livre introuvable."` en test, et `"detail":"Not Found"` en production. Les tests passeraient, et la production serait différente. Le script lance donc l'image en production (`APP_ENV=prod`, `APP_DEBUG=0`), en mode worker, sur le port 8081 : voir [docker.md](docker.md#le-contrôle-en-production).

| Partie | Ce qui est exigé |
|---|---|
| Démarrage | Un seul worker FrankenPHP |
| 404 | Un livre inconnu, puis une route inconnue |
| 405 | `DELETE /api/books`, avec l'en-tête `Allow: GET, POST` |
| 401 | Une écriture sans jeton, avec `WWW-Authenticate: Bearer` |
| 415 | Un corps en `text/plain` |
| 422 | Un livre inconnu dans un emprunt, puis un auteur sans nom, avec sa violation |
| 409, puis une écriture | Le dernier exemplaire déjà emprunté, puis un retour 200 et un nouvel emprunt 201, dans le même worker |
| 409 | Un auteur qui a encore des livres |

Chaque erreur est vérifiée en entier : `application/problem+json`, `type`, `title`, `status`, le `detail` français attendu, et ni `trace` ni `class`.

Les deux scripts s'arrêtent au premier écart, avec la valeur attendue et la valeur reçue. Ils suppriment ensuite ce qu'ils ont créé (les auteurs `controle-…`, avec leurs livres et leurs emprunts), et `verifier-api.sh` supprime son conteneur. Leurs ISBN sont neufs à chaque lancement : un lancement interrompu ne gêne pas le suivant.

**Ce qu'ils ne prouvent pas** : que l'API supporte une vraie charge, ni qu'un client écrit dans un autre langage la comprend comme `curl`.

## Lire un échec

1. Sur GitHub, ouvrez l'onglet **Actions**, ou le lien **Details** de la pull request.
2. Ouvrez le job en rouge, puis l'étape en rouge : c'est la première qui a échoué.
3. Lisez la fin de son journal, puis remontez jusqu'à la première erreur.
4. Reproduisez la commande sur votre machine.

| Étape en échec | Commande à relancer en local |
|---|---|
| Valider composer.json | `composer validate --strict` |
| Linter la configuration YAML, le conteneur | `php bin/console lint:yaml config docs/openapi.yaml`, `php bin/console lint:container` |
| Vérifier le style du code | `vendor/bin/php-cs-fixer check --diff`, puis `vendor/bin/php-cs-fixer fix` pour corriger |
| Analyser le code avec PHPStan | `php bin/console cache:warmup`, puis `vendor/bin/phpstan analyse --memory-limit=512M` |
| Valider le schéma contre PostgreSQL | `symfony console doctrine:schema:validate` |
| Lancer les tests | `symfony php bin/phpunit`, ou `docker compose exec app php bin/phpunit` |
| Vérifier le seuil de couverture | Les deux commandes de couverture [du README](../README.md#les-contrôles-de-qualité) |
| Auditer les dépendances PHP | `composer audit` |
| Vérifier l'API, ou les erreurs en prod | Les deux commandes `bash` ci-dessus, avec l'API démarrée dans Docker |

Un test d'API qui échoue avec `Osteel\OpenApi\Testing\Exceptions\ValidationException` veut dire que la réponse ne suit pas le contrat : le message dit quel champ diffère. Corrigez le code ou le contrat, selon celui qui a tort.

Un audit peut échouer sans changement de votre part : une faille vient d'être publiée.

## Ce qui viendra plus tard

Ce niveau vérifie le code, sans rien publier. La publication d'une image arrive au palier Junior++.
