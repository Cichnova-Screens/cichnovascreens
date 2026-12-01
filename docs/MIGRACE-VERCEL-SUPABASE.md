# Plán migrace – Vercel + Supabase (nenasazeno)

Současný PHP/MySQL systém je funkčně rozsáhlý: sessions, 2FA e-mailem, uploady, Bakaláři, push, rozvrhy, kiosky, TV, HitParáda a administrace. Nelze bezpečně jen přepnout DNS na Vercel. Staging v migration/pilot je izolovaný read-only prototyp pro ověření Supabase RPC a Vercel statického frontendu. Není náhradou produkce.

## Kroky
1. Získat souhlas školy/správce systému a pověřence pro ochranu osobních údajů. Zmapovat účely, kategorie dat, právní základ, příjemce, dobu uchování, DPA se zpracovateli, region a případné předávání mimo EHP. Nepoužívat osobní produkční data v pilotu.
2. Vytvořit samostatný Supabase projekt v dohodnutém regionu a samostatný Vercel projekt s root directory migration/pilot. Použít pouze schválená syntetická data. SQL spustit v SQL editoru Supabase. Publikační klíč je veřejný, service role klíč nikdy nepatří do frontendu.
3. Přenést bezpečně vybraná JSON nastavení, ne celý MySQL dump. Později mapovat tabulky, ID, časy a charset; oddělit veřejný obsah od neveřejných dat. Přepsat autorizaci a testovat RLS. Migraci účtů řešit přes Supabase Auth a reset hesel; nepřenášet session cookies, 2FA tokeny ani DB tajemství.
4. Přepsat PHP endpointy a background jobs do serverových funkcí, uploady do soukromých bucketů se signed URL podle potřeby; integračně otestovat push, 2FA, Bakaláře, rozvrh a HitParádu.
5. Staging s testovací databází, regresní testy všech zařízení a bezpečnostní kontrola. Až po schválení migrace produkčních dat, test rollbacku a změna DNS.

## Bezpečnost a GDPR
V repozitáři jsou PHP konfigurační soubory a data push. Před jakýmkoli cloud buildem vyloučit konfigy a soubory s osobními údaji, zkontrolovat historii a rotovat případná reálná tajemství. Repozitář musí zůstat neveřejný. Vercel pilot má vlastní malý root bez těchto souborů. Zálohy a audit obsahují potenciálně osobní údaje. Zpracování údajů žáků, fotek a hlasování vyžaduje samostatné posouzení školy. Tento dokument není právní posudek ani potvrzení souladu s GDPR.
