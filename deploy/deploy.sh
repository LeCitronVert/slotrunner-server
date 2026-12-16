#!/usr/bin/env bash
# Installs the server next to a Caddy that runs in Docker, then updates it:
#   ./deploy/deploy.sh funpak.example.com    first time: asks nothing, makes .env.local, adds the site to Caddy
#   ./deploy/deploy.sh                       update: pull, back up the database, rebuild, go back if it doesn't start
#
# Optional, in the environment:
#   CADDY_CONTAINER   Caddy's container, when there are several or it can't be found
#   CADDYFILE         its Caddyfile on this machine, when it can't be found
#   BACKUP_DIR        database backups (default: ./backups, the last 14 are kept)
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
IMAGE=slotrunner-funpak

say()  { printf '\033[1m==> %s\033[0m\n' "$*"; }
die()  { printf '\033[31mError: %s\033[0m\n' "$*" >&2; exit 1; }
setting() { sed -n "s/^$1=//p" .env.local 2>/dev/null | tail -1 | tr -d '"' || true; }
compose() { CADDY_NETWORK=$network docker compose --env-file .env.local -f compose.yaml -f deploy/compose.caddy.yaml "$@"; }
healthy() { docker exec "$(compose ps -q funpak)" curl -fsS http://127.0.0.1:8080/api/v1/info >/dev/null 2>&1; }

find_caddy() {
    caddy=${CADDY_CONTAINER:-}
    if [[ -z $caddy ]]; then
        # By image or name, this server's own containers left out.
        caddy=$(docker ps --format '{{.Names}} {{.Image}}' | grep -v "$IMAGE" | grep -i caddy | cut -d' ' -f1 || true)
        [[ -n $caddy ]] || die "no running Caddy container. Start it, or set CADDY_CONTAINER."
        [[ $(wc -l <<<"$caddy") -eq 1 ]] || die "several Caddy containers: $(tr '\n' ' ' <<<"$caddy"). Pick one with CADDY_CONTAINER."
    fi
    network=$(docker inspect -f '{{range $name, $_ := .NetworkSettings.Networks}}{{println $name}}{{end}}' "$caddy" | sed '/^$/d' | head -1)
    case $network in
        '' | host | none) die "$caddy isn't on a Docker network it can share (found: '${network:-none}')." ;;
        bridge) die "$caddy is on Docker's default network, where containers can't find each other by name. Give its compose project a network." ;;
    esac
}

find_caddyfile() {
    caddyfile=${CADDYFILE:-}
    if [[ -z $caddyfile ]]; then
        local source target
        while IFS='|' read -r source target; do
            case $target in
                /etc/caddy/Caddyfile) caddyfile=$source; break ;;
                /etc/caddy) caddyfile=$source/Caddyfile ;;
            esac
        done < <(docker inspect -f '{{range .Mounts}}{{println (printf "%s|%s" .Source .Destination)}}{{end}}' "$caddy")
    fi
    [[ -n $caddyfile && -f $caddyfile ]] || die "can't find the Caddyfile of $caddy on this machine. Set CADDYFILE."
    [[ -w $caddyfile ]] || die "$caddyfile isn't writable by $USER."
}

make_settings() {
    [[ -f .env.local ]] && return
    say "Making .env.local"
    (umask 077; cat >.env.local <<EOF
APP_SECRET=$(openssl rand -hex 32)
DB_PASSWORD=$(openssl rand -hex 24)
FUNPAK_NAME="Official Slotrunner Server"
FUNPAK_MOTD="Be nice. Or at least funny."
REGISTRATION=open
MOD_DATA=open
STEAM_WEB_API_KEY=
STEAM_APP_ID=3722680
EOF
    )
}

