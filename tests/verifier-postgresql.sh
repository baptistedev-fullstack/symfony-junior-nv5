#!/usr/bin/env bash
# Usage : API_WRITE_TOKEN=<jeton du serveur> bash tests/verifier-postgresql.sh <adresse de l'API>
#
# Vérifie l'API réellement servie, avec sa vraie base PostgreSQL et un vrai client HTTP : liste paginée avec Link,
# création d'un auteur et d'un livre, emprunt, retour, puis dix emprunts simultanés du dernier exemplaire d'un livre
# (un seul passe, les neuf autres reçoivent 409), et accord du mapping avec le schéma. Les tests PHPUnit couvrent
# le détail.
#
# Chaque contrôle est affiché. Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue.
# Un échec de curl ou de Docker est aussi un échec : le script ne peut pas réussir sans réponse.
#
# Il supprime à la fin, même après un échec, les auteurs « controle-postgresql-... » qu'il a créés, avec leurs livres
# et leurs emprunts. Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors) et jq.
set -u

usage='Usage : API_WRITE_TOKEN=<jeton> bash tests/verifier-postgresql.sh http://localhost:8080'
api="${1:?$usage}"
api="${api%/}"
jeton="${API_WRITE_TOKEN:-}"
[ -n "$jeton" ] || { echo "ÉCHEC : API_WRITE_TOKEN est vide. $usage" >&2; exit 1; }

# docker compose lit le compose.yaml du projet, d'où que le script soit lancé.
cd "$(dirname "$0")/.." || exit 1

prefixe='controle-postgresql-'
marque="$prefixe$(date +%s)-$$"

dossier="$(mktemp -d)" || { echo "ÉCHEC : mktemp a échoué." >&2; exit 1; }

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

# Les emprunts partent avec leur livre (ON DELETE CASCADE), puis les auteurs sans livre.
# Le code de sortie reste celui du script, sauf si le nettoyage échoue après un succès.
nettoyer() {
  code=$?
  trap '' INT TERM HUP
  trap - EXIT
  # Les curl lancés en arrière-plan ne doivent plus écrire pendant la suppression.
  wait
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

curl --silent --show-error --retry 10 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$api/api/books" \
  || echec "$api ne répond pas."

# requete <méthode> <chemin> [corps JSON] -> statut dans $statut, en-têtes dans $dossier/entetes, corps dans $dossier/corps.
# Le jeton est toujours envoyé : les emprunts ne se lisent qu'avec lui. curl ne suit pas les redirections.
requete() {
  set -- "$1" "$2" "${3-}"
  if [ -n "$3" ]; then
    statut="$(curl --silent --show-error --max-time 30 -D "$dossier/entetes" -o "$dossier/corps" -w '%{http_code}' \
      -X "$1" -H "Authorization: Bearer $jeton" -H 'Content-Type: application/json' --data-binary "$3" "$api$2")" \
      || echec "curl a échoué (code $?) pour : $1 $2"
  else
    statut="$(curl --silent --show-error --max-time 30 -D "$dossier/entetes" -o "$dossier/corps" -w '%{http_code}' \
      -X "$1" -H "Authorization: Bearer $jeton" "$api$2")" \
      || echec "curl a échoué (code $?) pour : $1 $2"
  fi
}

# Valeur d'un en-tête de la dernière réponse, sans retour chariot.
entete() {
  grep -i "^$1:" "$dossier/entetes" | head -n 1 | sed "s/^[^:]*: *//" | tr -d '\r'
}

# Champ du corps JSON de la dernière réponse (filtre jq).
champ() {
  jq -r "$1" "$dossier/corps" 2> /dev/null || echo "(corps illisible : $(head -c 200 "$dossier/corps"))"
}

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

verifier_sql() {
  recu="$(sql "$3")" || echec "$1" "la base n'a pas répondu"
  verifier "$1" "$2" "$recu"
}

# ISBN-13 valide : les 12 chiffres donnés, puis la clé de contrôle (poids 1 et 3 en alternance).
isbn() {
  somme=0
  for i in 0 1 2 3 4 5 6 7 8 9 10 11; do
    chiffre="${1:$i:1}"
    if [ $((i % 2)) -eq 0 ]; then somme=$((somme + chiffre)); else somme=$((somme + 3 * chiffre)); fi
  done
  echo "$1$(((10 - somme % 10) % 10))"
}
# 979 puis 9 chiffres tirés de l'heure et du numéro du processus : un ISBN neuf à chaque lancement.
base="$(printf '979%05d%04d' $(($(date +%s) % 100000)) $(($$ % 10000)))"

echo "== Liste des livres =="
requete GET '/api/books?limit=2'
verifier "liste des livres" 200 "$statut"
case "$(entete link)" in
  *'rel="first"'*) echo "OK : en-tête Link présent" ;;
  *) echec "en-tête Link" "attendu : un lien rel=\"first\"" "reçu    : $(entete link)" ;;
