<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('xl_config')) {
    $xl_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $xl_sb . '/xl_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('xl_schaubild')) {

function xl_schaubild()
{
    $c = xl_config(false);
    $lampen = xl_lampen($c);
    $d = xl_json_lesen(xl_paths()['datadir'] . '/werte.json');
    $werte = xl_werte();
    $zahl = function (array $w, $k) { return !empty($w['erreichbar']) && isset($w[$k]) && is_int($w[$k]) && $w[$k] >= 0 ? $w[$k] : null; };
    $viele = count($lampen) > 8;
    $karten = array();
    $regler = array();
    $an = null;
    foreach ($lampen as $nr => $l) {
        $w = isset($werte[$nr]) ? $werte[$nr] : array();
        $ein = $zahl($w, 'ein');
        $hell = $zahl($w, 'hell');
        $ct = $zahl($w, 'ct');
        $modus = $zahl($w, 'modus');
        if ($ein !== null) { $an = $an === 1 || $ein === 1 ? 1 : 0; }
        $k = array('name' => $l['name'], 'lage' => $ein === null ? 'weg' : ($ein === 1 ? 'an' : 'aus'),
            'text' => $ein !== null ? xl_t($ein === 1 ? 'ALLG.AN' : 'ALLG.AUS') : xl_t(!$w ? 'BILD.OHNE_WERT' : 'BILD.WEG'), 'werte' => array());
        if ($ein === 1 && $hell !== null) { $k['anteil'] = $hell; }
        if ($hell !== null) { $k['werte'][] = array(xl_t('BILD.HELL'), $hell . ' %'); }
        if ($ct !== null) { $k['werte'][] = array(xl_t('BILD.CT'), $ct . ' K'); }
        if ($modus !== null) { $k['werte'][] = array(xl_t('BILD.MODUS'), xl_t($modus === 1 ? 'ALLG.NACHTLICHT' : 'ALLG.TAGESLICHT')); }
        if ($ein !== null) { $k['werte'][] = array(xl_t('BILD.RUECK'), xl_t(isset($w['weg']) && (int) $w['weg'] === 2 ? 'BILD.RUECK_LAN' : 'BILD.RUECK_MIIO')); }
        list($modell) = xl_modell_holen($l);
        $kann = xl_faehigkeiten(xl_modell($modell));
        $r = array(xl_schaubild_regler($nr, 'schalten', xl_t('BILD.R_LICHT'), $ein, $c),
                   xl_schaubild_regler($nr, 'hell', xl_t('BILD.HELL'), $hell, $c, array('min' => 1, 'einheit' => '%', 'anfang' => 50)));
        if (!$viele && $kann['ct']) { $r[] = xl_schaubild_regler($nr, 'ct', xl_t('BILD.CT'), $ct, $c, array('einheit' => 'K', 'schritt' => 100, 'anfang' => 4000)); }
        if (!$viele && $kann['nacht']) { $r[] = xl_schaubild_regler($nr, 'nacht', xl_t('ALLG.NACHTLICHT'), $modus, $c); }
        $k['regler'] = array_column($r, 'id');
        $regler = array_merge($regler, $r);
        $karten[] = $k;
    }
    if (count($lampen) > 1) { $regler[] = xl_schaubild_regler('alle', 'schalten', xl_t('BILD.R_ALLE'), $an, $c); }
    if ($lampen) { $regler[] = xl_schaubild_regler('alle', 'abruf', xl_t('BILD.R_ABRUF'), null, $c, array('rueckmeldung' => false)); }
    return array('stand' => isset($d['ts']) && is_int($d['ts']) && $d['ts'] > 0 ? $d['ts'] : null, 'alt_ab' => 3 * XL_TAKT_S,
        'hinweis' => $lampen && !xl_dienst_laeuft() ? xl_t('BILD.G_DIENST') : '',
        'teile' => array(array('art' => 'karten', 'id' => 'lampen', 'titel' => xl_t('BILD.T_LAMPEN'), 'text' => $lampen ? xl_t('BILD.X_LAMPEN') : '', 'karten' => $karten, 'leer' => xl_t('BILD.LEER_LAMPEN'))),
        'regler' => $regler);
}

function xl_schaubild_regler($nr, $cmd, $name, $wert, array $c, array $mehr = array())
{
    $ip = class_exists('LBSystem', false) && method_exists('LBSystem', 'get_localip') ? trim((string) LBSystem::get_localip()) : '';
    $host = preg_match('/^[0-9]{1,3}(\.[0-9]{1,3}){3}\z/', $ip) === 1 ? $ip : (gethostname() ?: 'loxberry');
    return $mehr + array('id' => ($nr === 'alle' ? 'alle_' : 'l' . $nr . '_') . $cmd, 'name' => $name, 'befehl' => '{lampe}/' . $cmd,
        'teile' => array('lampe' => $nr === 'alle' ? 'alle' : 'lampe' . $nr), 'wert' => $wert,
        'http' => 'http://' . $host . '/plugins/' . xl_paths()['plugin'] . '/index.php?cmd=' . $cmd . '&wert={w}&lampe=' . $nr . '&token=' . rawurlencode((string) $c['aktionstoken']));
}

function xl_schaubild_befehle()
{
    $f = xl_paths()['bindir'] . '/befehle_zuordnung.php';
    $z = require is_file($f) ? $f : dirname(__DIR__, 2) . '/bin/befehle_zuordnung.php';
    foreach ($z['befehle'] as $name => $e) {
        $cmd = substr($name, strlen('{lampe}/'));
        $z['befehle'][$name]['eingreifend'] = false;     // hier: Freigabe steuerung_ein (sperre), nicht "gefaehrlich"
        $z['befehle'][$name]['tun'] = function ($w, $t) use ($cmd) {
            return xl_befehl_ergebnis(xl_befehl_annehmen($t['lampe'] === 'alle' ? 'alle' : (int) substr($t['lampe'], 5), $cmd, (string) $w, xl_config(false), 'http'));
        };
    }
    return $z;
}

function xl_schaubild_speichern($block)
{
    $c = xl_config();
    $c['schaubild'] = $block;
    return xl_config_speichern($c) ? true : xl_t('EINST.F_SPEICHERN');
}

}
return array(
    't' => 'xl_t',
    'titel' => 'Xiaomi Licht',
    'bild' => 'xl_schaubild',
    'cfg' => function () { return xl_config(false); },
    'speichern' => 'xl_schaubild_speichern',
    'befehle' => 'xl_schaubild_befehle',
    'sperre' => function ($befehl, $wert) {
        if (xl_befehl_gesperrt(substr($befehl, strlen('{lampe}/')), xl_config(false))) { return xl_t('BILD.G_STEUERUNG'); }
        return xl_dienst_laeuft() ? '' : xl_t('BILD.G_DIENST');
    },
);
