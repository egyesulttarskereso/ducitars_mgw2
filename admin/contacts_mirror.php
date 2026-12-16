<?php
/**
 * A központi contacts pótlása a shardokból. Basic Auth. Egy kérés egy
 * időkeretes szelet, a lap addig hívja újra, amíg a 999-es shard véget nem ér.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/contacts_mirror.php';

require_admin_basic_auth();
mgw2_api('contacts_mirror');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    $parsed = contacts_mirror_parse($json);
    if (isset($parsed['error'])) {
        json_response(array('ok' => false, 'error' => 'bad_request'), 400);
    }
    set_time_limit(120);
    $step = contacts_mirror_step($parsed);
    json_response($step, !empty($step['ok']) ? 200 : 500);
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>Contacts tükrözés</title>
    <style>
        body { font-family: sans-serif; margin: 24px; max-width: 920px; }
        h1 { font-size: 1.4rem; }
        label { display: block; margin: 8px 0; }
        input[type="text"] { width: 12rem; }
        pre { background: #f4f4f4; padding: 12px; overflow: auto; white-space: pre-wrap; min-height: 8rem; }
        .note { color: #6a2a00; }
        button { margin: 8px 8px 0 0; }
    </style>
</head>
<body>
    <h1>Contacts tükrözés</h1>
    <p><a href="index.php">Vissza a tesztekhez</a></p>
    <p class="note">A contacts_0000–contacts_0999 sorai közül az kerül a központi contacts táblába, amelyik (owner_id, contact_id, contact_type) hármasa még hiányzik. Az INSERT csak ezt a három mezőt írja, az új id-t a contacts.id AUTO_INCREMENT adja. A NULL típus kimarad. Olvasás és írás is a masteren megy. Ha ugyanaz a hármas egy shardon kétszer, a számlálás két ablakban is hiányként mutathatja; a pótlás egyszer szúrja be. A számlálás is lépteti a kurzort, de nem ír: pótlás előtt állítsd vissza a shardot és a következő id-t oda, ahonnan a beszúrásnak indulnia kell. Egyszerre egy futás menjen. A lapot nyitva kell tartani: megszakítás után a mezőkben lévő kurzorról indul újra.</p>
    <label>Kezdő shard (0–999)
        <input type="text" id="shard" value="0">
    </label>
    <label>Következő shard id (0 = az elejétől)
        <input type="text" id="after" value="0">
    </label>
    <button type="button" id="count">Számlálás</button>
    <button type="button" id="apply">Pótlás</button>
    <button type="button" id="stop" disabled>Megállítás</button>
    <pre id="log">Még nincs futás.</pre>
    <script>
    var log = document.getElementById('log');
    var stopBtn = document.getElementById('stop');
    var running = false;
    var stopAsked = false;

    function pad(n) {
        var s = String(n);
        while (s.length < 4) {
            s = '0' + s;
        }
        return s;
    }

    function line(text) {
        if (log.textContent === 'Még nincs futás.') {
            log.textContent = '';
        }
        log.textContent += text + '\n';
        log.scrollTop = log.scrollHeight;
    }

    async function run(apply) {
        if (running) {
            return;
        }
        var shard = document.getElementById('shard').value.trim();
        var after = document.getElementById('after').value.trim();
        if (apply && !window.confirm('A hiányzó sorok bekerülnek a központi contacts táblába. A ' + shard + '. shardtól, a ' + after + ' id-től. Folytatod?')) {
            return;
        }
        running = true;
        stopAsked = false;
        stopBtn.disabled = false;
        var scanned = 0;
        var missing = 0;
        var inserted = 0;
        var skipped = 0;
        line((apply ? 'Pótlás' : 'Számlálás') + ' indul, shard=' + shard + ' after=' + after);
        try {
            while (!stopAsked) {
                var response = await fetch('contacts_mirror.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ shard: shard, after_id: after, apply: apply })
                });
                var data = await response.json();
                if (!data.ok) {
                    line('Hiba. Folytatás: shard=' + (data.shard !== undefined ? data.shard : shard) + ' after=' + (data.after_id !== undefined ? data.after_id : after));
                    break;
                }
                scanned += data.scanned;
                missing += data.missing;
                inserted += data.inserted;
                skipped += data.skipped_null;
                line(
                    pad(data.shard_from) + '@' + data.after_from +
                    ' → ' + pad(data.next_shard) + '@' + data.next_after_id +
                    '  olvasott=' + data.scanned +
                    (apply ? '  beszúrt=' + data.inserted : '  hiány=' + data.missing) +
                    '  üres típus=' + data.skipped_null +
                    '  ' + data.elapsed_ms + ' ms'
                );
                shard = String(data.next_shard);
                after = String(data.next_after_id);
                document.getElementById('shard').value = shard;
                document.getElementById('after').value = after;
                if (data.done) {
                    line('Kész. Összesen olvasott=' + scanned + (apply ? ' beszúrt=' + inserted : ' hiány=' + missing) + ' üres típus=' + skipped);
                    break;
                }
            }
            if (stopAsked) {
                line('Megállítva. Összesen olvasott=' + scanned + (apply ? ' beszúrt=' + inserted : ' hiány=' + missing) + '. Folytatás a mezőkben lévő kurzorról.');
            }
        } catch (error) {
            line('A hívás megszakadt: ' + error + '. Folytatás a mezőkben lévő kurzorról.');
        }
        running = false;
        stopBtn.disabled = true;
    }

    document.getElementById('count').addEventListener('click', function () { run(false); });
    document.getElementById('apply').addEventListener('click', function () { run(true); });
    stopBtn.addEventListener('click', function () { stopAsked = true; });
    </script>
</body>
</html>
