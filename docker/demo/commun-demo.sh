#!/usr/bin/env bash
# Fonctions communes de docker/demo/ : à SOURCER (. commun-demo.sh), pas à exécuter. Aucune action à l'inclusion.
# Utilisé par deployer-demo.sh, restaurer-demo.sh, preparer-donnees.sh et planifier-restauration.sh.

# Lit la valeur d'une variable dans un fichier .env SANS l'exécuter (aucune interprétation du contenu).
#   demo_valeur DEMO_HOTE /chemin/.env   → affiche la valeur, ou rien si absente
demo_valeur() {
  [ -f "$2" ] || return 0
  sed -n "s/^$1=//p" "$2" | head -n 1
}

# Affiche, un argument par ligne, la commande « docker compose » de la démo.
# Le fichier de publication (docker-compose.publication.yml : réseaux du reverse proxy et de SonarQube, nom public) n'est
# ajouté que si DEMO_HOTE est défini dans .env. Sans lui, la pile reste strictement celle de base (127.0.0.1 seulement).
# Usage :  mapfile -t C < <(demo_compose_args "$DOSSIER_DEMO")   puis   "${C[@]}" up -d
demo_compose_args() {
  local dir="${1:?dossier docker/demo}"
  printf '%s\n' docker compose -f "$dir/docker-compose.demo.yml"
  if [ -n "$(demo_valeur DEMO_HOTE "$dir/.env")" ] && [ -f "$dir/docker-compose.publication.yml" ]; then
    printf '%s\n' -f "$dir/docker-compose.publication.yml"
  fi
}

# Si la publication est active, vérifie que les réseaux Docker externes existent (message clair au lieu de l'erreur de compose).
demo_reseaux_publication() {
  local dir="${1:?dossier docker/demo}" proxy sonar r
  [ -n "$(demo_valeur DEMO_HOTE "$dir/.env")" ] || return 0
  proxy="$(demo_valeur DEMO_RESEAU_PROXY "$dir/.env")"; proxy="${proxy:-proxy}"
  sonar="$(demo_valeur DEMO_RESEAU_SONAR "$dir/.env")"; sonar="${sonar:-sonarqube}"
  for r in "$proxy" "$sonar"; do
    docker network inspect "$r" >/dev/null 2>&1 \
      || { echo "[demo] réseau Docker introuvable : $r (voir DEMO_RESEAU_PROXY / DEMO_RESEAU_SONAR dans .env)" >&2; return 1; }
  done
}

# Un .env contient des mots de passe et le jeton SonarQube : il ne doit être lisible que par son propriétaire.
demo_droits_env() {
  local f="${1:?fichier .env}" m
  [ -f "$f" ] || return 0
  m="$(stat -c %a "$f" 2>/dev/null || stat -f %Lp "$f" 2>/dev/null || echo 600)"
  case "$m" in
    *00) return 0 ;;
  esac
  echo "[demo] droits du .env trop larges ($m) : passage en 600" >&2
  chmod 600 "$f"
}
