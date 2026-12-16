#!/bin/bash
# ============================================================================
# MGW2 havi naplóarchívum.
#
# Az előző naptári hónap .log fájljait (Europe/Budapest, ahogy az app_log
# a fájlnevet írja) egy logs-ÉÉÉÉHH.tgz archívumba teszi a naplókönyvtárban,
# majd törli az eredetiket. Más kiterjesztést nem nyúl.
#
# Cron, minden hónap 1-jén (a szerveren, a repón kívülről is futtatható):
#   15 4 1 * * /bin/bash /local/bin/mgw2-archive-logs.sh
#
# Első argumentum: a naplókönyvtár. Alapból a éles mobilegw2 logs/.
# ============================================================================
set -euo pipefail

LOG_DIR="${1:-/home/www-data/CSERELD_KI/ducitars-mgw2/logs}"

if [[ ! -d "$LOG_DIR" ]]; then
    echo "mgw2-archive-logs: nincs ilyen könyvtár: $LOG_DIR" >&2
    exit 1
fi

# A futás napjától függetlenül az előző naptári hónap.
month_start="$(TZ=Europe/Budapest date +%Y-%m-01)"
prev="$(TZ=Europe/Budapest date -d "${month_start} -1 day" +%Y-%m)"
stamp="${prev//-/}"
archive="${LOG_DIR}/logs-${stamp}.tgz"

shopt -s nullglob
files=()
# Közvetlen gyermekek. Minta: csatorna-ÉÉÉÉ-HH-NN.log
# A csatornában betű, szám, aláhúzás és kötőjel lehet.
for path in "$LOG_DIR"/*-"${prev}"-*.log; do
    base="$(basename -- "$path")"
    if [[ "$base" =~ ^[A-Za-z0-9_-]+-${prev}-[0-9]{2}\.log$ ]] && [[ -f "$path" && ! -L "$path" ]]; then
        files+=("$base")
    fi
done

if ((${#files[@]} == 0)); then
    echo "mgw2-archive-logs: nincs archiválandó .log (${prev}) a ${LOG_DIR} könyvtárban"
    exit 0
fi

if [[ -e "$archive" ]]; then
    echo "mgw2-archive-logs: az archívum már létezik, a naplók megmaradnak: $archive" >&2
    exit 1
fi

tmp="$(mktemp --tmpdir="$LOG_DIR" ".logs-${stamp}.XXXXXX")"
cleanup() {
    if [[ -n "${tmp:-}" && -f "$tmp" ]]; then
        rm -f -- "$tmp"
    fi
}
trap cleanup EXIT

# Csak a felsorolt fájlnevek kerülnek bele. A törlés külön lépés: ha a tar
# nem készül el, a naplók a helyükön maradnak.
(
    cd "$LOG_DIR"
    tar -czf "$tmp" -- "${files[@]}"
)

mv -f -- "$tmp" "$archive"
tmp=""
chmod 0640 "$archive"

(
    cd "$LOG_DIR"
    rm -f -- "${files[@]}"
)

echo "mgw2-archive-logs: ${#files[@]} fájl -> ${archive}"
