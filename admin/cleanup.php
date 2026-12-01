<?php
/* Deprecated unsafe broad cleanup. Deployment must remove obsolete legacy.html files explicitly. */
http_response_code(410);
header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=utf-8');
echo 'Tento nástroj byl vyřazen. Staré legacy.html odstraňte při nasazení ručně; složku editor nemažte.';
