# Adatbázis-sémák

A Ducitárs dumpja (`paromdb2`, 2026-12-09) adat nélkül. A shardolt táblákból egy minta van, a többi shard sémája azonos. A mobilapp ezt a mappát olvassa: `../ducitars-mgw2/.docs/schema/`.

| Fájl | Adatbázis |
| --- | --- |
| `ducitars.sql` | `ducitars` |
| `ducitars_contacts.sql` | `contacts`, `contacts_0000`, `contacts_schema` |
| `ducitars_mail.sql` | `mail_0000`, `mailq`, `spammer_log`, `templates` |
| `ducitars_logs.sql` | `ducitars_logs` |
| `ducitars_photos.sql` | `ask_photo`, `photo_moderator`, `photo_offer`, `photos_00` |
| `ducitars_old_tables.sql` | egy `login_log_archive_YYYY` minta |
| `parom_distances_from_1.sql` | közös `parom_distances`, csak a `from_1` |
| `ducitars_mgw2_additive.sql` | a mobilhoz hozzáadott oszlopok és táblák |
| `ducitars_mgw2_ga.sql` | a két GA4 naplótábla a `ducitars_logs` sémában |

A `mail_0000` … `mail_0999` és a `contacts_0000` … `contacts_0999` az userid utolsó három jegye (`1234567` → `mail_0567`). A `photos_00` … `photos_99` az utolsó két jegy. A `parom_distances` 3845 azonos `from_N` tábla (`to`, `distance`); ezt a Ducitárs is használja, a gateway nem módosítja.

A `members.status` választja az adattáblát: `active` → `members_datas`, `deleted` → `members_datas_archive`, `hibernated` → `members_datas_hibernated`.

A profilmezők a Ducitárs enumjai (testalkat, gyerek, munka, humor). A Párom `weight`, `nationality`, `hair_style`, piercing, tetoválás és `vipplus_time` oszlopai nincsenek meg, és nem vesszük fel őket.

A mobil oszlopait és az `mgw2_*` táblákat a `ducitars_mgw2_additive.sql` írja le. Ez a készlet már fent van: refresh token, badge kurzor, `spam_alert_day`, `profile_report`, `profile_ai_bio`, hibajelentés, Play és Apple napló. A Párom `push_notifications`, `aff_*` és régi kampánytáblái kimaradnak, a gateway nem használja őket. A `parom_distances` közös marad.

A fork után a Páromon egy új mobilnapló-pár jelent meg. A `ducitars_logs.mgw2_ga_client` és a `ducitars_logs.mgw2_ga_once` a `ducitars_mgw2_ga.sql` fájlban van, `MyISAM`, `latin1`. Egy `mgw2_ga_client` sor egy tag utolsó Firebase app instance azonosítója. Egy `mgw2_ga_once` sor egy tag és egy egyszeri eseménynév. Felvitel kézzel. A GA4 küldés nem futtat DDL-t. Ha a tábla hiányzik, a kérés megy tovább, az esemény kimarad.

Felvitel az additive készletre: `/admin`, előbb az ellenőrzés, utána az alkalmazás (`scripts/ducitars_schema_apply.php`). Az `is_ai` az 1000 levélsardra és a `templates` táblára külön, újrafuttatható lépés (`scripts/tmp_add_mail_is_ai.php`). A PHP kérés-útvonala nem futtat DDL-t. A szerver MySQL 5.1, ezért a script nézi az `information_schema`-t, és a `vip.type` bővítése csak a dump értékkészletére indul.
