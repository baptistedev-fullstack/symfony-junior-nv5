# 4. L'ObjectMapper

## Ce que c'est

L'**ObjectMapper** de Symfony copie les propriétés d'un objet dans un autre, d'après leur nom. Ici, il copie un DTO reçu ([la fiche 3](03-entrees-mappayload.md)) dans une entité. L'attribut `#[Map]` lui dit vers quelle classe aller, ou comment traiter une propriété qui ne se copie pas telle quelle.

```php
$mapper->map($input, $author);       // remplit l'objet $author existant
$mapper->map($input->borrower);      // crée un objet de la classe donnée par #[Map(target: …)]
```

## Pourquoi ça existe

Sans lui, chaque action recopie chaque champ : `$book->setTitle($input->title); $book->setIsbn($input->isbn); …`. C'est répété, et un champ ajouté au DTO peut être oublié dans une action. L'ObjectMapper fait cette copie, et les cas particuliers (une énumération, un identifiant d'auteur) sont écrits une fois, sur le DTO.

## Où le voir dans ce projet

- [src/Dto/BookInput.php](../../src/Dto/BookInput.php) : `#[Map(target: Book::class)]`, et `#[Map(target: 'author', transform: …)]` sur `authorId`.
- [src/Api/AuthorIdTransformer.php](../../src/Api/AuthorIdTransformer.php) : le transformateur qui fait d'un identifiant un `Author`.
- [src/Dto/BorrowerInput.php](../../src/Dto/BorrowerInput.php) : un sous-objet, avec `#[Map(target: Borrower::class)]`.
- [src/Controller/AuthorController.php](../../src/Controller/AuthorController.php), [BookController.php](../../src/Controller/BookController.php) et [LoanController.php](../../src/Controller/LoanController.php) : les appels à `map()`, et les créations sans lui.
- [tests/Api/AuthorIdTransformerTest.php](../../tests/Api/AuthorIdTransformerTest.php) : le mapper remplit la relation d'un livre existant.

## Comment lire ce code

### Ce que fait chaque écriture

| Écriture | Comment l'entité est remplie |
|---|---|
| `POST /api/authors` | `new Author($input->name, $input->birthYear, new DatePoint())`, sans le mapper |
| `PUT /api/authors/{id}` | `$mapper->map($input, $author)` |
| `POST /api/books` | `new Book(…, $authorId($input->authorId, $input, null), new DatePoint())` : le transformateur est appelé à la main |
| `PUT /api/books/{id}` | `$mapper->map($input, $book)` : le transformateur est appelé par `#[Map(transform: …)]` |
| `POST /api/loans` | `$mapper->map($input->borrower)` crée le `Borrower` ; `BookFinder` cherche le livre ; `LoanService` construit l'emprunt |

Le mapper sert donc aux **remplacements**, et à l'emprunteur. Les **créations** passent par le constructeur. La raison est juste en dessous.

### Créer : pourquoi pas `map($dto, Book::class)`

L'ObjectMapper sait créer un objet : `$mapper->map($input, Author::class)`. Il appelle alors le constructeur de l'entité, avec les propriétés du DTO qui portent le même nom que les paramètres. Mais le constructeur d'`Author` exige aussi `$createdAt`, l'heure de création, que le DTO n'a pas : le client ne choisit pas cette heure. Le mapper passe `null`, et PHP refuse :

```text
TypeError: App\Entity\Author::__construct(): Argument #3 ($createdAt) must be of type Symfony\Component\Clock\DatePoint, null given
```

Ce constructeur est voulu : une entité n'existe jamais sans son heure de création, ni sans les valeurs dont elle a besoin. Le projet garde donc le constructeur, et lui donne l'heure de l'horloge :

```php
// createdAt n'est pas dans le corps : le constructeur l'exige, l'ObjectMapper ne saurait pas le fournir.
$author = new Author($input->name, $input->birthYear, new DatePoint());
```

`new DatePoint()` lit l'horloge de `symfony/clock`, celle que les tests remplacent avec `ClockSensitiveTrait::mockTime()`.

L'emprunteur, lui, est créé par le mapper. Le constructeur de [Borrower](../../src/Entity/Borrower.php) ne demande que `name` et `email`, et le DTO a les deux.

**La règle :** `map($dto, Classe::class)` convient quand chaque paramètre du constructeur vient du DTO. Quand l'entité demande aussi une valeur du serveur (une heure, un identifiant calculé), le constructeur est plus clair.

### Remplacer : `map($input, $entity)`

```php
$mapper->map($input, $author);
$entityManager->flush();
```

Avec un objet en second argument, le mapper **remplit cet objet**, sans en créer un autre : il appelle `setName()` et `setBirthYear()`. Doctrine suit déjà cette entité : `flush()` suffit, sans `persist()`. Chaque propriété du DTO est copiée, y compris un `birthYear` à `null` : c'est le sens d'un `PUT`, qui remplace tout ([la fiche 1](01-rest-verbes-et-codes.md#lidempotence-de-put-et-delete)).

### La conversion des énumérations (8.2)

`BookInput::$genre` et `Book::$genre` sont tous deux une énumération `Genre` : la copie est directe. Depuis Symfony 8.2, l'ObjectMapper sait aussi convertir une énumération en sa valeur (`Genre::Novel` vers `'novel'`), et l'inverse, si les deux côtés n'ont pas le même type. Ce projet n'en a pas besoin, car le DTO est déjà typé : une valeur inconnue (`"manga"`) est refusée en 422 par le Serializer, **avant** le mapper.

### Un transformateur pour une relation

Le corps d'un livre contient `"authorId": 16`. L'entité attend un objet `Author` dans sa propriété `author`. Le DTO le dit :

```php
#[Map(target: 'author', transform: AuthorIdTransformer::class)]
public int $authorId,
```

`target: 'author'` : la valeur va dans la propriété `author` de l'entité, et non dans `authorId`. `transform:` : avant de l'y mettre, le mapper appelle ce service.

```php
final readonly class AuthorIdTransformer implements TransformCallableInterface
{
    public function __invoke(mixed $value, object $source, ?object $target): Author
    {
        return $this->authors->find($value)
            ?? throw new UnprocessableEntityHttpException(\sprintf('Auteur %d introuvable.', $value));
    }
}
```

Le transformateur est un service : il reçoit le dépôt par injection. Un auteur inconnu donne 422, car le corps est lisible mais son contenu est faux.

**Le `POST` appelle le même transformateur à la main** : `$authorId($input->authorId, $input, null)`. Il ne passe pas par le mapper, puisque la création passe par le constructeur, mais la règle « auteur inconnu = 422 » reste écrite à un seul endroit. Le `PUT`, lui, passe par l'attribut. `testAuthorIdBeyondTheColumnInAReplaceIs422` de [OutOfRangeIntegerTest](../../tests/Api/OutOfRangeIntegerTest.php) vérifie que l'attribut est bien utilisé.

### Les emprunts : pas de `#[Map]` sur `bookId`

`LoanInput` n'a pas de `#[Map]`, ni sur la classe ni sur `bookId`. Un emprunt n'est jamais rempli par le mapper : c'est `LoanService` qui le construit, sous verrou, avec l'heure ([la fiche 1](01-rest-verbes-et-codes.md#deux-emprunts-du-dernier-exemplaire)). Le contrôleur cherche donc le livre lui-même, avec [BookFinder](../../src/Api/BookFinder.php), un service simple qui rend le livre ou lève la 422 `Livre 999 introuvable.`. Un attribut `#[Map(transform: …)]` sur `bookId` serait du code mort : rien ne le lirait.

### Un sous-objet et `#[Map(target:)]`

```php
#[Map(target: Borrower::class)]
final class BorrowerInput
```

`$mapper->map($input->borrower)`, sans second argument, crée un objet de la classe donnée par `#[Map(target: …)]` : un `Borrower`. Sans cet attribut, le mapper ne sait pas quoi créer. Le même piège existe quand un DTO contient un sous-DTO et qu'on mappe le parent vers une entité : sans `#[Map]` sur le sous-DTO, le mapper copie le `BorrowerInput` tel quel dans la propriété, et l'entité le refuse (`Expected argument of type "App\Entity\Borrower", "App\Dto\BorrowerInput" given`), en erreur 500.

### Ce que le mapper ne fait pas

- **Il ne valide pas.** Les contraintes sont contrôlées par `#[MapRequestPayload]`, avant. Le mapper copie ce qu'on lui donne.
- **Il ne charge rien de la base seul.** Un identifiant ne devient une entité que par un transformateur.
- **Il n'enregistre rien.** `persist()` et `flush()` restent dans le contrôleur.
- **Il ne fournit pas les valeurs du serveur**, comme l'heure de création.

## À essayer

1. Remplacez un auteur sans `birthYear` : il revient à `null`.

   ```bash
   curl -X PUT http://localhost:8080/api/authors/16 -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' -d '{"name":"Marjane Satrapi"}'
   ```

2. Changez l'auteur d'un livre avec un `PUT`, en donnant un autre `authorId` : la réponse montre le nouvel auteur.
3. Dans `AuthorController::create()`, remplacez `new Author(…)` par `$author = $mapper->map($input, Author::class);` (ajoutez `ObjectMapperInterface $mapper` aux arguments). Lancez `symfony php bin/phpunit --filter testCreateReturns201WithLocation` : le test reçoit une 500, et l'en-tête `X-Debug-Exception` de sa sortie contient, encodée, la `TypeError` sur `$createdAt`. Remettez le fichier en place : `git checkout src/Controller/AuthorController.php`.
4. Dans `BorrowerInput.php`, retirez `#[Map(target: Borrower::class)]`, et lancez `symfony php bin/phpunit tests/Controller/LoanControllerTest.php` : chaque emprunt devient une erreur 500. Remettez le fichier en place.
5. Lancez `symfony php bin/phpunit tests/Api/AuthorIdTransformerTest.php`.

## Commandes officielles utilisées

```bash
composer require symfony/object-mapper
```

Le composant n'a pas de recette : il n'y a rien à configurer. Un transformateur est trouvé dans le conteneur par le nom de sa classe. Documentation officielle : [l'ObjectMapper](https://symfony.com/doc/8.2/object_mapper.html).

## À retenir

- `map($dto, $entity)` remplit une entité existante : c'est le cœur d'un `PUT`.
- `map($dto, Classe::class)` appelle le constructeur avec les propriétés du DTO. Il ne convient pas quand le constructeur demande une valeur du serveur, comme l'heure : ici, les créations passent par le constructeur.
- `#[Map(target: 'author', transform: …)]` fait d'un identifiant une entité, avec un service qui répond 422 si elle n'existe pas.
- Un sous-objet a besoin de `#[Map(target: …)]`, sinon le mapper ne sait pas quoi créer.
- Le mapper copie : il ne valide pas, ne charge rien seul et n'enregistre rien.
