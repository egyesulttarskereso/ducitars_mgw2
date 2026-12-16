<?php
/**
 * Párkereső kérdések elavult tételei. Basic Auth. Egy kérés egy kérdés:
 * a következő sort a Gemini leírás-segítő modellje nézi meg. A lap addig
 * hívja újra, amíg a tábla végére nem ér. A táblát nem írja. A sikeres
 * modellválasz a logs/pair_quiz_outdated.json fájlba kerül, és onnan jön vissza.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../scripts/pair_quiz_outdated.php';
require_once __DIR__ . '/../scripts/pair_quiz_new.php';

require_admin_basic_auth();
mgw2_api('pair_quiz_outdated');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    $action = is_array($json) && isset($json['action']) ? (string) $json['action'] : '';
    if ($action === 'new') {
        json_response(pair_quiz_new_step());
    }
    $after = is_array($json) && isset($json['after_id']) ? $json['after_id'] : null;
    $afterOk = is_int($after) || (is_string($after) && preg_match('/^\d+$/', $after) === 1);
    if (!$afterOk) {
        json_response(array('ok' => false, 'error' => 'bad_request'), 400);
    }
    $afterId = (int) $after;
    if ($afterId < 0) {
        json_response(array('ok' => false, 'error' => 'bad_request'), 400);
    }

    $total = pair_quiz_outdated_count();
    $next = pair_quiz_outdated_next($afterId);
    if ($total === null || $next['error']) {
        json_response(array('ok' => false, 'error' => 'read_failed', 'after_id' => $afterId), 500);
    }
    if ($next['row'] === null) {
        json_response(array('ok' => true, 'done' => true, 'total' => $total, 'after_id' => $afterId));
    }

    $row = $next['row'];
    $ask = pair_quiz_outdated_resolve($row);
    json_response(array(
        'ok' => true,
        'done' => false,
        'total' => $total,
        'after_id' => $afterId,
        'id' => $row['id'],
        'failed' => !$ask['ok'],
        'config' => $ask['config'],
        'cached' => $ask['cached'],
        'hits' => count($ask['items']),
        'lines' => pair_quiz_outdated_lines($row, $ask),
    ));
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>Párkereső kérdések (2026)</title>
    <style>
        body { font-family: sans-serif; margin: 24px; max-width: 920px; }
        h1 { font-size: 1.4rem; }
        pre { background: #f4f4f4; padding: 12px; overflow: auto; white-space: pre-wrap; min-height: 8rem; }
        .note { color: #6a2a00; }
        button { margin: 8px 8px 0 0; }
    </style>
</head>
<body>
    <h1>Párkereső kérdések (2026)</h1>
    <p><a href="index.php">Vissza a tesztekhez</a></p>
    <p class="note">A parkerdes_kerdesek sorait egyesével kapja meg a gemini-4-hydrogen. A leírás-segítő modellje ennél a lapnál nem fut. Ha a kérdés vagy bármelyik válasza elavult, a sor ELAVULT: azt kézzel inaktívra kell tenni, és ez a sor is a fájlba kerül. Elavult válaszhoz a modell helyettesítőt javasol; abban az ő és ű HTML-kód. A táblát nem módosítja. A gemini-4-hydrogen sikeres válasza a logs/pair_quiz_outdated.json fájlba kerül, a logs/pair_quiz_outdated.txt ugyanaz olvashatóan. Változatlan szövegnél a mentett válasz jön vissza, a modell nem hívódik. Más modell mentése nem számít: ami nincs a jsonban, arra a következő, korábbról indított futás újra rákérdez. A mezőben lévő id utáni folytatás a kimaradt sorra nem tér vissza. Ha a modell nem válaszol, a sor nem kerül a fájlba, és a következő jön. Kulcs vagy modell híján a futás megáll, a már mentett sorok ettől még megjönnek.</p>
    <p class="note">A száz új kérdés külön gomb. Az active=yes sorok és a már megírt, adatbázisba még nem került új kérdések a négy válaszukkal együtt példák a promptban. Tíz kérdésenként hívja a gemini-4-hydrogen modellt, összesen százig. A táblát nem írja. A szöveg a logs/pair_quiz_new.txt, az INSERT a logs/pair_quiz_new_insert.txt, mindkettő ISO-8859-2. Az SQL-ben az ő és ű HTML-kód. A folytatás a logs/pair_quiz_new.json. Újraindításhoz azt a fájlt kell törölni.</p>
    <label>Következő id előtt (0 = az elejétől)
        <input type="text" id="after" value="0">
    </label>
    <button type="button" id="start">Indítás</button>
    <button type="button" id="fresh">Száz új kérdés</button>
    <button type="button" id="stop" disabled>Megállítás</button>
    <pre id="log">Még nincs futás.</pre>
    <script>
    var log = document.getElementById('log');
    var stopBtn = document.getElementById('stop');
    var afterInput = document.getElementById('after');
    var running = false;
    var stopAsked = false;

    function line(text) {
        if (log.textContent === 'Még nincs futás.') {
            log.textContent = '';
        }
        log.textContent += text + '\n';
        log.scrollTop = log.scrollHeight;
    }

    async function run() {
        if (running) {
            return;
        }
        var after = afterInput.value.trim();
        running = true;
        stopAsked = false;
        stopBtn.disabled = false;
        var scanned = 0;
        var hits = 0;
        var failed = 0;
        var saved = 0;
        line('Indul, a ' + after + ' id után.');
        try {
            while (!stopAsked) {
                var response = await fetch('pair_quiz_outdated.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ after_id: after })
                });
                var data = await response.json();
                if (!data.ok) {
                    line('Hiba. Folytatás a ' + after + ' id után.');
                    break;
                }
                if (data.done) {
                    line('Kész. Átnézve=' + scanned + ' elavult=' + hits + ' mentett=' + saved + ' válasz nélkül=' + failed + ' összesen=' + data.total);
                    break;
                }
                scanned += 1;
                if (data.hits > 0) {
                    hits += 1;
                }
                if (data.cached) {
                    saved += 1;
                }
                if (data.failed) {
                    failed += 1;
                }
                for (var i = 0; i < data.lines.length; i++) {
                    line(data.lines[i]);
                }
                if (data.config) {
                    line('A Gemini kulcs vagy a modell nincs beállítva. Megállítva. Folytatás a mezőben lévő id után.');
                    break;
                }
                after = String(data.id);
                afterInput.value = after;
            }
            if (stopAsked) {
                line('Megállítva. Átnézve=' + scanned + ' elavult=' + hits + ' mentett=' + saved + ' válasz nélkül=' + failed + '. Folytatás a mezőben lévő id után.');
            }
        } catch (error) {
            line('A hívás megszakadt: ' + error + '. Folytatás a mezőben lévő id után.');
        }
        running = false;
        stopBtn.disabled = true;
    }

    async function runNew() {
        if (running) {
            return;
        }
        running = true;
        stopAsked = false;
        stopBtn.disabled = false;
        line('Új kérdések indulnak, tizesével, százig.');
        try {
            while (!stopAsked) {
                var response = await fetch('pair_quiz_outdated.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'new' })
                });
                var data = await response.json();
                if (!data.ok) {
                    line('Hiba. A már megírt kérdések a fájlban maradnak.');
                    break;
                }
                if (data.lines) {
                    for (var i = 0; i < data.lines.length; i++) {
                        line(data.lines[i]);
                    }
                }
                if (data.done) {
                    line('Kész. Összesen=' + data.total);
                    break;
                }
                if (data.config || data.failed) {
                    break;
                }
            }
            if (stopAsked) {
                line('Megállítva. A következő indítás onnan folytatja.');
            }
        } catch (error) {
            line('A hívás megszakadt: ' + error + '. A következő indítás onnan folytatja.');
        }
        running = false;
        stopBtn.disabled = true;
    }

    document.getElementById('start').addEventListener('click', run);
    document.getElementById('fresh').addEventListener('click', runNew);
    stopBtn.addEventListener('click', function () { stopAsked = true; });
    </script>
</body>
</html>
