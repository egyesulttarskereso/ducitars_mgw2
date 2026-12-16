# Authentikáció — ducitars-mgw2

> **Ez az irányadó dokumentum** az auth sémához. Ha egy másik Cursor
> ügynök/ablak is dolgozik ezen a repón, ezt a fájlt olvassa el először,
> mielőtt bármilyen API endpointot ír vagy módosít.

## Target environment

**PHP 8.5 + aktuális/legfrissebb stabil MariaDB** (2026-09-21 óta — lásd
`.cursor/rules/php-environment.mdc`). Szabadon használhatók a modern PHP
nyelvi elemek (scalar/return type deklarációk, `??`, `match`, enum-ok,
`random_bytes()`, `str_starts_with()`/`str_contains()`, stb.).

> ⚠️ Korábban (a projekt kezdetén) a cél PHP 5.6.40 + MySQL 5.1.73 volt —
> ha valahol még PHP 5.6-kompatibilitási megjegyzést látsz a kódban, az
> elavult, a fentiek felülírják.

> ⚠️ PHP 8.1 óta a `mysqli` alapértelmezésben **kivételt dob** kapcsolódási/
> lekérdezési hibánál, nem csak a `->connect_error`/`->error` property-t
> állítja be. A `library.inc.php` globálisan visszaállítja a klasszikus
> (property-alapú) viselkedést `mysqli_report(MYSQLI_REPORT_OFF)`-fal — ha
> ezt eltávolítod, a `db()` slave→master fallback logikája elszáll egy
> kezeletlen `mysqli_sql_exception`-nel.

---

## Két HTTP fejléc minden API híváson

### 1. `X-API-KEY` — statikus app-azonosító

- Egy konstans string, a `.env`-ben (`API_KEY`), minden natív app buildbe
  be van égetve.
- **Minden** endpoint (védett és publikus is) legelső sora ellenőrzi
  (`require_api_key()` a `library.inc.php`-ban).
- **Fontos, mit NEM ad ez:** ez nem felhasználó-hitelesítés. Egy natív appba
  épített konstans kinyerhető (APK/IPA dekompilálás, network sniffing). Csak
  egy durva szűrő "ez a mi appunk hívja, nem egy random bot/script" —
  ne építs rá jogosultsági döntést.

### 2. `X-USER-AUTH` — bejelentkezés utáni felhasználó-token

- Csak a bejelentkezést igénylő endpointokon kötelező (pl. csevegés).
- **A PHP `session_id()`-t hordozza, titkosítva.** A cél: a meglévő,
  `$_SESSION`-re erősen támaszkodó legacy kód **változtatás nélkül**
  tovább működjön — a natív app csak egy "átjárót" kap a session-höz.

---

## Miért nem a régi MySQL `AES_ENCRYPT()` megoldás?

A korábbi/meglévő appok így csinálják:
```sql
SELECT HEX(AES_ENCRYPT('<session_id>', '<AES_PASSWD>'))
```

Ennek két valódi gyengesége van:
1. **MySQL `AES_ENCRYPT()` alapból ECB módban titkosít** — nincs IV, ugyanaz
   a bemenet mindig ugyanazt a kimenetet adja, és nincs integritásvédelem
   (a ciphertext módosítható észrevétlenül).
2. **Felesleges DB round-trip** — egy tisztán kriptográfiai műveletért.

**A megoldás**: a `session_id()` + `$_SESSION` architektúra marad, csak a
titkosítás kerül át PHP natív, hitelesített titkosításra:

- **AES-256-GCM** (véletlen 12 byte IV/nonce minden tokennél, beépített
  16 byte authentication tag) — nem ECB, és natívan hitelesített (nincs
  szükség külön HMAC-lépésre, mint egy encrypt-then-MAC sémában).
  > Korábban (PHP 5.6 cél alatt) AES-256-CBC + különálló HMAC-SHA256-ot
  > használtunk, mert a GCM `$tag` paramétere csak PHP 7.1+-tól elérhető —
  > ez a korlátozás megszűnt a PHP 8.5-ös célváltással (2026-09-21), ezért
  > GCM-re egyszerűsítettük.

Ez a `lib/session_token.php`-ban van implementálva.

---

## Folyamat

### Login (`POST /login` → `api/login.php`)

```php
session_start();                          // PHP generálja a session_id-t
$_SESSION['sess_member_id'] = $memberId;   // A KULCS MEZŐ NEVE: 'sess_member_id',
                                            // nem 'user_id' — ez a valódi legacy
                                            // $_SESSION-konvenció (members.id),
                                            // amit login.php is követ.
// ... bármilyen további $_SESSION mező (pl. sess_member_all_data — a teljes
// profil-pillanatkép, MÁR UTF-8-ra konvertálva, lásd api/login.php)

$token = session_token_encode(session_id());
// $token megy vissza a kliensnek X-USER-AUTH-ként a JSON válaszban
```

### Védett endpoint (pl. jövőbeli csevegés)

```php
require_api_key();    // X-API-KEY ellenőrzés — 401, ha hibás
require_user_auth();  // X-USER-AUTH dekódolás → session_id($sid); session_start();
                       // 401, ha a token érvénytelen VAGY nincs $_SESSION['sess_member_id']

// innentől $_SESSION pontosan úgy elérhető, mint a login.php-ban beállítva
$memberId = $_SESSION['sess_member_id'];
```

### Logout (`api/logout.php`)

```php
require_api_key();
require_user_auth();   // resume-olja a session-t a tokenből

$_SESSION = array();
session_destroy();     // a token ezután érvénytelen (a session_id már nem létezik)
```

