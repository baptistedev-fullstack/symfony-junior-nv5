# Guide de formation : Junior Nv5

Ce guide accompagne la lecture du code. Vous n'avez rien à écrire : ouvrez chaque fiche à côté des fichiers qu'elle cite et suivez les liens. Chaque fiche propose quelques essais à faire soi-même.

Ce niveau n'a pas de pages web : c'est une API. Ses clients sont des programmes, et vous la testerez avec `curl`.

## Ce que vous saurez expliquer à la fin

- Quel verbe et quel code HTTP conviennent à chaque action, et pourquoi le retour d'un emprunt est un `POST`.
- Comment le Serializer choisit les champs d'une réponse, et quand préférer un objet de sortie.
- Pourquoi un corps peut être refusé en 400, 415 ou 422, et pourquoi un champ inconnu est un piège.
- Ce que l'ObjectMapper copie, et pourquoi les créations passent quand même par le constructeur.
- Pourquoi une erreur peut avoir un autre corps en production, et comment le rendre identique partout.
- Comment paginer et filtrer une liste, et pourquoi un filtre mal écrit ne casse pas la page.
- Comment un jeton protège les écritures et les données personnelles, sans session ni cookie.
- Pourquoi un contrat OpenAPI doit être testé, et ce que ses tests vérifient.

## Ordre de lecture

Chaque fiche suit le même plan : ce que c'est, pourquoi ça existe, où le voir dans ce projet, comment lire ce code, à essayer, les commandes officielles utilisées, à retenir.

