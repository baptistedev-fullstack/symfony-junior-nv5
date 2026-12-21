# 1. REST : verbes et codes

## Ce que c'est

**REST** est une façon d'organiser une API web autour de **ressources** : un auteur, un livre, un emprunt. Chaque ressource a une adresse (`/api/books/12`), et le **verbe** HTTP dit ce qu'on veut en faire. Le **code** de la réponse dit ce qui s'est passé.

| Verbe | Sur une collection (`/api/books`) | Sur un élément (`/api/books/12`) |
|---|---|---|
| `GET` | Lire une page de la liste | Lire l'élément |
| `POST` | Créer un élément | Pas utilisé ici |
| `PUT` | Pas utilisé ici | Remplacer l'élément entier |
| `DELETE` | Pas utilisé ici | Supprimer l'élément |

| Code | Sens | Ici |
|---|---|---|
| 200 | OK, le corps contient la ressource | Une lecture, un `PUT`, un retour d'emprunt |
| 201 | Créé, l'en-tête `Location` donne l'adresse | Un `POST` sur une collection |
| 204 | Fait, sans corps | Un `DELETE` réussi |
| 4xx | Le client s'est trompé | Voir [la fiche 5](05-erreurs-problem-json.md) |
| 5xx | Le serveur s'est trompé | Jamais volontaire |

## Pourquoi ça existe

Un client qui connaît HTTP sait déjà, sans lire de documentation, qu'un `GET` ne modifie rien, qu'un 201 donne l'adresse de la nouvelle ressource et qu'un 404 veut dire « elle n'existe pas ». Les proxys, les caches et les bibliothèques HTTP le savent aussi. Utiliser les verbes et les codes pour ce qu'ils veulent dire, c'est profiter de tout cela gratuitement. Le niveau précédent répondait avec des pages HTML ; ici, le client est un programme, et il ne lit que le code et le JSON.

## Où le voir dans ce projet

- [src/Controller/AuthorController.php](../../src/Controller/AuthorController.php) : les cinq routes d'une ressource, sans rien d'autre.
- [src/Controller/BookController.php](../../src/Controller/BookController.php) : les mêmes routes, avec un 409 pour un ISBN déjà pris.
- [src/Controller/LoanController.php](../../src/Controller/LoanController.php) : le retour d'un emprunt, `POST /api/loans/{id}/return`.
- [src/Library/LoanService.php](../../src/Library/LoanService.php) : l'emprunt et le retour, sous verrou.
- [tests/Library/LoanServiceTest.php](../../tests/Library/LoanServiceTest.php) : les quatre tests de concurrence de l'emprunt et du retour.
- [tests/Controller/ConcurrentDeletionTest.php](../../tests/Controller/ConcurrentDeletionTest.php) : un auteur supprimé pendant qu'un livre s'écrit pour lui.
- [docs/api.md](../api.md) : le tableau de toutes les routes.

## Comment lire ce code

### Une route par verbe

```php
#[Route('/api/authors', requirements: ['id' => '\d+'])]
final class AuthorController extends AbstractController
{
    #[Route('', name: 'api_authors_list', methods: ['GET'])]
    #[Route('', name: 'api_authors_create', methods: ['POST'])]
    #[Route('/{id}', name: 'api_authors_show', methods: ['GET'])]
    #[Route('/{id}', name: 'api_authors_replace', methods: ['PUT'])]
    #[Route('/{id}', name: 'api_authors_delete', methods: ['DELETE'])]
```

(Les cinq attributs sont ici rassemblés ; dans le fichier, chacun est sur sa méthode.) Chaque route fixe sa méthode avec `methods:`. Une autre méthode sur la même adresse donne **405**, avec l'en-tête `Allow` qui liste celles qui marchent : `PATCH /api/authors/1` répond `Allow: GET, PUT, DELETE`. Le test `testEveryRouteIsDocumented` de [OpenApiContractTest](../../tests/Api/OpenApiContractTest.php) exige que chaque route fixe ses méthodes.

`requirements: ['id' => '\d+']` n'accepte que des chiffres. `/api/books/abc` ne trouve aucune route : 404.

### 201 et `Location`

```php
return $this->json($author, Response::HTTP_CREATED, [
    'Location' => $this->generateUrl('api_authors_show', ['id' => $author->getId()]),
], self::READ);
```

