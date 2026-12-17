<?php
declare(strict_types=1);

namespace App;

/**
 * Demo pubblica su /esempio: il pannello vero del titolare, con l'API vera,
 * ma su un piccolo database SQLite usa e getta per ogni visitatore.
 * Niente email, niente pagamenti, nessun contatto con il database dei negozi.
 */
final class Demo
{
    public const BASE = '/esempio';
    /** Il negozio reale il cui profilo fa da esempio (cercato per nome, oppure scelto dall'admin con `demo_source`). */
    public const SOURCE_NAME = 'Manu Barbershop';
    /** Dopo quanto tempo senza uso una demo viene cancellata. */
    private const TTL = 3 * 3600;
    /** Quante demo possono esistere insieme (oltre si cancellano le più vecchie). */
    private const MAX = 200;
    private const SESSION_KEY = 'demo_token';

    public static function dir(): string
    {
        return __DIR__ . '/demo';
    }

    public static function available(): bool
    {
        return extension_loaded('pdo_sqlite');
    }

    /** Impostazioni per la demo: nessuna email parte davvero, niente Stripe, nessun amministratore. */
    public static function cfg(array $cfg): array
    {
        $cfg['mail'] = ['driver' => 'array', 'from' => 'demo@example.com'];
        $cfg['stripe'] = [];
        $cfg['admin_email'] = '';
        $cfg['admin_emails'] = [];
        $cfg['db'] = ['driver' => 'sqlite', 'path' => ':memory:'];
        return $cfg;
    }

    /** Indirizzo della pagina di prenotazione del negozio demo. */
    public static function shopUrl(array $cfg): string
    {
        $base = !empty($cfg['base_url']) ? rtrim((string)$cfg['base_url'], '/') : ((Auth::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return $base . self::BASE . '/negozio';
    }

    /** La pagina dell'app con la modalità demo accesa: le chiamate vanno a /esempio/api. */
    public static function appHtml(string $html): string
    {
        $inject = '<meta name="robots" content="noindex, nofollow"><script>window.A4M_DEMO={base:"' . self::BASE . '"}</script>';
        return str_contains($html, '</head>') ? str_replace('</head>', $inject . '</head>', $html) : $inject . $html;
    }

    private static function file(string $token): string
    {
        return self::dir() . '/' . $token . '.sqlite';
    }

    /**
     * La demo del visitatore, se esiste ancora: [database, id del negozio demo].
     *
     * @return array{0:Db,1:int}|null
     */
    public static function open(): ?array
    {
        Auth::start();
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $file = self::file($token);
        if (!is_file($file) || filemtime($file) < time() - self::TTL) {
            return null;
        }
        @touch($file);
        $db = Db::connect(['driver' => 'sqlite', 'path' => $file]);
        Categories::boot($db);
        $row = $db->row('SELECT id FROM accounts ORDER BY id LIMIT 1');
        return $row === null ? null : [$db, (int)$row['id']];
    }

    /**
     * Apre la demo del visitatore o ne crea una nuova.
     *
     * @return array{0:Db,1:int}
     */
    public static function openOrCreate(array $cfg): array
    {
        $open = self::open();
        if ($open !== null) {
            return $open;
        }
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0750, true);
            @file_put_contents(self::dir() . '/.htaccess', "Require all denied\n");
        }
        self::cleanup();
        $token = bin2hex(random_bytes(16));
        $db = connect(['db' => ['driver' => 'sqlite', 'path' => self::file($token)]]);
        try {
            $source = self::source(connect($cfg));   // profilo del negozio reale usato come esempio (sola lettura)
        } catch (\Throwable $e) {
            $source = null;
        }
        $id = self::seed($db, self::cfg($cfg), null, $source);
        Auth::start();
        $_SESSION[self::SESSION_KEY] = $token;
        return [$db, $id];
    }

