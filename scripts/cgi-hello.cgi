#!/bin/bash
# ============================================================================
# TESZT CGI — secret nélkül, böngészőből hívható.
# Másold ide: /local/cgi-bin/hello.cgi
# Csak annyit csinál, hogy kiírja: CGI fut. NEM indít git-et.
# Ha a próba megvan, vedd le vagy tiltsd (nyilvános, bárki meghívhatja).
# ============================================================================
echo "Content-Type: text/plain; charset=utf-8"
echo ""
echo "hello world"
echo "CGI OK"
echo "date: $(date -Iseconds)"
echo "user: $(id)"
echo "script: $0"