Un `POST` qui crée répond 201, avec la ressource dans le corps et son adresse dans `Location` : `/api/authors/17`. `generateUrl()` donne un chemin, sans le nom de domaine. C'est permis : le client le résout par rapport à l'adresse qu'il a appelée.

### 204 : fait, rien à dire

```php
return new Response(status: Response::HTTP_NO_CONTENT);
```

Après un `DELETE`, il n'y a plus de ressource à rendre. 204 dit « c'est fait » sans corps. Le client ne doit pas essayer de décoder du JSON.

### L'idempotence de `PUT` et `DELETE`

Une requête est **idempotente** si l'envoyer deux fois laisse le serveur dans le même état que l'envoyer une fois. C'est utile quand le réseau coupe : le client ne sait pas si sa requête est arrivée, il la renvoie, et rien de grave n'arrive.

| Requête envoyée deux fois | État du serveur | Réponses |
|---|---|---|
| `PUT /api/authors/17` avec le même corps | L'auteur a les valeurs du corps | 200, puis 200 |
| `DELETE /api/authors/17` | L'auteur n'existe plus | 204, puis 404 |
| `POST /api/authors` | **Deux** auteurs | 201, puis 201 |

La deuxième réponse d'un `DELETE` est différente, mais l'état est le même : l'auteur n'existe pas. C'est ce qui compte. `POST` n'est pas idempotent : chaque envoi crée une ressource.

**`PUT` remplace la ressource entière.** Un champ absent du corps prend sa valeur par défaut : `PUT /api/authors/17` avec `{"name":"Colette"}` remet `birthYear` à `null`. C'est ce qui rend `PUT` idempotent : le résultat ne dépend que du corps, pas de l'état d'avant.

### Pourquoi pas de `PATCH`

