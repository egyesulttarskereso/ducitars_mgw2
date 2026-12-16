<?php
/**
 * Fejlesztés alatti /admin katalógus. Új végpontnál ide kerül egy suite
 * és/vagy egy űrlap — lásd .cursor/rules/admin-test-ui.mdc.
 *
 * A push tömb élő FCM, az admin/push_send.php küldi. A látható és a
 * csendes űrlap külön blokkban van: push_test_is_visible() választ.
 * kind=cases: admin/web_cases.php, esetenként egy webes kérés.
 * kind=script: a meglévő tests/{név}.test.php ugyanebben a folyamatban.
 * kind=skip: a szerveren nem futtatható (nincs CLI, a stub sem él).
 * A maintenance tömb a Karbantartás blokk: ezek adatot írnak, nem tesztek.
 */

return array(
    'suites' => array(
        'mail_probe' => array(
            'label' => 'Helyi mail() próba',
            'kind' => 'script',
            'note' => 'Helyi mail() és send_site_mail a tarhelyem@gmail.com címre, plusz egy helyi levél a SPAM_ALERT_EMAIL címre. Feladó a noreply. Nem SES.',
        ),
        'ver' => array('label' => 'Verziókapu (POST /ver)', 'kind' => 'cases'),
        'bug_report' => array(
            'label' => 'Hibajelentés',
            'kind' => 'cases',
            'note' => 'Session nélkül is megy. Az éles jelentés az űrlapról, a ducitars_logs.mgw2_bug_report táblába, levél a SPAM_ALERT_EMAIL címre. A táblát kézzel kell létrehozni.',
        ),
        'bug_report_rules' => array(
            'label' => 'Hibajelentés mezők és levél',
            'kind' => 'script',
        ),
        'login' => array(
            'label' => 'Login validáció',
            'kind' => 'cases',
            'note' => 'Csak a bemenet-ellenőrzés. A rate limit ág a valódi adatbázist érné, az nincs a listában.',
        ),
        'login_refresh' => array(
            'label' => 'Login refresh validáció',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ágak. A sikeres megújítás az űrlapról, éles tokennel.',
        ),
        'badge_cursors' => array(
            'label' => 'Badge határok',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az érvényes mentés az űrlapról, éles sessionnel.',
        ),
        'badge_counts' => array(
            'label' => 'Badge számlálók',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A számok az űrlapról, éles sessionnel.',
        ),
        'welcome' => array(
            'label' => 'Welcome főoldal',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A főoldal az űrlapról, éles sessionnel.',
        ),
        'account' => array(
            'label' => 'Account státusz és VIP',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A státusz az űrlapról, éles sessionnel. Törölt és hibernált tag is 200.',
        ),
        'account_delete' => array(
            'label' => 'Öntörlés validáció',
            'kind' => 'cases',
            'note' => 'Csak a törlés előtti ágak. Sikeres törlés nincs a listában.',
        ),
        'account_delete_rules' => array(
            'label' => 'Öntörlés szabály',
            'kind' => 'script',
        ),
        'hibernate' => array(
            'label' => 'Hibernálás validáció',
            'kind' => 'cases',
            'note' => 'Csak a hibernálás előtti ágak. Sikeres hibernálás nincs a listában.',
        ),
        'hibernate_rules' => array(
            'label' => 'Hibernálás szabály',
            'kind' => 'script',
        ),
        'diploma_mode' => array(
            'label' => 'Diplomás mód',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles váltás az űrlapról. A yes csak pay_diploma_mode yes mellett íródik.',
        ),
        'diploma_mode_rules' => array(
            'label' => 'Diplomás mód szabály',
            'kind' => 'script',
        ),
        'account_rules' => array(
            'label' => 'Account státusz és VIP szabály',
            'kind' => 'script',
        ),
        'welcome_rules' => array(
            'label' => 'Welcome gyorskeresés és lista SQL',
            'kind' => 'script',
        ),
        'search_menu' => array(
            'label' => 'Keresés menü',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lista az űrlapról, éles sessionnel.',
        ),
        'search_menu_rules' => array(
            'label' => 'Keresés menü SQL',
            'kind' => 'script',
        ),
        'search_delete' => array(
            'label' => 'Mentett keresés törlése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A törlés az űrlapról, éles sessionnel. Csak a saját hand sor.',
        ),
        'search_delete_rules' => array(
            'label' => 'Mentett keresés törlés SQL',
            'kind' => 'script',
        ),
        'search_results' => array(
            'label' => 'Keresés találatok',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lista az űrlapról, éles sessionnel.',
        ),
        'search_results_rules' => array(
            'label' => 'Keresés találati szabály',
            'kind' => 'script',
        ),
        'search_count' => array(
            'label' => 'Keresés találatszám',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A szám az űrlapról, éles sessionnel. Ugyanaz a szűrés, mint a találati lista.',
        ),
        'search_count_rules' => array(
            'label' => 'Keresés találatszám és lista egyezése',
            'kind' => 'script',
        ),
        'messages' => array(
            'label' => 'Üzenetlista',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lap az űrlapról, éles sessionnel.',
        ),
        'messages_rules' => array(
            'label' => 'Üzenetlista lap és offset',
            'kind' => 'script',
        ),
        'messages_search' => array(
            'label' => 'Üzenet névkeresés',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A találatok az űrlapról, éles sessionnel.',
        ),
        'messages_search_rules' => array(
            'label' => 'Üzenet névkeresés shard és minta',
            'kind' => 'script',
        ),
        'messages_thread' => array(
            'label' => 'Csevegés szál',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lap az űrlapról, éles sessionnel.',
        ),
        'messages_thread_rules' => array(
            'label' => 'Csevegés szál kurzor és lap',
            'kind' => 'script',
        ),
        'message_templates' => array(
            'label' => 'Levélsablonok',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lista az űrlapról, éles sessionnel.',
        ),
        'message_templates_rules' => array(
            'label' => 'Levélsablon SQL',
            'kind' => 'script',
        ),
        'messages_send' => array(
            'label' => 'Üzenetküldés',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles szöveges küldés az űrlapról. A fotó multipart, azt az űrlap nem tölti fel.',
        ),
        'messages_send_rules' => array(
            'label' => 'Üzenetküldés kapu és spam',
            'kind' => 'script',
        ),
        'messages_report' => array(
            'label' => 'Levél jelentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles jelentés az űrlapról.',
        ),
        'messages_report_rules' => array(
            'label' => 'Levél jelentése küszöb és sablon',
            'kind' => 'script',
        ),
        'message_board' => array(
            'label' => 'Üzenőfal',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lap az űrlapról, éles sessionnel. A hívás frissíti a jelenlétet.',
        ),
        'message_board_online' => array(
            'label' => 'Üzenőfal jelenlévők',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A lista az űrlapról. Nem ír jelenlétet.',
        ),
        'message_board_send' => array(
            'label' => 'Üzenőfal hozzászólás',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles küldés az űrlapról. Üres szöveg 400.',
        ),
        'message_board_report' => array(
            'label' => 'Üzenőfal jelentés',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles jelentés az űrlapról, levél a SPAM_ALERT_EMAIL címre.',
        ),
        'message_board_rules' => array(
            'label' => 'Üzenőfal lap, szöveg és jelentés',
            'kind' => 'script',
        ),
        'messages_folder' => array(
            'label' => 'Csevegés mappa',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles szemét, visszaállítás és törlés az űrlapról.',
        ),
        'messages_folder_rules' => array(
            'label' => 'Csevegés mappa SQL',
            'kind' => 'script',
        ),
        'contacts_add' => array(
            'label' => 'Kedvenc, tiltás, érdektelen',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles jelölés az űrlapról, active partnerrel.',
        ),
        'contacts_add_rules' => array(
            'label' => 'Kapcsolat jelölés SQL és levél',
            'kind' => 'script',
        ),
        'contacts' => array(
            'label' => 'Kapcsolataim listák',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A kilenc lista az űrlapról, éles sessionnel. Slave-ről olvas.',
        ),
        'contacts_rules' => array(
            'label' => 'Kapcsolataim lista SQL és lap',
            'kind' => 'script',
        ),
        'contacts_remove' => array(
            'label' => 'Kapcsolat törlése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles törlés az űrlapról. Masterre ír, csendes jelvényfrissítés.',
        ),
        'contacts_remove_rules' => array(
            'label' => 'Kapcsolat törlés SQL',
            'kind' => 'script',
        ),
        'photo_album' => array(
            'label' => 'Saját fotóalbum lap',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A 12-es lap az űrlapról, slave-ről. Leírás nincs.',
        ),
        'photo_upload' => array(
            'label' => 'Fotó feltöltése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A kézi űrlap nem küld fájlt. Fájl nélkül 400, ha a token érvényes.',
        ),
        'photo_delete' => array(
            'label' => 'Fotó törlése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles törlés az űrlapról, masterre ír.',
        ),
        'photo_visibility' => array(
            'label' => 'Fotó láthatósága',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A vip mezőt a kliens adja. vip false: 403.',
        ),
        'photo_order' => array(
            'label' => 'Fotó sorrend',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A teljes photo_ids lista az űrlapról, vesszővel. Az első a profilkép.',
        ),
        'photo_album_rules' => array(
            'label' => 'Fotóalbum sorrend és lap',
            'kind' => 'script',
        ),
        'profile' => array(
            'label' => 'Profil adatlap',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles adatlap az űrlapról.',
        ),
        'profile_report' => array(
            'label' => 'Profil visszaélés jelentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles jelentés az űrlapról, a ducitars_logs.profile_report táblába.',
        ),
        'profile_edit' => array(
            'label' => 'Profilszerkesztés olvasó',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A három fül az űrlapról, üres törzzsel. Masterről olvas.',
        ),
        'profile_myself' => array(
            'label' => 'Saját adataim mentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A teljes mentés JSON tömböket vár, azt az admin űrlap nem tudja elküldeni.',
        ),
        'profile_ideal' => array(
            'label' => 'Ideális jelölt mentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A chip-listák JSON tömbök. A súly és a körzet kulcs hiánya a tárolt értéket hagyja.',
        ),
        'profile_ai_bio' => array(
            'label' => 'Profil AI-segítő',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles generálás az űrlapról, VIP sessionnel. Nem VIP 403, a keret nem fogy.',
        ),
        'profile_ai_bio_rules' => array(
            'label' => 'Profil AI-segítő tények és prompt',
            'kind' => 'script',
        ),
        'profile_settings' => array(
            'label' => 'Rendszerbeállítások mentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A kapcsolók boolok. Nem VIP-nél a láthatóság és a reklám nem íródik.',
        ),
        'profile_email' => array(
            'label' => 'Email-váltási kérelem',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles kérelem az űrlapról. Siker után a session megszűnik.',
        ),
        'profile_edit_rules' => array(
            'label' => 'Profilszerkesztés validáció',
            'kind' => 'script',
        ),
        'profile_rules' => array(
            'label' => 'Profil kapu, egyezés, kacsintás, pár-kérdés, SMS',
            'kind' => 'script',
        ),
        'profile_similar_rules' => array(
            'label' => 'Hozzá hasonló tagok pontja és slave kosara',
            'kind' => 'script',
        ),
        'wink' => array(
            'label' => 'Kacsintás',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles küldés az űrlapról, active partnerrel.',
        ),
        'pair_quiz' => array(
            'label' => 'Pár-kérdés állapota',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles állapot az űrlapról.',
        ),
        'pair_quiz_submit' => array(
            'label' => 'Pár-kérdés beküldése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az answers JSON tömb az űrlapon.',
        ),
        'personality_test' => array(
            'label' => 'Személyiségteszt állapota',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles sor az űrlapról, a ps_test táblából.',
        ),
        'personality_test_submit' => array(
            'label' => 'Személyiségteszt mentése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Hetven válasz és a döntetlen betűi az űrlapon.',
        ),
        'personality_test_reset' => array(
            'label' => 'Személyiségteszt törlése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles törlés az űrlapról.',
        ),
        'personality_test_rules' => array(
            'label' => 'Személyiségteszt pontszám és SQL',
            'kind' => 'script',
        ),
        'sms_send' => array(
            'label' => 'Fizetős SMS',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Levonás csak sikeres átjáró után.',
        ),
        'hibernated_alert' => array(
            'label' => 'Hibernált visszatérés jelzése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Csak hibernated partner.',
        ),
        'badge_push_mail' => array(
            'label' => 'Badge push levél',
            'kind' => 'cases',
            'note' => 'Csak a kulcs és a member_id. Az élő értesítés a Push tesztek blokkban.',
        ),
        'badge_push_event' => array(
            'label' => 'Badge push esemény',
            'kind' => 'cases',
            'note' => 'Csak a kulcs és a member_id. Az élő értesítés a Push tesztek blokkban.',
        ),
        'badge_push_thread' => array(
            'label' => 'Badge push szál',
            'kind' => 'cases',
            'note' => 'Csendes FCM. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_board' => array(
            'label' => 'Badge push üzenőfal',
            'kind' => 'cases',
            'note' => 'Csendes FCM, navigation /profilom/uzenofal. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_board_online' => array(
            'label' => 'Badge push üzenőfal jelenlét',
            'kind' => 'cases',
            'note' => 'Csendes FCM, navigation /profilom/uzenofal/online. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_hibernate' => array(
            'label' => 'Badge push hibernálás',
            'kind' => 'cases',
            'note' => 'Látható FCM, a visszatérő adatlapja. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_wink' => array(
            'label' => 'Badge push instant üzenet',
            'kind' => 'cases',
            'note' => 'Látható FCM, ha a címzett alert_push_mail értéke yes. Az élő küldés a Látható push blokk Instant üzenet űrlapja.',
        ),
        'badge_push_board_reply' => array(
            'label' => 'Badge push üzenőfal válasz',
            'kind' => 'cases',
            'note' => 'Látható FCM a megszólított szerzőnek. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_new_pic' => array(
            'label' => 'Badge push új profilkép',
            'kind' => 'cases',
            'note' => 'Látható FCM, ha a címzett alert_new_pic kapcsolója yes. Az élő küldés a Push tesztek blokkban.',
        ),
        'badge_push_seen' => array(
            'label' => 'Badge push megtekintés',
            'kind' => 'cases',
            'note' => 'Látható FCM, ha a címzett alert_push_seen_me kapcsolója yes és 5 percen belül legfeljebb 10 megtekintés van. Az élő küldés a Push tesztek blokkban.',
        ),
        'push_test' => array(
            'label' => 'Push teszt szövege',
            'kind' => 'script',
            'note' => 'A Push tesztek blokk lépései, FCM nélkül.',
        ),
        'badge' => array('label' => 'Badge számláló és FCM payload', 'kind' => 'script'),
        'refresh_token' => array('label' => 'Refresh token hash', 'kind' => 'script'),
        'admin_auth' => array('label' => 'Admin Basic Auth', 'kind' => 'cases'),
        'load_env' => array('label' => '.env nem ír felül meglévő változót', 'kind' => 'cases'),
        'live_endpoint' => array('label' => 'Végpont-hívás fehérlistája', 'kind' => 'cases'),
        'login_lockout' => array('label' => 'Login zárolás számláló', 'kind' => 'script'),
        'session_token' => array('label' => 'Session token titkosítás', 'kind' => 'script'),
        'app_log' => array('label' => 'Naplózás', 'kind' => 'script'),
        'ga4' => array(
            'label' => 'GA4 Measurement Protocol',
            'kind' => 'script',
            'note' => 'Payload és sor. Nem hívja a Google-t.',
        ),
        'reg_check_name' => array(
            'label' => 'Regisztráció: keresztnév',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ágak. A names találat a szerveren, az űrlapról.',
        ),
        'reg_check_email' => array(
            'label' => 'Regisztráció: email',
            'kind' => 'cases',
            'note' => 'Csak a DB és a sikeres MX előtti ágak.',
        ),
        'reg_photo_upload' => array(
            'label' => 'Regisztráció: fotó',
            'kind' => 'cases',
            'note' => 'Token és hiányzó fájl. A JPEG méret a reg_helpers script.',
        ),
        'reg_photo_crop' => array(
            'label' => 'Regisztráció: kivágott fotó',
            'kind' => 'cases',
            'note' => 'Token és hiányzó fájl. A bélyegkép-méret a reg_helpers script.',
        ),
        'reg_resend_email' => array(
            'label' => 'Regisztráció: levél újraküldés',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ág. Éles levél nem megy ki.',
        ),
        'password_reset' => array(
            'label' => 'Elfelejtett jelszó',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ág. Éles levél nem megy ki.',
        ),
        'password_reset_confirm' => array(
            'label' => 'Elfelejtett jelszó: csere',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ág. Éles jelszócsere az űrlapról.',
        ),
        'password_reset_rules' => array(
            'label' => 'Elfelejtett jelszó: levél linkje',
            'kind' => 'script',
        ),
        'reg_helpers' => array('label' => 'Regisztráció: fotóméret és levélsablon', 'kind' => 'script'),
        'reg_handler' => array(
            'label' => 'Regisztráció: varázsló lépés',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ág. Az 1–8. lépés és a beszúrás az űrlapról, éles adatbázison.',
        ),
        'reg_handler_rules' => array('label' => 'Regisztráció: profilszabályok', 'kind' => 'script'),
        'reg_get_county' => array(
            'label' => 'Regisztráció: vármegye / ország',
            'kind' => 'cases',
            'note' => 'Csak a DB előtti ág. A lista a slave-ről, az űrlapról.',
        ),
        'reg_get_city' => array(
            'label' => 'Regisztráció: település / kerület',
            'kind' => 'cases',
            'note' => 'A hibás id és a budapesti kerületek DB nélkül. A többi lista a slave-ről.',
        ),
        'reg_places' => array('label' => 'Regisztráció: helylista szabályok', 'kind' => 'script'),
        'coupon_redeem' => array(
            'label' => 'VIP kupon beváltása',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az éles beváltás az űrlapról, a welcome kupon id-jával.',
        ),
        'play_rtdn' => array(
            'label' => 'Play előfizetés értesítés',
            'kind' => 'cases',
            'note' => 'A Pub/Sub titok és a tesztértesítés. A vásárlás igazítása az éles Play-hívás, az nincs a listában.',
        ),
        'play_status' => array(
            'label' => 'Play előfizetés állapot',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az élő állapot az űrlapról, a Google-t hívja.',
        ),
        'play_cancel' => array(
            'label' => 'Play megújulás lemondása',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az űrlap a belépett tag Play-megújulását mondja le.',
        ),
        'play_billing' => array(
            'label' => 'Play előfizetés szabály',
            'kind' => 'script',
        ),
        'play_subscription' => array(
            'label' => 'Play csomagkód',
            'kind' => 'script',
        ),
        'apple_ipn' => array(
            'label' => 'Apple előfizetés értesítés',
            'kind' => 'cases',
            'note' => 'Az éles URL titka és a sandbox környezet. A nyugtaellenőrzés az éles Apple-hívás, az nincs a listában.',
        ),
        'apple_ipn_sandbox' => array(
            'label' => 'Apple sandbox értesítés',
            'kind' => 'cases',
            'note' => 'A sandbox URL. Az éles környezet itt nem ír jóvá.',
        ),
        'apple_status' => array(
            'label' => 'Apple előfizetés állapot',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. Az élő állapot az űrlapról, a tárolt vásárlást olvassa.',
        ),
        'apple_purchase' => array(
            'label' => 'Apple vásárlás lekérdezése',
            'kind' => 'cases',
            'note' => 'Session nélkül 401. A transaction_id az App Store Server API-ra megy.',
        ),
        'apple_billing' => array(
            'label' => 'Apple előfizetés szabály',
            'kind' => 'script',
        ),
        'apple_store' => array(
            'label' => 'Apple tranzakció lekérdezés',
            'kind' => 'script',
        ),
        'apple_subscription' => array(
            'label' => 'Apple csomagkód',
            'kind' => 'script',
        ),
        'db_routing' => array(
            'label' => 'Master/slave DB routing',
            'kind' => 'skip',
            'note' => 'A szerveren a mysqli be van töltve, a stubolt teszt nem futtatható. CLI nélkül ezt a suite-ot nem indítjuk.',
        ),
    ),
    'maintenance' => array(
        'names_sync' => array(
            'label' => 'Utónevek (names)',
            'kind' => 'script',
            'note' => 'A mai nap másolata names_backup_ÉÉÉÉHHNN, a változáslista names_changed_ÉÉÉÉHHNN. Ugyanazon a napon a második futás nem készít új backup táblát. Hosszú futás, ne zárd be a lapot.',
        ),
        'tmp_mail_is_ai_check' => array(
            'label' => 'Ideiglenes: mail is_ai ellenőrzés',
            'kind' => 'script',
            'note' => 'Csak számol: hány mail_ shard van, hány pending. Nem ALTER-el.',
        ),
        'tmp_mail_is_ai' => array(
            'label' => 'Ideiglenes: mail is_ai oszlop (1000 shard + templates)',
            'kind' => 'script',
            'note' => 'Hosszú futás — ne zárd be a lapot. Újrafuttatható, a kész táblákat kihagyja. A templates a shardok után kapja az oszlopot.',
        ),
        'ducitars_schema_check' => array(
            'label' => 'Ideiglenes: Ducitárs mobil séma ellenőrzés',
            'kind' => 'script',
            'note' => 'Push oszlopok, vip.type és az üres mgw2 táblák. Nem ALTER-el.',
        ),
        'ducitars_schema' => array(
            'label' => 'Ideiglenes: Ducitárs mobil séma',
            'kind' => 'script',
            'note' => 'A négy alert_push oszlop a három adattábla végére, a vip.type bővítése, ha a dump értékkészlete, és a hiányzó mgw2 táblák. Újrafuttatható.',
        ),
    ),
    'push' => array(
        'mail_text' => array(
            'title' => 'Levél: üzenet',
            'note' => 'Látható értesítés, utána csendes menüfrissítés. A cím a küldő neve. Ha a fogadó alert_push_mail értéke nem yes, csak a csendes szál megy.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'mail_photo' => array(
            'title' => 'Levél: fénykép',
            'note' => 'Ugyanaz a szál, a szöveg: Fényképet küldött. Kikapcsolt alert_push_mail mellett csendes.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'wink' => array(
            'title' => 'Instant üzenet',
            'note' => '1 csók, 2 virág, 3 kacsintás, 4 ital, 5 tojás, 6 köszöntés, 7 ölelés. Az alert_push_mail kapcsolja a látható értesítést, utána csendes menü. A webes hívás: POST /badge_push_wink.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
                array('name' => 'type', 'label' => 'Típus (1–7)'),
            ),
        ),
        'favourite' => array(
            'title' => 'Kedvenc',
            'note' => 'A fogadó élő előfizetése dönti el a szöveget. Ha az alert_push_favourite nem yes, csak csendes kapcsolatlista megy.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'seen' => array(
            'title' => 'Megtekintés',
            'note' => 'A fogadó élő előfizetése dönti el a szöveget. Ha az alert_push_seen_me nem yes, vagy 5 percen belül 10-nél több megtekintés van, csak csendes menü megy. A webes hívás: POST /badge_push_seen.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'pair_quiz' => array(
            'title' => 'Párkérdés',
            'note' => 'Látható értesítés a szálra, utána csendes menü. Kikapcsolt alert_push_mail mellett csendes.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'pair_quiz_reply' => array(
            'title' => 'Párkérdés válasza',
            'note' => 'Látható értesítés a szálra, utána csendes menü. A törzsben nincs egyezésszám. Az alert_push_mail kapcsolja a láthatót.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'hibernate' => array(
            'title' => 'Hibernálásból visszatérés',
            'note' => 'Látható. A cím a visszatérő neve. Koppintásra az adatlapja. A webes hívás: POST /badge_push_hibernate.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Visszatérő'),
            ),
        ),
        'board_reply' => array(
            'title' => 'Üzenőfal válasz',
            'note' => 'Látható, csak a megszólított hozzászólás szerzőjének. Koppintásra a fal. Az alert_push_mail kapcsolja. A webes hívás: POST /badge_push_board_reply.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Válaszoló'),
            ),
        ),
        'new_pic' => array(
            'title' => 'Új profilkép',
            'note' => 'Látható próba. Az éles POST /badge_push_new_pic a fogadó alert_new_pic kapcsolója nélkül nem küld.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Feltöltő'),
            ),
        ),
        'inbox' => array(
            'title' => 'Üzenetek lista',
            'note' => 'A webes levél-webhook szövege, partner nélkül: /uzeneteim.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
        'contacts_event' => array(
            'title' => 'Kapcsolati esemény',
            'note' => 'A webes event_log webhook szövege: /kapcsolataim.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
        'thread_silent' => array(
            'title' => 'Csendes szál',
            'note' => 'Nincs tálca. A nyitott beszélgetés és a jelvény frissül.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
                array('name' => 'sender_id', 'label' => 'Küldő'),
            ),
        ),
        'menu_silent' => array(
            'title' => 'Csendes menü',
            'note' => 'Csak a jelvény, /menu. Levél, flört és megtekintés után is ez megy.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
        'board' => array(
            'title' => 'Üzenőfal',
            'note' => 'Csendes data push, jelvény nélkül. Navigáció: /profilom/uzenofal.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
        'board_online' => array(
            'title' => 'Üzenőfal jelenlét',
            'note' => 'Csendes data push. Navigáció: /profilom/uzenofal/online.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
        'contacts_silent' => array(
            'title' => 'Csendes kapcsolatok',
            'note' => 'Jelvényes, tálca nélkül. Kedvenc nélkül és kapcsolat törlésekor ez megy.',
            'fields' => array(
                array('name' => 'recipient_id', 'label' => 'Fogadó'),
            ),
        ),
    ),
    'forms' => array(
        'ver' => array(
            'title' => 'POST /ver',
            'script' => 'ver',
            'method' => 'POST',
            'note' => '',
            'fields' => array(
                array('name' => 'version', 'label' => 'version', 'in' => 'body'),
                array('name' => 'platform', 'label' => 'platform (ios vagy android)', 'in' => 'body'),
            ),
        ),
        'bug_report' => array(
            'title' => 'POST /bug_report',
            'script' => 'bug_report',
            'method' => 'POST',
            'note' => 'Session nem kell. A leírás 1–2000 karakter, kell benne betű. A user_id üres vagy 1–16777215. A screenshot JPEG base64, csak a levél csatolmánya. Masterre ír, táblázatos levél a SPAM_ALERT_EMAIL címre. A tábla kézi: ducitars_logs.mgw2_bug_report.',
            'fields' => array(
                array('name' => 'message', 'label' => 'message', 'in' => 'body'),
                array('name' => 'platform', 'label' => 'platform (android, ios, web)', 'in' => 'body'),
                array('name' => 'user_id', 'label' => 'user_id (üres vagy 1–16777215)', 'in' => 'body'),
                array('name' => 'page', 'label' => 'page', 'in' => 'body'),
                array('name' => 'logged_in', 'label' => 'logged_in (true vagy false)', 'in' => 'body'),
                array('name' => 'recent_errors', 'label' => 'recent_errors', 'in' => 'body'),
            ),
        ),
        'login' => array(
            'title' => 'POST /login',
            'script' => 'login',
            'method' => 'POST',
            'note' => 'Éles adatbázist ér el, és a sikertelen próbálkozás a zárolást is lépteti.',
            'fields' => array(
                array('name' => 'email', 'label' => 'email', 'in' => 'body'),
                array('name' => 'password', 'label' => 'password', 'in' => 'body', 'type' => 'password'),
                array('name' => 'push_token', 'label' => 'push_token (opcionális)', 'in' => 'body'),
                array('name' => 'push_token_platform', 'label' => 'push_token_platform (ios vagy android)', 'in' => 'body'),
            ),
        ),
        'login_refresh' => array(
            'title' => 'POST /login_refresh',
            'script' => 'login_refresh',
            'method' => 'POST',
            'note' => 'Érvényes refresh_token kell a mgw2_refresh_tokens táblából. Sikerre új tokent ad.',
            'fields' => array(
                array('name' => 'refresh_token', 'label' => 'refresh_token', 'in' => 'body'),
                array('name' => 'push_token', 'label' => 'push_token (opcionális)', 'in' => 'body'),
                array('name' => 'push_token_platform', 'label' => 'push_token_platform (ios vagy android)', 'in' => 'body'),
            ),
        ),
        'verify' => array(
            'title' => 'GET /verify',
            'script' => 'verify',
            'method' => 'GET',
            'note' => '',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'badge_cursors' => array(
            'title' => 'POST /badge_cursors',
            'script' => 'badge_cursors',
            'method' => 'POST',
            'note' => 'Élő session. previous_login_at a login last_login_time értéke, nem a most.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'previous_login_at', 'label' => 'previous_login_at (ISO-8601)', 'in' => 'body'),
                array('name' => 'kapcsolataim_seen_at', 'label' => 'kapcsolataim_seen_at (ISO-8601)', 'in' => 'body'),
            ),
        ),
        'badge_counts' => array(
            'title' => 'POST /badge_counts',
            'script' => 'badge_counts',
            'method' => 'POST',
            'note' => 'Élő session. Olvasatlan levelek és új kapcsolati események.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'welcome' => array(
            'title' => 'POST /welcome',
            'script' => 'welcome',
            'method' => 'POST',
            'note' => 'Élő session. A főoldal listái és a gyorskeresés alapja.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'account' => array(
            'title' => 'POST /account',
            'script' => 'account',
            'method' => 'POST',
            'note' => 'Élő session. Üres törzs. A státusz, a VIP, a pay_diploma_mode és a diploma_mode. Törölt, hibernált és félkész tag is 200.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'account_delete' => array(
            'title' => 'POST /account_delete',
            'script' => 'account_delete',
            'method' => 'POST',
            'note' => 'Élő session. A reason egész szám, 0–255. Letörli a belépett tagot. Az űrlap a számot egésznek adja tovább.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'reason', 'label' => 'reason (0–255 egész)', 'in' => 'body', 'type' => 'int'),
            ),
        ),
        'hibernate' => array(
            'title' => 'POST /hibernate',
            'script' => 'hibernate',
            'method' => 'POST',
            'note' => 'Élő session. Üres törzs. Csak active tag. Hibernálja a belépett tagot.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'diploma_mode' => array(
            'title' => 'POST /diploma_mode',
            'script' => 'diploma_mode',
            'method' => 'POST',
            'note' => 'Élő session. diploma_mode yes vagy no. A yes csak pay_diploma_mode yes mellett íródik. A no mindig kilép.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'diploma_mode', 'label' => 'diploma_mode (yes vagy no)', 'in' => 'body'),
            ),
        ),
        'search_menu' => array(
            'title' => 'POST /search_menu',
            'script' => 'search_menu',
            'method' => 'POST',
            'note' => 'Élő session. Slave-et olvas. Body nincs: a member_id a sessionből jön. A previous az auto, a saved a hand.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'search_delete' => array(
            'title' => 'POST /search_delete',
            'script' => 'search_delete',
            'method' => 'POST',
            'note' => 'Élő session. A saved lista id-ja. Csak a saját hand sor törlődik. Az auto (previous) 404. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'id', 'label' => 'id (a saved lista id-ja)', 'in' => 'body', 'type' => 'int'),
            ),
        ),
        'search_results' => array(
            'title' => 'POST /search_results',
            'script' => 'search_results',
            'method' => 'POST',
            'note' => 'Élő session. Üres search_id a -2 (Nekem ajánlottak). A -2…-12 gyakori keresés, a pozitív id a saját mentett keresés. A page 1–100, üresen 1, mentettnél a tárolt lap. A page_size 11–99, üresen vagy tartományon kívül 30. A sort random, last_login, name, age, distance vagy registered. A nehéz olvasás a slave-en megy.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'search_id', 'label' => 'search_id (üres: -2, vagy -2…-12, vagy mentett id)', 'in' => 'body'),
                array('name' => 'page', 'label' => 'page (1–100)', 'in' => 'body'),
                array('name' => 'page_size', 'label' => 'page_size (11–99, üresen 30)', 'in' => 'body'),
                array('name' => 'sort', 'label' => 'sort (random, last_login, name, age, distance, registered)', 'in' => 'body'),
            ),
        ),
        'search_count' => array(
            'title' => 'POST /search_count',
            'script' => 'search_count',
            'method' => 'POST',
            'note' => 'Élő session. Ugyanaz a body, mint a találati lista. Csak a total jön vissza. Slave-et olvas, nem ment.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'search_id', 'label' => 'search_id (üres: -2, vagy -2…-12, vagy mentett id)', 'in' => 'body'),
                array('name' => 'page', 'label' => 'page (1–100, a számot nem változtatja)', 'in' => 'body'),
                array('name' => 'sort', 'label' => 'sort (random, last_login, name, age, distance, registered)', 'in' => 'body'),
            ),
        ),
        'messages' => array(
            'title' => 'POST /messages',
            'script' => 'messages',
            'method' => 'POST',
            'note' => 'Élő session. Az offset 0, 10, 20, …. Üresen az első lap. A trash üresen a megszokott lista, 1 a Szemetes. Mastert olvas. A has_more hamis, ha nincs több lap.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'offset', 'label' => 'offset (opcionális, 0-tól)', 'in' => 'body'),
                array('name' => 'trash', 'label' => 'trash (üres vagy 0: üzenetek, 1: Szemetes)', 'in' => 'body'),
            ),
        ),
        'messages_search' => array(
            'title' => 'POST /messages_search',
            'script' => 'messages_search',
            'method' => 'POST',
            'note' => 'Élő session. A q a partner nevének eleje. Slave-et olvas.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'q', 'label' => 'q', 'in' => 'body'),
            ),
        ),
        'messages_thread' => array(
            'title' => 'POST /messages_thread',
            'script' => 'messages_thread',
            'method' => 'POST',
            'note' => 'Élő session. Mastert olvas. A partner_id kötelező. Üres before és after: a legutóbbi 40 és a fejléc. A before a régebbi lap, az after csak az új levelek. A kettő együtt hibás. A trash üresen a megszokott szál, 1 a Szemetes.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'partner_id', 'label' => 'partner_id', 'in' => 'body'),
                array('name' => 'before_id', 'label' => 'before_id (régebbi lap)', 'in' => 'body'),
                array('name' => 'before_time', 'label' => 'before_time (ÉÉÉÉ-HH-NN ÓÓ:PP:MM)', 'in' => 'body'),
                array('name' => 'after_id', 'label' => 'after_id (csak az új)', 'in' => 'body'),
                array('name' => 'after_time', 'label' => 'after_time (ÉÉÉÉ-HH-NN ÓÓ:PP:MM)', 'in' => 'body'),
                array('name' => 'trash', 'label' => 'trash (üres vagy 0: üzenetek, 1: Szemetes)', 'in' => 'body'),
            ),
        ),
        'message_templates' => array(
            'title' => 'POST /message_templates',
            'script' => 'message_templates',
            'method' => 'POST',
            'note' => 'Élő session. Mastert olvas. Body nincs: a user_id a sessionből jön. Id szerint csökkenő, subject nélkül.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'messages_send' => array(
            'title' => 'POST /messages_send',
            'script' => 'messages_send',
            'method' => 'POST',
            'note' => 'Élő session. Vagy szöveg, vagy fotó. A fotó multipart, ezt az űrlap nem küldi. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'partner_id', 'label' => 'partner_id', 'in' => 'body'),
                array('name' => 'text', 'label' => 'text', 'in' => 'body'),
                array('name' => 'save_template', 'label' => 'save_template (1 vagy üres)', 'in' => 'body'),
                array('name' => 'is_ai', 'label' => 'is_ai (1 vagy üres)', 'in' => 'body'),
            ),
        ),
        'messages_report' => array(
            'title' => 'POST /messages_report',
            'script' => 'messages_report',
            'method' => 'POST',
            'note' => 'Élő session. A partner legutóbbi bejövő levelét jelenti, kedvencet töröl, egy irányban tilt. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'partner_id', 'label' => 'partner_id', 'in' => 'body'),
            ),
        ),
        'message_board' => array(
            'title' => 'POST /message_board',
            'script' => 'message_board',
            'method' => 'POST',
            'note' => 'Élő session. Mastert olvas és a jelenlétet írja. Üres before_id: a legfrissebb 20. Pozitív before_id: régebbi lap.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'before_id', 'label' => 'before_id (üres: legfrissebb)', 'in' => 'body'),
            ),
        ),
        'message_board_online' => array(
            'title' => 'POST /message_board_online',
            'script' => 'message_board_online',
            'method' => 'POST',
            'note' => 'Élő session. Az utolsó 5 perc. Nem ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'message_board_send' => array(
            'title' => 'POST /message_board_send',
            'script' => 'message_board_send',
            'method' => 'POST',
            'note' => 'Élő session. Masterre ír. A parent_id üresen új hozzászólás.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'text', 'label' => 'text', 'in' => 'body'),
                array('name' => 'parent_id', 'label' => 'parent_id (üres vagy 0: új)', 'in' => 'body'),
            ),
        ),
        'message_board_report' => array(
            'title' => 'POST /message_board_report',
            'script' => 'message_board_report',
            'method' => 'POST',
            'note' => 'Élő session. Indoklás 10–500 karakter, kell benne betű. Levél a SPAM_ALERT_EMAIL címre, napló nélkül.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'message_id', 'label' => 'message_id', 'in' => 'body'),
                array('name' => 'reason', 'label' => 'reason', 'in' => 'body'),
            ),
        ),
        'messages_folder' => array(
            'title' => 'POST /messages_folder',
            'script' => 'messages_folder',
            'method' => 'POST',
            'note' => 'Élő session. action: trash, restore vagy delete. Csak a saját mail shard. Masterre ír. Nulla sor is siker.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'partner_id', 'label' => 'partner_id', 'in' => 'body'),
                array('name' => 'action', 'label' => 'action (trash, restore, delete)', 'in' => 'body'),
            ),
        ),
        'contacts_add' => array(
            'title' => 'POST /contacts_add',
            'script' => 'contacts_add',
            'method' => 'POST',
            'note' => 'Élő session. type: kedvenc, tiltott vagy érdektelen. Csak active partner. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'partner_id', 'label' => 'partner_id', 'in' => 'body'),
                array('name' => 'type', 'label' => 'type (kedvenc, tiltott, érdektelen)', 'in' => 'body'),
            ),
        ),
        'contacts' => array(
            'title' => 'POST /contacts',
            'script' => 'contacts',
            'method' => 'POST',
            'note' => 'Élő session. Üres body: mind a kilenc első lap. section: egy lista. Slave-ről olvas, thumb120.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'section', 'label' => 'section (üres: mind)', 'in' => 'body'),
                array('name' => 'offset', 'label' => 'offset (0–499)', 'in' => 'body'),
                array('name' => 'limit', 'label' => 'limit (1–20)', 'in' => 'body'),
            ),
        ),
        'contacts_remove' => array(
            'title' => 'POST /contacts_remove',
            'script' => 'contacts_remove',
            'method' => 'POST',
            'note' => 'Élő session. type: kedvenc, tiltott vagy érdektelen. partner_ids vesszővel, legfeljebb 20. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'type', 'label' => 'type (kedvenc, tiltott, érdektelen)', 'in' => 'body'),
                array('name' => 'partner_ids', 'label' => 'partner_ids (vesszővel)', 'in' => 'body'),
            ),
        ),
        'photo_album' => array(
            'title' => 'POST /photo_album',
            'script' => 'photo_album',
            'method' => 'POST',
            'note' => 'Élő session. Mindig 12 fotó. offset 0, 12, 24. Slave-ről olvas. Leírás nincs a válaszban.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'offset', 'label' => 'offset (0, 12, 24…)', 'in' => 'body'),
            ),
        ),
        'photo_upload' => array(
            'title' => 'POST /photo_upload',
            'script' => 'photo_upload',
            'method' => 'POST',
            'note' => 'A kézi űrlap nem küld fájlt. Fájl nélkül 400, ha a token érvényes. set_as_profile: 1 profilkép, 0 második hely. Üres albumnál kihagyható.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'set_as_profile', 'label' => 'set_as_profile (1 vagy 0)', 'in' => 'body'),
            ),
        ),
        'photo_delete' => array(
            'title' => 'POST /photo_delete',
            'script' => 'photo_delete',
            'method' => 'POST',
            'note' => 'Élő session. A saját fotó, a fájlok, a moderátor- és az ajánlatsor. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'photo_id', 'label' => 'photo_id', 'in' => 'body'),
            ),
        ),
        'photo_visibility' => array(
            'title' => 'POST /photo_visibility',
            'script' => 'photo_visibility',
            'method' => 'POST',
            'note' => 'Élő session. visible: public vagy private. vip bool, a kliens adja. vip false: 403.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'photo_id', 'label' => 'photo_id', 'in' => 'body'),
                array('name' => 'visible', 'label' => 'visible (public vagy private)', 'in' => 'body'),
                array('name' => 'vip', 'label' => 'vip (true vagy false)', 'in' => 'body'),
            ),
        ),
        'photo_order' => array(
            'title' => 'POST /photo_order',
            'script' => 'photo_order',
            'method' => 'POST',
            'note' => 'Élő session. A saját összes photo_id vesszővel, az első a profilkép. Részleges lista 400.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'photo_ids', 'label' => 'photo_ids (vesszővel)', 'in' => 'body'),
            ),
        ),
        'profile' => array(
            'title' => 'POST /profile',
            'script' => 'profile',
            'method' => 'POST',
            'note' => 'Élő session. A vip_only_fields mezői a válaszban vannak; a kliens rejti őket, amíg a néző nem VIP. Az sms_price a SMS_PRICE. Az ivr_number, az ivr_price és az ivr_support_number az ismerkedő hívás konstansai.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
            ),
        ),
        'profile_similar' => array(
            'title' => 'POST /profile_similar',
            'script' => 'profile_similar',
            'method' => 'POST',
            'note' => 'Élő session. Legfeljebb 12 hasonló tag. Slave-ről olvas, nem ír megtekintést. Saját adatlapnál üres members.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
            ),
        ),
        'profile_report' => array(
            'title' => 'POST /profile_report',
            'script' => 'profile_report',
            'method' => 'POST',
            'note' => 'Élő session. Indoklás 10–500 karakter, kell benne betű. Ugyanaz a pár 24 órán belül 409. Masterre ír, levél a SPAM_ALERT_EMAIL címre.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
                array('name' => 'reason', 'label' => 'reason', 'in' => 'body'),
            ),
        ),
        'profile_edit' => array(
            'title' => 'POST /profile_edit',
            'script' => 'profile_edit',
            'method' => 'POST',
            'note' => 'Élő session. Üres törzs. myself, ideal és settings. Masterről olvas. Törölt profil 403.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'profile_myself' => array(
            'title' => 'POST /profile_myself',
            'script' => 'profile_myself',
            'method' => 'POST',
            'note' => 'Élő session. A nyelvek, hobbik és kedvencek JSON tömb vagy objektum. Az admin űrlap csak szöveget küld, ezért a teljes mentés innen 400. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'name', 'label' => 'name', 'in' => 'body'),
            ),
        ),
        'profile_ai_bio' => array(
            'title' => 'POST /profile_ai_bio',
            'script' => 'profile_ai_bio',
            'method' => 'POST',
            'note' => 'Élő session. A vip boolt a kliens adja, a szerver nem nézi az előfizetést. vip false: 403, a keret nem fogy. kind: myself vagy ideal. A facts JSON objektum. Fülönként naponta három siker.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'kind', 'label' => 'kind (myself vagy ideal)', 'in' => 'body'),
                array('name' => 'facts', 'label' => 'facts (JSON objektum)', 'in' => 'body'),
            ),
        ),
        'profile_ideal' => array(
            'title' => 'POST /profile_ideal',
            'script' => 'profile_ideal',
            'method' => 'POST',
            'note' => 'Élő session. A chip-listák JSON tömbök. weight_min, weight_max és radius csak akkor íródik, ha a kulcs a törzsben van. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'profile_settings' => array(
            'title' => 'POST /profile_settings',
            'script' => 'profile_settings',
            'method' => 'POST',
            'note' => 'Élő session. A kapcsolók boolok, az admin űrlap szöveget küld. Üres jelszó nem változik. Nem VIP-nél a visibility és az adverts kimarad. A push_mail, push_favourite, push_seen_me és push_newsletter bool; hiányzó kulcs a tárolt yes vagy no értéket hagyja. Masterre ír.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'password', 'label' => 'password (üres: nem változik)', 'in' => 'body', 'type' => 'password'),
                array('name' => 'password_confirm', 'label' => 'password_confirm', 'in' => 'body', 'type' => 'password'),
            ),
        ),
        'profile_email' => array(
            'title' => 'POST /profile_email',
            'script' => 'profile_email',
            'method' => 'POST',
            'note' => 'Élő session. Kérelem, nem azonnali csere. A levél a SITE_URL jóváhagyó linkjét viszi. Siker után kijelentkeztet, a refresh_token sort törli.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'email', 'label' => 'email', 'in' => 'body'),
                array('name' => 'email_confirm', 'label' => 'email_confirm', 'in' => 'body'),
                array('name' => 'refresh_token', 'label' => 'refresh_token (opcionális)', 'in' => 'body'),
            ),
        ),
        'wink' => array(
            'title' => 'POST /wink',
            'script' => 'wink',
            'method' => 'POST',
            'note' => 'Élő session. type 1–7. Active partner. Masterre ír, mindkét mail shard.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
                array('name' => 'type', 'label' => 'type (1–7)', 'in' => 'body'),
            ),
        ),
        'pair_quiz' => array(
            'title' => 'POST /pair_quiz',
            'script' => 'pair_quiz',
            'method' => 'POST',
            'note' => 'Élő session. Állapot: form, waiting, complete. A mail_id opcionális, a saját levelet Read-re állítja.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
                array('name' => 'mail_id', 'label' => 'mail_id (opcionális)', 'in' => 'body'),
            ),
        ),
        'pair_quiz_submit' => array(
            'title' => 'POST /pair_quiz_submit',
            'script' => 'pair_quiz_submit',
            'method' => 'POST',
            'note' => 'Élő session. answers: JSON tömb, öt elem, question_id és choice 1–4. Már kitöltött 409. Limit 429.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
                array('name' => 'answers', 'label' => 'answers (JSON tömb)', 'in' => 'body'),
            ),
        ),
        'personality_test' => array(
            'title' => 'POST /personality_test',
            'script' => 'personality_test',
            'method' => 'POST',
            'note' => 'Élő session. Üres body. completed igaz, ha a t1–t4 mind ki van töltve. A type a négy betű.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'personality_test_submit' => array(
            'title' => 'POST /personality_test_submit',
            'script' => 'personality_test_submit',
            'method' => 'POST',
            'note' => 'Élő session. answers: JSON, kulcs 1–70, érték a vagy b. ties: EI, SN, TF, JP, csak döntetlennél. Hiányzó döntés nem ír. A session ps a típus.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'answers', 'label' => 'answers (JSON)', 'in' => 'body'),
                array('name' => 'ties', 'label' => 'ties (JSON, opcionális)', 'in' => 'body'),
            ),
        ),
        'personality_test_reset' => array(
            'title' => 'POST /personality_test_reset',
            'script' => 'personality_test_reset',
            'method' => 'POST',
            'note' => 'Élő session. Törli a ps_test sort. A session ps üres lesz.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'sms_send' => array(
            'title' => 'POST /sms_send',
            'script' => 'sms_send',
            'method' => 'POST',
            'note' => 'Élő session. 1–140 karakter ékezet nélkül. Az ár a SMS_PRICE. Levonás csak sikeres átjáró után.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
                array('name' => 'text', 'label' => 'text', 'in' => 'body'),
            ),
        ),
        'hibernated_alert' => array(
            'title' => 'POST /hibernated_alert',
            'script' => 'hibernated_alert',
            'method' => 'POST',
            'note' => 'Élő session. Csak hibernated partner. Már meglévő sor already igaz.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'member_id', 'label' => 'member_id', 'in' => 'body'),
            ),
        ),
        'logout' => array(
            'title' => 'POST /logout',
            'script' => 'logout',
            'method' => 'POST',
            'note' => 'A refresh_token törli az eszköz sorát. Élő session nélkül is elég, ha a token még jó.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'refresh_token', 'label' => 'refresh_token (opcionális)', 'in' => 'body'),
            ),
        ),
        'reg_check_name' => array(
            'title' => 'POST /reg_check_name',
            'script' => 'reg_check_name',
            'method' => 'POST',
            'note' => 'A names táblát olvassa a masteren.',
            'fields' => array(
                array('name' => 'name', 'label' => 'name', 'in' => 'body'),
            ),
        ),
        'reg_check_email' => array(
            'title' => 'POST /reg_check_email',
            'script' => 'reg_check_email',
            'method' => 'POST',
            'note' => 'MX-et és a members / disposable / blocked táblákat éri.',
            'fields' => array(
                array('name' => 'email', 'label' => 'email', 'in' => 'body'),
            ),
        ),
        'reg_photo_upload' => array(
            'title' => 'POST /reg_photo_upload',
            'script' => 'reg_photo_upload',
            'method' => 'POST',
            'note' => 'A kézi űrlap nem küld fájlt. Fájl nélkül 400, ha a token érvényes.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'reg_photo_crop' => array(
            'title' => 'POST /reg_photo_crop',
            'script' => 'reg_photo_crop',
            'method' => 'POST',
            'note' => 'A kézi űrlap nem küld fájlt. Fájl nélkül 400, ha a token érvényes.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
            ),
        ),
        'password_reset_confirm' => array(
            'title' => 'POST /password_reset_confirm',
            'script' => 'password_reset_confirm',
            'method' => 'POST',
            'note' => 'Éles adatbázis. A token a levél hexje. Siker esetén a jelszó cserélődik.',
            'fields' => array(
                array('name' => 'token', 'label' => 'token', 'in' => 'body'),
                array('name' => 'password', 'label' => 'password', 'in' => 'body'),
                array('name' => 'password_confirm', 'label' => 'password_confirm', 'in' => 'body'),
            ),
        ),
        'password_reset' => array(
            'title' => 'POST /password_reset',
            'script' => 'password_reset',
            'method' => 'POST',
            'note' => 'Éles adatbázis. A cím ISO-8859-2. Siker esetén levél megy, a link az /elfelejtett_jelszo/ oldal.',
            'fields' => array(
                array('name' => 'email', 'label' => 'email', 'in' => 'body'),
            ),
        ),
        'reg_resend_email' => array(
            'title' => 'POST /reg_resend_email',
            'script' => 'reg_resend_email',
            'method' => 'POST',
            'note' => 'Éles adatbázis, és siker esetén levelet küld. SES csak ha AMAZON_SES=true, különben helyi.',
            'fields' => array(
                array('name' => 'email', 'label' => 'email', 'in' => 'body'),
            ),
        ),
        'reg_get_county' => array(
            'title' => 'POST /reg_get_county',
            'script' => 'reg_get_county',
            'method' => 'POST',
            'note' => 'Éles adatbázis, slave. 0 = magyar vármegyék, 5000 = Európa.',
            'fields' => array(
                array('name' => 'id', 'label' => 'id', 'in' => 'body'),
            ),
        ),
        'reg_get_city' => array(
            'title' => 'POST /reg_get_city',
            'script' => 'reg_get_city',
            'method' => 'POST',
            'note' => 'Éles adatbázis, slave, kivéve id=5 (budapesti kerületek).',
            'fields' => array(
                array('name' => 'id', 'label' => 'id', 'in' => 'body'),
            ),
        ),
        'reg_handler' => array(
            'title' => 'POST /reg_handler',
            'script' => 'reg_handler',
            'method' => 'POST',
            'note' => 'Éles adatbázis. A 8. lépés tagot hoz létre, levelet és SMS-t küldhet. A data JSON objektum.',
            'fields' => array(
                array('name' => 'step', 'label' => 'step (1-8)', 'in' => 'body'),
                array('name' => 'data', 'label' => 'data (JSON)', 'in' => 'body'),
            ),
        ),
        'coupon_redeem' => array(
            'title' => 'POST /coupon_redeem',
            'script' => 'coupon_redeem',
            'method' => 'POST',
            'note' => 'Élő session. A welcome vip_coupons id-ja. Active tag, a napok a members_datas lejáratához adódnak.',
            'fields' => array(
                array('name' => 'user_auth', 'label' => 'X-USER-AUTH', 'in' => 'header'),
                array('name' => 'id', 'label' => 'id', 'in' => 'body'),
            ),
        ),
        'play_status' => array(
            'title' => 'POST /play_status',
            'script' => 'play_status',
            'method' => 'POST',
            'note' => 'Éles adatbázis és Google. A belépett tag órája és a Play állapota. Üres törzs.',
            'fields' => array(),
        ),
        'play_cancel' => array(
            'title' => 'POST /play_cancel',
            'script' => 'play_cancel',
            'method' => 'POST',
            'note' => 'Éles Google-lemondás. A megújulást állítja le, a tagság idejét nem. Üres törzs.',
            'fields' => array(),
        ),
        'play_rtdn' => array(
            'title' => 'POST /play_rtdn',
            'script' => 'play_rtdn',
            'method' => 'POST',
            'note' => 'A Pub/Sub titka. Üres vagy rossz token 401. Érvényes token üzenet nélkül 400. A vásárlást a Play Console küldi, nem ez az űrlap.',
            'fields' => array(
                array('name' => 'token', 'label' => 'token (PLAY_RTDN_TOKEN)', 'in' => 'body'),
            ),
        ),
        'apple_status' => array(
            'title' => 'POST /apple_status',
            'script' => 'apple_status',
            'method' => 'POST',
            'note' => 'Éles adatbázis. A belépett tag órája és a tárolt App Store vásárlás. Egy percnél régebbi sornál lekéri a megújulást az Apple-től. A lemondás nem von napot.',
            'fields' => array(),
        ),
        'apple_purchase' => array(
            'title' => 'POST /apple_purchase',
            'script' => 'apple_purchase',
            'method' => 'POST',
            'note' => 'Éles Apple-hívás és éles adatbázis. A transaction_id a StoreKit tranzakció. A .p8 kulcs kell.',
            'fields' => array(
                array('name' => 'transaction_id', 'label' => 'transaction_id', 'in' => 'body'),
            ),
        ),
        'apple_ipn' => array(
            'title' => 'POST /apple_ipn',
            'script' => 'apple_ipn',
            'method' => 'POST',
            'note' => 'Az éles App Store URL. Üres titok 401. Rossz jelszó 401. A vásárlást az Apple küldi, nem ez az űrlap.',
            'fields' => array(
                array('name' => 'password', 'label' => 'password (APPLE_SHARED_SECRET)', 'in' => 'body'),
            ),
        ),
        'apple_ipn_sandbox' => array(
            'title' => 'POST /apple_ipn_sandbox',
            'script' => 'apple_ipn_sandbox',
            'method' => 'POST',
            'note' => 'A sandbox App Store URL. Ugyanaz a titok, a környezet Sandbox.',
            'fields' => array(
                array('name' => 'password', 'label' => 'password (APPLE_SHARED_SECRET)', 'in' => 'body'),
            ),
        ),
    ),
);
