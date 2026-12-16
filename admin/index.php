<?php
/**
 * Fejlesztés alatti tesztfelület. HTTP Basic Auth.
 * A tesztek ugyanebben a webes PHP-ban futnak, CLI nélkül.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/push_test.php';

require_admin_basic_auth();

function admin_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function admin_form(string $tool, array $form, string $action, bool $apiKey): void
{
    echo '<form method="post" data-tool="' . admin_h($tool) . '" data-action="' . admin_h($action) . '">';
    echo '<h3>' . admin_h((string) $form['title']) . '</h3>';
    if (($form['note'] ?? '') !== '') {
        echo '<p class="note">' . admin_h((string) $form['note']) . '</p>';
    }
    foreach ($form['fields'] as $field) {
        $type = isset($field['type']) ? (string) $field['type'] : 'text';
        echo '<label>' . admin_h((string) $field['label']);
        echo '<input type="' . admin_h($type) . '" name="' . admin_h((string) $field['name']) . '">';
        echo '</label>';
    }
    if ($apiKey) {
        echo '<label><input type="checkbox" name="bad_api_key" value="1"> Hibás X-API-KEY küldése</label>';
    }
    echo '<button type="submit">' . ($apiKey ? 'Hívás' : 'Push küldése') . '</button>';
    echo '<a class="jump" href="#eredmeny">Eredményre ugrás</a></form>';
}

function admin_suite(string $name, array $suite): void
{
    $label = (string) ($suite['label'] ?? '');
    $kind = (string) ($suite['kind'] ?? '');
    $note = isset($suite['note']) ? (string) $suite['note'] : '';
    echo '<div class="suite">';
    if ($note !== '') {
        echo '<p class="note">' . admin_h($note) . '</p>';
    }
    echo '<button type="button" data-suite="' . admin_h($name) . '" data-kind="' . admin_h($kind) . '">';
    echo admin_h($label);
    echo '</button>';
    echo '<a class="jump" href="#eredmeny">Eredményre ugrás</a></div>';
}

$catalog = require __DIR__ . '/catalog.php';
$suites = isset($catalog['suites']) && is_array($catalog['suites']) ? $catalog['suites'] : array();
$maintenance = isset($catalog['maintenance']) && is_array($catalog['maintenance']) ? $catalog['maintenance'] : array();
$forms = isset($catalog['forms']) && is_array($catalog['forms']) ? $catalog['forms'] : array();
$push = isset($catalog['push']) && is_array($catalog['push']) ? $catalog['push'] : array();

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="utf-8">
    <title>MGW2 teszt</title>
    <style>
        body { font-family: sans-serif; margin: 24px; max-width: 920px; }
        h1 { font-size: 1.4rem; }
        section { margin: 28px 0; }
        form, .suite { border: 1px solid #ccc; padding: 12px 16px; margin: 12px 0; }
        label { display: block; margin: 8px 0; }
        input[type="text"], input[type="password"] { width: 100%; max-width: 420px; }
        pre { background: #f4f4f4; padding: 12px; overflow: auto; white-space: pre-wrap; }
        .note { color: #6a2a00; }
        button { margin-top: 8px; }
        nav.menu a { margin-right: 14px; }
        a.jump { margin-left: 8px; }
    </style>
</head>
<body>
    <h1>MGW2 teszt</h1>
    <p>Fejlesztés alatti felület. A tesztek itt, böngészőből futnak, CLI nélkül. Induláskor a /admin webről elérhetetlen lesz. A beírt mezők utolsó értéke űrlaponként sütiben marad. A hibás X-API-KEY jelölő nem.</p>
    <nav class="menu">
        <a href="#eredmeny">Eredmény</a>
        <a href="#automatikus">Automatikus tesztek</a>
        <a href="#kezi">Kézi hívások</a>
        <a href="#push-lathato">Látható push</a>
        <a href="#push-csendes">Csendes push</a>
        <a href="#karbantartas">Karbantartás</a>
    </nav>

    <section id="eredmeny">
        <h2>Eredmény</h2>
        <pre id="result">Még nincs futás.</pre>
    </section>

    <section id="automatikus">
        <h2>Automatikus tesztek</h2>
        <?php foreach ($suites as $suiteName => $suite): ?>
            <?php admin_suite((string) $suiteName, $suite); ?>
        <?php endforeach; ?>
    </section>

    <section id="kezi">
        <h2>Kézi hívások</h2>
        <?php foreach ($forms as $toolName => $form): ?>
            <?php admin_form((string) $toolName, $form, 'invoke.php', true); ?>
        <?php endforeach; ?>
    </section>

    <section id="push-lathato">
        <h2>Látható push</h2>
        <p class="note">Tálcán megjelenő értesítés. A küldő neve a tag táblájából jön. Levél, esemény és egyenleg nem változik. Érvénytelen token törlődik. Ha a fogadó kapcsolója nem yes, a látható lépés csendes marad.</p>
        <?php foreach ($push as $toolName => $form): ?>
            <?php if (!push_test_is_visible((string) $toolName)) { continue; } ?>
            <?php admin_form((string) $toolName, $form, 'push_send.php', false); ?>
        <?php endforeach; ?>
    </section>

    <section id="push-csendes">
        <h2>Csendes push</h2>
        <p class="note">Nincs tálcaértesítés. A jelvény vagy a nyitott lap frissül. Levél, esemény és egyenleg nem változik.</p>
        <?php foreach ($push as $toolName => $form): ?>
            <?php if (push_test_is_visible((string) $toolName)) { continue; } ?>
            <?php admin_form((string) $toolName, $form, 'push_send.php', false); ?>
        <?php endforeach; ?>
    </section>

    <section id="karbantartas">
        <h2>Karbantartás</h2>
        <?php foreach ($maintenance as $suiteName => $suite): ?>
            <?php admin_suite((string) $suiteName, $suite); ?>
        <?php endforeach; ?>
        <div class="suite">
            <p class="note">A parkerdes_kerdesek kérdését és négy válaszát a gemini-4-hydrogen nézi meg, kérdésenként. A leírás-segítő modellje itt nem fut. Ha a kérdés vagy bármelyik válasza elavult, a sor inaktiválandó. A választ a logs/pair_quiz_outdated.json őrzi, a txt ugyanaz olvashatóan. Változatlan szövegnél a json-ból jön. Ugyanott készülhet száz új, active=yes példákból tanult kérdés: szöveg és INSERT külön ISO-8859-2 fájlba. A táblát nem módosítja. Hosszú futás, a lap kurzorról folytatható.</p>
            <p><a href="pair_quiz_outdated.php">Párkereső kérdések (2026)</a></p>
        </div>
        <div class="suite">
            <p class="note">A központi contacts táblába pótolja a shardokban meglévő, onnan hiányzó sorokat. Számlál és ír is, a lap kurzorról folytatható.</p>
            <p><a href="contacts_mirror.php">Contacts tükrözés</a></p>
        </div>
        <div class="suite">
            <p class="note">A PHOTO_DIR 00–99 könyvtáraiban ezrenként nézi a _thumb120.jpg fájlokat. Ami nem pontosan 90×120, azt a nagy képből írja újra, fehér háttérrel, mindig 90×120-ra. A pontos fájlt, a _thumb250-et és a _thumb400-at nem írja újra. Kiírja a fájlt és a régi meg az új méretet.</p>
            <p><a href="thumb120_refit.php">Thumb120 javítás</a></p>
        </div>
    </section>
    <script>
    var result = document.getElementById('result');

    function cookiePath() {
        var path = location.pathname;
        if (path.charAt(path.length - 1) === '/') {
            return path;
        }
        var slash = path.lastIndexOf('/');
        var last = path.slice(slash + 1);
        if (last.indexOf('.') === -1) {
            return path + '/';
        }
        return path.slice(0, slash + 1);
    }

    function readFields(tool) {
        var name = 'mgw2_admin_' + tool + '=';
        var parts = document.cookie.split('; ');
        for (var i = 0; i < parts.length; i++) {
            if (parts[i].indexOf(name) === 0) {
                try {
                    var parsed = JSON.parse(decodeURIComponent(parts[i].slice(name.length)));
                    return parsed && typeof parsed === 'object' ? parsed : {};
                } catch (error) {
                    return {};
                }
            }
        }
        return {};
    }

    function remembered(form) {
        var fields = {};
        form.querySelectorAll('input[name]').forEach(function (input) {
            if (input.name === 'bad_api_key' || input.type === 'checkbox') {
                return;
            }
            fields[input.name] = input.value;
        });
        return fields;
    }

    function saveFields(form) {
        var secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = 'mgw2_admin_' + form.getAttribute('data-tool') + '='
            + encodeURIComponent(JSON.stringify(remembered(form)))
            + '; Path=' + cookiePath() + '; Max-Age=31536000; SameSite=Lax' + secure;
    }

    function loadFields(form) {
        var saved = readFields(form.getAttribute('data-tool'));
        form.querySelectorAll('input[name]').forEach(function (input) {
            if (input.name === 'bad_api_key' || input.type === 'checkbox') {
                return;
            }
            if (Object.prototype.hasOwnProperty.call(saved, input.name)) {
                input.value = String(saved[input.name]);
            }
        });
    }

    function show(text) {
        result.textContent = text;
    }

    function suiteHead(label, call) {
        return 'Eredmény: ' + label + '\nHívás: ' + call + '\n\n';
    }

    async function runCases(name, label) {
        var call = 'GET case.php?suite=' + name;
        show(suiteHead(label, call) + 'Fut…');
        var meta = await fetch('case.php?suite=' + encodeURIComponent(name));
        if (!meta.ok) {
            show(suiteHead(label, call) + 'A suite lekérése sikertelen (' + meta.status + ').');
            return;
        }
        var info = await meta.json();
        var lines = [];
        var failed = 0;
        for (var i = 0; i < info.count; i++) {
            var response = await fetch('case.php?suite=' + encodeURIComponent(name) + '&i=' + i);
            var item = await response.json();
            lines.push((item.pass ? 'PASS: ' : 'FAIL: ') + item.label + (item.pass ? '' : ' (' + item.status + ' ' + item.body + ')'));
            if (!item.pass) {
                failed++;
            }
        }
        lines.push('');
        lines.push(failed === 0 ? 'ALL PASS' : failed + ' FAILURE(S)');
        show(suiteHead(label, call + ' és &i=0..' + (info.count - 1)) + lines.join('\n'));
    }

    async function runScript(name, label) {
        var call = 'GET script.php?name=' + name;
        show(suiteHead(label, call) + 'Fut…');
        var response = await fetch('script.php?name=' + encodeURIComponent(name));
        show(suiteHead(label, call) + await response.text());
    }

    document.querySelectorAll('button[data-suite]').forEach(function (button) {
        button.addEventListener('click', function () {
            var kind = button.getAttribute('data-kind');
            var name = button.getAttribute('data-suite');
            var label = button.textContent.trim();
            if (kind === 'skip') {
                var note = button.parentNode.querySelector('.note');
                show(suiteHead(label, 'nincs hívás') + (note ? note.textContent : 'Ez a suite böngészőből nem fut.'));
                return;
            }
            var job = kind === 'script' ? runScript(name, label) : runCases(name, label);
            job.catch(function (error) {
                show(suiteHead(label, name) + String(error));
            });
        });
    });

    document.querySelectorAll('form[data-tool]').forEach(function (form) {
        loadFields(form);
        form.addEventListener('input', function () {
            saveFields(form);
        });
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            saveFields(form);
            var fields = remembered(form);
            var bad = form.querySelector('input[name="bad_api_key"]');
            var title = form.querySelector('h3').textContent.trim();
            var action = form.getAttribute('data-action') || 'invoke.php';
            var payload = {
                tool: form.getAttribute('data-tool'),
                fields: fields
            };
            if (bad) {
                payload.bad_api_key = bad.checked;
            }
            var head = suiteHead(title, 'POST ' + action + '\n' + JSON.stringify(payload));
            show(head + 'Fut…');
            fetch(action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            }).then(function (response) {
                return response.json();
            }).then(function (data) {
                show(head + 'HTTP ' + data.status + '\n\n' + data.body);
            }).catch(function (error) {
                show(head + String(error));
            });
        });
    });
    </script>
</body>
</html>
