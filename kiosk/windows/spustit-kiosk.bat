@echo off
rem ============================================================
rem  Spuštění kiosku v Microsoft Edge (Windows) – celá obrazovka, bez lišty, bez zoomu, bez gest Zpět.
rem  Použití:  spustit-kiosk.bat inavi      -> /kiosk/      (iNavi, na šířku)
rem            spustit-kiosk.bat acko       -> /acko/       (Áčko, na výšku)
rem            spustit-kiosk.bat extratouch -> /extratouch/ (Extra touch, na výšku)
rem  Doporučení: dát zástupce do shell:startup uživatele, který je zároveň přihlášen automaticky.
rem ============================================================
set BASE=https://cichnovabrno.papousek.eu
set KIOSK=%1
if "%KIOSK%"=="" set KIOSK=inavi
if /I "%KIOSK%"=="inavi" (set URL=%BASE%/kiosk/) else (set URL=%BASE%/%KIOSK%/)

:loop
taskkill /F /IM msedge.exe >nul 2>&1
start "" /WAIT "%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe" ^
  --kiosk "%URL%" --edge-kiosk-type=fullscreen ^
  --user-data-dir="%LOCALAPPDATA%\kiosk-%KIOSK%" ^
  --no-first-run --no-default-browser-check --noerrdialogs --disable-infobars ^
  --disable-session-crashed-bubble --hide-crash-restore-bubble ^
  --disable-pinch --overscroll-history-navigation=0 ^
  --disable-features=Translate,TranslateUI,msEdgeSidebar,msEdgeShoppingUI ^
  --disable-dev-tools --autoplay-policy=no-user-gesture-required --disable-pull-to-refresh-effect
rem kdyby se Edge nějak ukončil, za 3 s se spustí znovu
timeout /t 3 /nobreak >nul
goto loop
