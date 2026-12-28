#!/usr/bin/env bash
# Prépare les données de l'instance de démonstration :
#   1. démarre la pile de préparation (PostgreSQL jetable sur 127.0.0.1:5435, docker-compose.prepa.yml) ;
#   2. lance `php bin/console app:demo:preparer` (env dev) : liste des projets, profils, collecte et historique par
#      version, avec le compte SonarQube de LECTURE de la démo (DEMO_SONAR_URL / DEMO_SONAR_TOKEN) ;
#   3. exporte les tables de collecte vers docker/demo/donnees/demo.sql.gz (chargé par restaurer-demo.sh).
#
# À lancer depuis l'HÔTE. Deux modes de collecte, choisis automatiquement :
#   - natif      : `php` et vendor/ sont présents (poste de développement) : la commande tourne sur l'hôte ;
#   - conteneurs : sinon (serveur : ni PHP ni vendor/) : le code du dépôt (git archive HEAD) est copié dans un dossier
#                  jetable (.preparation/), ses dépendances installées avec les outils de développement par le conteneur
#                  composer, et la commande tourne dans le conteneur PHP de la démo, en réseau « hôte » (son 127.0.0.1
#                  est celui de l'hôte, où la pile de préparation est publiée). Linux uniquement. La version préparée est
#                  celle du dépôt (HEAD) : sur le serveur, la version déployée (tag).
# Ne démarre AUCUN cron et n'écrit jamais dans la base de développement ni de production : la commande refuse toute
# connexion autre que le port 5435 de la pile de préparation (garde-fou conservé dans les deux modes).
#
# Usage : bash docker/demo/preparer-donnees.sh [options]
#   --reinitialiser         détruit la base de préparation (volume compris) avant de recommencer
#   --projet <clé>          ne collecter que ce projet (répétable)
#   --tag <préfixe>         préfixe de tag SonarQube (défaut : ma-moulinette)
#   --sans-historique       ne pas reconstruire l'historique par version
#   --liste-seulement       afficher les projets retenus, sans collecte ni export
#   --sans-export           collecter sans écrire demo.sql.gz
#   --export-seulement      réexporter la base de préparation telle quelle, sans relancer la collecte
#   --conteneur             forcer la collecte dans des conteneurs (défaut automatique si php ou vendor/ manquent)
#   --natif                 forcer la collecte sur l'hôte
#
# DEMO_PREPA_POSTGRES_PASSWORD / DEMO_PREPA_DB_USER_PASSWORD (pile jetable) sont générées dans .env si elles manquent ;
# la base de préparation est alors recréée (son ancien mot de passe est perdu).
set -euo pipefail
# Git Bash (Windows) convertit sinon les chemins passés à docker (et mélange les listes « source:cible ») ; sans effet sous
# Linux. Limité aux appels docker : git, lui, a besoin de cette conversion.
docker() { MSYS_NO_PATHCONV=1 command docker "$@"; }

ici="$(cd "$(dirname "$0")" && pwd)"
racine="$(cd "$ici/../.." && pwd)"
cd "$ici"

P=(docker compose -f docker-compose.prepa.yml)
reinit=0
export_donnees=1
collecter=1
forcer=""
args=()

while [ $# -gt 0 ]; do
    case "$1" in
        --reinitialiser) reinit=1 ;;
        --conteneur) forcer=conteneur ;;
        --natif) forcer=natif ;;
        --sans-export) export_donnees=0 ;;
        --export-seulement) collecter=0 ;;
        --liste-seulement) args+=("$1"); export_donnees=0 ;;
        --sans-historique) args+=("$1") ;;
        --projet|--tag)
            [ $# -ge 2 ] || { echo "Valeur manquante pour $1" >&2; exit 2; }
            args+=("$1=$2"); shift ;;
        *) echo "Option inconnue : $1" >&2; exit 2 ;;
    esac
    shift
done

[ -f .env ] || { echo "docker/demo/.env introuvable (copier .env.exemple)." >&2; exit 2; }
# shellcheck disable=SC1091
. ./commun-demo.sh
demo_droits_env .env
set -a
# shellcheck disable=SC1091
. ./.env
set +a

# Mots de passe de la pile jetable : générés s'ils manquent (le déploiement conserve les variables DEMO_* qu'il ne génère pas).
# Le volume existant a été initialisé avec l'ancien mot de passe, perdu : la base de préparation est alors recréée.
for v in DEMO_PREPA_POSTGRES_PASSWORD DEMO_PREPA_DB_USER_PASSWORD; do
    if [ -z "${!v:-}" ]; then
        val="$(openssl rand -hex 24)"
        ( umask 077; grep -v "^$v=" .env > .env.neuf || true; printf '%s=%s\n' "$v" "$val" >> .env.neuf; mv .env.neuf .env )
        export "$v=$val"
        reinit=1
        echo "[prepa] $v absente : générée dans .env, base de préparation recréée"
    fi
