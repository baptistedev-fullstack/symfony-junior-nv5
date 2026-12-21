# 3. Les entrées et `#[MapRequestPayload]`

## Ce que c'est

Un **DTO** (Data Transfer Object) est une petite classe qui décrit les données reçues, et rien d'autre : ici, le corps JSON d'une requête. Il porte les contraintes du Validator.

`#[MapRequestPayload]` est un attribut posé sur un argument d'une action. Avant d'appeler l'action, Symfony lit le corps de la requête, le **désérialise** dans le DTO avec le Serializer, puis le **valide**. L'action reçoit un objet propre, ou n'est jamais appelée : l'erreur est rendue à sa place.

`#[MapQueryString]` fait la même chose avec les paramètres de l'adresse (`?page=2&limit=10`).

## Pourquoi ça existe

Sans eux, chaque action ferait `json_decode()`, vérifierait que le résultat est un tableau, que chaque champ existe et a le bon type, puis appellerait le Validator, et rendrait chaque erreur à la main. C'est long, répété, et facile à oublier pour un champ. Avec un DTO, la forme attendue est écrite une fois, en PHP typé, et le même mécanisme rend toutes les erreurs.

Le DTO n'est pas l'entité. L'entité décrit ce qu'on garde en base ; le DTO décrit ce que le client a le droit d'envoyer. Un client ne choisit ni `id` ni `createdAt` : ils ne sont pas dans le DTO, il ne peut donc pas les écrire.

## Où le voir dans ce projet

- [src/Dto/AuthorInput.php](../../src/Dto/AuthorInput.php), [src/Dto/BookInput.php](../../src/Dto/BookInput.php), [src/Dto/LoanInput.php](../../src/Dto/LoanInput.php) et [src/Dto/BorrowerInput.php](../../src/Dto/BorrowerInput.php) : les corps reçus.
- [src/Api/MapJsonPayload.php](../../src/Api/MapJsonPayload.php) : `#[MapRequestPayload]` réglé une fois pour toutes les écritures.
- [src/Api/PaginationQuery.php](../../src/Api/PaginationQuery.php) et [src/Dto/BookFilter.php](../../src/Dto/BookFilter.php) : les paramètres lus par `#[MapQueryString]`.
- [translations/validators.fr.yaml](../../translations/validators.fr.yaml) : deux messages traduits par le projet.
- [tests/Api/ErrorFormatTest.php](../../tests/Api/ErrorFormatTest.php) : 400, 415, champ inconnu, erreur de type.

## Comment lire ce code

### Un DTO

```php
#[Map(target: Author::class)]
final class AuthorInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        public ?int $birthYear = null,
    ) {
    }
```

Les propriétés sont déclarées dans le constructeur, avec leur type. `string $name` sans valeur par défaut est **obligatoire** ; `?int $birthYear = null` est facultatif. Le type est le premier contrôle : `"name": 42` est refusé avant toute contrainte. `#[Map]` sert à l'ObjectMapper, voir [la fiche 4](04-object-mapper.md).

`NotBlank` seul accepte `"   "` : une chaîne d'espaces n'est pas vide. `normalizer: 'trim'` passe la valeur à `trim()` avant le contrôle, et `"   "` est refusé comme `""`. La valeur enregistrée, elle, reste telle qu'elle a été envoyée : `"  Colette "` garde ses espaces.

Une borne qui dépend de l'heure ne s'écrit pas dans un attribut : `AuthorInput::validateBirthYear()` est un `#[Assert\Callback]`, qui lit l'année courante dans l'horloge.

### Un réglage pour toutes les écritures

```php
final class MapJsonPayload extends MapRequestPayload
{
    public function __construct()
    {
        parent::__construct(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
```

Chaque écriture écrit simplement `#[MapJsonPayload] AuthorInput $input`. La classe hérite de `MapRequestPayload` : Symfony la traite comme lui. Les trois réglages sont expliqués ci-dessous.

### 400, 415 ou 422