    /**
     * Profilo del negozio reale da mostrare come esempio: nome, descrizione, indirizzo, orari, social, logo,
     * copertina, foto e servizi. Telefono, WhatsApp, email e link recensioni NON si copiano mai.
     * Nel database `demo_source` si può indicare l'indirizzo (slug) di un altro negozio, oppure "-" per il profilo di base.
     *
     * @return array<string,mixed>|null
     */
    public static function source(Db $real): ?array
    {
        $slug = trim((string)($real->metaGet('demo_source') ?? ''));
        if ($slug === '-') {
            return null;
        }
        $a = $slug !== ''
            ? $real->row('SELECT * FROM accounts WHERE slug = ?', [$slug])
            : $real->row('SELECT * FROM accounts WHERE business_name LIKE ? ORDER BY id LIMIT 1', [self::SOURCE_NAME . '%']);
        if ($a === null) {
            return null;
        }
        $id = (int)$a['id'];
        $services = [];
        foreach ($real->all('SELECT name, description, duration, price, color, category FROM services WHERE account_id = ? AND active = 1 ORDER BY id LIMIT 12', [$id]) as $r) {
            $services[] = [(string)$r['name'], (string)$r['description'], (int)$r['duration'], (float)$r['price'], (string)$r['color'], (string)$r['category']];
        }
        $keep = ['business_name', 'category', 'shop_description', 'shop_address', 'shop_hours', 'shop_instagram', 'shop_facebook', 'shop_tiktok', 'shop_youtube', 'logo_mime', 'logo_data', 'cover_mime', 'cover_data'];
        $account = [];
        foreach ($keep as $k) {
            $account[$k] = $a[$k] ?? null;
        }
        $photos = [];
        foreach ($real->all('SELECT mime, data FROM shop_photos WHERE account_id = ? ORDER BY sort_order, id LIMIT 8', [$id]) as $r) {
            $photos[] = [(string)$r['mime'], (string)$r['data']];
        }
        return ['account' => $account, 'services' => $services, 'photos' => $photos];
    }

    /** Cancella le demo scadute e, se sono troppe, le più vecchie. */
    public static function cleanup(?int $now = null): void
    {
        $now ??= time();
        $files = glob(self::dir() . '/*.sqlite') ?: [];
        $keep = [];
        foreach ($files as $f) {
            $t = (int)@filemtime($f);
            if ($t < $now - self::TTL) {
                @unlink($f);
            } else {
                $keep[$f] = $t;
            }
        }
        if (count($keep) >= self::MAX) {
            asort($keep);
            foreach (array_slice(array_keys($keep), 0, count($keep) - self::MAX + 1) as $f) {
                @unlink($f);
            }
        }
    }

    /**
     * Un negozio d'esempio (Manu Barbershop) con collaboratori, clienti, agenda di due settimane e richieste da approvare.
     * Con `$source` (vedi source()) prende il profilo del negozio reale; i contatti restano sempre vuoti, così non
     * può arrivare nulla al titolare vero: né telefonate, né WhatsApp, né email.
     *
     * @param array<string,mixed>|null $source
     */
    public static function seed(Db $db, array $cfg, ?int $now = null, ?array $source = null): int
    {
        $now ??= time();
        $p = (array)($source['account'] ?? []);
        $category = Categories::valid((string)($p['category'] ?? '')) ? (string)$p['category'] : 'barbiere';
        $db->exec(
            "INSERT INTO accounts (email, password_hash, business_name, category, plan_status, approved, slug, trial_ends_at, booking_enabled, shop_phone, shop_whatsapp, shop_email, shop_email_public, shop_address, shop_description, shop_hours, ai_enabled)
             VALUES (?, ?, ?, ?, 'trial', 1, 'manu-barbershop-demo', ?, 1, '', '', '', 0, ?, ?, ?, 0)",
            [
                'demo@example.com', password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
                trim((string)($p['business_name'] ?? '')) !== '' ? (string)$p['business_name'] : self::SOURCE_NAME, $category,
                date('Y-m-d H:i:s', $now + 30 * 86400),
                trim((string)($p['shop_address'] ?? '')) !== '' ? (string)$p['shop_address'] : 'Via Roma 1, Piombino',
                trim((string)($p['shop_description'] ?? '')) !== '' ? (string)$p['shop_description'] : 'Taglio, barba e rasatura su appuntamento. Prenota online in un minuto.',
                trim((string)($p['shop_hours'] ?? '')) !== '' ? (string)$p['shop_hours'] : 'Lun-Sab 9-13 e 15-19',
            ]
        );
        $acct = $db->lastId();
        Schema::seedAccount($db, $acct, $category);
        // Logo, copertina e social del negozio reale (sono già pubblici sulla sua pagina).
        foreach (['shop_instagram', 'shop_facebook', 'shop_tiktok', 'shop_youtube', 'logo_mime', 'logo_data', 'cover_mime', 'cover_data'] as $col) {
            if (trim((string)($p[$col] ?? '')) !== '') {
                $db->exec("UPDATE accounts SET $col = ? WHERE id = ?", [(string)$p[$col], $acct]);
            }
        }
        foreach ((array)($source['photos'] ?? []) as $i => [$mime, $data]) {
            $db->exec('INSERT INTO shop_photos (account_id, mime, data, sort_order) VALUES (?, ?, ?, ?)', [$acct, $mime, $data, $i + 1]);
        }
        // Servizi del negozio reale al posto di quelli di base.
        if (!empty($source['services'])) {
            $db->exec('DELETE FROM services WHERE account_id = ?', [$acct]);
            foreach ($source['services'] as [$sn, $sd, $dur, $price, $color, $scat]) {
                $db->exec('INSERT INTO services (account_id, name, description, duration, price, color, category) VALUES (?, ?, ?, ?, ?, ?, ?)', [$acct, $sn, $sd, $dur, $price, $color, $scat]);
            }
        }
        $api = new Api($db, $acct, $cfg);
        $call = static function (string $method, string $path, array $body = []) use ($api): array {
            [$status, $data] = $api->handle($method, $path, [], $body);
            if ($status >= 400) {
                throw new \RuntimeException("Demo: $method $path → $status " . json_encode($data));
            }
            return $data;
        };

        // Collaboratori: il "Titolare" creato dal preset diventa Manu, poi Luca e Dario.
        $owner = (int)$db->row('SELECT id FROM staff WHERE account_id = ? ORDER BY id LIMIT 1', [$acct])['id'];
        $db->exec("UPDATE staff SET name = 'Manu', title = 'Titolare', color = '#3b82f6' WHERE id = ?", [$owner]);
        $staff = [$owner];
        foreach ([['Luca', 'Barbiere', '#10b981'], ['Dario', 'Barbiere', '#f59e0b']] as [$n, $t, $c]) {
            $staff[] = (int)$call('POST', '/api/staff', ['name' => $n, 'title' => $t, 'color' => $c])['staff']['id'];
        }
        $week = [];
        foreach ([1, 2, 3, 4, 5, 6] as $d) {
            $week[] = ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '13:00'];
            $week[] = ['weekday' => $d, 'start_time' => '15:00', 'end_time' => '19:00'];
        }
        foreach ($staff as $sid) {
            $call('PUT', "/api/working-hours/$sid", ['hours' => $week]);
        }

