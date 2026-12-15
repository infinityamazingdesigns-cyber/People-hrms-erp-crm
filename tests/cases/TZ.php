<?php
/* One clock for the whole site: the organisation's time zone is PHP's and the database session's (lib/bootstrap.php). */
$boot = (string)file_get_contents(WN_ROOT . '/lib/bootstrap.php');
$orgLib = (string)file_get_contents(WN_ROOT . '/lib/org.php');
t('TZ01 zone names: a known zone stays, anything else is UTC', wn_tz_name('Asia/Kolkata') === 'Asia/Kolkata' && wn_tz_name('Mars/Base') === 'UTC'
    && wn_tz_name('') === 'UTC' && wn_tz_name(null) === 'UTC' && wn_tz_name(" Europe/London ") === 'Europe/London');
$jan = strtotime('2026-01-15 12:00:00 UTC'); $jul = strtotime('2026-07-15 12:00:00 UTC');
t('TZ02 offsets for MySQL, half hours and summer time included', wn_tz_offset('Asia/Kolkata', $jan) === '+05:30' && wn_tz_offset('America/New_York', $jan) === '-05:00'
    && wn_tz_offset('America/New_York', $jul) === '-04:00' && wn_tz_offset('Europe/London', $jul) === '+01:00' && wn_tz_offset('UTC', $jan) === '+00:00' && wn_tz_offset('Bad/Zone', $jan) === '+00:00');
// apply against a fake PDO: reads the saved zone, sets PHP's clock and the session's
$fake = new class extends PDO { public array $ran = []; public $zone = 'Asia/Dubai';
    public function __construct() {}
    public function query(string $q, ?int $m = null, mixed ...$a): PDOStatement|false { $z = $this->zone; return new class($z) extends PDOStatement { public function __construct(private $z) {} public function fetchColumn(int $c = 0): mixed { return $this->z; } }; }
    public function exec(string $s): int|false { $this->ran[] = $s; return 0; } };
$was = date_default_timezone_get();
$got = wn_tz_apply($fake); $phpNow = date_default_timezone_get();
$fake->zone = false; $def = wn_tz_apply($fake);
$fake->zone = 'Nowhere/Land'; $bad = wn_tz_apply($fake);
date_default_timezone_set($was);
t('TZ03 the saved zone becomes the clock; none saved = the default; nonsense = UTC', $got === 'Asia/Dubai' && $phpNow === 'Asia/Dubai' && $fake->ran[0] === "SET time_zone = '+04:00'"
    && $def === ORG_DEFAULTS['timezone'] && $bad === 'UTC');
t('TZ04 wired in: every connection applies it, the site connects early, changing the zone re-applies it',
    str_contains($boot, "wn_tz_apply(\$p);\n    return \$p;") && str_contains($boot, "if (wn_installed() && !isset(\$GLOBALS['WN_TEST_PDO'])) { try { pdo(); }")
    && str_contains($orgLib, "if (\$k === 'timezone' && function_exists('wn_tz_apply')) wn_tz_apply(pdo());")
    && !preg_match('/\+\s*19800|\+5 hours|\+05:30/', implode('', array_map('file_get_contents', array_merge(glob(WN_ROOT . '/lib/*.php'), glob(WN_ROOT . '/modules/*/*.php'))))));
