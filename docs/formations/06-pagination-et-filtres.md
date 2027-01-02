# 6. Pagination et filtres

## Ce que c'est

Une liste ne rend jamais toute la table : elle rend **une page**. Le client dit laquelle avec `?page=2&limit=10`. La réponse dit combien d'éléments existent en tout, et donne les adresses des pages voisines.

```json
{"items":[…],"page":2,"limit":10,"total":34}
```

Un **filtre** réduit la liste avant de la découper : `?genre=comic&authorId=16`.

## Pourquoi ça existe

Une table de livres grandit. La rendre en entier ferait une réponse énorme, lente à produire et à transférer, et la mémoire du serveur y passerait. La pagination fixe une taille maximale à chaque réponse : 50 éléments ici. Le client qui veut tout lit les pages l'une après l'autre.

## Où le voir dans ce projet

- [src/Api/PaginationQuery.php](../../src/Api/PaginationQuery.php) : `page` et `limit`, avec leurs bornes.
- [src/Dto/BookFilter.php](../../src/Dto/BookFilter.php) et [src/Dto/LoanFilter.php](../../src/Dto/LoanFilter.php) : les filtres, qui héritent de la pagination.
- [src/Repository/BookRepository.php](../../src/Repository/BookRepository.php) : `paginate()`, la requête et le `Paginator` de Doctrine.
- [src/Api/Paginated.php](../../src/Api/Paginated.php) : la réponse, avec `X-Total-Count` et `Link`.
- [src/Controller/BookController.php](../../src/Controller/BookController.php) : `#[MapQueryString]` avec `skip_invalid_attributes`.
- [tests/Controller/BookControllerTest.php](../../tests/Controller/BookControllerTest.php) et [tests/Controller/AuthorControllerTest.php](../../tests/Controller/AuthorControllerTest.php) : les filtres, les limites et les liens.

## Comment lire ce code

### Les bornes de la pagination

```php
class PaginationQuery
{
    public const int MAX_PAGE = 1_000_000;

    public function __construct(
        #[Assert\Range(min: 1, max: self::MAX_PAGE)]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 50)]
        public int $limit = 20,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
```

`limit` va de 1 à 50 : au-delà, 400 avec `limit: Cette valeur doit être comprise entre 1 et 50.`. `page` a aussi une borne haute. Sans elle, `?page=461168601842738792&limit=20` ferait déborder le calcul de `offset()` au-delà des entiers de PHP, et la requête finirait en erreur 500. Avec elle, c'est une 400.

### Le `Paginator` de Doctrine

```php
$qb = $this->createQueryBuilder('b')
    ->addSelect('a')
    ->join('b.author', 'a')
    ->orderBy('b.id')
    ->setFirstResult($filter->offset())
    ->setMaxResults($filter->limit);
// ... les filtres
return new Paginator($qb);
```

`setFirstResult()` et `setMaxResults()` deviennent `OFFSET` et `LIMIT` en SQL. `Paginator` ajoute la requête qui compte le total, et sait découper juste même quand une jointure multiplie les lignes. `addSelect('a')` charge l'auteur de chaque livre dans la même requête : sans lui, Doctrine ferait une requête par livre pour lire son auteur.

**L'ordre est obligatoire.** Sans `orderBy`, PostgreSQL rend les lignes dans l'ordre qu'il veut, et ce peut être un autre ordre à la page suivante : un livre apparaîtrait deux fois, un autre jamais. Trier par `id` donne un ordre stable.

### La réponse : corps, `X-Total-Count` et `Link`

[Paginated](../../src/Api/Paginated.php) construit la même réponse pour les trois listes :

```text
X-Total-Count: 3
Link: <http://localhost:8080/api/books?page=1&limit=2&genre=comic>; rel="first", <http://localhost:8080/api/books?page=2&limit=2&genre=comic>; rel="next", <http://localhost:8080/api/books?page=2&limit=2&genre=comic>; rel="last"
```