esac

echo "== Auteur et livre =="
requete POST /api/authors "{\"name\":\"$marque\"}"
verifier "création de l'auteur" 201 "$statut"
auteur="$(champ .id)"
requete POST /api/books "{\"title\":\"Livre $marque\",\"isbn\":\"$(isbn "${base%?}1")\",\"year\":2026,\"genre\":\"novel\",\"copies\":2,\"authorId\":$auteur}"
verifier "création du livre" 201 "$statut"
livre="$(champ .id)"
verifier "Location du livre" "/api/books/$livre" "$(entete location)"

echo "== Emprunt et retour =="
requete POST /api/loans "{\"bookId\":$livre,\"borrower\":{\"name\":\"Inès Moreau\",\"email\":\"ines@example.com\"}}"
verifier "emprunt" 201 "$statut"
emprunt="$(champ .id)"
verifier "statut de l'emprunt" ongoing "$(champ .status)"
requete GET "/api/loans/$emprunt"
verifier "lecture de l'emprunt, avec le jeton" 200 "$statut"
requete POST "/api/loans/$emprunt/return"
verifier "retour" 200 "$statut"
verifier "statut après le retour" returned "$(champ .status)"
verifier_sql "date de retour en base" 1 "SELECT count(*) FROM loan WHERE id = $emprunt AND returned_at IS NOT NULL"

echo "== Dix emprunts simultanés du dernier exemplaire =="
requete POST /api/books "{\"title\":\"Course $marque\",\"isbn\":\"$(isbn "${base%?}2")\",\"year\":2026,\"genre\":\"novel\",\"copies\":1,\"authorId\":$auteur}"
verifier "création du livre à un exemplaire" 201 "$statut"
course="$(champ .id)"
for n in 1 2 3 4 5 6 7 8 9 10; do
  curl --silent --show-error --max-time 30 -o "$dossier/course-$n.json" -w '%{http_code}\n' -X POST \
    -H "Authorization: Bearer $jeton" -H 'Content-Type: application/json' \
    --data-binary "{\"bookId\":$course,\"borrower\":{\"name\":\"Lecteur $n\",\"email\":\"lecteur$n@example.com\"}}" \
    "$api/api/loans" > "$dossier/course-$n.statut" 2> "$dossier/course-$n.erreur" &
done
wait
statuts="$(cat "$dossier"/course-*.statut | sort | uniq -c | awk '{print $2 " x" $1}' | paste -sd ' ' -)"
verifier "statuts des dix emprunts" "201 x1 409 x9" "$statuts"
detail="$(for f in "$dossier"/course-*.json; do jq -r 'select(.status == 409) | .detail' "$f"; done | sort -u)"
verifier "message des refus" "Aucun exemplaire disponible pour ce livre." "$detail"
verifier_sql "emprunts du livre en base" 1 "SELECT count(*) FROM loan WHERE book_id = $course"

echo "== Schéma de la base =="
docker compose exec -T app php bin/console doctrine:schema:validate > "$dossier/schema" 2>&1 < /dev/null \
  || echec "doctrine:schema:validate a échoué." "$(cat "$dossier/schema")"
echo "OK : le mapping et le schéma de PostgreSQL s'accordent"

echo "OK : tous les contrôles de l'API passent."