        // Servizi per posizione: l'agenda funziona con qualunque elenco di servizi (quelli di base o quelli del negozio reale).
        $pool = array_map(static fn(array $r): int => (int)$r['id'], $db->all('SELECT id FROM services WHERE account_id = ? ORDER BY id', [$acct]));
        $svc = static fn(int ...$pos): array => array_values(array_unique(array_map(static fn(int $i): int => $pool[$i % count($pool)], $pos)));

        $people = [
            ['Andrea Bianchi', '3331234501', 'Sfumatura alta ai lati.'], ['Luca Ferri', '3331234502', ''],
            ['Marco Conti', '3331234503', 'Barba curata, sempre con panno caldo.'], ['Paolo Greco', '3331234504', ''],
            ['Elia Marino', '3331234505', 'Viene sempre il sabato mattina.'], ['Francesco Rizzo', '3331234506', ''],
            ['Davide Costa', '3331234507', ''], ['Matteo Gallo', '3331234508', 'Testimone di nozze a giugno: prova del taglio.'],
            ['Giorgio Lombardi', '3331234509', ''], ['Simone Moretti', '3331234510', ''],
            ['Alessio Fontana', '3331234511', ''], ['Mattia Barbieri', '3331234512', ''],
            ['Valerio Romano', '3331234513', 'Rasatura a lama ogni 3 settimane.'], ['Simone Ricci', '3331234514', ''],
            ['Daniele De Luca', '3331234515', ''], ['Roberto Esposito', '3331234516', ''],
        ];
        $clients = [];
        foreach ($people as [$name, $phone, $note]) {
            $email = strtolower(str_replace([' ', '\''], ['.', ''], $name)) . '@example.com';
            $clients[] = (int)$call('POST', '/api/clients', ['name' => $name, 'phone' => '+39 ' . $phone, 'email' => $email, 'notes' => $note])['client']['id'];
        }

