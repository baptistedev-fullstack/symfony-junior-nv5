#!/usr/bin/env bash
# Usage : API_WRITE_TOKEN=<jeton> bash tests/verifier-api.sh
#
# La preuve du niveau : les erreurs de l'API sont les mêmes en prod qu'en test. Les tests PHPUnit tournent avec
# kernel.debug vrai ; en prod, sans le ProblemNormalizer, « detail » vaudrait « Not Found » et le message français
# serait perdu. Ce script le vérifie sur le vrai serveur, en prod.
#
# Il lance l'image du service app (docker compose up app doit avoir tourné) dans un conteneur jetable, avec
# APP_ENV=prod, APP_DEBUG=0 et FrankenPHP en mode worker (un seul worker), sur 127.0.0.1:8081, branché sur la base
# du service database. Puis, par curl : 404 (ressource et route inconnues), 405, 409, 415, 422 et 401 sans jeton,
# chacune en application/problem+json, avec le detail français attendu, sans trace ni class. Un 409 levé dans une
# transaction ferme l'EntityManager de Doctrine : l'écriture suivante, dans le même worker, doit réussir (201).
# « Le même worker » : les compteurs de redémarrages et de morts de FrankenPHP, et son journal, ne bougent pas.
#
# Chaque contrôle est affiché. Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue.
# Il supprime à la fin, même après un échec, le conteneur et les auteurs « controle-api-... » qu'il a créés, avec
# leurs livres et leurs emprunts. Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus et jq.
set -u

usage='Usage : API_WRITE_TOKEN=<jeton> bash tests/verifier-api.sh'
jeton="${API_WRITE_TOKEN:-}"
[ -n "$jeton" ] || { echo "ÉCHEC : API_WRITE_TOKEN est vide. $usage" >&2; exit 1; }
api='http://127.0.0.1:8081'

# docker compose lit le compose.yaml du projet, d'où que le script soit lancé.
cd "$(dirname "$0")/.." || exit 1

prefixe='controle-api-'
marque="$prefixe$(date +%s)-$$"

dossier="$(mktemp -d)" || { echo "ÉCHEC : mktemp a échoué." >&2; exit 1; }
conteneur=''

echec() {
  echo "ÉCHEC : $1" >&2
  shift
  for ligne in "$@"; do
    echo "  $ligne" >&2
  done
  exit 1
}

# « < /dev/null » : sans lui, docker compose exec lirait l'entrée du script.
sql() {
  docker compose exec -T database psql -U "${POSTGRES_USER:-app}" -d "${POSTGRES_DB:-app}" -v ON_ERROR_STOP=1 -qtA -c "$1" < /dev/null
}

# Le code de sortie reste celui du script, sauf si le nettoyage échoue après un succès.
nettoyer() {
  code=$?
  trap '' INT TERM HUP
  trap - EXIT
  if [ -n "$conteneur" ]; then
    # Après un échec, les journaux du serveur en prod aident à comprendre (ils ne contiennent pas le jeton).
    [ "$code" -eq 0 ] || { echo "--- journaux de $conteneur" >&2; docker logs --tail 40 "$conteneur" >&2 2>&1; }
    docker rm -f "$conteneur" > /dev/null || { echo "ÉCHEC : le conteneur $conteneur n'a pas pu être supprimé." >&2; [ "$code" -ne 0 ] || code=1; }
  fi
  sql "DELETE FROM book b USING author a WHERE a.id = b.author_id AND a.name LIKE '$prefixe%';
       DELETE FROM author WHERE name LIKE '$prefixe%'" > /dev/null \
    || { echo "ÉCHEC : nettoyage incomplet, il reste des données « $prefixe... »." >&2; [ "$code" -ne 0 ] || code=1; }
  rm -rf "$dossier"
  exit "$code"
}
trap nettoyer EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

echo "== Démarrage de l'API en prod sur $api =="
app="$(docker compose ps -q app)"
[ -n "$app" ] || echec "le service app ne tourne pas : lancez d'abord docker compose up -d --wait."
image="$(docker inspect --format '{{.Config.Image}}' "$app")" || echec "l'image du service app est introuvable."
reseau="$(docker inspect --format '{{range $nom, $r := .NetworkSettings.Networks}}{{$nom}} {{end}}' "$app" | cut -d ' ' -f 1)"
# La même base que le service app : on reprend son adresse plutôt que de la recopier ici.
base="$(docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$app" | sed -n 's/^DATABASE_URL=//p')"
[ -n "$base" ] || echec "DATABASE_URL est absente du service app."

# Nom fixe : un conteneur laissé par un lancement interrompu est remplacé, et le port 8081 libéré.
nom="$(docker inspect --format '{{.Name}}' "$app" | tr -d '/')-prod"
docker rm -f "$nom" > /dev/null 2>&1
# Sans montage du projet : c'est le code de l'image qui tourne, tel qu'il a été construit.
conteneur="$(docker run --detach --name "$nom" --network "$reseau" --publish 127.0.0.1:8081:80 \
  --env APP_ENV=prod --env APP_DEBUG=0 --env "APP_SECRET=$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')" \
  --env "DATABASE_URL=$base" --env "API_WRITE_TOKEN=$jeton" \
  --env 'FRANKENPHP_CONFIG=worker ./public/index.php 1' --env CADDY_GLOBAL_OPTIONS=metrics \
  "$image")" || echec "le conteneur de prod n'a pas démarré."