done
for v in DEMO_SONAR_URL DEMO_SONAR_TOKEN; do
    if [ -z "${!v:-}" ]; then
        echo "$v est vide dans docker/demo/.env (voir .env.exemple)." >&2
        exit 2
    fi
done

# Mode de collecte : natif si php et vendor/ existent, sinon conteneurs (voir l'en-tête).
mode=natif
if [ "$forcer" = "conteneur" ] || { [ "$forcer" != "natif" ] && { ! command -v php >/dev/null 2>&1 || [ ! -d "$racine/vendor" ]; }; }; then
    mode=conteneur
fi

# Collecte dans des conteneurs : code copié proprement, dépendances de développement, conteneur PHP en réseau hôte.
collecter_en_conteneurs() {
    local dir="$ici/.preparation" img hote ip=""
    command -v git >/dev/null 2>&1 || { echo "[prepa] git est requis pour la collecte en conteneurs." >&2; return 1; }
    rm -rf "$dir"; mkdir -p "$dir"
    trap 'rm -rf "$ici/.preparation"' EXIT
    echo "[prepa] code : $(git -C "$racine" describe --tags --always 2>/dev/null) (git archive HEAD, dossier jetable)"
    git -C "$racine" archive HEAD | tar -x -C "$dir"
    echo "[prepa] dépendances (avec les outils de développement : la commande exige env=dev)"
    docker run --rm -v "$dir:/app" -w /app composer:lts \
        composer install --no-interaction --no-progress --prefer-dist --ignore-platform-reqs --no-scripts >/dev/null
    img="$(grep -m1 -oE 'image: *ma-moulinette-php-demo:[^ ]+' docker-compose.demo.yml | sed 's/image: *//')"
    img="${img:-ma-moulinette-php-demo:8.5.12}"
    if ! docker image inspect "$img" >/dev/null 2>&1; then
        echo "[prepa] image $img absente : construction"
        DEMO_POSTGRES_PASSWORD=x DEMO_DB_USER_PASSWORD=x DEMO_APP_SECRET=x docker compose -f docker-compose.demo.yml build php-fpm-demo >/dev/null
    fi
    # SonarQube joint par son nom de conteneur (réseau interne) : en réseau « hôte », le nom n'est pas résolu → adresse IP du conteneur.
    hote="$(printf '%s' "$DEMO_SONAR_URL" | sed -E 's|^https?://([^/:]+).*|\1|')"
    local hoteargs=()
    case "$hote" in
        *.*|localhost|127.0.0.1) ;;
        *) ip="$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' "$hote" 2>/dev/null | awk '{print $1}' || true)"
           [ -z "$ip" ] || hoteargs=(--add-host "$hote:$ip") ;;
    esac
    # Toute variable citée par config/ reçoit une valeur factice, SAUF celles que la commande utilise réellement et celles
    # qui ont une valeur par défaut déclarée dans la configuration.
    local reels=" DATABASE_URL SONAR_URL SONAR_TOKEN SONAR_VERSION SONAR_USER SONAR_PASSWORD SONAR_ORGANIZATION SONAR_PROFILES APP_ENV APP_DEBUG "
    local vus=" " l envs=()
    # Valeurs simples du conteneur php-fpm de la démo (PROXY vide, VERIFY_*, CIPHERS...) : la collecte se comporte comme la démo.
    # Celles qui contiennent ${...} (secrets, adresses) sont ignorées ici.
    while IFS= read -r l; do
        n="${l%%=*}"
        case "$reels" in *" $n "*) continue ;; esac
        envs+=(-e "$l"); vus="$vus$n "
    done < <(sed -nE 's/^[[:space:]]+- ([A-Z][A-Z0-9_]*=[^$]*)$/\1/p' docker-compose.demo.yml | grep -v -E '\$\{')
    local defauts n
    defauts=" $(grep -rhoE 'env\(([A-Z0-9_]+)\):' "$dir/config" | sed -E 's/env\(([A-Z0-9_]+)\):/\1/' | sort -u | tr '\n' ' ' || true) "
    for n in $(grep -rhoE '%env\((\w+:)*[A-Z0-9_]+\)%' "$dir/config" | sed -E 's/.*[(:]([A-Z0-9_]+)\)%/\1/' | sort -u); do
        case "$reels$defauts$vus" in *" $n "*) continue ;; esac
        envs+=(-e "$n=construction")
    done
    # Les secrets passent par l'environnement du processus (-e NOM sans valeur) : jamais dans la ligne de commande.
    export DATABASE_URL="postgresql://db_user:${DEMO_PREPA_DB_USER_PASSWORD}@127.0.0.1:5435/ma_moulinette?serverVersion=18&charset=utf8"
    export SONAR_URL="$DEMO_SONAR_URL" SONAR_TOKEN="$DEMO_SONAR_TOKEN"
    docker run --rm --network host "${hoteargs[@]}" "${envs[@]}" \
        -e APP_ENV=dev -e APP_DEBUG=0 -e SONAR_VERSION=26 -e SONAR_USER= -e SONAR_PASSWORD= -e SONAR_ORGANIZATION= -e SONAR_PROFILES= \
        -e DATABASE_URL -e SONAR_URL -e SONAR_TOKEN \
        -v "$dir:/var/www" -w /var/www "$img" php bin/console app:demo:preparer "${args[@]}"
}

