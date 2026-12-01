<?php
/* Nastavení upozornění na hodiny. TENTO SOUBOR OBSAHUJE SOUKROMÝ KLÍČ – nikomu ho neposílej a nedávej ho do veřejného repozitáře. */
return [
  'vapid_public'      => 'BOkipLY3xBeWLo_hn_Zd7LY1E7G_7yeeretpMBmfOa0seHxjTSMEXEaG1yR4FOTd-kB3eQoA6JiGpmjCv-wdg1U',
  'vapid_private_pem' => <<<PEM
-----BEGIN EC PRIVATE KEY-----
MHcCAQEEIIgXYjWZKh8PoPo4+QtcjYo/DWWScnTyqIGsn/7g3uFroAoGCCqGSM49
AwEHoUQDQgAE6SKktjfEF5Yuj+Gf9l3stjUTsb/vJ56t62kwGZ85rSx4fGNNIwRc
RobXJHgU5N36QHd5CgDomIamaMK/7B2DVQ==
-----END EC PRIVATE KEY-----
PEM,
  'subject'          => 'https://cichnovabrno.papousek.eu/',   // kontakt pro push služby (mailto:… nebo https://…)
  'cron_key'         => '837783064d1466ea872a0848330b367931080ee6a67ff319',   // heslo pro spouštění cronu přes URL
  'base'             => 'https://cichnovabrno.papousek.eu/',   // kde leží rozvrh.php
  'data_dir'         => __DIR__ . '/push-data',
  'max_subs'         => 5000,
];
