#!/usr/bin/env bash
# Vérifie qu'une INSTALLATION NEUVE du schéma passe : monte migrations/POSTGRESQL dans un PostgreSQL jetable avec les
# scripts d'initialisation de la démo (assembler-schema.sh + init-schema.sh), qui s'arrêtent à la première erreur SQL.
#
# À lancer AVANT CHAQUE RELEASE. Les mises à jour (migrations/POSTGRESQL/updates/) ne rejouent pas le schéma complet : un
# doublon entre 20_tables/ et 70_constraints/ (contrainte « already exists », 2.13.0) ne se voit qu'à l'installation neuve,
# c'est-à-dire à la création de la démo ou d'une base de tests, jamais en production.
#
# Usage : bash docker/demo/verifier-schema.sh      (docker requis ; environ une minute ; aucune donnée conservée)
# Code de sortie : 0 = schéma installable ; 1 = échec (première erreur affichée avec son contexte) ; 2 = prérequis absent.
set -euo pipefail
# Git Bash (Windows) convertit sinon les chemins passés à docker (et mélange les listes « source:cible ») ; sans effet sous
# Linux. Limité aux appels docker : git, lui, a besoin de cette conversion.
docker() { MSYS_NO_PATHCONV=1 command docker "$@"; }

ici="$(cd "$(dirname "$0")" && pwd)"
racine="$(cd "$ici/../.." && pwd)"
type -P docker >/dev/null 2>&1 || { echo "docker est requis." >&2; exit 2; }   # type -P : ignore la fonction ci-dessus
[ -d "$racine/migrations/POSTGRESQL" ] || { echo "migrations/POSTGRESQL introuvable ($racine)." >&2; exit 2; }

# Même image que la démo.
img="$(grep -m1 -oE 'image: *postgres:[^ ]+' "$ici/docker-compose.demo.yml" | sed 's/image: *//')"
img="${img:-postgres:18-bookworm}"
nom="verif-schema-$$"
mdp="$( (openssl rand -hex 16 2>/dev/null || date +%s%N) | tr -d '\r\n')"   # mot de passe jetable, conteneur détruit en fin de script

nettoyer() { docker rm -f "$nom" >/dev/null 2>&1 || true; }
trap nettoyer EXIT

masquer() { sed -E "s/(PASSWORD +)'[^']*'/\1'<masque>'/Ig"; }

echo "[schema] installation neuve dans $img (version du code : $(git -C "$racine" describe --tags --always 2>/dev/null || echo '?'))"
docker run -d --name "$nom" -e POSTGRES_PASSWORD="$mdp" -e DB_USER_PASSWORD="$mdp" \
    -v "$racine/migrations/POSTGRESQL:/migrations:ro" \
    -v "$ici/assembler-schema.sh:/assembler-schema.sh:ro" \
    -v "$ici/init-schema.sh:/docker-entrypoint-initdb.d/10-init-schema.sh:ro" \
    "$img" >/dev/null

fini=0
for _ in $(seq 1 90); do
    sleep 2
    if [ "$(docker inspect -f '{{.State.Running}}' "$nom" 2>/dev/null || echo false)" != "true" ]; then break; fi
    if docker logs "$nom" 2>&1 | grep -q 'PostgreSQL init process complete'; then fini=1; break; fi
done

journal="$(docker logs "$nom" 2>&1 | masquer)"
if [ "$fini" != "1" ] || printf '%s\n' "$journal" | grep -q -E '(^|[^A-Za-z])ERROR:'; then
    echo "[schema] ÉCHEC : l'installation neuve du schéma a échoué." >&2
    echo "--- première erreur (6 lignes avant, 4 après) :" >&2
    printf '%s\n' "$journal" | grep -n -m1 -B6 -A4 -E 'ERROR|FATAL|psql:|No such file' | cut -c1-200 >&2 || true
    echo "--- dernier fichier de schéma traité :" >&2
    printf '%s\n' "$journal" | grep -E '^===== ' | tail -n 1 >&2 || true
    exit 1
fi

# Le serveur redémarre après l'initialisation : on attend qu'il réponde pour compter ce qui a été créé.
for _ in $(seq 1 30); do
    docker exec "$nom" pg_isready -U postgres -q 2>/dev/null && break
    sleep 1
done
tables="$(docker exec "$nom" psql -U postgres -d ma_moulinette -Atc "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'ma_moulinette'" | tr -d '\r')"
contraintes="$(docker exec "$nom" psql -U postgres -d ma_moulinette -Atc "SELECT count(*) FROM pg_constraint c JOIN pg_namespace n ON n.oid = c.connamespace WHERE n.nspname = 'ma_moulinette'" | tr -d '\r')"
if [ "${tables:-0}" -lt 1 ]; then
    echo "[schema] ÉCHEC : aucune table créée dans le schéma ma_moulinette." >&2
    exit 1
fi
echo "[schema] OK : installation neuve sans erreur ($tables tables/vues, $contraintes contraintes)."
