<?php
/**
 * A nem 90×120-as _thumb120.jpg fájlok újraírása a nagy képből. Basic Auth.
 * Egy kérés legfeljebb ezer fájl, a lap addig hívja újra, amíg a 99-es véget nem ér.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../scripts/thumb120_refit.php';

require_admin_basic_auth();
mgw2_api('thumb120_refit');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    $parsed = thumb120_refit_parse(is_array($json) ? $json : null);
    if (isset($parsed['error'])) {
        json_response(array('ok' => false, 'error' => 'bad_request'), 400);
    }
    $root = defined('PHOTO_DIR') ? (string) PHOTO_DIR : '';
    if (trim($root) === '') {
        json_response(array('ok' => false, 'error' => 'PHOTO_DIR üres'), 500);
    }
    set_time_limit(0);
    $step = thumb120_refit_step($root, $parsed['shard'], $parsed['after']);
    json_response($step, !empty($step['ok']) ? 200 : 500);
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>Thumb120 javítás</title>
    <style>
        body { font-family: sans-serif; margin: 24px; max-width: 920px; }
        h1 { font-size: 1.4rem; }
        pre { background: #f4f4f4; padding: 12px; overflow: auto; white-space: pre-wrap; min-height: 8rem; }
        .note { color: #6a2a00; }
        button { margin: 8px 8px 0 0; }
    </style>
</head>
<body>
    <h1>Thumb120 javítás</h1>
    <p><a href="index.php">Vissza a tesztekhez</a></p>
    <p class="note">A PHOTO_DIR 00–99 könyvtáraiban a {photo_id}_thumb120.jpg fájlokat nézi, ezrenként. Ami nem pontosan 90×120, azt a mellette lévő nagy {photo_id}.jpg-ből írja újra: a kép a keretbe fér, a kimaradó sáv fehér, a fájl mindig 90×120. A pontosan 90×120-as bélyeget, a _thumb250-et és a _thumb400-at nem írja újra. Minden átírt fájlnál kiírja a régit és az újat. Ha a nagy kép hiányzik, a bélyeg marad. Egyszerre egy futás menjen. A lapot nyitva kell tartani.</p>
    <button type="button" id="start">Javítás</button>
    <button type="button" id="stop" disabled>Megállítás</button>
    <pre id="log">Még nincs futás.</pre>
    <script>
    var log = document.getElementById('log');
    var stopBtn = document.getElementById('stop');
    var startBtn = document.getElementById('start');
    var running = false;
    var stopAsked = false;

    function pad(n) {
        var s = String(n);
        return s.length < 2 ? '0' + s : s;
    }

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
        running = true;
        stopAsked = false;
        startBtn.disabled = true;
        stopBtn.disabled = false;
        var shard = 0;
        var after = '';
        var examined = 0;
        var resized = 0;
        var errors = 0;
        while (shard <= 99 && !stopAsked) {
            var response = await fetch('thumb120_refit.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ shard: shard, after: after })
            });
            var data = null;
            try {
                data = await response.json();
            } catch (error) {
                data = null;
            }
            if (!data || data.ok !== true) {
                line(pad(shard) + ': a kérés nem sikerült (' + response.status + ')');
                break;
            }
            var rows = data.lines || [];
            for (var i = 0; i < rows.length; i++) {
                line(rows[i]);
            }
            examined += data.examined || 0;
            resized += data.resized || 0;
            errors += data.errors || 0;
            if ((data.examined || 0) > 0) {
                line(pad(shard) + ': +' + data.examined + ' megnézve, +' + data.resized + ' átméretezve');
            }
            if (data.done) {
                shard++;
                after = '';
            } else {
                after = data.after || after;
            }
        }
        if (stopAsked) {
            line('Megállítva a ' + pad(Math.min(shard, 99)) + ' könyvtárnál.');
        }
        line('Vége. Megnézve ' + examined + ', átméretezve ' + resized + ', hiba ' + errors + '.');
        running = false;
        startBtn.disabled = false;
        stopBtn.disabled = true;
    }

    startBtn.addEventListener('click', function () {
        log.textContent = 'Még nincs futás.';
        run();
    });
    stopBtn.addEventListener('click', function () {
        stopAsked = true;
        stopBtn.disabled = true;
    });
    </script>
</body>
</html>