| Ce que le client envoie | Code | `detail` |
|---|---|---|
| Un JSON mal formé : `{"name":` | 400 | `Requête invalide.` |
| Pas de `Content-Type`, ou `text/plain` | 415 | `Type de contenu non supporté.` |
| Un champ obligatoire absent, ou du mauvais type | 422 | `name: Cette valeur doit être de type string.` |
| Une valeur d'énumération inconnue : `"genre": "manga"` | 422 | `genre: Cette valeur est d'un type inattendu.` |
| Un champ inconnu : `"nickname"` | 422 | `nickname: Ce champ n'était pas attendu.` |
| Une contrainte violée : `"name": ""` | 422 | `name: Cette valeur ne doit pas être vide.` |
| Un JSON valide qui n'est pas un objet : `"abc"`, `null`, `[1]`, `42` | 422 | Un message par champ manquant : `name: Cette valeur doit être de type string.` |

La différence entre les trois codes :

- **400** : le serveur ne peut même pas lire le corps.
- **415** : le corps n'est pas dans un format accepté. `acceptFormat: 'json'` n'accepte que JSON : sans lui, Symfony accepterait aussi un formulaire ou du XML.
- **422** : le corps est lisible, mais son contenu est refusé. Le corps de l'erreur contient alors `violations`, la liste des champs refusés.

Pour 400 et 415, le `detail` est le titre de l'erreur suivi d'un point. Le message d'origine de Symfony est technique et en anglais (`Request payload contains invalid "json" data.`) : [ProblemNormalizer](../../src/Api/ProblemNormalizer.php) ne le montre pas. Voir [la fiche 5](05-erreurs-problem-json.md).

### Le piège du champ inconnu

Par défaut, un champ que le DTO ne connaît pas est **ignoré sans bruit** : `{"name": "X", "nickname": "Y"}` crée l'auteur, et `nickname` disparaît. Le client croit avoir envoyé un surnom. Une faute de frappe (`"birthyear"` au lieu de `"birthYear"`) passerait de la même façon.

| `serializationContext` | `{"name":"X","nickname":"Y"}` |
|---|---|
| Rien | 201, `nickname` ignoré |
| `allow_extra_attributes: false` | **500** : `ExtraAttributesException` n'est pas transformée en erreur client |
| `allow_extra_attributes: false` et `collect_extra_attributes_errors: true` | 422, une violation par champ inconnu |

Le deuxième réglage seul est un piège : il semble refuser les champs inconnus, mais il donne une erreur serveur. Il faut les deux. Le test `testUnknownFieldsAre422AtEveryLevel` de [LoanControllerTest](../../tests/Controller/LoanControllerTest.php) vérifie aussi un champ inconnu **dans** `borrower`.

Le message anglais `This attribute was not expected.` n'a pas de traduction française dans Symfony 8.2, pas plus que `This value was of an unexpected type.` (la valeur d'énumération inconnue). Le projet les traduit dans [validators.fr.yaml](../../translations/validators.fr.yaml).

### Une erreur de type arrête tout

Le DTO est rempli en deux passes. D'abord le Serializer crée l'objet : un type faux l'en empêche. Ensuite seulement, le Validator contrôle les contraintes. Si la première passe échoue, la seconde ne tourne pas.

```bash
curl -X POST http://localhost:8080/api/books -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' \
  -d '{"title":"","isbn":"978-2","year":"deux mille","genre":"manga","copies":0,"authorId":16}'
```

```text
year: Cette valeur doit être de type int.
genre: Cette valeur est d'un type inattendu.
```