backup() {
    [[ -n $(compose ps -q funpak-db 2>/dev/null) ]] || return 0
    local dir=${BACKUP_DIR:-backups} file
    mkdir -p "$dir"
    file=$dir/slotrunner-$(date +%Y%m%d-%H%M%S).sql.gz
    say "Backing up the database to $file"
    (umask 077; compose exec -T funpak-db pg_dump -U slotrunner slotrunner | gzip >"$file.part") || { rm -f "$file.part"; die "the backup failed: nothing was changed."; }
    mv "$file.part" "$file"
    ls -1t "$dir"/slotrunner-*.sql.gz | tail -n +15 | xargs -r rm --
}

start() {
    local had_image=
    docker image inspect "$IMAGE:latest" >/dev/null 2>&1 && had_image=1 && docker tag "$IMAGE:latest" "$IMAGE:previous"
    say "Building"
    compose build --pull funpak
    say "Starting"
    if compose up -d --remove-orphans; then
        for _ in $(seq 40); do healthy && return; sleep 3; done
    fi

    compose logs --tail 40 funpak >&2 || true
    [[ -n $had_image ]] || die "the server didn't start: see the log above."
    say "It didn't start: going back to the previous version"
    docker tag "$IMAGE:previous" "$IMAGE:latest"
    compose up -d --no-build || true
    die "the update failed. The previous version was put back. If the new one changed the database, restore the backup too."
}

add_site() {
    if grep -qF "$domain" "$caddyfile"; then
        say "$domain is already in $caddyfile"
        return
    fi
    say "Adding $domain to $caddyfile"
    local backup
    backup=$caddyfile.$(date +%Y%m%d-%H%M%S).bak
    cp -p "$caddyfile" "$backup"
    # Written in place, never replaced: a file mounted alone in a container stays the same file.
    cat >>"$caddyfile" <<EOF

# Slotrunner's Fun Pak server (slotrunner-server/deploy/deploy.sh)
$domain {
	encode zstd gzip
	request_body {
		max_size 64KB
	}
	reverse_proxy slotrunner-funpak:8080
}
EOF
    if ! docker exec "$caddy" grep -qF "$domain" /etc/caddy/Caddyfile; then
        die "$caddy doesn't see the change (its Caddyfile was replaced since it started). Restart it: docker restart $caddy"
    fi
    if ! docker exec "$caddy" caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1; then
        docker exec "$caddy" caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >&2 || true
        cat "$backup" >"$caddyfile"
        die "Caddy refuses the new file, so the old one was put back. Nothing changed for your other sites."
    fi
    docker exec "$caddy" caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile \
        || { cat "$backup" >"$caddyfile"; die "Caddy couldn't reload, so the old file was put back."; }
}

main() {
    local pulled=
    [[ ${1:-} == --pulled ]] && pulled=1 && shift
    for tool in git docker openssl curl; do command -v $tool >/dev/null || die "$tool is missing."; done
    docker info >/dev/null 2>&1 || die "can't talk to Docker. Is $USER in the docker group?"

    domain=${1:-$(setting DOMAIN)}
    [[ $domain =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] || die "give the server's domain the first time: $0 funpak.example.com"

    if [[ -z $pulled ]]; then
        say "Getting the latest version"
        git pull --ff-only
        # This file may have changed too: carry on with the new one.
        exec bash deploy/deploy.sh --pulled "$domain"
    fi

    find_caddy
    find_caddyfile
    make_settings
    [[ $(setting DOMAIN) == "$domain" ]] || { sed -i '/^DOMAIN=/d' .env.local; echo "DOMAIN=$domain" >>.env.local; }
    backup
    start
    add_site
    docker image prune -f --filter "label=com.docker.compose.project=$IMAGE" >/dev/null || true
    say "Running: $(git log -1 --format='%h %s')"
    if curl -fsS --retry 6 --retry-delay 5 --retry-all-errors "https://$domain/api/v1/info"; then
        printf '\n'
    else
        die "the server runs, but https://$domain doesn't answer from here. Check its DNS record, then: docker logs $caddy"
    fi
}

main "$@"; exit
