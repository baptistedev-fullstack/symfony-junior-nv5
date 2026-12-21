# 2. Le Serializer et ses groupes

## Ce que c'est

Le **Serializer** de Symfony transforme un objet PHP en texte (JSON ici), et l'inverse. Dans ce sens-là, on parle de **normaliser** (objet vers tableau) puis d'**encoder** (tableau vers JSON).

Un **groupe de sérialisation** est une étiquette posée sur une propriété avec `#[Groups]`. Au moment de sérialiser, on donne la liste des groupes voulus : seules les propriétés qui portent l'un de ces groupes sortent.

## Pourquoi ça existe

Une entité contient plus que ce qu'une réponse doit montrer, et pas toujours la même chose. La liste des livres montre l'auteur en résumé ; le détail d'un auteur montre ses livres en résumé. Sans groupes, il faudrait un tableau écrit à la main par réponse, ou bien le Serializer suivrait chaque relation : le livre montre son auteur, qui montre ses livres, qui montrent leur auteur… une boucle sans fin.

## Où le voir dans ce projet

- [src/Entity/Author.php](../../src/Entity/Author.php) et [src/Entity/Book.php](../../src/Entity/Book.php) : les attributs `#[Groups]`.
- [src/Controller/AuthorController.php](../../src/Controller/AuthorController.php) : les constantes `READ` et `ITEM`, passées à `$this->json()`.
- [src/Dto/LoanView.php](../../src/Dto/LoanView.php) : l'autre façon de faire, un objet de sortie.
- [src/Api/Paginated.php](../../src/Api/Paginated.php) : la sérialisation d'une liste.
- [tests/Controller/AuthorControllerTest.php](../../tests/Controller/AuthorControllerTest.php) : `testShowIncludesBookSummaries`.

## Comment lire ce code

### `$this->json()`

```php
private const array READ = ['groups' => ['author:read']];
// ...
return $this->json($author, Response::HTTP_CREATED, ['Location' => …], self::READ);
```

`json()` vient d'`AbstractController`. Quand le Serializer est installé, il lui confie l'objet, avec le contexte donné en dernier argument, puis rend une `JsonResponse`. Les quatre arguments : les données, le code, les en-têtes, le contexte.

### Les groupes de ce projet

| Propriété | `author:read` | `author:item` | `book:read` |
|---|---|---|---|
| `Author::id`, `Author::name` | Oui | | Oui |
| `Author::createdAt`, `Author::birthYear` | Oui | | |
| `Author::books` | | Oui | |
| `Book::id`, `Book::title`, `Book::year` | | Oui | Oui |
| `Book::isbn`, `Book::genre`, `Book::copies`, `Book::createdAt` | | | Oui |
| `Book::author` | | | Oui |

Et les groupes demandés par chaque réponse :

| Réponse | Groupes | Ce qui sort |
|---|---|---|
| Un auteur dans une liste, après un `POST` ou un `PUT` | `author:read` | `id`, `createdAt`, `name`, `birthYear` |
| `GET /api/authors/{id}` | `author:read` et `author:item` | La même chose, plus `books` : `[{id, title, year}, …]` |
| Un livre, partout | `book:read` | Tous ses champs, et `author` : `{id, name}` |

### Une relation résumée, sans boucle

Dans un livre, `author` est dans `book:read`. Le Serializer descend donc dans l'auteur, mais n'y garde que les propriétés de `book:read` : `id` et `name`. Le résultat est un résumé :

```json
{"id":28,"createdAt":"2026-12-01T10:00:00+00:00","title":"Persepolis","isbn":"9782844140005","year":2000,"genre":"comic","copies":2,"author":{"id":16,"name":"Marjane Satrapi"}}
```

Il n'y a pas de boucle, car `Author::books` n'est pas dans `book:read` : le Serializer ne remonte pas de l'auteur vers ses livres. Dans l'autre sens, le détail d'un auteur demande `author:item`, qui contient `Author::books` et, dans chaque livre, `id`, `title` et `year`. `Book::author` n'est pas dans `author:item` : la descente s'arrête là.

**La règle à retenir :** une relation et sa relation inverse ne doivent jamais être dans le même groupe. Sinon, le Serializer tourne en rond, s'arrête sur une `CircularReferenceException`, et la réponse est une erreur 500.

`Author::books` est une collection Doctrine, chargée quand le Serializer la lit. Elle a un ordre fixe, grâce à `#[ORM\OrderBy(['id' => 'ASC'])]` : sans lui, PostgreSQL rendrait les livres dans l'ordre qu'il veut.

### Les dates en UTC

Le Serializer écrit les dates au format ISO 8601 (RFC 3339) : `2026-12-01T10:00:00+00:00`. Le décalage `+00:00` est toujours là, parce que chaque date est en UTC :

- les constructeurs des entités convertissent la date reçue (`$createdAt->setTimezone(new \DateTimeZone('UTC'))`) ;
- [Kernel](../../src/Kernel.php) fixe le fuseau de PHP à UTC, pour que Doctrine relise les dates de la base en UTC.

