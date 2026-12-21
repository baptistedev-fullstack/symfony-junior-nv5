# 5. Les erreurs en `problem+json`

## Ce que c'est

La [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) (« Problem Details for HTTP APIs ») définit un format commun pour les erreurs d'une API : un objet JSON servi avec le type `application/problem+json`. Ses champs :

| Champ | Sens | Ici |
|---|---|---|
| `type` | Une adresse qui identifie le genre d'erreur | Toujours `about:blank` : le code HTTP suffit |
| `title` | Un résumé court, le même pour toutes les erreurs de ce genre | `Ressource introuvable`, `Conflit`… |
| `status` | Le code HTTP, recopié dans le corps | `404`, `409`… |
| `detail` | L'explication de **cette** erreur | `Livre introuvable.` |
| `instance` | L'adresse de cette occurrence | Pas utilisé |

La RFC permet d'ajouter des champs. Ce projet en ajoute un seul, `violations`, pour une 422 de validation : la liste des champs refusés, avec `propertyPath` et `title`.

```json
{"type":"about:blank","title":"Ressource introuvable","status":404,"detail":"Livre introuvable."}
```

## Pourquoi ça existe

Un client doit pouvoir traiter toutes les erreurs avec le même code : lire `status`, afficher `detail`, parcourir `violations`. Si chaque erreur avait sa forme (du HTML pour un 404, du texte pour un 401, du JSON pour un 422), le client devrait deviner. Une norme évite aussi d'inventer un format, et les outils la connaissent.

Ce projet s'engage sur trois points, pour **toute** réponse d'erreur sous `/api` :