if [ "$reinit" = "1" ]; then
    echo "[prepa] destruction de la base de préparation"
    "${P[@]}" down -v
fi

echo "[prepa] démarrage de la pile de préparation (PostgreSQL 127.0.0.1:5435)"
"${P[@]}" up -d --wait postgres-prepa

if [ "$collecter" = "1" ]; then
    echo "[prepa] collecte, mode $mode (php bin/console app:demo:preparer)"
    if [ "$mode" = "conteneur" ]; then
        collecter_en_conteneurs
    else
        (
            cd "$racine"
            # Les variables d'environnement réelles l'emportent sur .env.local : aucune base ni jeton de l'hôte n'est utilisé.
            export APP_ENV=dev
            export DATABASE_URL="postgresql://db_user:${DEMO_PREPA_DB_USER_PASSWORD}@127.0.0.1:5435/ma_moulinette?serverVersion=18&charset=utf8"
            export SONAR_URL="$DEMO_SONAR_URL"
            export SONAR_TOKEN="$DEMO_SONAR_TOKEN"
            php bin/console app:demo:preparer "${args[@]}"
        )
    fi
fi

if [ "$export_donnees" != "1" ]; then
    echo "[prepa] terminé (sans export)"
    exit 0
fi

echo "[prepa] export des tables de collecte"
psql_prepa() { "${P[@]}" exec -T postgres-prepa psql -U postgres -d ma_moulinette "$@"; }

# Tables portant une clé de projet, plus profils et propriétés (compteurs, version de la base).
tables="$(psql_prepa -Atc "SELECT table_name FROM information_schema.columns
    WHERE table_schema = 'ma_moulinette' AND column_name = 'maven_key'
    UNION SELECT 'profiles' UNION SELECT 'properties' ORDER BY 1" | tr -d '\r')"

lignes="$(psql_prepa -Atc "SELECT count(*) FROM ma_moulinette.historique" | tr -d '\r')"
if [ "${lignes:-0}" -lt 1 ]; then
    echo "[prepa] table historique vide : export annulé (collecte incomplète ?)" >&2
    exit 1
fi

pgargs=()
liste_sql=""
for t in $tables; do
    pgargs+=(-t "ma_moulinette.$t")
    liste_sql="${liste_sql:+$liste_sql, }ma_moulinette.$t"
done

mkdir -p donnees
tmp="donnees/demo.sql.gz.tmp"
{
    echo "-- Données de démonstration (collecte SonarQube), générées par preparer-donnees.sh le $(date -u +%Y-%m-%dT%H:%M:%SZ)."
    echo "-- Chargé par restaurer-demo.sh après le schéma. Aucune donnée de compte : voir reference-demo.sql."
    echo "TRUNCATE TABLE $liste_sql CASCADE;"
    "${P[@]}" exec -T postgres-prepa pg_dump -U postgres -d ma_moulinette --data-only --no-owner --no-privileges "${pgargs[@]}"
} | gzip -9 > "$tmp"
mv "$tmp" donnees/demo.sql.gz

echo "[prepa] donnees/demo.sql.gz : $(du -h donnees/demo.sql.gz | cut -f1), $lignes ligne(s) d'historique"
psql_prepa -c "SELECT h.maven_key, h.lignes_historique, COALESCE(c.lignes_clean_code, 0) AS lignes_clean_code
    FROM (SELECT maven_key, count(*) AS lignes_historique FROM ma_moulinette.historique GROUP BY maven_key) h
    LEFT JOIN (SELECT maven_key, count(*) AS lignes_clean_code FROM ma_moulinette.clean_code GROUP BY maven_key) c USING (maven_key)
    ORDER BY 1"
echo "[prepa] terminé. Charger dans la démo : bash docker/demo/restaurer-demo.sh"