Un client en France affiche `11:00` en hiver ; c'est à lui de convertir, pas à l'API. [BookControllerTest](../../tests/Controller/BookControllerTest.php) vérifie le format avec `testDatesAreUtcIso8601`.

### Les énumérations, en valeur

`Book::genre` est une énumération PHP, `Genre::Novel`. Le Serializer écrit sa valeur, `"novel"`, et non son nom. Le libellé français (`Genre::label()`, « Roman ») ne sort pas : l'API rend des codes stables, l'affichage revient au client.

### Les accents échappés

```json
{"title":"Les D\u00e9poss\u00e9d\u00e9s"}
```

Par défaut, `JsonResponse` écrit les caractères non ASCII sous la forme `\u00e9` (ici pour `é`). C'est du JSON valide : une fois décodé, c'est bien `Dépossédés`. C'est pourquoi les tests décodent le JSON et comparent des tableaux, au lieu de comparer du texte.

### `LoanView` : l'autre façon de faire

Un emprunt ne sort pas de l'entité avec des groupes, mais d'un **objet de sortie** :

```php
return $this->json(LoanView::from($loan, new DatePoint()));
```

```php
final readonly class LoanView
{
    private function __construct(
        public int $id,
        public array $book,
        public array $borrower,
        public DatePoint $borrowedAt,
        public DatePoint $dueAt,
        public ?DatePoint $returnedAt,
        public LoanStatus $status,
    ) {
    }
```

La raison : le **statut** d'un emprunt (`ongoing`, `overdue`, `returned`) n'est pas une propriété, il dépend de l'heure. `Loan::status($now)` le calcule. Avec des groupes, il faudrait que le Serializer appelle une méthode avec l'heure, ce qu'il ne sait pas faire. `LoanView::from()` calcule le statut une fois, puis le Serializer n'a plus qu'à copier des propriétés publiques. Dans une liste, la même heure sert au filtre `?status=` et au statut de chaque emprunt : un emprunt ne peut pas être filtré « en cours » et affiché « en retard ».

| | Groupes sur l'entité | Objet de sortie |
|---|---|---|
| Code | Des attributs, aucune classe de plus | Une classe par forme de sortie |
| La réponse | Un sous-ensemble des propriétés de l'entité | Ce qu'on veut : valeurs calculées, champs renommés, structure aplatie |
| Le lien avec la base | Renommer une propriété change la réponse | La réponse ne change que si l'on change l'objet de sortie |
| Ici | Auteurs et livres | Emprunts |

**Quand choisir un objet de sortie :** quand la réponse n'est pas un simple extrait de l'entité. Une valeur calculée, une donnée qui vient d'ailleurs, un champ à cacher selon le cas, ou une API qui doit rester stable pendant que l'entité change. Pour un extrait, les groupes suffisent.

Dans une liste paginée, `Paginated::response()` reçoit une fonction qui transforme chaque emprunt en `LoanView`, et une liste de groupes vide :

```php
static fn (Loan $loan): LoanView => LoanView::from($loan, $now),
```

## À essayer

1. Comparez un auteur dans la liste et le même auteur en détail : `books` n'apparaît que dans le second.

   ```bash
   curl -s 'http://localhost:8080/api/authors?limit=1' | jq '.items[0]'
   curl -s http://localhost:8080/api/authors/16 | jq
   ```

2. Dans `Author.php`, ajoutez `'book:read'` aux groupes de `$books`, puis lancez `symfony php bin/phpunit tests/Controller/BookControllerTest.php`. Plusieurs tests échouent sur une erreur 500 : livre, auteur, livres de l'auteur, de nouveau le même livre… Le Serializer s'arrête au deuxième passage sur le même objet. La sortie du test montre son message, encodé, dans l'en-tête `X-Debug-Exception` : `A circular reference has been detected when serializing the object of class "App\Entity\Book" (configured limit: 1).`. C'est la boucle de la règle ci-dessus. Remettez le fichier en place : `git checkout src/Entity/Author.php`.
3. Lisez un emprunt en retard, et cherchez `status` : il n'est écrit nulle part en base.

   ```bash
   curl -s 'http://localhost:8080/api/loans?status=overdue' -H "Authorization: Bearer $JETON" | jq
   ```

4. Lancez les tests de sortie : `symfony php bin/phpunit --filter 'Summar|Utc'`.

## Commandes officielles utilisées

```bash
composer require symfony/serializer-pack
symfony console debug:serializer 'App\Entity\Book'
```

`debug:serializer` affiche, pour une classe, les groupes de chaque propriété. Documentation officielle : [le Serializer](https://symfony.com/doc/8.2/serializer.html).

## À retenir

- `$this->json($objet, $code, $entetes, ['groups' => [...]])` sérialise avec le Serializer.
- Une propriété ne sort que si elle porte un des groupes demandés.
- Une relation se résume en ne mettant que quelques champs de la cible dans le groupe. Une relation et son inverse ne sont jamais dans le même groupe.
- Les dates sortent en ISO 8601 et en UTC, les énumérations en valeur.
- Un objet de sortie, comme `LoanView`, convient quand la réponse n'est pas un extrait de l'entité : ici, un statut qui dépend de l'heure.
