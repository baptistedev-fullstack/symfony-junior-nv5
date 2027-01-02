# L'API

Toutes les routes de l'API, un exemple `curl` par ressource, et la façon de lire le contrat. Le contrat complet, avec chaque champ et chaque erreur, est [openapi.yaml](openapi.yaml) : ce document en est le résumé. [DocsConsistencyTest](../tests/Docs/DocsConsistencyTest.php) vérifie que le tableau ci-dessous et le contrat listent les mêmes routes.

## Les routes

« Jeton » veut dire : la requête doit porter `Authorization: Bearer <jeton>`, le jeton étant la valeur de `API_WRITE_TOKEN` côté serveur ([le README](../README.md#le-jeton-décriture)).

| Méthode | Chemin | Jeton | Succès | Erreurs documentées |
|---|---|---|---|---|
| `GET` | `/openapi.yaml` | Non | 200, le contrat en `application/yaml` | Aucune |
| `GET` | `/api/authors` | Non | 200, une page d'auteurs | 400, 401 |
| `POST` | `/api/authors` | Oui | 201, l'auteur, avec `Location` | 400, 401, 415, 422 |
| `GET` | `/api/authors/{id}` | Non | 200, l'auteur et le résumé de ses livres | 401, 404 |
| `PUT` | `/api/authors/{id}` | Oui | 200, l'auteur remplacé | 400, 401, 404, 415, 422 |
| `DELETE` | `/api/authors/{id}` | Oui | 204, sans corps | 401, 404, 409 |
| `GET` | `/api/books` | Non | 200, une page de livres, filtrable | 400, 401 |
| `POST` | `/api/books` | Oui | 201, le livre, avec `Location` | 400, 401, 409, 415, 422 |
| `GET` | `/api/books/{id}` | Non | 200, le livre et le résumé de son auteur | 401, 404 |
| `PUT` | `/api/books/{id}` | Oui | 200, le livre remplacé | 400, 401, 404, 409, 415, 422 |
| `DELETE` | `/api/books/{id}` | Oui | 204, sans corps | 401, 404, 409 |
| `GET` | `/api/loans` | Oui | 200, une page d'emprunts, filtrable par statut | 400, 401 |
| `POST` | `/api/loans` | Oui | 201, l'emprunt, pour 21 jours, avec `Location` | 400, 401, 409, 415, 422 |
| `GET` | `/api/loans/{id}` | Oui | 200, l'emprunt | 401, 404 |
| `POST` | `/api/loans/{id}/return` | Oui | 200, l'emprunt rendu | 401, 404, 409 |

Trois remarques sur la colonne « Jeton » :

- **Les emprunts exigent le jeton, même en lecture.** Un emprunt contient le nom et l'email d'une personne : ce sont des données personnelles, que le RGPD demande de protéger. Les auteurs et les livres sont un catalogue public. C'est un choix délibéré, expliqué dans [la fiche 7](formations/07-jeton-d-ecriture.md#les-emprunts-se-lisent-avec-le-jeton).
- **Le 401 d'une route publique** vient d'un mauvais jeton : dès que l'en-tête `Authorization` est présent, il est contrôlé, même sur une lecture. Sans en-tête, la lecture passe.
- **Il n'y a pas de 403** : un jeton valide donne tous les droits. Le titre `Accès refusé` est prévu dans [ProblemNormalizer](../src/Api/ProblemNormalizer.php), mais aucune route ne le produit.

Toute erreur est un document `application/problem+json`, voir [la fiche 5](formations/05-erreurs-problem-json.md). Une route inconnue sous `/api` donne 404, une méthode non prévue (`PATCH`, par exemple) donne 405 avec l'en-tête `Allow` : ces deux cas valent pour toutes les routes, et le contrat ne les répète pas.

### Les paramètres des listes

| Paramètre | Listes | Valeurs | Valeur inutilisable (`abc`, genre inconnu) | Valeur hors bornes |
|---|---|---|---|---|
| `page` | Toutes | 1 à 1 000 000, 1 par défaut | Auteurs : 400. Livres et emprunts : ignorée | 400 |
| `limit` | Toutes | 1 à 50, 20 par défaut | Auteurs : 400. Livres et emprunts : ignorée | 400 |
| `genre` | Livres | `novel`, `essay`, `poetry`, `theatre`, `comic` | Ignorée | Sans objet |
| `authorId` | Livres | Un identifiant d'auteur | Ignorée | 400 au-delà de 2 147 483 647 |
| `year` | Livres | Une année | Ignorée | 400 au-delà de 2 147 483 647 |
| `status` | Emprunts | `ongoing`, `overdue`, `returned` | Ignorée | Sans objet |

« Ignorée » veut dire : la liste est rendue comme si le paramètre n'était pas là. Un nombre au-delà de 9 223 372 036 854 775 807, le plus grand entier de PHP, compte comme une valeur qui n'est pas un nombre. `?page=abc` est donc refusé sur les auteurs, mais ignoré sur les livres et les emprunts : seules ces deux listes lisent leurs filtres avec `skip_invalid_attributes`. Les raisons sont dans [la fiche 6](formations/06-pagination-et-filtres.md#page-invalide--400-sur-les-auteurs-ignorée-sur-les-livres).

Le contrat décrit `genre` et `status` par leur liste de valeurs, comme un client doit les envoyer. Le serveur est plus tolérant que le contrat : il ignore une autre valeur au lieu de la refuser. Les descriptions du contrat le disent.

### Les identifiants

`{id}` est un entier écrit sans zéro en tête. `/api/books/012` donne 404, comme un livre inconnu : seule la forme canonique `/api/books/12` désigne le livre 12. Un identifiant au-delà de 2 147 483 647, la plus grande valeur d'une colonne `integer` de PostgreSQL, donne aussi 404. Dans un corps, un `authorId` ou un `bookId` trop grand donne 422 (`Auteur 2147483648 introuvable.`). Aucun de ces cas ne donne une erreur 500 : voir [OutOfRangeIntegerTest](../tests/Api/OutOfRangeIntegerTest.php).

## Un exemple par ressource

Les exemples supposent l'API démarrée avec Docker, sur <http://localhost:8080>, et les données de démonstration chargées. Pour les écritures, mettez votre jeton dans une variable du terminal :

```bash
export JETON='le-jeton-passé-à-docker-compose'
```

Les identifiants changent à chaque chargement des fixtures : lisez-les dans la liste avant de les utiliser. Les réponses sont en JSON compact, avec les accents échappés : `\u00e9` pour `é`. `jq` les rend lisibles : ajoutez `| jq` à la fin d'une commande. Dans les sorties ci-dessous, les accents sont écrits en clair pour la lecture.

### Les auteurs

```bash
curl -i 'http://localhost:8080/api/authors?limit=2'
```

```text
HTTP/1.1 200 OK
Content-Type: application/json
Link: <http://localhost:8080/api/authors?page=1&limit=2>; rel="first", <http://localhost:8080/api/authors?page=2&limit=2>; rel="next", <http://localhost:8080/api/authors?page=2&limit=2>; rel="last"
X-Total-Count: 4

{"items":[{"id":13,"createdAt":"2026-12-01T10:00:00+00:00","name":"Ursula Le Guin","birthYear":1929},{"id":14,"createdAt":"2026-12-01T10:00:00+00:00","name":"Annie Ernaux","birthYear":1940}],"page":1,"limit":2,"total":4}
```

Créer un auteur :

```bash
curl -i -X POST http://localhost:8080/api/authors \
  -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' \
  -d '{"name":"Colette","birthYear":1873}'
```

```text
HTTP/1.1 201 Created
Location: /api/authors/17

{"id":17,"createdAt":"2026-12-21T13:12:50+00:00","name":"Colette","birthYear":1873}
```

### Les livres

```bash
curl 'http://localhost:8080/api/books?genre=comic&limit=2'
```

```json
{"items":[{"id":28,"createdAt":"2026-12-01T10:00:00+00:00","title":"Persepolis","isbn":"9782844140005","year":2000,"genre":"comic","copies":2,"author":{"id":16,"name":"Marjane Satrapi"}},{"id":29,"createdAt":"2026-12-01T10:00:00+00:00","title":"Poulet aux prunes","isbn":"9782844140012","year":2004,"genre":"comic","copies":1,"author":{"id":16,"name":"Marjane Satrapi"}}],"page":1,"limit":2,"total":3}
```

Le filtre `genre=comic` est repris dans chaque lien de l'en-tête `Link`. Créer un livre demande un ISBN-13 sans tiret, avec une clé de contrôle juste :

```bash
curl -i -X POST http://localhost:8080/api/books \
  -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' \
  -d '{"title":"Le Blé en herbe","isbn":"9780000000019","year":1923,"genre":"novel","copies":2,"authorId":17}'
```

### Les emprunts

Toutes les routes des emprunts demandent le jeton. Emprunter un livre :

```bash
curl -i -X POST http://localhost:8080/api/loans \
  -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' \
  -d '{"bookId":28,"borrower":{"name":"Inès Moreau","email":"ines@example.com"}}'
```

```text
HTTP/1.1 201 Created
Location: /api/loans/20

{"id":20,"book":{"id":28,"title":"Persepolis"},"borrower":{"name":"Inès Moreau","email":"ines@example.com"},"borrowedAt":"2026-12-21T13:12:50+00:00","dueAt":"2027-01-11T13:12:50+00:00","returnedAt":null,"status":"ongoing"}
```

Le rendre, puis lister les emprunts en retard :

```bash
curl -X POST http://localhost:8080/api/loans/20/return -H "Authorization: Bearer $JETON"
curl 'http://localhost:8080/api/loans?status=overdue' -H "Authorization: Bearer $JETON"
```

Le retour est un `POST` sans corps sur `/return` : [la fiche 1](formations/01-rest-verbes-et-codes.md#le-retour-dun-emprunt--un-post-sur-une-action) explique pourquoi.

### Une erreur

Sans le jeton, la lecture des emprunts est refusée :

```bash
curl -i http://localhost:8080/api/loans
```

```text
HTTP/1.1 401 Unauthorized
Content-Type: application/problem+json
Www-Authenticate: Bearer

{"type":"about:blank","title":"Authentification requise","status":401,"detail":"Jeton d'accès requis."}
```

## Lire le contrat dans une visionneuse

[openapi.yaml](openapi.yaml) est un fichier texte au format OpenAPI 3.1. Il se lit tel quel, mais une visionneuse le présente par ressource, avec des exemples. Le contrat est aussi servi par l'API : <http://localhost:8080/openapi.yaml>.

Trois façons de l'ouvrir :

1. **Dans votre éditeur**, avec une extension OpenAPI. Dans VS Code, par exemple, « OpenAPI (Swagger) Editor » affiche un aperçu du fichier.
2. **Avec Swagger UI, dans Docker**, sans rien installer :

   ```bash
   docker run --rm -p 127.0.0.1:8090:8080 -e SWAGGER_JSON=/contrat/openapi.yaml -v "$PWD/docs:/contrat:ro" swaggerapi/swagger-ui
   ```

   Puis ouvrez <http://localhost:8090>. `Ctrl+C` arrête la visionneuse. Le dossier `docs/` est monté en lecture seule. L'image est [swaggerapi/swagger-ui](https://hub.docker.com/r/swaggerapi/swagger-ui).
3. **Dans [Swagger Editor](https://editor.swagger.io/)**, en ligne : collez le contenu du fichier. Le contrat est public, il n'y a rien à cacher, mais n'y collez jamais un jeton.

Le bouton « Try it out » des visionneuses envoie la requête depuis le navigateur, vers une adresse du champ `servers` du contrat : `http://localhost:8080` (Docker) ou `https://127.0.0.1:8000` (Symfony CLI), les deux adresses du README. La visionneuse n'est pas à la même adresse que l'API, et l'API ne gère pas CORS : le navigateur bloque la réponse. Pour essayer une route, utilisez `curl`. C'est l'une des [limites](../README.md#limites-connues) du niveau.

Pourquoi ce contrat est écrit à la main, et comment les tests le vérifient : [la fiche 8](formations/08-contrat-openapi.md).
