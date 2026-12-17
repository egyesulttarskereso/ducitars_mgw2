# ducitars-mgw2

Sima PHP backend a Ducitárs.hu mobilapphoz (`ducitars-mobilapp`, Next.js + Capacitor).

A mobil app statikus exportot (`output: 'export'`) használ, ezért nincs saját
szervere — minden API hívás közvetlenül ide, a `https://mgw2.ducitars.hu`
domainre megy (lásd a mobilapp repo `lib/ducitars-api.ts` fájlját).

## Target environment

A célszerver **PHP 8.5**-öt és aktuális/legfrissebb stabil **MariaDB**-t
futtat (lásd `.cursor/rules/php-environment.mdc`). Szabadon használhatók a
modern PHP nyelvi elemek (`??`, return type deklarációk, `random_bytes()`,
stb.) — nincs többé PHP 5.6-os tiltólista.

## Auth séma

Lásd **`AUTH.md`** — ez az irányadó dokumentum a `X-API-KEY` /
`X-USER-AUTH` fejlécekhez és a session-alapú tokenhez. Ezt olvasd el
először, mielőtt endpointot írsz/módosítasz.

## Struktúra

```
.htaccess             /login → /api/login.php (általános: /{név} és /api/{név} → /api/{név}.php)
admin/                Fejlesztés alatti tesztfelület (HTTP Basic Auth) — induláskor 404
  index.php           Automatikus tesztek futtatása és kézi végpont-űrlapok
  catalog.php         Suite-ok és űrlapok listája (új végpontnál ide kell bejegyzés)
api/
  login.php           POST /login — email+jelszó ellenőrzés (members/members_datas
                       ellen), session-token kiadása (X-USER-AUTH)
  logout.php          POST /logout — session törlése
  verify.php          GET  /verify — token → $_SESSION ellenőrzés
  ver.php             POST /ver — minimum app-verzió
lib/
  session_token.php   session_id AES-256-GCM encode/decode (lásd AUTH.md)
logs/                 Alkalmazás-naplók (app_log(), lásd lent) — HTTP-n nem elérhető
config.inc.php        Tisztán konfigurációs konstansok (.env betöltés, API_KEY, DB_* stb.)
library.inc.php       Általános segédfüggvények: db(), json_response(), require_api_key(),
                       charset-konverzió (to_db_charset()/from_db_charset()), rate_limit_check(),
                       login_lockout_*(), app_log()
.env.example          Másold .env néven, töltsd ki
AUTH.md               Auth séma — OLVASD EL ELŐSZÖR
.docs/openapi.yaml            MGW2 API specifikáció — élő, karbantartott dokumentum
.docs/legacy-api-spec-v1.yaml       Régi (v1) API spec — csak tájékoztató kontextus
.docs/legacy-library.inc.php.txt    Régi (v1) globális library — csak tájékoztató kontextus
.docs/legacy-mgw-library.inc.php.txt Régi (v1) MGW-specifikus library — csak tájékoztató kontextus
```

A `.docs/legacy-*` fájlok **NEM** az MGW2 kódbázis részei, és szándékosan
nem `.php` kiterjesztésűek (nehogy véletlenül lefusson a webszerveren, ha a
repo felkerül a document rootba). Kizárólag arra szolgálnak, hogy a régi PHP
kód működése megérthető legyen, amikor egy meglévő, éles fájlt kell
átvenni/átírni — a bennük lévő minták (pl. hardkódolt titkosítási kulcs,
közvetlen SQL string-interpoláció) **nem** követendők az MGW2-ben.

## Telepítés a szerverre

1. Töltsd fel ezt a mappát a `mgw2.ducitars.hu` document rootjába.
2. Apache: `mod_rewrite` legyen bekapcsolva, a vhostban `AllowOverride All`
   (az `.htaccess` `/login` → `/api/login.php` rewrite-jához).
3. Másold `.env.example` → `.env`, töltsd ki (`API_KEY`, `SESSION_ENC_KEY`,
   `SESSION_MAC_KEY` — mindegyik külön, `openssl rand -base64 32`-vel
   generálva).
4. Töltsd ki a "fő config"-ból (`../www3/config.inc.php`) származó
   placeholder kulcsokat is (`AES_PASSWD`, `DB_PHOTOS_DBNAME`,
   `DB_MAIL_DBNAME`, `DB_CONTACTS_DBNAME`, `DB_LOGS_DBNAME`, `DB_DISTANCES_DBNAME`, `SITE_URL`,
   `PHOTO_URL`, `NO_IMAGE`, `SESS_SKIN`, `HEAD_TITLE`) — nélkülük a login
   (és minden, ami az `AES_PASSWD`-t igényli) nem fog helyesen működni.
   Lásd `.env.example` és `config.inc.php` megjegyzéseit.

