#!/usr/bin/env bash
#
# Deployment without SSH (LWS shared hosting): sends files by FTP, then asks the server to finish (migrations,
# caches) through the scheduler (php artisan deploy:finish, run every minute by the host's cron), and reads back
# what it did.
#
#   bash deploy/ftp-deploy.sh --check                       # tests the connection and the folder
#   bash deploy/ftp-deploy.sh <label> <file> [<file>…]      # sends these files (paths relative to the project)
#   bash deploy/ftp-deploy.sh <label> --zip <archive.zip>   # sends every file of an archive
#
# The FTP access is read from .env.deploy at the project root (never committed, see .env.deploy.example). The
# password goes to curl through a temporary curl config file: it never appears on screen nor in the process list.
# Each file is sent under a temporary name then renamed, so visitors never get a half-sent file.

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
CONFIG="$ROOT_DIR/.env.deploy"

[ -f "$CONFIG" ] || { echo "Fichier .env.deploy absent : copiez .env.deploy.example et complétez-le." >&2; exit 1; }

read_value() { grep -E "^$1=" "$CONFIG" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" -e 's/\r$//'; }

HOST="$(read_value FTP_HOST)"
USER_NAME="$(read_value FTP_USER)"
PASSWORD="$(read_value FTP_PASSWORD)"
REMOTE="$(read_value FTP_ROOT)"; REMOTE="${REMOTE#/}"; REMOTE="${REMOTE%/}"
TLS="$(read_value FTP_TLS)"
# LWS's FTP certificate is issued for *.lwspanel.com, not for ftp.<domain>: the server's IP is then reached under a
# name the certificate covers (FTP_TLS_NAME), so the connection stays encrypted and verified.
TLS_NAME="$(read_value FTP_TLS_NAME)"
IP="$(read_value FTP_IP)"

for name in HOST USER_NAME PASSWORD; do
    [ -n "${!name}" ] || { echo "Valeur manquante dans .env.deploy (FTP_HOST, FTP_USER, FTP_PASSWORD)." >&2; exit 1; }
done

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
umask 077
URL_HOST="${TLS_NAME:-$HOST}"
quote() { printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g'; }
printf 'user = "%s:%s"\n' "$(quote "$USER_NAME")" "$(quote "$PASSWORD")" > "$WORK/access"

CURL=(curl ${FTP_DEBUG:+--verbose} --silent --show-error --fail --config "$WORK/access" --connect-timeout 20 --retry 2)
[ "$TLS" = "off" ] || CURL+=(--ssl-reqd)
if [ -n "$TLS_NAME" ]; then
    [ -n "$IP" ] || { echo "FTP_TLS_NAME demande FTP_IP (l'adresse du serveur FTP)." >&2; exit 1; }
    CURL+=(--resolve "$TLS_NAME:21:$IP")
fi
BASE_URL="ftp://$URL_HOST${REMOTE:+/$REMOTE}"

if [ "${1:-}" = "--list" ]; then
    "${CURL[@]}" --list-only "ftp://$URL_HOST/${2:-}"
    exit 0
fi

if [ "${1:-}" = "--check" ]; then
    echo "Connexion à $HOST, dossier $REMOTE…"
    listing="$("${CURL[@]}" --list-only "$BASE_URL/")"
    echo "$listing" | sed 's/^/  /'
    echo "$listing" | grep -qx 'artisan' && echo "OK : le projet Laravel est bien dans ce dossier." \
        || { echo "ATTENTION : pas de fichier artisan ici, vérifiez FTP_ROOT." >&2; exit 1; }
    exit 0
fi

LABEL="${1:?Usage : ftp-deploy.sh <nom> <fichiers…> [--run \"<commande artisan>\"] | --zip <archive> | --check}"; shift
FILES=()
RUN=()

if [ "${1:-}" = "--zip" ]; then
    ARCHIVE="${2:?Archive manquante}"
    mkdir "$WORK/zip"
    unzip -q "$ARCHIVE" -d "$WORK/zip"
    SOURCE="$WORK/zip"
    while IFS= read -r file; do FILES+=("${file#./}"); done < <(cd "$SOURCE" && find . -type f | sort)
else
    SOURCE="$ROOT_DIR"
    # --run "<artisan command>": a one-off command run on the server after the caches (see FinishDeploy::RUNNABLE).
    RUN=()
    while [ "$#" -gt 0 ]; do
        if [ "$1" = "--run" ]; then RUN+=("${2:?Commande manquante après --run}"); shift 2; else FILES+=("$1"); shift; fi
    done
fi

[ "${#FILES[@]}" -gt 0 ] || [ "${#RUN[@]}" -gt 0 ] || { echo "Aucun fichier à envoyer." >&2; exit 1; }

for file in "${FILES[@]+"${FILES[@]}"}"; do
    case "$file" in
        .env|.env.*|*/.env|storage/*|vendor/*|node_modules/*) echo "Refusé (jamais envoyé par ce script) : $file" >&2; exit 1 ;;
    esac
    [ -f "$SOURCE/$file" ] || { echo "Introuvable : $file" >&2; exit 1; }
done

echo "Envoi de ${#FILES[@]} fichier(s) vers $HOST/$REMOTE"
for file in "${FILES[@]+"${FILES[@]}"}"; do
    name="$(basename "$file")"
    "${CURL[@]}" --ftp-create-dirs -T "$SOURCE/$file" "$BASE_URL/$file.envoi" \
        -Q "-RNFR $name.envoi" -Q "-RNTO $name"
    echo "  ✓ $file"
done

# Last: the request to finish, picked up by the scheduler within a minute.
printf '%s\n' "$LABEL" > "$WORK/pending"
for command in "${RUN[@]+"${RUN[@]}"}"; do printf 'artisan %s\n' "$command" >> "$WORK/pending"; done
"${CURL[@]}" --ftp-create-dirs -T "$WORK/pending" "$BASE_URL/storage/app/private/deploy/pending"
echo "Fichiers envoyés. Le serveur termine (migrations, caches) à sa prochaine minute…"

for _ in $(seq 1 16); do
    sleep 15
    rm -f "$WORK/last.log"
    if "${CURL[@]}" -o "$WORK/last.log" "$BASE_URL/storage/app/private/deploy/last.log" 2>/dev/null \
        && grep -qsF "Déploiement $LABEL" "$WORK/last.log" \
        && grep -qE 'TERMINÉ|ÉCHEC|IGNORÉ' "$WORK/last.log"; then
        sed 's/^/  /' "$WORK/last.log"
        grep -q 'TERMINÉ' "$WORK/last.log" && { echo "Déploiement $LABEL terminé."; exit 0; }
        echo "Le serveur signale un problème (voir ci-dessus)." >&2
        exit 1
    fi
done

echo "Pas de réponse du serveur après 4 minutes : le cron (php artisan schedule:run) tourne-t-il ?" >&2
exit 1
