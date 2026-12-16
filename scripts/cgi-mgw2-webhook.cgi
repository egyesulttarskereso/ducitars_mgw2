#!/bin/bash
# ============================================================================
# GitHub webhook fogadó CGI. Másold ide: /local/cgi-bin/mgw2-webhook.cgi
#
# Nem PHP: a PHP exec/shell_exec tiltott. Ez bash CGI, sudo-val egyetlen
# parancsot futtat: /local/bin/mgw2-deploy.sh
#
# Védelem:
#   - csak POST
#   - HMAC SHA-256 (X-Hub-Signature-256) a secret fájlból
#   - ping eseményre 200, deploy nélkül (GitHub webhook teszt)
#   - push esetén csak refs/heads/master
# ============================================================================
set -u

SECRET_FILE="/local/cgi-bin/mgw2-webhook.secret"
DEPLOY_CMD="/usr/bin/sudo -n /local/bin/mgw2-deploy.sh"
LOG="/var/log/mgw2-webhook.log"

http_out() {
    code="$1"
    msg="$2"
    echo "Status: ${code}"
    echo "Content-Type: text/plain; charset=utf-8"
    echo ""
    echo "$msg"
}

log_line() {
    echo "$(date -Iseconds) $*" >>"$LOG" 2>/dev/null || true
}

if [ "${REQUEST_METHOD:-}" != "POST" ]; then
    http_out "405 Method Not Allowed" "POST only"
    exit 0
fi

len="${CONTENT_LENGTH:-0}"
case "$len" in
    ''|*[!0-9]*) len=0 ;;
esac
if [ "$len" -le 0 ] || [ "$len" -gt 1048576 ]; then
    http_out "400 Bad Request" "invalid body"
    exit 0
fi

# A dd gyakran exit 1-gyel tér vissza CGI POST-nál; set -e mellett
# ez header nélkül 500-at adna, a GitHub pedig "exception"-t mutatna.
BODY=$(dd bs=1 count="$len" 2>/dev/null || true)

if [ ! -r "$SECRET_FILE" ]; then
    log_line "secret file missing or unreadable path=${SECRET_FILE} user=$(id)"
    echo "mgw2-webhook: secret unreadable" >&2
    http_out "500 Internal Server Error" "config error"
    exit 0
fi
SECRET=$(tr -d '\r\n' <"$SECRET_FILE")
if [ -z "$SECRET" ]; then
    log_line "secret empty"
    http_out "500 Internal Server Error" "config error"
    exit 0
fi

sig_hdr="${HTTP_X_HUB_SIGNATURE_256:-}"
digest=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" | awk '{print $NF}')
expected="sha256=${digest}"

if [ -z "$sig_hdr" ] || [ "$sig_hdr" != "$expected" ]; then
    log_line "bad signature"
    http_out "403 Forbidden" "bad signature"
    exit 0
fi

event="${HTTP_X_GITHUB_EVENT:-}"
if [ "$event" = "ping" ]; then
    log_line "ping ok"
    http_out "200 OK" "pong"
    exit 0
fi

if [ "$event" != "push" ]; then
    log_line "ignored event=${event}"
    http_out "200 OK" "ignored"
    exit 0
fi

# A payloadban a branch ref. Nem jq: szándékosan egyszerű minta.
if ! printf '%s' "$BODY" | grep -q '"ref"[[:space:]]*:[[:space:]]*"refs/heads/master"'; then
    log_line "ignored non-master ref"
    http_out "200 OK" "ignored branch"
    exit 0
fi

if $DEPLOY_CMD >>"$LOG" 2>&1; then
    log_line "deploy ok"
    http_out "200 OK" "deploy ok"
else
    log_line "deploy failed"
    http_out "500 Internal Server Error" "deploy failed"
fi
