#!/bin/sh
# Mise à jour de la production PICHA Ticket, lancée par le workflow GitHub
# « Déployer en production » (ou à la main sur le VPS) :
#   sh /opt/picha-ticket/docker/production/deploy.sh <branche>
# (dépôt : PICHA_DIR, par défaut /opt/picha-ticket)
# Sauvegarde, mise à jour du code, reconstruction des conteneurs, migrations,
# puis vérification que le site et l'API répondent.
set -eu

# Tout le script est dans main() : sh le lit en entier avant de l'exécuter,
# même si le git merge ci-dessous remplace ce fichier pendant l'exécution.
# Pendant le remplacement, Docker met parfois 10 à 15 min à supprimer les anciens
# conteneurs : les nouveaux restent « Created » sous le nom <id>_picha-ticket-prod-<svc>-1
# et l'API répond 502. Au bout de 45 s on les démarre ; compose les renomme ensuite seul.
debloquer_conteneurs() {
    waited=0
    while kill -0 "$1" 2>/dev/null; do
        sleep 5
        waited=$((waited + 5))
        [ "$waited" -lt 45 ] && continue
        for id in $(docker ps -aq --filter status=created --filter name=_picha-ticket-prod-); do
            echo "    démarrage de $(docker inspect -f '{{.Name}}' "$id") (ancien conteneur pas encore supprimé)"
            docker start "$id" >/dev/null || true
        done
    done
}

# Attend qu'un conteneur réponde sur son port local (code HTTP < 500), 3 min max.
attendre_port() {
    attempt=0
    while :; do
        code=$(curl -s -o /dev/null -m 5 -w '%{http_code}' "http://127.0.0.1:$1/" || true)
        if [ "$code" != "000" ] && [ "$code" -lt 500 ]; then
            echo "    port $1 prêt ($code)"
            return 0
        fi
        attempt=$((attempt + 1))
        if [ "$attempt" -ge 90 ]; then
            echo "ERREUR : rien ne répond sur le port $1 après 3 min" >&2
            return 1
        fi
        sleep 2
    done
}

# Remplace des services et attend leurs ports. nginx envoie le trafic au relais
# (8082 / 3002) tant que le principal (8081 / 3001) ne répond pas, et inversement :
# en remplaçant les relais puis les principaux, le site ne coupe jamais.
remplacer() {
    ports="$1"
    shift
    $COMPOSE up -d --no-build --no-deps "$@" &
    up_pid=$!
    debloquer_conteneurs "$up_pid"
    wait "$up_pid"
    for port in $ports; do
        attendre_port "$port"
    done
}

main() {
    BRANCH="${1:-staging}"
    cd "${PICHA_DIR:-/opt/picha-ticket}"
    COMPOSE="docker compose -p picha-ticket-prod --env-file docker/production/.env -f docker/production/docker-compose.prod.yml"

    echo "==> Sauvegarde avant mise à jour"
    if [ "$(id -u)" -eq 0 ]; then
        bash docker/production/backup.sh
    else
        sudo -n bash docker/production/backup.sh
    fi

    echo "==> Code : $BRANCH"
    git fetch --quiet origin "$BRANCH"
    git checkout --quiet "$BRANCH"
    git merge --ff-only --quiet "origin/$BRANCH"
    echo "    $(git log --oneline -1)"

    echo "==> Images"
    $COMPOSE build

    echo "==> Conteneurs : relais d'abord, le principal répond"
    remplacer "8082 3002" backend-relais frontend-relais

    echo "==> Conteneurs : principaux, le relais répond"
    remplacer "8081 3001" backend frontend

    echo "==> Conteneurs : file d'attente et tâches planifiées"
    $COMPOSE up -d --no-build

    echo "==> Migrations"
    $COMPOSE exec -T backend php artisan migrate --force --no-interaction

    echo "==> Vérifications"
    attempt=0
    until [ "$(curl -s -o /dev/null -w '%{http_code}' https://ticket.picha.fr/)" = "200" ]; do
        attempt=$((attempt + 1))
        if [ "$attempt" -ge 30 ]; then
            echo "ERREUR : le site ne répond pas en 200 après 60 s" >&2
            exit 1
        fi
        sleep 2
    done
    api_status=$(curl -s -o /dev/null -w '%{http_code}' https://ticket.picha.fr/api/users/me)
    if [ "$api_status" -ge 500 ] || [ "$api_status" = "000" ]; then
        echo "ERREUR : l'API répond $api_status" >&2
        exit 1
    fi

    docker builder prune -f >/dev/null
    echo "$(date -Iseconds) déploiement OK ($BRANCH, API $api_status)"
}

main "$@"
exit
