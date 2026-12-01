# Zabezpečení kiosku

## Co zajišťuje web (hotovo v tomto balíčku)
- `kiosk/kiosk-lock.js` – fyzická/systémová/BT klávesnice, diktování a autofill nezapíšou nic do polí;
  zablokované zkratky (F5, F11, F12, Ctrl/Alt/Meta…, Alt+←), „Zpět“ nikam nevede, bez kontextového menu,
  zoomu a výběru textu, best-effort celá obrazovka + Keyboard Lock (Esc/F11).
- `kiosk/vkeyboard.js` – naše klávesnice se otevře ke každému poli (text, heslo, e-mail, tel…),
  poli se vždy nastaví `inputmode="none"` (systémová klávesnice se nezobrazí), bypass `?vkb=0` odstraněn.
- `index.php` – do každého same-origin iframe se po načtení vloží zámek i klávesnice.

## Co web nedokáže (nutné na úrovni prohlížeče / OS)
Stránka nikdy neovládne **cizí (cross-origin) iframe** – např. přihlášení Bakalářů na
`bakaweb.cichnovabrno.cz`. Uvnitř něj může psát fyzická klávesnice a vyskočí systémová klávesnice.
Řešení A (doporučeno) – reverzní proxy na naší doméně, pak je iframe same-origin:

```nginx
# v server bloku kiosku
location /baka/ {
    proxy_pass https://bakaweb.cichnovabrno.cz/;
    proxy_set_header Host bakaweb.cichnovabrno.cz;
    proxy_set_header Accept-Encoding "";
    proxy_cookie_path / /baka/;
    proxy_redirect https://bakaweb.cichnovabrno.cz/ /baka/;
    sub_filter_once off;
    sub_filter 'https://bakaweb.cichnovabrno.cz/' '/baka/';
    sub_filter 'href="/' 'href="/baka/';
    sub_filter 'src="/'  'src="/baka/';
    sub_filter 'action="/' 'action="/baka/';
}
```
Potom v `kiosk/index.php` nastav `const BAKA_PROXY = '/baka/';`. Je třeba ověřit, že přihlášení
Bakalářů přes proxy funguje (absolutní cesty v JS, cookies). Hesla procházejí vaším serverem – nelogovat těla požadavků.

Řešení B – zamknout vstup v OS (platí vždy, i bez proxy):
- Chrome/Chromium: `--kiosk --noerrdialogs --disable-pinch --overscroll-history-navigation=0 --disable-translate`
- Politiky: `DeveloperToolsAvailability=2`, `IncognitoModeAvailability=1`, `URLBlocklist=["*"]` + `URLAllowlist` (kiosk, bakaweb, školní weby),
  `TouchVirtualKeyboardEnabled=false` (u Bakalářů pak chybí jakákoli klávesnice, proto je lepší řešení A),
  `KeyboardLockAllowed`, `AllowFileSelectionDialogs=false`, `PasswordManagerEnabled=false`.
- OS: odpojit/zakázat USB HID klávesnice (udev pravidlo / GPO), zamčený uživatel bez shellu, vypnuté Alt+Tab a Win zkratky.

## Blokace externích webů a iframů
- `kiosk/index.php` posílá hlavičku `Content-Security-Policy: frame-src 'self'` – prohlížeč odmítne každý iframe mimo doménu kiosku (cichnovabrno.papousek.eu, včetně administrace).
- Odkazy na cizí weby, `window.open`, nová karta, dlaždice/režimy s externí URL, tlačítka „Zjistit více“, „Otevřít na webu školy“, „Otevřít profil na webu školy“ i „QR do telefonu“ jsou odstraněné nebo nefunkční. Rozvrh z Bakalářů se už nevkládá do iframe.
- TV stránky (`vratnice`, `infocentrum`, `domovmladeze`) načtou do rámu jen URL ze stejné domény.

## Klávesnice a hovorové hodiny v kiosku
- `kiosk/vkeyboard.js` (s logem školy a barevným pruhem) je jediná klávesnice kiosku. Pole dostanou `inputmode="none"`, takže se systémová klávesnice neotevře.
- Hovorové hodiny jsou ve vnořeném rámu (`rezim-hovorove-hodiny.html` → `hovorove-hodiny.html?view=panel`). Zobrazení `panel` si klávesnici i `kiosk-lock.js` načte samo (jen když je v rámu).
- V zobrazení `panel` není „Moje“ (hvězdičky ani záložka). Vedení školy je skryté, kromě ředitelky (Hölzlová), Skřivanové a Maška.