## Deploy (GitHub Actions → SSH)

A `master`-re push után a GitHub SSH-n elindítja a szerveroldali
`/local/bin/mgw2-deploy.sh` scriptet (sablon: `scripts/mgw2-deploy.sh`).
A script a repón *kívül* él (`/local/bin`), hogy egy rosszindulatú commit ne írja felül
a rootként futó deploy parancsot.

## Végpontok

Lásd `AUTH.md` a teljes auth-folyamathoz, és a mobilapp repo
`.docs/API-ENDPOINTS.md` fájlját a további (regisztrációs) végpontokhoz.

**Megjegyzés:** a mobilapp meglévő regisztrációs végpontjai
(`reg_check_name.php`, `reg_check_email.php`, `reg_get_county.php`,
`reg_get_city.php`) egyelőre a `www.ducitars.hu`-n maradnak — ezek majd később
kerülnek át ide.

## Naplózás (`logs/`)

Hibák/problémák (DB hiba, rate limit / lockout aktiválódás, stb.) a
repo `logs/` mappájába kerülnek, a PHP natív `error_log()`-ja helyett
(ami sok más alkalmazással osztott, nehezen kereshető szerver-szintű
log lenne). A sikertelen belépés nem kerül ide: az a `login_log` táblában
marad. Az időbélyeg Europe/Budapest fali óra.

- **Függvény**: `app_log(string $channel, string $message)` a
  `library.inc.php`-ban.
- **Szabály (mindig, minden hívónál)**: KIZÁRÓLAG hibát/problémát
  naplózunk — soha ne sikeres/normál eseményt. A `$message` legyen
  **kompakt** (egy sor, csak a legszükségesebb infó: mi történt + a
  releváns azonosító, pl. email/IP/kulcs), de önmagában is **érthető**
  (ne csak egy belső hibakód). Ne ismételd meg a hívó függvény nevéből
  triviálisan következő infót.
- **Fájlnév**: `logs/{channel}-{ÉÉÉÉ-HH-NN}.log` — naponta külön fájl
  csatornánként (pl. `logs/login-2026-09-21.log`). A
  `scripts/mgw2-archive-logs.sh` az előző budapesti hónap `.log` fájljait
  `logs-ÉÉÉÉHH.tgz` néven archiválja ugyanebben a könyvtárban, majd törli
  az eredetiket. Cron: minden hónap 1-jén. A `.tgz` őrzése ops döntés.
- **Jelenlegi csatornák**: `login` (rate limit/lockout aktiválódás,
  hibernált-tag-reaktiválási hibák stb.; a sikertelen belépés nem), `db`
  (hiányzó végpontnév, lekérdezési hiba), `ratelimit` (fájl-írási hiba a rate limiternél),
  `badge` (számláló és határ tábla hibája), `fcm` (minden FCM-küldés:
  idő, tag, a két szám, HTTP-státusz, message id vagy hiba — a push
  token nem kerül a sorba; ezt a csatornát a tesztelés kéri, a sikeres
  küldés is benne van).
- **Biztonság**: a `logs/` mappa **NEM** elérhető HTTP-n keresztül (gyökér
  `.htaccess` `RedirectMatch 404`, plusz egy saját `logs/.htaccess` mint
  defense-in-depth). **SOHA ne kerüljön jelszó vagy más titok a naplóba**
  — lásd `security-standards.mdc`. A `logs/*.log` fájlok a `.gitignore`
  miatt nem kerülnek be a repóba, csak a mappa maga (a `.htaccess` fájlon
  keresztül).
- **Teszt**: a `/admin` Naplózás gombja.

## Tesztelés

A teszteket a szerveren, böngészőből futtatod: `/admin`, HTTP Basic Auth
(`ADMIN_USER` és `ADMIN_PASSWORD` sima szöveg a `.env`-ben). Üres jelszónál
a lap 401. A szerveren nincs használható PHP CLI, ezért a felület nem indít
külső php folyamatot: minden eset külön webes kérés.

A `tests/` mappa webről 404. Új végpontnál a katalógus
(`admin/catalog.php`) és az esetlista (`admin/web_cases.php`) bővül.

Induláskor a `/admin` is 404 lesz webről. A felület addig él.

A `login.test.php` csak az input-validációs/API-key/rate-limit réteget
fedi le automatizáltan (DB-kapcsolat nélkül) — a DB-t igénylő üzleti
logikához (sikeres/hibás bejelentkezés, hibernált tag reaktiválása,
newbie-queue) a fájl végén találsz manuális tesztlépéseket, staging DB-hez.
