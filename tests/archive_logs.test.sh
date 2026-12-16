#!/bin/bash
# Az mgw2-archive-logs.sh csak az előző hónap .log fájljait archiválja.
# Futtatás: bash tests/archive_logs.test.sh
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
script="${root}/scripts/mgw2-archive-logs.sh"
failures=0

check() {
    local label="$1"
    local ok="$2"
    if [[ "$ok" == "1" ]]; then
        echo "PASS: ${label}"
    else
        echo "FAIL: ${label}"
        failures=$((failures + 1))
    fi
}

month_start="$(TZ=Europe/Budapest date +%Y-%m-01)"
prev="$(TZ=Europe/Budapest date -d "${month_start} -1 day" +%Y-%m)"
cur="$(TZ=Europe/Budapest date +%Y-%m)"
stamp="${prev//-/}"

work="$(mktemp -d)"
empty="$(mktemp -d)"
trap 'rm -rf "$work" "$empty"' EXIT

printf 'regi\n' > "${work}/db-${prev}-15.log"
printf 'kotojel\n' > "${work}/rate-limit-${prev}-02.log"
printf 'ma\n' > "${work}/db-${cur}-01.log"
printf 'szoveg\n' > "${work}/db-${prev}-15.txt"
printf 'masolat\n' > "${work}/db-${prev}-01.log.bak"
printf 'sima\n' > "${work}/not-a-month.log"
printf 'rejtett\n' > "${work}/.htaccess"
mkdir -p "${work}/sub"
printf 'mely\n' > "${work}/sub/db-${prev}-01.log"

bash "$script" "$work"
check "archívum létrejön" "$([[ -f "${work}/logs-${stamp}.tgz" ]] && echo 1 || echo 0)"
check "előző havi .log törlődik" "$([[ ! -e "${work}/db-${prev}-15.log" && ! -e "${work}/rate-limit-${prev}-02.log" ]] && echo 1 || echo 0)"
check "aktuális havi .log megmarad" "$([[ -f "${work}/db-${cur}-01.log" ]] && echo 1 || echo 0)"
check "nem .log megmarad" "$([[ -f "${work}/db-${prev}-15.txt" && -f "${work}/db-${prev}-01.log.bak" && -f "${work}/not-a-month.log" && -f "${work}/.htaccess" ]] && echo 1 || echo 0)"
check "alkönyvtár megmarad" "$([[ -f "${work}/sub/db-${prev}-01.log" ]] && echo 1 || echo 0)"

members="$(tar -tzf "${work}/logs-${stamp}.tgz" | sort)"
expected="$(printf '%s\n' "db-${prev}-15.log" "rate-limit-${prev}-02.log" | sort)"
check "az archívum csak a két .log fájlt tartalmazza" "$([[ "$members" == "$expected" ]] && echo 1 || echo 0)"
if [[ "$members" != "$expected" ]]; then
    echo "  kapott: ${members}"
fi

body="$(tar -xOzf "${work}/logs-${stamp}.tgz" "db-${prev}-15.log")"
check "a tartalom megmarad" "$([[ "$body" == "regi" ]] && echo 1 || echo 0)"

printf 'ujabb\n' > "${work}/db-${prev}-16.log"
set +e
bash "$script" "$work" >/dev/null 2>&1
second=$?
set -e
check "meglévő archívum mellett a script hibával áll meg" "$([[ "$second" -ne 0 ]] && echo 1 || echo 0)"
check "a kimaradt napló nem törlődik" "$([[ -f "${work}/db-${prev}-16.log" ]] && echo 1 || echo 0)"

bash "$script" "$empty" >/dev/null
shopt -s nullglob
left=("${empty}"/logs-*.tgz)
check "üres könyvtárban nincs archívum" "$([[ ${#left[@]} -eq 0 ]] && echo 1 || echo 0)"

if [[ "$failures" -ne 0 ]]; then
    echo "FAIL: ${failures} eset"
    exit 1
fi
echo "OK"
