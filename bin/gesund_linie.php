<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Xiaomi Licht',
    'bibliothek' => 'html/xl_lib.php',
    'lage' => 'xl_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('xiaomilicht.json' => '.backup.json'),
);
