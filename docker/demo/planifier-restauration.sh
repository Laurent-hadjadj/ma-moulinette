#!/usr/bin/env bash
# Planifie (ou retire) la RESTAURATION NOCTURNE de la base de démonstration. À lancer en root.
#
# Pourquoi : la liste blanche du mode démo tolère quelques écritures sans gravité (avatar, préférences, version de référence
# d'un projet). Elles ne sont acceptables que parce que la base est remise chaque nuit dans son état de référence : sans
# cette restauration, ne pas exposer la démo.
#
# Crée /etc/cron.d/ma-moulinette-demo-restauration (verrou flock : une seule restauration à la fois) et une rotation du
# journal /var/log/ma-moulinette-demo-restauration.log.
#
# Usage : bash docker/demo/planifier-restauration.sh [HH:MM]      planifie (défaut 03:30)
#         bash docker/demo/planifier-restauration.sh --supprimer  retire la planification
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo "À lancer en root." >&2; exit 1; }
ici="$(cd "$(dirname "$0")" && pwd)"
cron=/etc/cron.d/ma-moulinette-demo-restauration
rotation=/etc/logrotate.d/ma-moulinette-demo-restauration

if [ "${1:-}" = "--supprimer" ]; then
    rm -f "$cron" "$rotation"
    echo "[demo] restauration nocturne retirée."
    exit 0
fi

hm="${1:-03:30}"
[[ "$hm" =~ ^([01][0-9]|2[0-3]):([0-5][0-9])$ ]] || { echo "Heure invalide : $hm (attendu HH:MM)." >&2; exit 1; }
[ -f "$ici/restaurer-demo.sh" ] || { echo "restaurer-demo.sh introuvable dans $ici." >&2; exit 1; }
heure=$((10#${hm%:*})); minute=$((10#${hm#*:}))

cat > "$cron" <<EOT
# Restauration quotidienne de la base de démonstration (docker/demo/planifier-restauration.sh).
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
$minute $heure * * * root /usr/bin/flock -n /run/demo-restauration.lock /bin/bash $ici/restaurer-demo.sh >> /var/log/ma-moulinette-demo-restauration.log 2>&1
EOT
chmod 644 "$cron"

cat > "$rotation" <<'EOT'
/var/log/ma-moulinette-demo-restauration.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
}
EOT
chmod 644 "$rotation"

echo "[demo] restauration planifiée chaque nuit à $hm :"
tail -n 1 "$cron"
echo "[demo] annulation : bash $ici/planifier-restauration.sh --supprimer"