        // Agenda: schema fisso per giorno, ripetuto da 14 giorni fa a 10 giorni avanti (lunedì-sabato,
        // più oggi anche se è domenica, così chi apre la demo trova sempre la giornata piena).
        $pattern = [
            [0, '09:00', [0]], [0, '10:00', [2]], [0, '15:00', [0]], [0, '17:00', [1]],
            [1, '09:30', [0, 1]], [1, '11:00', [0]], [1, '15:30', [2]], [1, '16:30', [3]],
            [2, '09:00', [4]], [2, '15:00', [0]], [2, '17:00', [1]],
        ];
        $today = date('Y-m-d', $now);
        $ci = 0;
        for ($off = -14; $off <= 10; $off++) {
            $ts = $now + $off * 86400;
            $dow = (int)date('N', $ts);
            if ($dow === 7 && $off !== 0) {
                continue;
            }
            $date = date('Y-m-d', $ts);
            foreach ($pattern as $k => [$si, $time, $pos]) {
                // Qualche buco qua e là, diverso ogni giorno, per un'agenda credibile.
                if ((($off + 20) * 7 + $k * 3) % 5 === 0) {
                    continue;
                }
                $client = $clients[$ci++ % count($clients)];
                $apt = $call('POST', '/api/appointments', [
                    'client_id' => $client, 'staff_id' => $staff[$si], 'scheduled_date' => $date,
                    'start_time' => $time, 'service_ids' => $svc(...$pos), 'allow_conflict' => true,
                ])['appointment'];
                $status = 'confirmed';
                if ($date < $today) {
                    $r = ($off * 13 + $k) % 17;
                    $status = $r === 0 ? 'no_show' : ($r === 5 ? 'cancelled' : 'completed');
                } elseif ($date === $today) {
                    $status = $time < date('H:i', $now) ? 'completed' : 'confirmed';
                } elseif ($off > 3 && $k % 4 === 1) {
                    $status = 'booked';
                }
                $source = ($k % 3 === 0) ? 'online' : 'owner';
                $db->exec('UPDATE appointments SET status = ?, source = ? WHERE id = ?', [$status, $source, (int)$apt['id']]);
            }
        }

        // Richieste online da approvare.
        foreach ([[1, '12:00', [0], 'Se possibile con Manu, grazie!'], [2, '18:00', [2], ''], [3, '11:30', [1], 'Ho un matrimonio il giorno dopo.']] as $i => [$days, $time, $pos, $note]) {
            $ts = $now + $days * 86400;
            if ((int)date('N', $ts) === 7) {
                $ts += 86400;
            }
            $apt = $call('POST', '/api/appointments', [
                'client_id' => $clients[(10 + $i) % count($clients)], 'staff_id' => null, 'scheduled_date' => date('Y-m-d', $ts),
                'start_time' => $time, 'service_ids' => $svc(...$pos), 'notes' => $note,
            ])['appointment'];
            $db->exec("UPDATE appointments SET status = 'requested', source = 'online' WHERE id = ?", [(int)$apt['id']]);
        }

        // Un paio di note sugli appuntamenti di oggi e una pausa bloccata.
        foreach ($db->all("SELECT id FROM appointments WHERE account_id = ? AND scheduled_date = ? ORDER BY start_time LIMIT 2", [$acct, $today]) as $i => $r) {
            $call('POST', '/api/appointments/' . (int)$r['id'] . '/notes', ['content' => $i === 0 ? 'Vuole provare una sfumatura più alta.' : 'Portare la foto del taglio che gli piace.']);
        }
        $call('POST', '/api/blocked-slots', ['staff_id' => $staff[1], 'blocked_date' => date('Y-m-d', $now + 86400 * ((int)date('N', $now) >= 6 ? 3 : 1)), 'start_time' => '13:00', 'end_time' => '14:00', 'reason' => 'Corso di aggiornamento']);

        foreach ([
            ['Shampoo uomo 250 ml', 'Linea Pro', 'Shampoo', 'SH-250', 12.5, 5.2, 12, 4],
            ['Olio da barba', 'Natura', 'Barba', 'OB-030', 16, 6.5, 3, 4],
            ['Balsamo barba', 'Natura', 'Barba', 'BB-060', 14, 5.8, 8, 3],
            ['Pomata tenuta forte', 'Style', 'Styling', 'PO-100', 13, 5, 15, 5],
            ['Cera opaca uomo', 'Style', 'Styling', 'CE-075', 13, 5, 2, 3],
            ['Pettine in legno', 'Tools', 'Accessori', 'PE-W01', 9, 3.5, 5, 2],
        ] as [$name, $brand, $cat, $sku, $price, $cost, $stock, $alert]) {
            $call('POST', '/api/products', ['name' => $name, 'brand' => $brand, 'category' => $cat, 'sku' => $sku, 'price' => $price, 'cost' => $cost, 'stock' => $stock, 'low_stock_alert' => $alert]);
        }
        return $acct;
    }
}