## Zoom, Zpět a odchod z kiosku (Edge na Windows) – doplněno
**Co dělá web (kiosky iNavi, Áčko, Extra touch = obrazovky typu `kiosk` v `screens/player.js`):**
- Přehrávač pro kiosky sám načte `/kiosk/kiosk-lock.js` a vloží ho i do každého vnořeného rámu (slide „Webová stránka“, hovorové hodiny, průvodce…).
- Zoom: meta viewport `user-scalable=no, maximum-scale=1` (i dynamicky), `touch-action: pan-x pan-y` (vypíná štípnutí), blokace Ctrl +/−/0, Ctrl + kolečko, gest, dvojklepu; když se vizuální viewport přesto přiblíží, hned se vrátí.
- Zpět: v historii je 5 záložních záznamů a každé `popstate` (gesto, Alt+←, boční tlačítko myši, backspace) se hned vrací; `overscroll-behavior: none` vypíná tah „zpět/obnovit“.
- Odchod: `window.open` je mrtvé, odkazy mimo naši doménu, `target=_blank`, prostřední tlačítko myši a formuláře na cizí web nefungují; fyzická klávesnice je mrtvá (F5, F11, F12, Ctrl, Alt, Win…).
- `kiosk/index.php`, `/inavi/`, `/acko/`, `/extratouch/` mají zamčený viewport hned v HTML.

**Co musí zajistit Edge / Windows (web to nedokáže):** soubory ve složce `kiosk/windows/`
- `spustit-kiosk.bat inavi|acko|extratouch` – Edge v `--kiosk --edge-kiosk-type=fullscreen`, vlastní profil, `--disable-pinch`, `--overscroll-history-navigation=0`, po ukončení se sám znovu spustí.
- `edge-kiosk-politiky.reg` – zákaz DevTools, InPrivate, hostů, stahování, tisku, dialogů souborů, `URLBlocklist=*` + `URLAllowlist` (cichnovabrno.papousek.eu, bakaweb.cichnovabrno.cz), zákaz tahu od okraje (`AllowEdgeSwipe=0`).
- Navíc doporučeno: samostatný uživatel bez práv správce + automatické přihlášení, nebo Windows „Assigned Access“ (kiosk) pro Edge – ten navíc vypíná Win zkratky a Ctrl+Alt+Del nabídku; USB klávesnice odpojit.
- Ctrl+Alt+Del a systémové zkratky Windows (Win, Alt+Tab, Alt+F4) zvládne jen Assigned Access / politiky, ne stránka.

## Televize – zoom 125 %
- Nové obrazovky (`/infocentrum/`, `/vratnice/`, `/domovmladeze/`, typ `tv`): obsah všech buněk se zvětší na 125 %.
- Starší stránky `tv-infocentrum`, `tv-vratnice`, `tv-domovmladeze`: celá stránka se zvětší na 125 % (`shared/tv-boot.js`).
- Jiná hodnota: přidej k adrese `?zoom=1.5`, vypnutí `?zoom=1`.

## Servisní menu kiosků (iNavi, Áčko, Extra touch)
- 5× rychle klepnout na logo → PIN (stejný jako servisní PIN kiosku / PIN uživatele z administrace) → menu: **Výběr playlistu** (jen playlisty se stejnou orientací, změna se uloží do stavu obrazovek), **Režim údržby** (obrazovka ukáže „Dočasně mimo provoz, zablokován administrátorem“, odemkne se zámkem + PIN), **Obnovení stránky** (smaže cache a service workery a načte vše znovu).
- Server: `kiosk/api.php?resource=screen_svc` (info, set_playlist, maint_on, maint_off); údržba je v `settings.screen_maint`, přehrávač ji čte z `screens/api.php?op=poll`.

## Vynucený restart cache
- `BUILD` v `screens/player.js` – při změně se na každé obrazovce jednorázově smažou cache + service workery a stránka se načte znovu (příště při další úpravě zvyš BUILD).
- `kiosk/.htaccess` a `shared/.htaccess` zakazují cachování JS/CSS/PHP; `sw.js` má novou verzi cache.