- le type `application/problem+json`, quel que soit l'en-tête `Accept` du client ;
- un corps en français, avec les titres fixes du tableau [plus bas](#le-catalogue-des-erreurs) ;
- **le même corps en développement, en test et en production**, sans `class`, `trace`, `hint` ni `template`.

## Où le voir dans ce projet

- [src/Api/ProblemNormalizer.php](../../src/Api/ProblemNormalizer.php) : le décorateur qui écrit le corps de toutes les erreurs.
- [src/Api/ApiFormatListener.php](../../src/Api/ApiFormatListener.php) : le format `json` fixé avant le routeur.
- [src/Security/ProblemAuthenticationResponder.php](../../src/Security/ProblemAuthenticationResponder.php) : les 401, qui ne passent pas par le rendu d'erreur.
- [src/Library/NoCopyAvailable.php](../../src/Library/NoCopyAvailable.php) : une exception métier rendue en 409 par `#[WithHttpStatus]`.
- [tests/Api/ProblemNormalizerTest.php](../../tests/Api/ProblemNormalizerTest.php) : le même corps avec et sans debug.
- [tests/Api/ErrorCatalogTest.php](../../tests/Api/ErrorCatalogTest.php) : chaque erreur du contrat, produite par une vraie requête.
- [tests/verifier-api.sh](../../tests/verifier-api.sh) : les mêmes erreurs, sur le vrai serveur en production.

## Comment lire ce code

### Le rendu natif de Symfony 8.2

Quand une exception sort d'une action, Symfony la confie à un **rendu d'erreur**. Si le Serializer est installé, c'est `SerializerErrorRenderer`. Il demande le corps au service `serializer.normalizer.problem`, et, **nouveauté de Symfony 8.2**, sert ce corps en `application/problem+json` dès qu'il contient `type`, `title` et `status`. Il n'y a rien à configurer.

Le format de sortie suit `Request::getPreferredFormat()` : d'abord le format fixé sur la requête, sinon l'en-tête `Accept`, sinon HTML.

Une exception qui n'est pas une `HttpException` donne une 500. Pour qu'une exception métier donne un autre code, `#[WithHttpStatus]` :

```php
#[WithHttpStatus(409)]
final class NoCopyAvailable extends \RuntimeException
```

L'écouteur d'erreurs de Symfony (`ErrorListener`) la remplace par une `HttpException` 409 qui garde son message, `Aucun exemplaire disponible pour ce livre.`. `LoanService` n'a pas à connaître HTTP.

### Le piège : le corps change en production

Sans rien faire, le corps dépend de `kernel.debug`, qui vaut vrai en développement **et en test**, faux en production. Pour `throw new NotFoundHttpException('Livre introuvable.')` :

| Environnement | Corps rendu par Symfony, sans le décorateur |
|---|---|
| Développement et test | `{"type":"https://tools.ietf.org/html/rfc2616#section-10","title":"An error occurred","status":404,"detail":"Livre introuvable.","class":"Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException","trace":[…]}` |
| Production | `{"type":"https://tools.ietf.org/html/rfc2616#section-10","title":"An error occurred","status":404,"detail":"Not Found"}` |

Les barres obliques sont écrites ici en clair pour la lecture : dans les octets reçus, Symfony les échappe (`https:\/\/tools.ietf.org…`).

En production, `detail` devient le texte du code HTTP (`Not Found`), et le message français est perdu. En développement et en test, le corps contient la classe et la pile d'appels. **Les tests verraient le message français et passeraient, alors que la production rendrait autre chose.** C'est le piège principal de ce niveau.

### Le décorateur

Le projet **décore** le service `serializer.normalizer.problem` : il le remplace par sa propre classe, qui reçoit l'original et l'appelle.

```php
#[AsDecorator('serializer.normalizer.problem')]
final readonly class ProblemNormalizer implements NormalizerInterface, SerializerAwareInterface
{
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $problem = $this->inner->normalize($data, $format, ['debug' => false] + $context);
        // ...
        $problem['type'] = 'about:blank';
        $problem['title'] = $title;
```

Trois étapes :

1. **Il appelle l'original avec `debug` faux**, quel que soit l'environnement : jamais de `class` ni de `trace`. Le corps a la même forme partout.
2. **Il fixe `type` et `title`** : `about:blank`, et le titre français du code, pris dans la constante `TITLES`.
3. **Il choisit `detail`** : le message de l'exception, s'il est fait pour le client ; sinon le titre suivi d'un point (`Erreur interne.`). Une 422 de validation garde le `detail` de Symfony, qui liste les violations.

Un message est « fait pour le client » s'il vient d'une `HttpException` de code inférieur à 500, levée par le projet : `Livre introuvable.`, `Un livre a déjà cet ISBN.`. Trois cas sont écartés, car leur message est technique et en anglais :

- une 415 (`Unsupported format, "txt" must be explicitly listed in "acceptFormat".`) ;
- une erreur levée par le routeur (`No route found for "GET http://localhost/api/nope"`) ;
- une erreur levée par le Serializer pendant le décodage (`Request payload contains invalid "json" data.`).

Et le message d'une 500 n'est **jamais** montré : il peut contenir un nom de table, un chemin ou un secret. [ProblemNormalizerTest](../../tests/Api/ProblemNormalizerTest.php) vérifie qu'une `RuntimeException('secret')` donne `Erreur interne.`.

Enfin, le décorateur retire de chaque violation `template` (le message anglais d'origine) et `parameters.hint` (une aide technique, comme la liste des valeurs d'une énumération ou le nom d'une classe).

### L'écouteur de format

Il reste un trou. Une route inconnue (404) et une méthode non prévue (405) sont levées par le **routeur**, avant qu'une route soit trouvée. À ce moment, la requête n'a pas de format, et sans `Accept: application/json`, Symfony répond en HTML.

```php
#[AsEventListener(event: KernelEvents::REQUEST, priority: 64)]
final class ApiFormatListener
{
    public function __invoke(RequestEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if ('/api' === $path || str_starts_with($path, '/api/')) {
            $event->getRequest()->setRequestFormat('json');
        }
    }
}
```

L'écouteur tourne à chaque requête, avec la **priorité 64**, avant celui du routeur (`RouterListener`, priorité 32). Il fixe le format `json` pour tout ce qui est sous `/api`. Le format de la requête passe avant `Accept` : même un navigateur qui demande du HTML reçoit du `problem+json`. Le 405 garde son en-tête `Allow`. [ApiFormatListenerTest](../../tests/Api/ApiFormatListenerTest.php) vérifie la priorité.

### Les 401, à part

Un 401 ne passe pas par le rendu d'erreur : il est produit par le pare-feu, avant l'action. Par défaut, il est en `text/plain`. [ProblemAuthenticationResponder](../../src/Security/ProblemAuthenticationResponder.php) construit le même corps à la main, avec le titre pris dans `ProblemNormalizer::TITLES`. Voir [la fiche 7](07-jeton-d-ecriture.md).

### Le catalogue des erreurs

| Code | `title` | Quand | Exemple de `detail` |
|---|---|---|---|
| 400 | `Requête invalide` | JSON mal formé ; paramètre de liste refusé | `Requête invalide.` ; `limit: Cette valeur doit être comprise entre 1 et 50.` |
| 401 | `Authentification requise` | Jeton absent ou faux | `Jeton d'accès requis.` ; `Jeton d'accès invalide.` |
| 403 | `Accès refusé` | Prévu, jamais produit : un jeton valide a tous les droits | |
| 404 | `Ressource introuvable` | Identifiant inconnu ; route inconnue | `Livre introuvable.` ; `Ressource introuvable.` |
| 405 | `Méthode non autorisée` | Méthode non prévue, avec `Allow` | `Méthode non autorisée.` |
| 409 | `Conflit` | ISBN pris ; ressource encore utilisée ; plus d'exemplaire ; déjà rendu | `Aucun exemplaire disponible pour ce livre.` |
| 415 | `Type de contenu non supporté` | Corps qui n'est pas du JSON | `Type de contenu non supporté.` |
| 422 | `Données invalides` | Corps refusé, avec `violations` ; identifiant inconnu dans un corps | `name: Cette valeur ne doit pas être vide.` ; `Auteur 999 introuvable.` |
| 500 et plus | `Erreur interne` | Une erreur du serveur | `Erreur interne.` |

Chaque ligne du contrat [openapi.yaml](../openapi.yaml) qui documente une erreur a son cas dans [ErrorCatalogTest](../../tests/Api/ErrorCatalogTest.php), avec le `detail` exact attendu : voir [la fiche 8](08-contrat-openapi.md).

### La preuve en production

Les tests PHPUnit tournent avec `kernel.debug` vrai : ils ne peuvent pas prouver ce que rend la production. [verifier-api.sh](../../tests/verifier-api.sh) lance l'image Docker en production (`APP_ENV=prod`, `APP_DEBUG=0`) et vérifie, par `curl`, les codes 401, 404, 405, 409, 415 et 422 : type, titre, `detail` français, ni `trace` ni `class`. Si l'on retire le décorateur, ce script échoue dès la première erreur, sur le titre : `An error occurred` au lieu de `Ressource introuvable`. Le corps reçu montre aussi `"detail":"Not Found"`. Voir [ci-cd.md](../ci-cd.md#le-contrôle-des-erreurs-en-production).

Le même script vérifie aussi qu'après un 409 levé dans une transaction, l'écriture suivante réussit dans le même worker FrankenPHP : Doctrine ferme l'EntityManager après l'exception, et DoctrineBundle le remet à zéro entre deux requêtes. Voir [docker.md](../docker.md#le-mode-worker).

## À essayer

1. Demandez une route inconnue comme le ferait un navigateur : la réponse reste du JSON.

   ```bash
   curl -i -H 'Accept: text/html' http://localhost:8080/api/nope
   ```

2. Essayez `DELETE /api/books` et lisez l'en-tête `Allow`.
3. Retirez le décorateur, pour voir le corps natif de Symfony. Dans `ProblemNormalizer.php`, ajoutez `use Symfony\Component\DependencyInjection\Attribute\Exclude;` aux `use`, et `#[Exclude]` juste au-dessus de `#[AsDecorator(…)]`. `#[Exclude]` retire la classe des services : le décorateur n'existe plus, et Symfony garde son normaliseur d'origine.

   ```bash
   curl -s http://localhost:8080/api/books/999999 | jq -c 'keys'
   ```

   ```text
   ["class","detail","status","title","trace","type"]
   ```

   Le conteneur tourne en développement : le corps contient `class` et `trace`, et `title` vaut `An error occurred`. Lancez ensuite `symfony php bin/phpunit tests/Api/ErrorCatalogTest.php` : 32 cas sur 47 échouent, d'abord sur le `type`, par exemple `https://tools.ietf.org/html/rfc2616#section-10` au lieu de `about:blank`. Remettez le fichier en place : `git checkout src/Api/ProblemNormalizer.php`.

   Ne vous contentez pas de mettre `#[AsDecorator(…)]` en commentaire. La classe resterait un service, enregistré comme normaliseur du Serializer, mais `#[AutowireDecorated]` n'aurait plus rien à injecter : le constructeur recevrait `null`, et le Serializer ne se construirait plus (`TypeError` : `null given`). Ce ne sont pas seulement les erreurs qui échouent : toute réponse JSON, succès compris, devient une 500. `GET /api/books` échoue comme `GET /api/books/999999`, et le rendu de l'erreur échoue à son tour, puisqu'il passe par le même Serializer.
4. Lancez la preuve en production (l'API doit tourner dans Docker) :

   ```bash
   API_WRITE_TOKEN=mon-jeton-de-dev bash tests/verifier-api.sh
   ```

## Commandes officielles utilisées

```bash
symfony console debug:container serializer.normalizer.problem
symfony console debug:event-dispatcher kernel.request
```

La première montre que le service est décoré par `App\Api\ProblemNormalizer`. La seconde liste les écouteurs de `kernel.request` avec leur priorité : `ApiFormatListener` à 64, avant `RouterListener` à 32. Documentation officielle : [les pages d'erreur et le rendu des erreurs](https://symfony.com/doc/8.2/controller/error_pages.html) et [la décoration de services](https://symfony.com/doc/8.2/service_container/service_decoration.html).

## À retenir

- La RFC 9457 donne une forme commune aux erreurs : `type`, `title`, `status`, `detail`, plus `violations` ici.
- Symfony 8.2 sert ses erreurs en `application/problem+json`, sans configuration.
- Sans précaution, le corps change avec `kernel.debug` : message français en test, `Not Found` en production. Les tests ne le voient pas.
- Le décorateur de `serializer.normalizer.problem` rend le même corps partout, et ne montre que les messages faits pour le client.
- L'écouteur de priorité 64 couvre les erreurs du routeur ; `verifier-api.sh` prouve le tout en production.
