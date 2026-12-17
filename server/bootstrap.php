<?php
declare(strict_types=1);

namespace App;

define('SEGRETI_DIR', __DIR__);
require_once __DIR__ . '/segreti.php';
require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/Api.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Categories.php';
require_once __DIR__ . '/Themes.php';
require_once __DIR__ . '/Owner.php';
require_once __DIR__ . '/Booking.php';
require_once __DIR__ . '/Availability.php';
require_once __DIR__ . '/Shop.php';
require_once __DIR__ . '/Assistant.php';
require_once __DIR__ . '/Plans.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Notify.php';
require_once __DIR__ . '/Billing.php';
require_once __DIR__ . '/Pages.php';
require_once __DIR__ . '/Admin.php';
require_once __DIR__ . '/Automation.php';
require_once __DIR__ . '/Qr.php';
require_once __DIR__ . '/Export.php';
require_once __DIR__ . '/Demo.php';
require_once __DIR__ . '/Site.php';
require_once __DIR__ . '/Agents.php';
require_once __DIR__ . '/AgentPages.php';

/**
 * @return array<string,mixed>
 */
function loadConfig(): array
{
    $file = __DIR__ . '/config.php';
    if (!is_file($file)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Configurazione mancante: copia server/config.sample.php in server/config.php e compilalo.";
        exit;
    }
    $cfg = require $file;
    date_default_timezone_set((string)($cfg['timezone'] ?? 'Europe/Rome'));
    return $cfg;
}

function connect(array $cfg): Db
{
    $db = Db::connect($cfg['db'] ?? []);
    try {
        $version = $db->metaGet('schema_version');
    } catch (\Throwable) {
        $version = null; // database ancora vuoto
    }
    if ($version === null || (int)$version < Schema::VERSION) {
        Schema::ensure($db);
    }
    Categories::boot($db);
    return $db;
}

/** I giorni di prova scelti dall'admin (nel database) hanno la precedenza su config.php. */
function withSettings(Db $db, array $cfg): array
{
    $days = Admin::trialDays($db);
    if ($days !== null) {
        $cfg['trial_days'] = $days;
    }
    $aiKey = $db->metaGet('ai_api_key');
    $cfg['ai'] = [
        'key' => Admin::unseal($cfg, $aiKey),
        'model' => (string)($db->metaGet('ai_model') ?? ''),
        'daily_cap' => max(1, (int)($db->metaGet('ai_daily_cap') ?: Assistant::DAILY_CAP_DEFAULT)),
        'off' => $db->metaGet('ai_off') === '1',
    ];
    if ($aiKey !== null && $aiKey !== '' && !segreto_e_cifrato($aiKey) && segreto_attivo() && $cfg['ai']['key'] !== '') {
        $db->metaSet('ai_api_key', segreto_cifra($cfg['ai']['key']));   // migrazione automatica al formato standard
    }
    $cfg['demo_source'] = (string)($db->metaGet('demo_source') ?? '');
    $dp = Admin::demoMaxPhotos($db);
    if ($dp !== null) {
        $cfg['demo_max_photos'] = $dp;
    }
    foreach (['secret_key' => 'stripe_secret_key', 'webhook_secret' => 'stripe_webhook_secret'] as $k => $meta) {
        $stored = $db->metaGet($meta);
        $v = Admin::unseal($cfg, $stored);
        if ($v !== '') {
            $cfg['stripe'][$k] = $v;
            if (!segreto_e_cifrato((string)$stored) && segreto_attivo()) {
                $db->metaSet($meta, segreto_cifra($v));   // migrazione automatica al formato standard
            }
        }
    }
    return $cfg;
}

function securityHeaders(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}
