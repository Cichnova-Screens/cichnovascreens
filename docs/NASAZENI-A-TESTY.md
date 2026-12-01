# Čichnova Screens – nasazení a akceptace

## Před nasazením
- Zálohujte MySQL a celý webroot včetně nahraných médií. Nepřepisujte produkční konfiguraci ani databázi souborem state.json.
- Použijte stejnou PHP/MySQL konfiguraci jako dosud. Účet databáze musí umět vytvořit tabulku cs_audit (nebo ji musí předem vytvořit DBA).
- Nasazujte všechny změněné soubory společně. Nemažte složky s produkčními médii.
- Globální konfiguraci smyček, panelů, DOD, obnovy a historie spravuje superadmin. Omezený správce může spravovat přidělené TV a HitParádu podle existujících rolí. Zkontrolujte účty před nasazením.
- Po nasazení obnovte administraci (Ctrl+F5) a skutečné obrazovky.

## Kontrolní scénáře
1. Otevřít /infocentrum/ a /tv-infocentrum/, /vratnice/ a /domovmladeze/; ověřit vykreslení a heartbeat. Náhled /screens/infocentrum/?pv=1 nesmí hlásit online.
2. V administraci změnit smyčku, délku slidu, text, galerii, obnovu a údržbu. Ověřit přepnutí při více slidech, nouzový režim a offline návrat. Testovat na kopii DB.
3. Na testovací TV zapnout/vypnout noční režim, ověřit plán 18–6, vlastní hodiny a víkend. DOD a hovorové hodiny mají přednost před nočním překryvem.
4. V /admin/obsah.html vytvořit, upravit a smazat testovací aktualitu a fotografii; ověřit zobrazení a oprávnění.
5. Uložit úvod DOD, nadpisy a úvodní texty jednotlivých sekcí a fotografie a ověřit /prezentace/dod-tv.html i /kiosk/rezim-den-otevrenych-dveri.html.
6. V /admin/hitparada-admin.html ověřit schválení, pořadí, rozpis, týden a role. Nulování hlasů testovat pouze na testovací kopii.
7. V /admin/historie.html ověřit audit a vrácení. Pokud mezitím došlo ke změně stejného záznamu, musí API vrátit 409. Mazání hlasů a vytváření/mazání TV je logováno pouze jako událost bez možnosti vrácení.
8. Ověřit mobilní aplikaci, kiosky, přihlašování/2FA, rozvrh a stávající funkce. Před produkčním nasazením provést PHP lint a JS testy.

## Školení
/admin/skoleni.html – šest snímků, cca 20 minut, ovládání šipkami. /admin/navod.html – návod.

## Rozsah auditu
Podporované admin API operace: TV nastavení, aktuality, fotografie, vlastní TV režimy, smyčky, údržba, panel_cfg, prez_cfg, DOD a rozpis HitParády. HitParáda operace jsou logovány bez osobních údajů a bez vratných hlasů. Nejde o kompletní audit všech modulů (např. účty, 2FA, veřejné hlasování ani mobilní app admin nejsou zahrnuty). Historie obsahuje dříve publikovaný obsah; nastavte školou schválenou dobu uchování a omezený přístup.

## Automatická kontrola
V kořeni repozitáře spusťte `node tests/check.mjs` a `php -l screens/api.php`, `php -l kiosk/api.php`, `php -l shared/audit.php`. Tyto kontroly nenahrazují test s databází ani fyzickým displejem.