A body `refresh_token` mezője, ha érvényes, törli az eszköz sorát a
`mgw2_refresh_tokens` táblából. Élő session nélkül is `200`, ha a refresh
token még jó. A jelszavas belépés és minden sikeres `POST /login_refresh`
új, 30 napos tokent ad (`REFRESH_TOKEN_TTL`). A táblában csak a SHA-256
hash van. A megújítás nem lépteti a login zárolást.

---

## Implementáció helye

- `config.inc.php` — tisztán konfigurációs konstansok, `.env` betöltés
- `library.inc.php` — `require_api_key()`, DB kapcsolat, `json_response()`, charset-konverzió, rate limiting
- `lib/session_token.php` — `session_token_encode()` / `session_token_decode()` / `require_user_auth()`
- `lib/refresh_token.php` — refresh token kiadás, csere, visszavonás (`mgw2_refresh_tokens`)
- `lib/member_session.php` — közös session-építés a login és a login_refresh számára
- `api/login.php` — login, session-token és refresh token kiadás (`POST /login`)
- `api/login_refresh.php` — lejárt session pótlása refresh tokennel (`POST /login_refresh`)
- `api/verify.php` — token → `$_SESSION` ellenőrzés (pl. app-indításkor "vagyok-e még bejelentkezve")
- `api/logout.php` — session törlés és az eszköz refresh tokenjének visszavonása

## Szükséges `.env` kulcsok

```env
API_KEY=<openssl rand -base64 32>
SESSION_ENC_KEY=<openssl rand -base64 32>   # AES-256-GCM kulcs (nincs külön MAC-kulcs)
DB_HOST=localhost
DB_NAME=ducitars
DB_USER=
DB_PASS=
```

Lásd `.env.example` a további (DB_SLAVE_*, AES_PASSWD, legacy shard-nevek
stb.) kulcsokért.

## Manuális tesztelés (nincs automatizált teszt keret a repóban)

1. **Sikeres login**: `POST /login` érvényes `email`+`password`
   JSON body-val, `X-API-KEY` fejléccel → `200`, `success: true`, `token`
   mezővel.
2. **Hibás jelszó/email**: → `401`, `Sikertelen bejelentkezés`.
3. **Hiányzó/hibás formátumú email** (pl. `"nemvalidemail"`) → `400`,
   `Érvénytelen email formátum`.
4. **Hiányzó X-API-KEY** → `401`, `Érvénytelen API kulcs`.
5. **Rate limit** (rövid, sliding window): 11. egymást követő próbálkozás
   ugyanarra az emailre 5 percen belül (bármilyen IP-ről) → `429`,
   `Túl sok próbálkozás...`. Email-alapú, nem IP-alapú kulcs
   (lásd `api/login.php`).
6. **Lockout** (hosszú, kumulatív, időbeli lecsengés nélkül): 10.
   SIKERTELEN próbálkozás ugyanarra az emailre → 2 óra teljes zárolás,
   `429`, `Túl sok sikertelen próbálkozás, próbáld újra N perc múlva`. Ez
   automatikusan tesztelve NEM login.php-n keresztül (mert a rövid rate
   limit is 10-es küszöbön van, mindig előbb tüzelne) — lásd
   `tests/login_lockout.test.php`, ami a `library.inc.php`
   `login_lockout_*()` függvényeit direktben teszteli.
7. **Verify**: sikeres login után a kapott `token`-nel `GET /verify`
   `X-USER-AUTH` fejlécben → `200`, `authenticated: true`.
8. **Logout**: `POST /logout` a token-nel → utána ugyanazzal a tokennel
   `verify` már `401`-et adjon (a session megszűnt). Ha a body tartalmaz
   `refresh_token`-t, az adott eszköz sora törlődik.
9. **Login refresh**: a login `refresh_token` mezőjével `POST /login_refresh`
   → `200`, új `token` és új `refresh_token`. A régi refresh token utána `401`.
10. **Charset**: ékezetes email (pl. `íéáűő@...` teszt karakterekkel egy
   megjegyzés/username mezőben, ha van ilyen) DB-be írás/kiolvasás után is
   helyesen jelenjen meg UTF-8-ban a JSON válaszban.

## Nyitott kérdés / TODO

- A régi natív appok és a `www.ducitars.hu` legacy backend továbbra is a
  MySQL `AES_ENCRYPT()` sémát használják — ez a repo (`mgw2.ducitars.hu`) az
  **új** backend, saját, itt leírt sémával. A kettő **nem kompatibilis**
  egymással (más token formátum), ez szándékos — ne próbáld meg
  visszafejteni az `mgw2` tokent a régi MySQL `AES_DECRYPT()`-tel vagy
  fordítva.

- ⚠️ **A jelszó-ELLENŐRZÉS (nem a session-token) továbbra is a legacy
  MySQL `AES_ENCRYPT()` sémát használja** (`members_datas.password_enc`,
  `AES_PASSWD` kulccsal) — ez TUDATOSAN VÁLLALT security debt, felhasználói
  döntés (2026-09-21, lásd chat), NEM ajánlott gyakorlat. Az ok: más, még
  nem migrált endpointok is ugyanezt az oszlopot használják, ezért most nem
  váltunk `password_hash()`-re. Jövőbeli feladat: egyszeri batch-migráció
  (`AES_PASSWD`-vel visszafejtve + `password_hash()`-elve egy ÚJ oszlopba,
  a `password_enc` érintése/törlése nélkül, hogy a legacy rendszer tovább
  működjön), majd az MGW2 `login.php` átállítása kizárólag az új oszlopra.
  Lásd `library.inc.php` `legacy_aes_encrypt_hex()` és `api/login.php`.