Le titre vide, l'ISBN mal écrit et `copies: 0` ne sont pas signalés. Le client corrige `year` et `genre`, renvoie, et découvre trois nouvelles erreurs. Toutes les erreurs de **type** sortent ensemble, mais elles masquent les erreurs de **contrainte**. C'est une limite de Symfony, citée dans [le README](../../README.md#limites-connues).

### Un objet imbriqué

```php
final class LoanInput
{
    public function __construct(
        public int $bookId,
        #[Assert\Valid]
        public BorrowerInput $borrower,
    ) {
    }
}
```

Le Serializer remplit `borrower` avec un `BorrowerInput`, parce que c'est le type de la propriété. `#[Assert\Valid]` demande au Validator de contrôler aussi les contraintes de `BorrowerInput`. Sans lui, un email vide passerait. Les violations ont alors un chemin complet : `borrower.email`.

Un `borrower` absent, ou qui n'est pas un objet, donne `borrower: Cette valeur doit être de type App\Dto\BorrowerInput.` : le message de Symfony cite le nom de la classe PHP. C'est sans danger, mais le client apprend un détail interne qui ne le regarde pas.

### Ce que le DTO ne contrôle pas

Le DTO dit si `authorId` est un entier, pas si l'auteur existe : c'est le rôle de l'ObjectMapper et de son transformateur ([la fiche 4](04-object-mapper.md)), qui répond 422 `Auteur 999 introuvable.`. Il ne dit pas non plus si l'ISBN est déjà pris : le contrôleur le vérifie, et répond 409. **Le contrôleur vérifie l'ISBN avant de chercher l'auteur** : un livre qui a les deux défauts reçoit 409, et non 422.

### `#[MapQueryString]` et son 404 par défaut

```php
#[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] PaginationQuery $query = new PaginationQuery(),
```

Les paramètres de l'adresse remplissent `PaginationQuery`, puis le Validator contrôle `#[Assert\Range]`. Deux détails :

- **Par défaut, une validation qui échoue donne 404.** C'est surprenant : `?limit=500` n'est pas une ressource introuvable. `validationFailedStatusCode: 400` donne le code juste.
- **La valeur par défaut `= new PaginationQuery()`** sert quand l'adresse n'a aucun paramètre : `GET /api/authors` reçoit la page 1, de 20 éléments.

Les listes des livres et des emprunts ajoutent `skip_invalid_attributes`, qui ignore un filtre inutilisable au lieu de le refuser : voir [la fiche 6](06-pagination-et-filtres.md).

## À essayer

Avec l'API démarrée et `$JETON` défini :

1. Envoyez un JSON coupé, puis le même corps sans `Content-Type` :

   ```bash
   curl -X POST http://localhost:8080/api/authors -H "Authorization: Bearer $JETON" -H 'Content-Type: application/json' -d '{"name":'
   curl -X POST http://localhost:8080/api/authors -H "Authorization: Bearer $JETON" -d '{"name":"Colette"}'
   ```

   Sans `-H 'Content-Type: …'`, `curl -d` envoie `application/x-www-form-urlencoded` : 415.
2. Ajoutez un champ inconnu à un auteur, puis un champ inconnu dans `borrower` d'un emprunt.
3. Reprenez l'exemple de l'erreur de type, corrigez `year` et `genre`, et renvoyez : les trois autres erreurs apparaissent.
4. Dans `MapJsonPayload.php`, retirez `'collect_extra_attributes_errors' => true`, et lancez `symfony php bin/phpunit --filter testUnknownFieldIs422` : la réponse est une 500. Remettez le fichier en place.
5. Comparez `?limit=500` sur la liste des auteurs, et dans `AuthorController.php`, retirez `validationFailedStatusCode` de `#[MapQueryString]` : le code devient 404. Remettez le fichier en place.

## Commandes officielles utilisées

```bash
composer require symfony/serializer-pack symfony/validator
symfony console debug:validator 'App\Dto\BookInput'
```

`debug:validator` liste les contraintes de chaque propriété d'une classe. Documentation officielle : [associer le corps d'une requête à un objet](https://symfony.com/doc/8.2/controller.html#mapping-request-payload) et [le Validator](https://symfony.com/doc/8.2/validation.html).

## À retenir

- Un DTO décrit ce que le client a le droit d'envoyer ; `#[MapRequestPayload]` le remplit et le valide avant l'action.
- 400 : illisible. 415 : mauvais format. 422 : lisible mais refusé, avec `violations`.
- Un champ inconnu est ignoré par défaut. `allow_extra_attributes: false` seul donne une 500 : il faut aussi `collect_extra_attributes_errors: true`.
- Une erreur de type arrête le remplissage : les contraintes ne sont pas contrôlées, et le client ne voit pas tout d'un coup.
- `#[MapQueryString]` répond 404 par défaut quand la validation échoue : fixez `validationFailedStatusCode: 400`.
