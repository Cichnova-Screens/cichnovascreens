<?php
define('DB_HOST', getenv('CICHNOVA_DB_HOST') ?: 'db');
define('DB_NAME', getenv('CICHNOVA_DB_NAME') ?: 'cichnova');
define('DB_USER', getenv('CICHNOVA_DB_USER') ?: 'cichnova');
define('DB_PASS', getenv('CICHNOVA_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');
define('ADMIN_SESSION_LIFETIME', 8 * 3600);
define('MAIN_ADMIN_EMAIL', 'matous@papousek.dev');   // hlavní správce: smí upravovat profily, fotky, úkoly, poznámky a oznámení ostatních

// SMTP: pozvánky nových uživatelů a ověřovací kódy (2FA) při přihlášení na novém zařízení.
define('SMTP_HOST', 'smtp.seznam.cz');            // adresa SMTP serveru
define('SMTP_PORT', 465);                          // 587 = STARTTLS, 465 = SSL
define('SMTP_SECURE', 'ssl');                      // 'tls' (STARTTLS) | 'ssl' | '' (bez šifrování)
define('SMTP_USER', 'cichnova@papousek.dev');           // přihlašovací jméno
define('SMTP_PASS', getenv('CICHNOVA_SMTP_PASS') ?: '');            // heslo
define('SMTP_FROM', 'cichnova@papousek.dev');           // adresa odesílatele
define('SMTP_FROM_NAME', 'Administrace SŠIPF Brno');
// define('SMTP_VERIFY_PEER', false);              // jen pokud SMTP server má neplatný certifikát

define('INVITE_URL', 'https://cichnovabrno.papousek.eu/kiosk/invite.html'); // odkaz v pozvánce (doplní se ?t=...)
define('TFA_ENABLED', true);                       // false = 2FA vypnuto (nouzově, kdyby nešel odeslat e-mail)
define('TFA_TRUST_DAYS', 30);                      // na jak dlouho si zařízení pamatovat po zaškrtnutí "Důvěřovat"