- **Le corps** a `items`, `page`, `limit` et `total` : un client simple n'a pas à lire les en-têtes.
- **`X-Total-Count`** répète le total dans un en-tête, une convention répandue.
- **`Link`** ([RFC 8288](https://www.rfc-editor.org/rfc/rfc8288)) donne les adresses des pages `first`, `prev`, `next` et `last`. `prev` manque sur la première page, `next` sur la dernière. Chaque lien **garde les filtres** (`genre=comic`) : le client suit `next` sans reconstruire l'adresse.

Les liens sont des adresses complètes, avec le nom de domaine : `generateUrl(…, UrlGeneratorInterface::ABSOLUTE_URL)`. Dans les tests, le domaine vaut `localhost`.

### Une page vide plutôt qu'une 404

`GET /api/authors?page=99` répond **200** avec `"items": []` et le vrai total. La collection existe ; c'est la page qui est vide. Une 404 dirait « cette liste n'existe pas », ce qui est faux, et un client qui lit les pages jusqu'à la première vide s'arrêterait sur une erreur. Le lien `last` dit où s'arrêter. Une liste vide a quand même une page : `last` vaut 1, jamais 0. Le test `testPageBeyondTheLastIsEmpty` le vérifie.

### `skip_invalid_attributes` : un filtre inutilisable est ignoré (8.2)

```php
#[MapQueryString(
    serializationContext: ['skip_invalid_attributes' => true],
    validationFailedStatusCode: Response::HTTP_BAD_REQUEST,
)] BookFilter $filter = new BookFilter(),
```

`skip_invalid_attributes` est une option du Serializer, **nouvelle en Symfony 8.2**. Une valeur qu'il ne peut pas utiliser est traitée **comme si elle était absente** : le paramètre prend sa valeur par défaut. Les autres paramètres ne sont pas touchés, et aucune erreur n'est levée.

| Requête | Sans l'option | Avec l'option |
|---|---|---|
| `?genre=manga` | 400 | Tous les genres |
| `?year=abc&genre=comic` | 400 | Les bandes dessinées, toutes années |
| `?limit=abc` | 400 | 20 éléments, la valeur par défaut |
| `?limit=500` | 400 | **400** : la valeur est utilisable, mais hors bornes |

La dernière ligne compte : l'option agit pendant la désérialisation, et la validation tourne après. Une limite hors bornes est donc toujours refusée, avec un message clair. Un `authorId` ou une `year` au-delà de 2 147 483 647 aussi : `BookFilter` les borne à la plage d'une colonne `integer`, car PostgreSQL refuserait de les comparer.

Au-delà de 9 223 372 036 854 775 807, le plus grand entier de PHP, la valeur n'est plus un entier pour le Serializer : elle est ignorée, comme `abc`. Avant Symfony 8.2.3, il la remplaçait sans le dire par ce plus grand entier, et la validation la refusait. Le test `testNumberBeyondPhpIntegersIsNotAnInteger` le vérifie.

**Pourquoi l'accepter sur des filtres :** une liste filtrée est une lecture. Un filtre mal écrit, souvent venu d'un lien ou d'un formulaire, ne doit pas casser toute la page. La liste non filtrée est une réponse raisonnable.

**Pourquoi pas sur les écritures :** sur un corps de création, ignorer `"year": "abc"` cacherait l'erreur du client. Et comme `year` est obligatoire, le résultat serait pire : une 422 au message obscur (« la classe n'a pas la propriété year ») au lieu de « Cette valeur doit être de type int. ». Les écritures n'ont donc pas cette option.

### Page invalide : 400 sur les auteurs, ignorée sur les livres

La liste des auteurs lit `PaginationQuery` **sans** `skip_invalid_attributes`. Les deux comportements sont donc visibles côte à côte :

| Requête | Réponse |
|---|---|
| `GET /api/authors?page=abc` | 400 `page: Cette valeur doit être de type int.` |
| `GET /api/books?page=abc` | 200, la page 1 |
| `GET /api/loans?page=abc` | 200, la page 1 |

Ce n'est pas une erreur de la doc : les livres et les emprunts ont des filtres de recherche, que l'option rend tolérants, et `page` en profite avec eux. Les auteurs n'ont pas de filtre. Dans le contrat [openapi.yaml](../openapi.yaml), la description des listes de livres et d'emprunts dit que `page` et `limit` inutilisables sont ignorés ; pour les auteurs, `page` est un entier, et la réponse 400 est documentée. Un test vérifie chaque côté : `testPageThatIsNotANumberIs400` d'un côté, `testLimitThatIsNotANumberIsIgnored` de l'autre.

### Le contrat est plus strict que le serveur

Le contrat décrit `genre` avec sa liste de valeurs, comme un client doit l'envoyer. Le serveur, lui, ignore une autre valeur. Ce n'est pas une contradiction : le contrat dit ce qu'il faut envoyer, et sa description ajoute qu'une autre valeur est ignorée. Un client qui suit le contrat n'est jamais surpris ; un client qui s'en écarte reçoit une liste non filtrée plutôt qu'une erreur.

### Le filtre de statut des emprunts

`?status=overdue` n'est pas une colonne : le statut se calcule ([base-de-donnees.md](../base-de-donnees.md#loan--les-emprunts)). `LoanRepository::paginate()` refait le calcul en SQL, avec l'heure de la requête :

```php
LoanStatus::Overdue => $qb->andWhere('l.returnedAt IS NULL AND l.dueAt < :now')->setParameter('now', $now),
```

Le contrôleur lit l'heure une seule fois, et s'en sert pour le filtre et pour le statut affiché de chaque emprunt.

### La limite de la pagination par numéro

La pagination par numéro de page (`OFFSET`) a un défaut. Un client lit la page 1, puis quelqu'un crée un livre, puis le client lit la page 2. Avec un tri par `id`, le nouveau livre va à la fin, et rien ne bouge. Mais si un livre de la page 1 est supprimé entre les deux lectures, tous les suivants reculent d'une place : le premier livre de l'ancienne page 2 passe en page 1, et le client ne le voit jamais. Avec un autre tri, une insertion ferait le même effet, ou ferait apparaître un livre deux fois.

L'autre façon de faire est la pagination **par curseur** : le client demande « les 20 livres après l'identifiant 42 » (`WHERE id > 42`). Elle ne décale rien, et elle reste rapide sur une grande table, où un grand `OFFSET` oblige PostgreSQL à lire et jeter toutes les lignes d'avant. En échange, on ne peut plus sauter directement à la page 7, ni donner un total simplement. Ce niveau garde les numéros de page, plus simples à lire et à tester.

## À essayer

1. Lisez la liste des livres deux par deux, et suivez le lien `next` de l'en-tête `Link`.

   ```bash
   curl -si 'http://localhost:8080/api/books?limit=2' | grep -iE '^(link|x-total-count)'
   ```

2. Demandez une page au-delà de la dernière, puis une limite de 500.
3. Comparez `?page=abc` sur les auteurs et sur les livres.
4. Combinez les filtres : `?genre=novel&authorId=…` (l'identifiant d'Ursula Le Guin).
5. Dans `BookController.php`, retirez `'skip_invalid_attributes' => true`, et lancez `symfony php bin/phpunit --filter testInvalidFiltersAreIgnored`. Remettez le fichier en place.
6. Lancez les tests des listes : `symfony php bin/phpunit --filter 'Filter|Limit|Page'`.

## Commandes officielles utilisées

Aucune commande ne génère une pagination : `Paginator` est une classe de l'ORM, utilisée telle quelle. Documentation officielle : [le Paginator de Doctrine](https://www.doctrine-project.org/projects/doctrine-orm/en/current/tutorials/pagination.html) et [`#[MapQueryString]`](https://symfony.com/doc/8.2/controller.html#mapping-the-whole-query-string).

## À retenir

- Une liste rend une page : `page` et `limit`, bornés, et un tri stable.
- Le corps donne `total` ; `X-Total-Count` le répète ; `Link` donne les pages voisines en gardant les filtres.
- Une page au-delà de la dernière est vide (200), pas introuvable.
- `skip_invalid_attributes` (8.2) ignore un filtre inutilisable, mais laisse la validation refuser une valeur hors bornes. Il convient aux filtres de lecture, pas aux écritures.
- La pagination par numéro peut décaler les résultats quand la table change entre deux pages.
