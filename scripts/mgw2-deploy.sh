#!/bin/bash
# ============================================================================
# MGW2 éles deploy — ezt a fájlt MÁSOLNI kell a szerverre, a git repón kívülre:
#   /local/bin/mgw2-deploy.sh
#
# Miért nem a document rootból futtatjuk?
# Ha a GitHub Actions a repo-beli scriptet futtatná, egy rosszindulatú
# main-commit átírhatná a scriptet, és a KÖVETKEZŐ deploy már rootként
# futtatná. A /local/bin alatti, git-en kívüli másolat ezt megakadályozza.
# ============================================================================
set -eu

REPO="/home/www-data/CSERELD_KI/ducitars-mgw2"
LOG="/var/log/mgw2-deploy.log"

# A GitHubról HUZÓ kulcs (amivel a clone készült). Ez NEM az Actions
# deploy kulcs. Cseréld ki a saját egyedi fájlnevedre.
GITHUB_SSH_KEY="/root/.ssh/CSERELD_KI_A_CLONE_KULCS_FAJLNEVET"

{
    echo "===== $(date -Iseconds) deploy start ====="
    cd "$REPO"

    if [ -f "$GITHUB_SSH_KEY" ]; then
        export GIT_SSH_COMMAND="ssh -i ${GITHUB_SSH_KEY} -o IdentitiesOnly=yes"
    fi

    git fetch origin
    git reset --hard origin/main

    # A git rootként fut, a checkoutolt fájlok root:root lennének.
    # A PHP www-data-ként olvassa a kódot; írni csak a logs/ kell neki.
    # A chown -R alapból nem követi a symlinkeket.
    chown -R CSERELD_KI:www-data "$REPO"
    chmod 2775 "$REPO/logs"
    # A PHP umask gyakran 022, a napló 0644. A chown után a www-data
    # már nem tulajdonos, csoport-írás nélkül nem tudna hozzáfűzni.
    find "$REPO/logs" -type f -name '*.log' -exec chmod 0664 {} +

    echo "HEAD: $(git rev-parse --short HEAD) $(git log -1 --pretty=format:'%s')"
    echo "===== $(date -Iseconds) deploy ok ====="
} >>"$LOG" 2>&1
