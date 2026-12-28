# Docker

## L'essentiel

**Docker** fait tourner une application dans un **conteneur**, un environnement isolé qui contient tout ce qu'il lui faut. Ce projet en lance deux, et un troisième le temps d'un contrôle :

| Conteneur | Rôle | Adresse sur votre machine |
|---|---|---|
| `app` | L'API : PHP et le serveur web FrankenPHP, en développement | <http://localhost:8080> |
| `database` | PostgreSQL : les auteurs, les livres et les emprunts | Un port choisi par Docker |
| `…-app-1-prod` | La même image, en production, lancée et supprimée par [verifier-api.sh](../tests/verifier-api.sh) | <http://localhost:8081>, pendant le contrôle |

| Terme | Sens |
|---|---|
| Image | Un modèle figé, construit à partir d'un `Dockerfile` ou téléchargé |
| Conteneur | Une image en cours d'exécution |
| Service | Un conteneur décrit dans `compose.yaml`, avec son nom |
| Montage | Un dossier de votre machine rendu visible dans le conteneur |
| Volume nommé | Un espace de stockage qui a un nom et survit au conteneur, comme `database_data` |
| Volume anonyme | Le même, sans nom, comme `/app/vendor` |

## Ce qui a changé depuis Junior-Nv4

| Fichier | Changement | Pourquoi |
|---|---|---|
| [Dockerfile](../Dockerfile) | Plus de `gd`, `exif` ni `pcntl`, plus de `uploads.ini` | Ce niveau ne reçoit aucun fichier et n'a pas de Scheduler |
| [compose.yaml](../compose.yaml) | Plus de service `scheduler` ni de volume `storage` | Rien à planifier, rien à stocker hors de la base |
| [compose.yaml](../compose.yaml) | La variable `API_WRITE_TOKEN` du service `app` | Le jeton d'écriture, voir [plus bas](#le-jeton-décriture) |
| [.dockerignore](../.dockerignore) | `docs/` entre dans l'image | L'API sert le contrat `docs/openapi.yaml`, et le conteneur de production n'a pas de montage |
| [php.ini](https://github.com/baptistedev-fullstack/symfony-junior-nv4/blob/main/php.ini) | Supprimé | Il fixait les limites d'envoi de fichiers |

Le reste est expliqué dans [le document du niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv4/blob/main/docs/docker.md).

## L'ordre de démarrage

```bash
API_WRITE_TOKEN=mon-jeton-de-dev docker compose up -d --build --wait database app
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

`fixtures:load` **vide les tables `author`, `book` et `loan`** avant de les remplir. Les fois suivantes, les tables existent. Une seule commande suffit, avec le jeton :

```bash
API_WRITE_TOKEN=mon-jeton-de-dev docker compose up -d --wait
```

Après un `docker compose down -v`, la base est perdue : reprenez les trois commandes.

## Usage

```bash
docker compose ps
docker compose logs app
docker compose exec app printenv API_WRITE_TOKEN
docker compose exec database psql -U app -d app
docker compose down
docker compose down -v
```

Dans l'ordre : voir les conteneurs, lire le journal de l'API, afficher le jeton du conteneur, ouvrir `psql` dans la base, tout arrêter, tout arrêter en supprimant aussi le volume, **base de données comprise**.

## Le jeton d'écriture

```yaml
    environment:
      API_WRITE_TOKEN: ${API_WRITE_TOKEN:-}
```

`${API_WRITE_TOKEN:-}` se lit : la valeur de `API_WRITE_TOKEN` dans le terminal qui lance `docker compose`, sinon une valeur vide. Docker Compose lit aussi le fichier [.env](../.env) du projet pour remplir ces `${…}`, et `.env` laisse le jeton vide : sans variable dans le terminal, le jeton est vide, et toute écriture est refusée. **Aucun jeton n'est écrit dans le dépôt.**

Trois conséquences :

- **Le jeton est fixé à la création du conteneur.** Changer la variable du terminal ne change rien au conteneur qui tourne. Mais un `docker compose up` lancé avec une autre valeur, ou sans valeur, **recrée** le conteneur avec cette nouvelle valeur. Pour savoir lequel est actif : `docker compose exec app printenv API_WRITE_TOKEN`.
- **Un `.env.local` ne sert à rien dans Docker.** Le dossier du projet est monté dans `/app`, donc un éventuel `.env.local` y est visible. Mais une vraie variable d'environnement passe toujours avant les fichiers `.env` : celle de `compose.yaml`, même vide, l'emporte. `.env.local` sert à la Symfony CLI, voir [le README](../README.md#démarrage-avec-la-symfony-cli).
- **Les tests dans le conteneur gardent `jeton-de-test`.** La variable du conteneur existe toujours, vide ou non, et passerait avant [.env.test](../.env.test) : une vraie variable d'environnement passe avant les fichiers `.env`. [phpunit.dist.xml](../phpunit.dist.xml) impose donc le jeton des tests avec `force="true"`, dans `<env>` pour l'application et dans `<server>` pour les tests qui l'envoient. Les tests passent dans un conteneur démarré sans jeton comme avec un jeton.

## L'image

```dockerfile
FROM dunglas/frankenphp:1.14.3-php8.5.14-trixie
RUN install-php-extensions @composer intl zip pdo_pgsql pcov
ENV SERVER_NAME=:80
```

- **FrankenPHP** est à la fois le serveur web (Caddy) et PHP. Il sert l'API sur le port 80 du conteneur, publié sur le port 8080 de votre machine.
- **`intl`** traduit les messages de validation, **`pdo_pgsql`** parle à PostgreSQL, **`pcov`** mesure la couverture des tests. `zip` sert à Composer.
- **`SERVER_NAME=:80`** : HTTP simple, pour n'importe quel nom de domaine. Sans lui, FrankenPHP tenterait de servir `localhost` en HTTPS.

Le service `app` tourne en développement : `APP_ENV=dev` vient de [.env](../.env). FrankenPHP y lance PHP en mode classique : chaque requête démarre Symfony depuis le début.

## Le contrôle en production

[verifier-api.sh](../tests/verifier-api.sh) lance **la même image** une seconde fois, dans un conteneur jetable, avec d'autres variables :

| Variable | Valeur | Pourquoi |
|---|---|---|
| `APP_ENV` et `APP_DEBUG` | `prod` et `0` | Le corps des erreurs dépend de `kernel.debug` : c'est la différence à vérifier, voir [la fiche 5](formations/05-erreurs-problem-json.md#le-piège--le-corps-change-en-production) |
| `APP_SECRET` | 32 caractères tirés au hasard | Pas la valeur publique de `.env.dev` |
| `DATABASE_URL` | Celle du service `app` | La même base, lue sur le conteneur `app` avec `docker inspect` |
| `API_WRITE_TOKEN` | Le jeton donné au script | Le script s'en sert pour écrire |
| `FRANKENPHP_CONFIG` | `worker ./public/index.php 1` | **Le mode worker**, avec un seul worker |
| `CADDY_GLOBAL_OPTIONS` | `metrics` | Les compteurs de FrankenPHP, lus par le script |

Le conteneur n'a **aucun montage** : c'est le code copié dans l'image qui tourne, et non votre dossier. Il est publié sur `127.0.0.1:8081`, branché sur le réseau du projet, et supprimé à la fin du script, même après un échec.

### Le mode worker

En **mode worker**, FrankenPHP démarre Symfony une fois, puis lui donne les requêtes l'une après l'autre, sans le redémarrer. C'est plus rapide, mais un objet abîmé par une requête resterait abîmé pour la suivante.

C'est le risque après un 409 : `LoanService` lève son exception dans `wrapInTransaction()`, et Doctrine **ferme l'EntityManager** quand une exception sort d'une transaction. En mode classique, la requête suivante repart de zéro. En mode worker, elle trouverait un EntityManager fermé, et échouerait en 500. Elle ne le trouve pas : entre deux requêtes, Symfony remet à zéro les services qui le demandent, et DoctrineBundle en fait partie. Il remplace l'EntityManager fermé par un neuf.

Le script le vérifie : 409, puis retour 200, puis nouvel emprunt 201, **dans le même worker**. Pour être sûr que c'est le même, il lit trois choses avant et après ces requêtes :

- **`frankenphp_worker_restarts`**, les redémarrages voulus du worker. FrankenPHP ne crée ce compteur qu'au premier redémarrage : le script en provoque un, avant la preuve, par l'interface d'administration (`POST /frankenphp/workers/restart`). Le compteur existe alors, et s'il manque, le script échoue : un nom changé dans une autre version de FrankenPHP ne passera pas inaperçu.
- **`frankenphp_worker_crashes`**, les morts imprévues. Ce compteur n'existe qu'après la première mort : « absente » avant et après veut dire qu'aucune n'a eu lieu.
- **Le journal de FrankenPHP** : une mort du worker y écrit un avertissement (« unexpected termination, restarting »). Le nombre d'avertissements ne doit pas bouger.

Le contrôle a été essayé dans les deux sens. Avec `FRANKENPHP_LOOP_MAX=2`, qui redémarre le worker toutes les deux requêtes, ou avec un redémarrage glissé entre le 409 et le 201, il échoue.

## Le montage du projet et les volumes anonymes

```yaml
    volumes:
      - .:/app
      - /app/vendor
      - /app/var
      - caddy_data:/data
      - caddy_config:/config
```

La première ligne rend votre dossier visible dans le conteneur `app` : pas besoin de reconstruire l'image après un changement de code. Elle rend aussi lisibles, dans ce conteneur de développement, vos fichiers locaux, `.env.local` compris ; ils ne sont pas dans l'image, car [.dockerignore](../.dockerignore) les exclut.

Ce montage **masque** ce que l'image avait dans `/app`. La deuxième ligne garde le `vendor/` de l'image, installé pour Linux, et la troisième donne au conteneur son propre `var/` (le cache). Les deux dernières gardent les données de Caddy, le serveur web de FrankenPHP.

### Après un changement de `composer.lock`

Un volume anonyme se remplit **une seule fois**, à sa création. Si `composer.lock` change, le conteneur garde les anciens paquets, même après une reconstruction de l'image, et sans aucun message. `-V` recrée ces volumes :

```bash
API_WRITE_TOKEN=mon-jeton-de-dev docker compose up -d --build --wait -V
```

La base n'est pas touchée : `database_data` est un volume **nommé**.

## Le port inutilisé de `.env`

[.env](../.env) contient une adresse qui ne mène nulle part :

```dotenv
DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:65432/app?serverVersion=16&charset=utf8"
```

Le port habituel, `5432`, appartient souvent à **un autre projet** de la même machine. Une commande lancée par habitude pourrait vider sa base. Avec ce port, elle échoue :

```text
connection to server at "127.0.0.1", port 65432 failed: Connection refused
```

Les usages normaux ne lisent pas cette adresse :

| Usage | D'où vient l'adresse |
|---|---|
| L'API et les commandes dans le conteneur `app` | [compose.yaml](../compose.yaml), avec `database:5432` |
| Le conteneur de production de `verifier-api.sh` | Celle du conteneur `app`, recopiée par le script |
| `symfony console` et `symfony php` sur votre machine | La Symfony CLI, qui demande à Docker le port publié |
| La CI | [ci.yml](../.github/workflows/ci.yml) pour le job `quality`, `compose.yaml` pour le job `docker` |

Le port publié sur votre machine est choisi par Docker, et [compose.override.yaml](../compose.override.yaml) le limite à `127.0.0.1` :

```bash
docker compose port database 5432
```

**Il change quand le conteneur redémarre.**

## Une image de développement uniquement

**Cette image ne doit jamais être mise en ligne ni publiée.** Le [Dockerfile](../Dockerfile) le rappelle dans ses premières lignes. Les raisons, une par une :

- **`APP_SECRET` est public.** Il est écrit dans [.env.dev](../.env.dev), donc sur GitHub. Le contrôle en production en tire un au hasard, mais l'image contient toujours `.env.dev`.
- **Le mode debug est actif** dans le service `app` : `APP_ENV=dev` vient de [.env](../.env).
- **L'image contient les dépendances de développement** : PHPUnit, PHPStan, MakerBundle et les fixtures, qui peuvent vider la base.
- **Le mot de passe de la base est public** : `!ChangeMe!` est la valeur de la recette Symfony, connue de tous.
- **L'API tourne avec l'utilisateur `root`**, qui a tous les droits. Vérifiez-le avec `docker compose exec app whoami`.
- **L'API répond en HTTP simple**, sans chiffrement : le jeton circule en clair.

Ce qui protège tout cela, c'est que personne d'autre ne peut la joindre. Chaque port est publié sur `127.0.0.1` seulement, votre propre machine :

```yaml
    ports:
      - "127.0.0.1:8080:80"
```

Le contrôle en production de `verifier-api.sh` ne fait pas de cette image une image de production : il vérifie seulement le corps des erreurs quand `kernel.debug` est faux. L'image de production vient au palier Junior++.

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). Cela ne suffit pas : votre navigateur est aussi sur votre machine, et il ouvre des pages venues d'ailleurs.

Une page piégée, sur `pirate.example`, peut changer l'adresse de son propre nom pour `127.0.0.1`. Le navigateur croit rester sur `pirate.example`, mais il parle maintenant à votre site, et la page peut lire ses réponses. Cette attaque s'appelle le **DNS rebinding**.

La défense est simple. Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. Le fichier [.env](../.env) donne la liste des noms acceptés, et Symfony répond par une erreur 400 à tous les autres :

```dotenv
SYMFONY_TRUSTED_HOSTS='^localhost$,^127\.0\.0\.1$'
```

Chaque nom est une expression régulière : `^` marque le début, `$` la fin, et `\.` un vrai point. Sans `^` ni `$`, `localhost.pirate.example` serait accepté. [TrustedHostsTest](../tests/TrustedHostsTest.php) l'essaie.

Pour voir la différence, quand le site tourne :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/api/authors
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/api/authors
```

La seconde commande affiche 400. Pour servir le site sous un autre nom, ajoutez ce nom à la variable.

## Pannes fréquentes

| Symptôme | Cause probable | Solution |
|---|---|---|
| `port is already allocated` | Le port 8080 (ou 8081 pour `verifier-api.sh`) est déjà pris | Arrêter l'autre programme |
| Toutes les écritures répondent 401 `Jeton d'accès invalide.` | Le conteneur a été recréé sans jeton, ou avec un autre | `docker compose exec app printenv API_WRITE_TOKEN`, puis `API_WRITE_TOKEN=… docker compose up -d` |
| `verifier-api.sh` : « le service app ne tourne pas » | Le script lance l'image du service `app` | `docker compose up -d --wait` d'abord |
| `database "app_test" does not exist` pendant les tests | La base de test n'est pas créée | Les deux commandes de [base-de-donnees.md](base-de-donnees.md#deux-bases-dans-le-même-postgresql) |
| `Connection refused` sur le port 65432 | `php bin/console` lancé sur votre machine | `symfony console`, ou la commande dans le conteneur |
| Une classe introuvable après une mise à jour | Un volume anonyme périmé | `docker compose up -d --build --wait -V`, avec le jeton |
