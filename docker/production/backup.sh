#!/bin/bash
# Sauvegarde quotidienne de PICHA Ticket (production). Cron sur le VPS :
#   0 3 * * * /opt/picha-ticket/docker/production/backup.sh >> /var/log/picha-backup.log 2>&1
#
# 1. Dump de la base (RETENTION_DAYS) + archive des fichiers téléversés (FILES_RETENTION_DAYS,
#    3 derniers jours par défaut : ~2 Go chacune) dans $BACKUP_DIR,
#    une seule sauvegarde par jour : un nouveau dump remplace ceux du même jour.
# 2. Si OFFSITE_REMOTE est défini : copie chiffrée hors du serveur avec rclone
#    (remote « crypt » : le stockage ne voit jamais les données en clair),
#    rétention OFFSITE_RETENTION_DAYS jours.
# 3. Si HEALTHCHECK_URL est défini : signal de réussite ou d'échec
#    (healthchecks.io prévient par e-mail si aucune sauvegarde n'arrive).
#
# Configuration, hors du dépôt : /etc/picha-ticket/backup.env (voir DEPLOY.md).
set -euo pipefail

CONFIG_FILE="${PICHA_BACKUP_CONFIG:-/etc/picha-ticket/backup.env}"
if [ -f "$CONFIG_FILE" ]; then
    # shellcheck source=/dev/null
    . "$CONFIG_FILE"
fi

BACKUP_DIR="${BACKUP_DIR:-/var/backups/picha-ticket}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
FILES_RETENTION_DAYS="${FILES_RETENTION_DAYS:-3}"
MIN_FREE_GB="${MIN_FREE_GB:-3}"
OFFSITE_REMOTE="${OFFSITE_REMOTE:-}"
OFFSITE_RETENTION_DAYS="${OFFSITE_RETENTION_DAYS:-30}"
RCLONE_CONFIG_DIR="${RCLONE_CONFIG_DIR:-/etc/picha-ticket/rclone}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"

ping_healthcheck() {
    if [ -n "$HEALTHCHECK_URL" ]; then
        curl -fsS -m 10 --retry 3 "$HEALTHCHECK_URL$1" > /dev/null || true
    fi
}

on_error() {
    echo "$(date -Iseconds) ERREUR : sauvegarde échouée (ligne $1)" >&2
    rm -f "$BACKUP_DIR"/picha-ticket-*.part
    ping_healthcheck /fail
}
trap 'on_error $LINENO' ERR

cd "${PICHA_DIR:-/opt/picha-ticket}"
mkdir -p "$BACKUP_DIR"
ping_healthcheck /start

STAMP=$(date +%Y%m%d-%H%M%S)
COMPOSE="docker compose -p picha-ticket-prod -f docker/production/docker-compose.prod.yml"

# Écrit dans un fichier temporaire puis renomme : jamais de sauvegarde tronquée
# qui aurait l'air valide.
DB_FILE="$BACKUP_DIR/picha-ticket-$STAMP.sql.gz"
$COMPOSE exec -T postgres pg_dump -U picha_ticket -d picha_ticket --no-owner | gzip > "$DB_FILE.part"
gzip -t "$DB_FILE.part"
if [ "$(gzip -dc "$DB_FILE.part" 2>/dev/null | head -c 4096 | wc -c || true)" -lt 100 ]; then
    echo "ERREUR : dump de la base vide" >&2
    false
fi
mv "$DB_FILE.part" "$DB_FILE"

# Une seule sauvegarde de la base par jour : la plus récente remplace celles du même jour
# (sauvegarde de 3 h, puis celles faites avant chaque mise en ligne).
find "$BACKUP_DIR/" -maxdepth 1 -name "picha-ticket-${STAMP%-*}-*.sql.gz" ! -name "picha-ticket-$STAMP.sql.gz" -delete

# Fichiers téléversés (logos, couvertures, sponsors) : volume backend_storage.
# Une seule archive par jour : les sauvegardes faites avant chaque mise en ligne ne gardent que la base.
TODAY_FILES=$(ls -t "$BACKUP_DIR"/picha-ticket-files-"${STAMP%-*}"-*.tar.gz 2>/dev/null | head -1 || true)
if [ -n "$TODAY_FILES" ] && [ "${FORCE_FILES_BACKUP:-0}" != "1" ]; then
    FILES_PATH="$TODAY_FILES"
    FILES_FILE="$TODAY_FILES (archive du jour réutilisée)"
else
    FILES_FILE="$BACKUP_DIR/picha-ticket-files-$STAMP.tar.gz"
    # Le 31/12/2026, cette archive a rempli le disque et arrêté la base de la billetterie.
    # On vérifie la place avant d'écrire : taille de la dernière archive + marge.
    LAST_FILES=$(ls -t "$BACKUP_DIR"/picha-ticket-files-*.tar.gz 2>/dev/null | head -1 || true)
    LAST_KB=$([ -n "$LAST_FILES" ] && du -k "$LAST_FILES" | cut -f1 || echo 0)
    FREE_KB=$(df -Pk "$BACKUP_DIR" | awk 'NR==2 {print $4}')
    if [ "$FREE_KB" -lt $((LAST_KB + MIN_FREE_GB * 1024 * 1024)) ]; then
        echo "ERREUR : $((FREE_KB / 1024)) Mo libres, archive des fichiers annulée pour protéger la base (dump de la base conservé)" >&2
        false
    fi
    $COMPOSE exec -T backend tar -czf - -C /var/www/html/storage app > "$FILES_FILE.part"
    gzip -t "$FILES_FILE.part"
    mv "$FILES_FILE.part" "$FILES_FILE"
    FILES_PATH="$FILES_FILE"
fi

find "$BACKUP_DIR/" -name 'picha-ticket-*.sql.gz' -mtime +"$RETENTION_DAYS" -delete
find "$BACKUP_DIR/" -name 'picha-ticket-files-*.tar.gz' -mtime +"$((FILES_RETENTION_DAYS - 1))" -delete
find "$BACKUP_DIR/" -name 'picha-ticket-*.part' -delete

if [ -n "$OFFSITE_REMOTE" ]; then
    RCLONE="docker run --rm -v $RCLONE_CONFIG_DIR:/config/rclone -v $BACKUP_DIR:/data:ro rclone/rclone:1"
    $RCLONE copy /data "$OFFSITE_REMOTE" \
        --include "picha-ticket-$STAMP.sql.gz" --include "$(basename "$FILES_PATH")"
    $RCLONE cryptcheck /data "$OFFSITE_REMOTE" --one-way \
        --include "picha-ticket-$STAMP.sql.gz" --include "$(basename "$FILES_PATH")"
    $RCLONE delete "$OFFSITE_REMOTE" --min-age "${OFFSITE_RETENTION_DAYS}d"
    OFFSITE_NOTE=", copie chiffrée hors serveur OK"
else
    OFFSITE_NOTE=", PAS de copie hors serveur (OFFSITE_REMOTE non défini)"
fi

ping_healthcheck ""
echo "$(date -Iseconds) sauvegarde OK : $DB_FILE $FILES_FILE$OFFSITE_NOTE"