`PATCH` modifie une partie de la ressource. Il demande de choisir un format : JSON Merge Patch ([RFC 7396](https://www.rfc-editor.org/rfc/rfc7396)), où `null` veut dire « supprime ce champ », ou JSON Patch ([RFC 6902](https://www.rfc-editor.org/rfc/rfc6902)), une liste d'opérations. Il faut alors distinguer un champ absent d'un champ à `null`, et valider un objet incomplet. Ce niveau reste sur `PUT`, plus simple à valider : le corps est complet, le même DTO sert à la création et au remplacement. `PATCH` répond donc 405.

### `DELETE` : 204 ou 409

Supprimer une ressource encore utilisée est refusé en **409 Conflit**, avec une phrase qui dit quoi faire :

| Requête | Refus | Pourquoi pas la base |
|---|---|---|
| Supprimer un auteur qui a des livres | `Cet auteur a encore des livres : supprimez-les d'abord.` | La clé étrangère refuse aussi, mais son erreur, laissée à elle-même, devient une 500 |
| Supprimer un livre qui a un emprunt en cours | `Ce livre a un emprunt en cours.` | La clé étrangère est en `ON DELETE CASCADE` : elle supprimerait l'emprunt sans rien dire |

La suppression d'un livre se fait sous le même verrou qu'un emprunt :

```php
$entityManager->wrapInTransaction(function () use ($book, $books, $loans, $entityManager): void {
    $books->lockForWriting($book);
    if ($loans->hasOngoingLoans($book)) {
        throw new ConflictHttpException('Ce livre a un emprunt en cours.');
    }
    $entityManager->remove($book);
});
```

Sans verrou, un emprunt écrit au même instant ne serait pas encore visible au moment du comptage : la suppression passerait, et la cascade emporterait l'emprunt. Le test `testDeletingABookWaitsForAConcurrentBorrow` le vérifie.

**Le contrôle du code ne suffit pas toujours : la base garde le dernier mot.** Pour l'auteur, il n'y a pas de verrou. Le comptage des livres ne voit pas un livre qu'une requête simultanée est en train d'écrire. Chaque course a deux ordres, et chacun a sa réponse :

| Course | Ce qui refuse | Réponse |
|---|---|---|
| `DELETE` d'un auteur pendant qu'un livre s'écrit pour lui | La clé étrangère `book.author_id`, au `flush()` de la suppression | 409 `Cet auteur a encore des livres : supprimez-les d'abord.`, comme le contrôle |
| `POST` ou `PUT` d'un livre pendant que son auteur est supprimé | La clé étrangère `book.author_id`, au `flush()` du livre | 422 `Auteur 12 introuvable.`, comme un auteur inconnu |
| `DELETE` d'un livre qui a pris le verrou avant un emprunt | `lockForWriting()` ne trouve plus la ligne et rend `false` | 422 `Livre 12 introuvable.`, comme un livre inconnu |
| Emprunt qui a pris le verrou avant le `DELETE` du livre | Le comptage, après l'attente du verrou | 409 `Ce livre a un emprunt en cours.` |

Les deux premières lignes suivent le même motif que l'ISBN : le contrôleur attrape l'exception de Doctrine (`ForeignKeyConstraintViolationException`) et la transforme en la réponse attendue. Sans ce `catch`, la requête finit en 500. Les tests : `ConcurrentDeletionTest`, et `testBorrowingABookConcurrentlyDeletedIs422` pour la troisième ligne.

### Le retour d'un emprunt : un `POST` sur une action

Rendre un livre n'est pas « remplacer l'emprunt » : le client ne choisit pas la date de retour, c'est l'horloge du serveur. Ce n'est pas non plus « supprimer l'emprunt » : l'historique doit rester. C'est une **action**, avec sa règle : un emprunt déjà rendu ne se rend pas deux fois. D'où une adresse qui nomme l'action, et un `POST` sans corps :

```php
#[Route('/{id}/return', name: 'api_loans_return', methods: ['POST'])]
public function giveBack(#[MapEntity(message: 'Emprunt introuvable.')] Loan $loan, LoanService $loanService): JsonResponse
```

| Autre choix | Pourquoi il ne convient pas |
|---|---|
| `PUT /api/loans/{id}` avec `returnedAt` | Le client écrirait la date de retour, et pourrait la mettre dans le passé |
| `PATCH /api/loans/{id}` | Même problème, et pas de `PATCH` ici |
| `DELETE /api/loans/{id}` | L'emprunt disparaîtrait de l'historique |

`POST` n'est pas idempotent, et c'est voulu : un second retour répond 409 `Cet emprunt est déjà rendu.`. La méthode s'appelle `giveBack()` parce que `return` est un mot réservé de PHP.

### Deux emprunts du dernier exemplaire

« Le Soulier de satin » a un exemplaire. Deux lecteurs l'empruntent au même instant. Sans précaution, les deux requêtes comptent zéro emprunt en cours, les deux créent leur emprunt, et le livre est prêté deux fois.

```php
return $this->entityManager->wrapInTransaction(function () use ($book, $borrower): Loan {
    $this->books->lockForWriting($book);
    if ($this->loans->countOngoingFor($book) >= $book->getCopies()) {
        throw new NoCopyAvailable();
    }
    // ...
});
```

`lockForWriting()` relit le livre avec `SELECT … FOR UPDATE` : PostgreSQL **verrouille la ligne** jusqu'à la fin de la transaction. La seconde requête attend à cette ligne. Quand la première a fini, la seconde compte l'emprunt de la première, et lève `NoCopyAvailable`, rendue en 409 `Aucun exemplaire disponible pour ce livre.`.

`lockForWriting()` lit d'abord l'identifiant sous verrou (`SELECT id FROM book WHERE id = ? FOR UPDATE`), puis relit le livre avec `refresh()`. Pourquoi pas `refresh($book, LockMode::PESSIMISTIC_WRITE)` seul ? Si la ligne a été supprimée pendant l'attente, `refresh()` ne lève rien : il laisse l'entité telle quelle. La lecture de l'identifiant, elle, rend `false`, et `borrow()` répond 422.

**La preuve est le test `testConcurrentBorrowsOfTheLastCopy`.** Il fait jouer deux participants, mais pas de la même façon, et il faut le savoir pour le lire :

1. **Le premier participant est simulé en SQL**, dans la connexion du test : `holdTheBookAndInsertALoan()` ouvre une transaction, verrouille la ligne du livre (`SELECT id FROM book WHERE id = ? FOR UPDATE`) et insère un emprunt, **sans valider**. C'est ce que fait `LoanService::borrow()`, arrêté juste avant le `COMMIT`. Ce participant ne passe pas par le service : un seul processus PHP ne sait pas s'arrêter au milieu de `borrow()` pendant qu'un autre avance.
2. **Le second participant passe par l'API**, dans **un autre processus PHP**, avec sa propre connexion : `ConcurrentRequest::start('POST', '/api/loans', …)` lance [concurrent-request.php](../../tests/Library/concurrent-request.php), qui envoie une vraie requête au noyau Symfony. Lui passe par le contrôleur et par `LoanService`.
3. Le test attend que ce second processus **bloque sur le verrou** : `waitsForALock()` interroge `pg_locks` jusqu'à voir une session bloquée par la sienne.
4. Le test valide (`COMMIT`). Le second processus repart, compte l'emprunt, et répond 409. Une seule ligne est en base.

Le test est **déterministe** : il ne compte pas sur la chance pour que les deux requêtes se croisent, il les fait se croiser. Si l'on retire le verrou de `borrow()`, le test échoue : le second participant ne voit pas l'emprunt en cours d'écriture, et son emprunt passe aussi. Ces tests de concurrence écrivent pour de bon dans `app_test` (`#[SkipDatabaseRollback]`), car l'autre processus doit voir le livre, puis ils suppriment ce qu'ils ont créé.

Le retour suit la même idée, avec un verrou sur la ligne de l'emprunt : `testConcurrentReturnsOfTheSameLoan`.

Le script [verifier-postgresql.sh](../../tests/verifier-postgresql.sh) lance aussi dix emprunts simultanés sur le vrai serveur, et exige un 201 et neuf 409. Mais cette course-là est **probabiliste** : rien ne garantit que les dix requêtes arrivent ensemble. Elle montre le verrou en situation réelle ; elle ne le prouve pas. Voir [ci-cd.md](../ci-cd.md#le-contrôle-contre-postgresql).

## À essayer

Démarrez l'API avec Docker et mettez votre jeton dans `$JETON`, comme l'explique [docs/api.md](../api.md#un-exemple-par-ressource).

1. Regardez les en-têtes d'une création : `Location`, et le code 201.

   ```bash
   curl -i -X POST http://localhost:8080/api/authors -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' -d '{"name":"Colette"}'
   ```

2. Supprimez cet auteur deux fois de suite (remplacez `17` par son identifiant) : 204, puis 404.

   ```bash
   curl -i -X DELETE http://localhost:8080/api/authors/17 -H "Authorization: Bearer $JETON"
   ```

3. Essayez `PATCH` sur un auteur, et lisez l'en-tête `Allow`.
4. Empruntez « Le Soulier de satin » (lisez son identifiant dans `/api/books?genre=theatre`) : 409, son seul exemplaire est déjà prêté.
5. Rendez deux fois le même emprunt : 200, puis 409.
6. Ouvrez deux `psql` et voyez le verrou, comme l'explique [base-de-donnees.md](../base-de-donnees.md#voir-le-verrou-dun-emprunt).
7. Lancez les tests de concurrence :

   ```bash
   symfony php bin/phpunit --filter Concurrent
   ```

## Commandes officielles utilisées

```bash
symfony console make:controller AuthorController --no-template
symfony console debug:router
```

`--no-template` crée un contrôleur sans fichier Twig : il n'y en a pas dans une API. `debug:router` liste les routes avec leurs méthodes. Documentation officielle : [le routage](https://symfony.com/doc/8.2/routing.html) et [les transactions et les verrous de Doctrine](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/transactions-and-concurrency.html).

## À retenir

- Le verbe dit ce qu'on veut faire, le code dit ce qui s'est passé : 200, 201 avec `Location`, 204 sans corps.
- `PUT` et `DELETE` sont idempotents : les renvoyer ne change pas l'état. `POST` ne l'est pas.
- Une action qui n'est ni un remplacement ni une suppression devient un `POST` sur une adresse qui la nomme : `/return`.
- Une ressource encore utilisée se refuse en 409 expliqué. Le contrôle du code donne le message ; la contrainte de la base reste le dernier rempart contre une requête simultanée, et son erreur s'attrape pour ne jamais finir en 500.
- `SELECT … FOR UPDATE` fait passer deux emprunts l'un après l'autre. Le test le prouve en tenant le verrou lui-même, en SQL, pendant que l'autre participant passe par l'API dans un second processus.