conteneur="$nom"

# Le temps que le worker démarre : les premiers essais échouent, sans rien afficher.
curl --silent --retry 15 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$api/api/books" \
  || echec "$api ne répond pas."

# admin <méthode> <chemin> -> corps de la réponse de l'interface d'administration de FrankenPHP, dans le conteneur.
admin() {
  docker exec "$conteneur" php -r '
    $contexte = stream_context_create(["http" => ["method" => $argv[1]]]);
    echo file_get_contents("http://localhost:2019".$argv[2], false, $contexte);' "$1" "$2" < /dev/null
}

# metrique <nom> -> $valeur : le compteur de FrankenPHP pour le worker, ou « absente ». FrankenPHP 1.13.5 n'écrit
# frankenphp_worker_restarts et frankenphp_worker_crashes qu'au premier redémarrage ou à la première mort du worker.
metrique() {
  valeur="$(admin GET /metrics | awk -v nom="$1" '$1 ~ "^"nom"[{]" { valeur = $2; vu = 1 } END { print vu ? valeur : "absente" }')"
}

# exiger_metrique <nom> -> $valeur, ou échec si la métrique manque : un nom changé dans une autre version de
# FrankenPHP ne doit pas donner une comparaison « absente = absente » qui ne prouve rien.
exiger_metrique() {
  metrique "$1"
  [ "$valeur" != absente ] || echec "métrique $1 absente de http://localhost:2019/metrics dans $conteneur."
}

# Lignes d'avertissement ou d'erreur de FrankenPHP dans le journal. Une mort du worker en écrit une
# (« unexpected termination, restarting »), quel que soit le nom de la métrique qui la compte.
alertes_frankenphp() {
  docker logs "$conteneur" 2>&1 | grep -cE '"level":"(warn|error)".*"logger":"frankenphp"'
}

# Le relevé de départ, pris après le redémarrage voulu : FrankenPHP peut encore journaliser ce redémarrage un peu plus
# tard. On attend que le nombre d'avertissements ne bouge plus pendant une seconde (dix secondes au plus).
alertes_stables() {
  precedent="$(alertes_frankenphp)"
  for _ in 1 2 3 4 5 6 7 8 9 10; do
    sleep 1
    courant="$(alertes_frankenphp)"
    if [ "$courant" = "$precedent" ]; then
      break
    fi
    precedent="$courant"
  done
  echo "$precedent"
}

# requete <méthode> <chemin> [options de curl...] -> statut dans $statut, en-têtes et corps dans $dossier.
requete() {
  methode="$1"
  chemin="$2"
  shift 2
  statut="$(curl --silent --show-error --max-time 30 -D "$dossier/entetes" -o "$dossier/corps" -w '%{http_code}' \
    -X "$methode" "$@" "$api$chemin")" \
    || echec "curl a échoué (code $?) pour : $methode $chemin"
}

# Avec le jeton et un corps JSON.
ecrire() {
  requete "$1" "$2" -H "Authorization: Bearer $jeton" -H 'Content-Type: application/json' --data-binary "$3"
}

entete() {
  grep -i "^$1:" "$dossier/entetes" | head -n 1 | sed "s/^[^:]*: *//" | tr -d '\r'
}

champ() {
  jq -r "$1" "$dossier/corps" 2> /dev/null || echo "(corps illisible : $(head -c 200 "$dossier/corps"))"
}

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

# probleme <libellé> <statut> <titre> <detail> : la dernière réponse est un problème complet, sans débogage.
probleme() {
  verifier "$1 : statut" "$2" "$statut"
  verifier "$1 : Content-Type" application/problem+json "$(entete content-type)"
  verifier "$1 : type, title, status" "about:blank|$3|$2" "$(champ '[.type, .title, (.status | tostring)] | join("|")')"
  verifier "$1 : detail" "$4" "$(champ .detail)"
  verifier "$1 : ni trace ni class" "false false" "$(champ '[has("trace"), has("class")] | map(tostring) | join(" ")')"
}

exiger_metrique frankenphp_total_workers
verifier "workers FrankenPHP" 1 "$valeur"

echo "== 404 =="
requete GET /api/books/999999
probleme "livre inconnu" 404 'Ressource introuvable' 'Livre introuvable.'
requete GET /api/rien
probleme "route inconnue" 404 'Ressource introuvable' 'Ressource introuvable.'

echo "== 405 =="
requete DELETE /api/books
probleme "méthode refusée" 405 'Méthode non autorisée' 'Méthode non autorisée.'
verifier "405 : en-tête Allow" "GET, POST" "$(entete allow)"

echo "== 401 =="
requete POST /api/authors -H 'Content-Type: application/json' --data-binary "{\"name\":\"$marque\"}"
probleme "écriture sans jeton" 401 'Authentification requise' "Jeton d'accès requis."
verifier "401 : WWW-Authenticate" Bearer "$(entete www-authenticate)"

echo "== 415 =="
requete POST /api/authors -H "Authorization: Bearer $jeton" -H 'Content-Type: text/plain' --data-binary "{\"name\":\"$marque\"}"
probleme "corps en text/plain" 415 'Type de contenu non supporté' 'Type de contenu non supporté.'

echo "== 422 =="
ecrire POST /api/loans '{"bookId":999999,"borrower":{"name":"Inès Moreau","email":"ines@example.com"}}'
probleme "livre inconnu dans un emprunt" 422 'Données invalides' 'Livre 999999 introuvable.'
ecrire POST /api/authors '{"name":""}'
probleme "auteur sans nom" 422 'Données invalides' 'name: Cette valeur ne doit pas être vide.'
verifier "auteur sans nom : violation" "name|Cette valeur ne doit pas être vide." "$(champ '.violations[0] | [.propertyPath, .title] | join("|")')"

# ISBN-13 valide : les 12 chiffres donnés, puis la clé de contrôle (poids 1 et 3 en alternance).
isbn() {
  somme=0
  for i in 0 1 2 3 4 5 6 7 8 9 10 11; do
    chiffre="${1:$i:1}"
    if [ $((i % 2)) -eq 0 ]; then somme=$((somme + chiffre)); else somme=$((somme + 3 * chiffre)); fi
  done
  echo "$1$(((10 - somme % 10) % 10))"
}
# Comme verifier-postgresql.sh : 979, puis 8 chiffres tirés de l'heure et du numéro du processus, un ISBN neuf à chaque
# lancement. Le 12e chiffre vaut 3 ici, 1 ou 2 là-bas : les deux scripts ne tirent jamais le même.
base="$(printf '979%05d%03d' $(($(date +%s) % 100000)) $(($$ % 1000)))"

echo "== 409, puis une écriture dans le même worker =="
ecrire POST /api/authors "{\"name\":\"$marque\"}"
verifier "création de l'auteur" 201 "$statut"
auteur="$(champ .id)"
ecrire POST /api/books "{\"title\":\"Livre $marque\",\"isbn\":\"$(isbn "${base}3")\",\"year\":2026,\"genre\":\"novel\",\"copies\":1,\"authorId\":$auteur}"
verifier "création du livre à un exemplaire" 201 "$statut"
livre="$(champ .id)"
emprunt='{"bookId":'"$livre"',"borrower":{"name":"Inès Moreau","email":"ines@example.com"}}'
ecrire POST /api/loans "$emprunt"
verifier "premier emprunt" 201 "$statut"
premier="$(champ .id)"
# Un redémarrage voulu, avant la preuve : frankenphp_worker_restarts existe alors, et un nom changé fait échouer.
admin POST /frankenphp/workers/restart > /dev/null || echec "le redémarrage des workers par l'interface d'administration a échoué."
curl --silent --retry 15 --retry-delay 1 --retry-all-errors --max-time 10 -o /dev/null "$api/api/books" \
  || echec "$api ne répond plus après le redémarrage des workers."
exiger_metrique frankenphp_worker_restarts
verifier "redémarrage voulu compté" 1 "$valeur"
redemarrages="$valeur"
# Les morts imprévues sont comptées à part ; la métrique n'existe qu'après la première. Le journal la double.
metrique frankenphp_worker_crashes
morts="$valeur"
alertes="$(alertes_stables)"
# Levée dans wrapInTransaction() : Doctrine annule la transaction et ferme l'EntityManager.
ecrire POST /api/loans "$emprunt"
probleme "dernier exemplaire déjà emprunté" 409 'Conflit' 'Aucun exemplaire disponible pour ce livre.'
requete POST "/api/loans/$premier/return" -H "Authorization: Bearer $jeton"
verifier "retour, après le 409" 200 "$statut"
ecrire POST /api/loans "$emprunt"
verifier "nouvel emprunt, après le 409" 201 "$statut"
# Un worker relancé repartirait d'un EntityManager neuf, et le contrôle ne prouverait rien.
exiger_metrique frankenphp_worker_restarts
verifier "worker jamais redémarré pendant ces trois requêtes" "$redemarrages" "$valeur"
metrique frankenphp_worker_crashes
verifier "worker jamais mort pendant ces trois requêtes (frankenphp_worker_crashes)" "$morts" "$valeur"
verifier "aucun avertissement de FrankenPHP pendant ces trois requêtes" "$alertes" "$(alertes_frankenphp)"
requete DELETE "/api/authors/$auteur" -H "Authorization: Bearer $jeton"
probleme "auteur qui a encore des livres" 409 'Conflit' "Cet auteur a encore des livres : supprimez-les d'abord."

echo "OK : les erreurs de l'API sont conformes en prod."