| Ordre | Fiche | Question à laquelle elle répond |
|---|---|---|
| 1 | [REST : verbes et codes](01-rest-verbes-et-codes.md) | Quel verbe pour quelle action, et quel code en retour ? |
| 2 | [Le Serializer et ses groupes](02-serializer-et-groupes.md) | Comment un objet devient-il du JSON, sans tout montrer ? |
| 3 | [Les entrées et `#[MapRequestPayload]`](03-entrees-mappayload.md) | Comment lire et refuser un corps JSON ? |
| 4 | [L'ObjectMapper](04-object-mapper.md) | Comment passer d'un DTO à une entité ? |
| 5 | [Les erreurs en `problem+json`](05-erreurs-problem-json.md) | Comment toutes les erreurs ont-elles la même forme ? |
| 6 | [Pagination et filtres](06-pagination-et-filtres.md) | Comment rendre une liste par pages ? |
| 7 | [Le jeton d'écriture](07-jeton-d-ecriture.md) | Qui a le droit d'écrire, et comment le prouve-t-il ? |
| 8 | [Le contrat OpenAPI](08-contrat-openapi.md) | Comment décrire l'API, et prouver que la description est juste ? |

Lisez les fiches **dans l'ordre** pour la première lecture : la 1 pose le vocabulaire, les fiches 2, 3 et 4 suivent une donnée de l'entrée à la sortie, et la 5 explique les erreurs que les fiches 3 et 4 produisent. Les fiches 6 et 7 peuvent se lire séparément. La 8 suppose les autres, car le contrat décrit tout.

Puis quatre documents de référence, à lire une fois et à rouvrir au besoin :

- [L'API](../api.md) : toutes les routes, un exemple `curl` par ressource, et le contrat dans une visionneuse.
- [La base de données](../base-de-donnees.md) : les auteurs, les livres, les emprunts, et le verrou d'un emprunt.
- [Docker](../docker.md) : FrankenPHP en mode worker, le jeton, et le contrôle en production.
- [CI/CD](../ci-cd.md) : ce que GitHub vérifie à chaque changement, et les deux scripts qui essaient le vrai serveur.

Deux autres servent de carte : [l'arborescence](../arborescence.md) et [les versions](../versions.md).

## Parcours du code conseillé

Suivez un emprunt, de la requête à la réponse :

```bash
curl -i -X POST http://localhost:8080/api/loans \
  -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' \
  -d '{"bookId": 28, "borrower": {"name": "Inès Moreau", "email": "ines@example.com"}}'
```

### Avant le contrôleur

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 1 | [src/Api/ApiFormatListener.php](../../src/Api/ApiFormatListener.php) | Le format `json` fixé sur la requête, avant le routeur : toute erreur sera du `problem+json` |
| 2 | [config/packages/security.yaml](../../config/packages/security.yaml) | Le pare-feu `api`, sans état, et son authentificateur `access_token` |
| 3 | [src/Security/StaticTokenHandler.php](../../src/Security/StaticTokenHandler.php) | Le jeton comparé avec `hash_equals()` ; s'il est faux, 401 |
| 4 | [config/packages/security.yaml](../../config/packages/security.yaml) | La règle `^/api/loans` : `ROLE_WRITER`, pour toutes les méthodes |

### Dans le contrôleur

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 5 | [src/Controller/LoanController.php](../../src/Controller/LoanController.php) | `create()` : `#[Route]` avec `methods: ['POST']` |
| 6 | [src/Api/MapJsonPayload.php](../../src/Api/MapJsonPayload.php) | Le corps lu en JSON seulement, champs inconnus refusés, 422 |
| 7 | [src/Dto/LoanInput.php](../../src/Dto/LoanInput.php) et [BorrowerInput.php](../../src/Dto/BorrowerInput.php) | Les types, les contraintes, et `#[Assert\Valid]` sur l'emprunteur |
| 8 | [src/Controller/LoanController.php](../../src/Controller/LoanController.php) | `$mapper->map($input->borrower)` : l'ObjectMapper crée le `Borrower` |
| 9 | [src/Api/BookFinder.php](../../src/Api/BookFinder.php) | Le livre trouvé, ou une 422 `Livre 28 introuvable.` |

### L'emprunt, sous verrou

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 10 | [src/Library/LoanService.php](../../src/Library/LoanService.php) | `borrow()` : `wrapInTransaction()` ouvre une transaction |
| 11 | [src/Repository/BookRepository.php](../../src/Repository/BookRepository.php) | `lockForWriting()` : la ligne du livre verrouillée (`SELECT … FOR UPDATE`) |
| 12 | [src/Repository/LoanRepository.php](../../src/Repository/LoanRepository.php) | `countOngoingFor()` : les emprunts en cours de ce livre |
| 13 | [src/Library/NoCopyAvailable.php](../../src/Library/NoCopyAvailable.php) | Plus d'exemplaire : l'exception, rendue en 409 par `#[WithHttpStatus]` |
| 14 | [src/Entity/Loan.php](../../src/Entity/Loan.php) | `new Loan($book, $borrower, new DatePoint())` : l'heure de l'horloge, l'échéance à 21 jours |
| 15 | [src/Library/LoanService.php](../../src/Library/LoanService.php) | `persist()`, puis `wrapInTransaction()` fait le `flush()` et valide : le verrou est libéré |

### La réponse

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 16 | [src/Dto/LoanView.php](../../src/Dto/LoanView.php) | `from()` : le statut calculé avec l'heure, le livre et l'emprunteur résumés |
| 17 | [src/Controller/LoanController.php](../../src/Controller/LoanController.php) | `$this->json(…, 201, ['Location' => …])` |

Si une étape échoue, l'exception remonte jusqu'à Symfony, qui demande le corps de l'erreur à [ProblemNormalizer](../../src/Api/ProblemNormalizer.php) : 400, 415 ou 422 aux étapes 6 à 9, 409 à l'étape 13. Seul le 401 des étapes 3 et 4 est construit à part, par [ProblemAuthenticationResponder](../../src/Security/ProblemAuthenticationResponder.php).

Ce parcours est rejoué par [LoanControllerTest](../../tests/Controller/LoanControllerTest.php), sa concurrence par [LoanServiceTest](../../tests/Library/LoanServiceTest.php), puis sur le vrai serveur par [verifier-postgresql.sh](../../tests/verifier-postgresql.sh) et [verifier-api.sh](../../tests/verifier-api.sh).

## Déjà vu aux niveaux précédents

Ces sujets ne sont pas réexpliqués ici. Rouvrez la fiche correspondante si un point vous échappe.

| Sujet | Fiche | Ce qui sert dans ce niveau |
|---|---|---|
| HTTP et la requête | [Nv1 : 01-http-et-requete.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/01-http-et-requete.md) | Les méthodes, les en-têtes et les codes |
| Composer et Flex | [Nv1 : 02-composer-et-flex.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md) | Les recettes du Serializer et de la sécurité |
| Le routage | [Nv1 : 03-routage.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/03-routage.md) | `#[Route]`, `methods:` et les exigences sur `{id}` |
| Les contrôleurs | [Nv1 : 04-controleurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/04-controleurs.md) | `AbstractController`, `json()` et `generateUrl()` |
| Configuration et environnements | [Nv1 : 06-configuration-et-environnements.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/06-configuration-et-environnements.md) | `.env`, `.env.local`, `.env.test`, et `API_WRITE_TOKEN` |
| Les tests fonctionnels | [Nv1 : 07-tests.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/07-tests.md) | `WebTestCase` et le client de test |
| Les services et l'injection | [Nv2 : 02-injection-de-dependances.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/02-injection-de-dependances.md) | `LoanService`, `BookFinder` et les transformateurs |
| Exceptions et erreurs | [Nv2 : 06-exceptions-et-erreurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/06-exceptions-et-erreurs.md) | `NoCopyAvailable` et les `HttpException` |
| L'ORM et les entités | [Nv3 : 01-orm-et-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/01-orm-et-entites.md) | Les attributs `#[ORM\...]` de `Author`, `Book` et `Loan` |
| Les migrations | [Nv3 : 03-migrations.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/03-migrations.md) | La création des trois tables |
| L'EntityManager et le dépôt | [Nv3 : 04-entity-manager-et-repository.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/04-entity-manager-et-repository.md) | `persist()`, `flush()` et les requêtes des dépôts |
| La validation | [Nv4 : 04-validation.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/04-validation.md) | Les contraintes des DTO, et `#[Assert\Callback]` |
| Les verrous | [Nv4 : 07-concurrence-et-donnees-personnelles.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/07-concurrence-et-donnees-personnelles.md) | Le verrou d'un emprunt, et les données personnelles des emprunteurs |
| Les relations entre entités | [Nv5 : 01-relations-entre-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/01-relations-entre-entites.md) | Un livre a un auteur, un emprunt a un livre |
| Les fixtures | [Nv5 : 02-fixtures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/02-fixtures.md) | Les auteurs, livres et emprunts de démonstration |
| Les dates et l'horloge | [Nv5 : 06-recherche-slug-et-dates.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/06-recherche-slug-et-dates.md) | UTC en base, `DatePoint` et `mockTime()` |
| Les pages d'erreur | [Nv5 : 07-pages-derreur.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/07-pages-derreur.md) | Le rendu d'erreur de Symfony, ici en JSON |
| Authentification | [Junior Nv1 : 01-authentification-et-autorisation.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/01-authentification-et-autorisation.md) | Pare-feu, fournisseur d'utilisateurs, `access_control` et rôles |
| Les tests sur PostgreSQL | [Junior Nv1 : 08-tests-sur-postgresql.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/08-tests-sur-postgresql.md) | La base `app_test`, et la transaction annulée après chaque test |
| Analyse statique et couverture | [Junior Nv1 : 09-analyse-statique-et-couverture.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/09-analyse-statique-et-couverture.md) | PHPStan, PHP-CS-Fixer et le seuil de couverture |
| Les créneaux et la concurrence | [Junior Nv3 : 03-creneaux-et-concurrence.md](https://github.com/baptistedev-fullstack/symfony-junior-nv3/blob/main/docs/formations/03-creneaux-et-concurrence.md) | Deux requêtes pour la même ressource, et le verrou pessimiste |
| Les fuseaux horaires | [Junior Nv3 : 04-fuseaux-horaires.md](https://github.com/baptistedev-fullstack/symfony-junior-nv3/blob/main/docs/formations/04-fuseaux-horaires.md) | Pourquoi l'API rend ses dates en UTC |
| Les commandes de la console | [Junior Nv4 : 06-commandes-console.md](https://github.com/baptistedev-fullstack/symfony-junior-nv4/blob/main/docs/formations/06-commandes-console.md) | Les commandes `symfony console` des essais |

## Pour essayer

Voir l'API tourner aide à lire le code. Démarrez-la comme l'explique [le README](../../README.md#démarrage-avec-docker), avec un jeton, puis suivez la partie « À essayer » de chaque fiche.

Trois conseils :

- Gardez votre jeton dans une variable du terminal, pour les exemples : `JETON=mon-jeton-de-dev`. Les fiches écrivent `-H "Authorization: Bearer $JETON"`.
- Les identifiants changent à chaque chargement des fixtures. Prenez-les dans une liste : `curl -s http://localhost:8080/api/books | jq '.items[] | {id, title}'`.
- Pour retrouver les données de départ, rechargez les fixtures. **Elles vident les trois tables.**

  ```bash
  docker compose exec app php bin/console doctrine:fixtures:load
  ```

Après un essai qui modifie un fichier du projet, `git status` et `git diff` montrent ce qu'il reste à remettre en place.

Quand vous avez fini, arrêtez tout. `down -v` supprime aussi la base :

```bash
docker compose down -v
```
