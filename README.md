# Symfony Junior Nv5 : API de bibliothèque

Dixième niveau du parcours de formation Symfony, et cinquième du palier Junior. Le projet est une API REST de bibliothèque, sans aucune page HTML : on y gère des auteurs, des livres et des emprunts, en JSON. Lire le catalogue est public. Écrire, et lire les emprunts, demande un jeton.

Le but n'est pas la bibliothèque, mais **une API dont chaque réponse est prévue**, erreurs comprises. Chaque erreur a un code HTTP et un corps `application/problem+json` en français, identiques en développement, en test et en production. Le contrat [docs/openapi.yaml](docs/openapi.yaml) est écrit à la main, et les tests le vérifient : chaque réponse est comparée au contrat, et chaque erreur du contrat a son cas de test. L'API est écrite avec les outils de Symfony 8.2 : `#[MapRequestPayload]`, le Serializer, l'ObjectMapper et le rendu natif des erreurs. Pas d'API Platform : il arrive au niveau suivant, et ce niveau montre ce qu'il fera à votre place.

Ce dépôt se lit : le code d'un côté, la documentation de l'autre. Commencez par [le guide de formation](docs/formations/index.md).

## Prérequis

- Avoir suivi le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv4), ou connaître les routes, Doctrine, la validation, la sécurité et les tests de Symfony : ils ne sont pas réexpliqués ici.
- Docker avec Docker Compose. C'est tout ce qu'il faut pour la première façon de démarrer.
- `curl`, pour parler à l'API. `jq` rend ses réponses lisibles, et les scripts de contrôle en ont besoin.
- Pour la seconde façon : PHP 8.5.12 ou plus avec les extensions `intl` et `pdo_pgsql`, Composer et la [Symfony CLI](https://symfony.com/download). Docker reste nécessaire pour la base.

## Le jeton d'écriture

Les écritures (`POST`, `PUT`, `DELETE`) et la lecture des emprunts demandent l'en-tête `Authorization: Bearer <jeton>`. Le serveur compare ce jeton à la variable d'environnement `API_WRITE_TOKEN`.

**Aucun jeton n'est écrit dans le dépôt.** Dans [.env](.env), `API_WRITE_TOKEN` est vide, et un jeton vide refuse toute écriture. C'est à vous de choisir le jeton de développement, et de le donner au serveur au démarrage. N'importe quel texte convient ; pour en tirer un au hasard :

```bash
openssl rand -hex 32
```

Seuls les tests ont un jeton écrit dans le dépôt, `jeton-de-test`, dans [.env.test](.env.test) et [phpunit.dist.xml](phpunit.dist.xml). Il ne sert qu'à PHPUnit. Les raisons, et ce que ce jeton ne protège pas, sont dans [la fiche 7](docs/formations/07-jeton-d-ecriture.md).

## Démarrage avec Docker

Remplacez `mon-jeton-de-dev` par le jeton que vous avez choisi :

```bash
API_WRITE_TOKEN=mon-jeton-de-dev docker compose up -d --build --wait database app
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

1. Construire l'image, puis démarrer la base et l'API avec votre jeton. `--wait` attend qu'elles soient prêtes.
2. Créer les tables : les auteurs, les livres et les emprunts.
3. Charger les données de démonstration. **Cette commande vide d'abord les tables `author`, `book` et `loan`.**

Les commandes 2 et 3 demandent une confirmation : répondez `yes`.

L'API répond sur <http://localhost:8080/api/books>, et le contrat sur <http://localhost:8080/openapi.yaml>. Cette adresse n'est accessible que depuis votre machine. Des exemples `curl` pour chaque ressource sont dans [docs/api.md](docs/api.md).

**Le jeton n'est lu qu'à la création du conteneur.** Si vous relancez plus tard `docker compose up -d` sans `API_WRITE_TOKEN=…` devant, Docker Compose recrée le conteneur avec la valeur de `.env`, qui est vide : toutes les écritures sont alors refusées en 401. Repassez la variable à chaque `up`, ou exportez-la une fois pour toute la session du terminal :

```bash
export API_WRITE_TOKEN=mon-jeton-de-dev
docker compose up -d --wait
```

Les tests utilisent une base à part, `app_test`, à créer une fois :

```bash
docker compose exec app php bin/console doctrine:database:create --env=test
docker compose exec app php bin/console doctrine:migrations:migrate --env=test
docker compose exec app php bin/phpunit
```

Les tests utilisent toujours `jeton-de-test`, quel que soit le jeton du conteneur, même vide : [phpunit.dist.xml](phpunit.dist.xml) l'impose. Sans cela, la variable du conteneur passerait avant [.env.test](.env.test), car une vraie variable d'environnement passe avant les fichiers `.env`.

Pour tout arrêter :

```bash
docker compose down
```

Les données sont gardées. **`docker compose down -v` supprime aussi la base** : il faut alors reprendre les trois commandes du début. Si `composer.lock` a changé, voir [docker.md](docs/docker.md#après-un-changement-de-composerlock).

## Démarrage avec la Symfony CLI

Ici, PHP tourne sur votre machine. Docker ne sert qu'à la base. Si vous avez démarré l'API avec Docker, arrêtez-la d'abord avec `docker compose down` : les deux façons de démarrer utilisent la même base.

Le jeton se met dans un fichier `.env.local`, que Git ignore. La première commande ajoute la ligne à la fin du fichier, et le crée s'il n'existe pas :

```bash
echo 'API_WRITE_TOKEN=mon-jeton-de-dev' >> .env.local
composer install
docker compose up -d --wait database
symfony console doctrine:migrations:migrate
symfony console doctrine:fixtures:load
symfony serve -d
```

L'API répond sur <https://127.0.0.1:8000/api/books>. Cette adresse est en HTTPS : si `curl` refuse le certificat, suivez [la documentation de la Symfony CLI](https://symfony.com/doc/8.2/setup/symfony_cli.html) ou ajoutez `-k` à la commande.

Les tests :

```bash
symfony console doctrine:database:create --env=test --if-not-exists
symfony console doctrine:migrations:migrate --env=test
symfony php bin/phpunit
```

Et pour tout arrêter :

```bash
symfony server:stop
docker compose down
```

Écrivez toujours `symfony console` et `symfony php`, jamais `php bin/console` ni `php bin/phpunit` seuls, dès qu'une commande utilise la base. La Symfony CLI trouve le port que Docker a choisi. Sans elle, l'adresse vient de [.env](.env), dont le port est [volontairement inutilisé](docs/docker.md#le-port-inutilisé-de-env) : la commande échoue. Ne la « réparez » pas en écrivant `5432` : ce port appartient souvent à un autre projet.

## Les données de démonstration

`doctrine:fixtures:load` crée quatre auteurs, dix livres et trois emprunts, toujours les mêmes. Leurs dates viennent d'une horloge figée au 1er décembre 2026, 10 h UTC. Les données sont dans [AppFixtures](src/DataFixtures/AppFixtures.php).

| Auteur | Livres |
|---|---|
| Ursula Le Guin | Les Dépossédés, La Main gauche de la nuit, Le Langage de la nuit |
| Annie Ernaux | Les Années, La Place |
| Paul Claudel | Le Soulier de satin, Cinq grandes odes |
| Marjane Satrapi | Persepolis, Poulet aux prunes, Broderies |

| Emprunteur | Livre | Dates | Statut |
|---|---|---|---|
| Léa Martin | Les Dépossédés | Du 10 au 20 novembre | Rendu |
| Hugo Bernard | Les Années | Depuis le 1er novembre, dû le 22 | En retard |
| Camille Durand | Le Soulier de satin | Depuis le 1er décembre, dû le 22 | En cours, puis en retard |

Le statut est calculé à l'heure de la requête : l'emprunt de Camille Durand devient « en retard » après le 22 décembre 2026. « Le Soulier de satin » n'a qu'un exemplaire, déjà emprunté : un nouvel emprunt de ce livre est refusé en 409.

Les identifiants changent à chaque chargement : les fixtures vident les tables, mais PostgreSQL ne remet pas ses compteurs à zéro. Lisez-les dans les listes.

## Ce que fait l'API

| Ressource | Routes | Lecture | Écriture |
|---|---|---|---|
| Auteurs | `/api/authors`, `/api/authors/{id}` | Publique | Jeton |
| Livres | `/api/books`, `/api/books/{id}` | Publique, filtrable par genre, auteur et année | Jeton |
| Emprunts | `/api/loans`, `/api/loans/{id}`, `/api/loans/{id}/return` | **Jeton** : ce sont des données personnelles | Jeton |
| Contrat | `/openapi.yaml` | Publique | Aucune |

Le tableau complet, méthode par méthode, avec les codes d'erreur, est dans [docs/api.md](docs/api.md).

## Les contrôles de qualité

```bash
symfony php bin/phpunit
php bin/console cache:warmup
vendor/bin/phpstan analyse --memory-limit=512M
vendor/bin/php-cs-fixer check
```

Dans l'ordre : lancer les tests, mettre à jour le cache que PHPStan lit, chercher des erreurs dans le code sans l'exécuter, vérifier la mise en forme. PHPStan demande 512 Mo : la limite par défaut, 128 Mo, est dépassée. Les commandes écrites sans `symfony` n'utilisent pas la base.

La couverture demande l'extension `pcov`, présente dans l'image Docker :

```bash
docker compose exec app php bin/phpunit --coverage-clover var/coverage/clover.xml
docker compose exec app php tests/verifier-couverture.php var/coverage/clover.xml 90
```

Deux scripts contrôlent l'API démarrée avec Docker. Ils envoient le jeton que vous leur donnez, qui doit être celui du conteneur :

```bash
API_WRITE_TOKEN=mon-jeton-de-dev bash tests/verifier-postgresql.sh http://localhost:8080
API_WRITE_TOKEN=mon-jeton-de-dev bash tests/verifier-api.sh
```

Le premier crée un auteur, un livre et des emprunts, puis lance dix emprunts simultanés du dernier exemplaire d'un livre. Le second lance la même image **en production**, sur le port 8081, et vérifie que les erreurs y ont le même corps qu'en test. Ils effacent ce qu'ils ont créé. Voir [la CI](docs/ci-cd.md#les-deux-contrôles-de-lapi).

## Limites connues

Elles sont assumées à ce niveau.

**La sécurité :**

- **Un seul jeton d'écriture, sans utilisateur ni expiration.** Qui a le jeton a tous les droits, jusqu'à ce qu'on change `API_WRITE_TOKEN` et qu'on redémarre le serveur. Les jetons par utilisateur, avec une durée de vie, arrivent avec JWT au niveau suivant.
- **Un mauvais jeton fait échouer même une lecture publique** : `GET /api/books` avec un jeton faux répond 401. Voir [la fiche 7](docs/formations/07-jeton-d-ecriture.md#un-mauvais-jeton-sur-une-lecture).

**Les entrées :**

- **Une erreur de type masque les autres erreurs du même corps.** `"year": "deux mille"` est refusé avant que la validation ne tourne : un titre vide, dans le même corps, n'est signalé qu'à l'envoi suivant. Voir [la fiche 3](docs/formations/03-entrees-mappayload.md#une-erreur-de-type-arrête-tout).
- **L'ISBN est contrôlé avant l'auteur.** Un livre qui a à la fois un ISBN déjà pris et un auteur inconnu reçoit 409 (ISBN), et non 422 (auteur).
- **Les espaces autour d'un titre ou d'un nom sont gardés** : `"  Colette "` est enregistré tel quel. Un texte fait seulement d'espaces, lui, est refusé (`NotBlank(normalizer: 'trim')`).

**L'API :**

- **Pas de `PATCH`** : un `PUT` remplace la ressource entière. Voir [la fiche 1](docs/formations/01-rest-verbes-et-codes.md#pourquoi-pas-de-patch).
- **Pas de cache HTTP** (`ETag`, `Cache-Control`), **ni de CORS** : une page web d'une autre adresse ne peut pas appeler l'API.
- **Pas de réservation** : un livre sans exemplaire libre est simplement refusé en 409. Il faut réessayer plus tard.
- **Pagination par numéro de page** : si la table change entre la lecture de deux pages, les résultats se décalent, et un élément peut apparaître deux fois ou pas du tout. Avec le tri par identifiant de ce projet, une insertion va à la fin et ne décale rien, mais une suppression fait sauter un élément. Voir [la fiche 6](docs/formations/06-pagination-et-filtres.md#la-limite-de-la-pagination-par-numéro).
- **Le statut d'un emprunt est calculé à chaque requête**, à partir de l'horloge. Aucune tâche ne relance les retardataires.

**L'image Docker de ce dépôt sert uniquement au développement.** Elle ne doit être ni mise en ligne ni publiée : le mode debug est actif, l'API tourne avec l'utilisateur `root`, l'image contient les outils de développement, et `APP_SECRET` est une valeur publique. Le script `verifier-api.sh` la lance en production pour un contrôle de quelques secondes, sur votre machine seulement. Les raisons sont dans [docs/docker.md](docs/docker.md#une-image-de-développement-uniquement).

## Documentation

| Document | Contenu |
|---|---|
| [docs/formations/index.md](docs/formations/index.md) | L'ordre de lecture et le parcours d'un emprunt dans le code |
| [1. REST : verbes et codes](docs/formations/01-rest-verbes-et-codes.md) | Ressources, 201 et `Location`, 204, idempotence, le retour d'un emprunt |
| [2. Le Serializer et ses groupes](docs/formations/02-serializer-et-groupes.md) | `$this->json()`, groupes, dates en UTC, `LoanView` |
| [3. Les entrées et `#[MapRequestPayload]`](docs/formations/03-entrees-mappayload.md) | DTO, 400, 415 et 422, champ inconnu, `#[MapQueryString]` |
| [4. L'ObjectMapper](docs/formations/04-object-mapper.md) | Création, mise à jour, enums, relation, sous-objet |
| [5. Les erreurs en `problem+json`](docs/formations/05-erreurs-problem-json.md) | RFC 9457, le piège de la prod, le décorateur, le catalogue |
| [6. Pagination et filtres](docs/formations/06-pagination-et-filtres.md) | `Paginator`, `Link`, `X-Total-Count`, `skip_invalid_attributes` |
| [7. Le jeton d'écriture](docs/formations/07-jeton-d-ecriture.md) | Firewall sans état, `access_token`, 401, les emprunts protégés |
| [8. Le contrat OpenAPI](docs/formations/08-contrat-openapi.md) | Écrit à la main, vérifié par les tests, comparé à Nelmio et API Platform |
| [docs/api.md](docs/api.md) | Toutes les routes, un exemple par ressource, le contrat dans une visionneuse |
| [docs/base-de-donnees.md](docs/base-de-donnees.md) | Les auteurs, les livres et les emprunts, avec le schéma |
| [docs/arborescence.md](docs/arborescence.md) | Chaque dossier et fichier du projet |
| [docs/versions.md](docs/versions.md) | PHP, Symfony et chaque paquet |
| [docs/docker.md](docs/docker.md) | Les deux conteneurs, le jeton et le contrôle en production |
| [docs/ci-cd.md](docs/ci-cd.md) | Chaque étape de la CI |

## Navigation dans le parcours

- Niveau précédent : [symfony-junior-nv4](https://github.com/baptistedev-fullstack/symfony-junior-nv4).
- Niveau suivant : [symfony-junior-plus-plus-nv1](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv1) (à venir).

## Licence

MIT, voir [LICENSE](LICENSE).
