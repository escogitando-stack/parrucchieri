<?php
declare(strict_types=1);

namespace App;

/**
 * Agenti: chi propone Appuntamenti4me ai negozi e guadagna una provvigione su ogni pagamento dei suoi clienti.
 *
 * - Un negozio è "dell'agente" se si registra con il suo link/codice, se inserisce il codice nella pagina
 *   Abbonamento oppure se l'amministratore glielo assegna. La provvigione vale sui pagamenti dal giorno
 *   dell'assegnazione in poi (primo abbonamento e rinnovi), con la percentuale dell'agente al momento dell'incasso.
 * - Base di calcolo: l'imponibile (IVA esclusa) di ogni pagamento registrato nella tabella payments.
 *   I pagamenti online arrivano dal webhook di Stripe (invoice.paid), quelli a mano li registra l'amministratore.
 * - Rimborsi (charge.refunded o "Annulla incasso" dall'admin): la provvigione si azzera; se era già stata
 *   liquidata si registra uno storno negativo che scala dal "da riscuotere".
 */
final class Agents
{
    public const DEFAULT_PERCENT = 10.0;
    /** IVA applicata ai piani: i prezzi Stripe sono IVA inclusa (niente automatic_tax). */
    public const VAT = 22.0;
    /** Chi si propone dal sito riceve la spiegazione con il link alla sua area dopo queste ore. */
    public const INFO_DELAY_HOURS = 24;

    public const CONTACT_STATES = [
        'da_contattare' => ['Da contattare', 'b-pending'],
        'contattato' => ['Contattato', 'b-trial'],
        'interessato' => ['Interessato', 'b-active'],
        'non_interessato' => ['Non interessato', 'b-expired'],
        'cliente' => ['Cliente', 'b-active'],
    ];

    public const EMAIL_SUBJECT = 'Agenda e prenotazioni online per {attivita}: provala gratis';
    public const EMAIL_TEXT = "Buongiorno {nome},\n\nsono {agente}. Ti scrivo per farti conoscere Appuntamenti4me, l'agenda online per chi lavora su appuntamento: i clienti prenotano da soli dalla tua pagina, ricevono conferme e promemoria via email e tu gestisci tutto dal telefono, anche con più collaboratori.\n\nPuoi provarla gratis, senza carta di credito, da questo link:\n{link}\nSe ti registri da qui il mio codice agente ({codice}) è già inserito.\n\nSe vuoi te la faccio vedere di persona: rispondi a questa email o chiamami.\n\nUn saluto,\n{agente}";
    public const WA_TEXT = "Ciao {nome}, sono {agente}. Ti propongo Appuntamenti4me: l'agenda online dove i tuoi clienti prenotano da soli, con conferme e promemoria automatici e tutto gestibile dal telefono. Puoi provarla gratis qui: {link} (codice agente: {codice})";

    // ── Database ─────────────────────────────────────────────────────

    /** Tabelle e colonne degli agenti. Si può chiamare più volte: aggiunge solo ciò che manca. */
    public static function ensureSchema(Db $db): void
    {
        $sqlite = $db->driver === 'sqlite';
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $int = $sqlite ? 'INTEGER' : 'INT';
        $tail = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        if (!$db->tableExists('agents')) {
            $db->exec("CREATE TABLE agents (
                id $pk,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL DEFAULT '',
                phone VARCHAR(40) NOT NULL DEFAULT '',
                company VARCHAR(160) NOT NULL DEFAULT '',
                city VARCHAR(120) NOT NULL DEFAULT '',
                notes VARCHAR(1000) NOT NULL DEFAULT '',
                code VARCHAR(20) NOT NULL,
                token VARCHAR(64) NOT NULL,
                percent DOUBLE NOT NULL DEFAULT 10,
                active $int NOT NULL DEFAULT 1,
                origin VARCHAR(10) NOT NULL DEFAULT 'admin',
                info_sent_at VARCHAR(19) NOT NULL DEFAULT '',
                last_access_at VARCHAR(19) NOT NULL DEFAULT '',
                created_at VARCHAR(19) NOT NULL DEFAULT ''
            )$tail");
            $db->exec('CREATE UNIQUE INDEX uq_agents_code ON agents(code)');
            $db->exec('CREATE UNIQUE INDEX uq_agents_token ON agents(token)');
        }
        if (!$db->tableExists('agent_contacts')) {
            $db->exec("CREATE TABLE agent_contacts (
                id $pk,
                agent_id $int NOT NULL,
                name VARCHAR(120) NOT NULL DEFAULT '',
                business VARCHAR(160) NOT NULL DEFAULT '',
                phone VARCHAR(40) NOT NULL DEFAULT '',
                email VARCHAR(190) NOT NULL DEFAULT '',
                notes VARCHAR(500) NOT NULL DEFAULT '',
                status VARCHAR(20) NOT NULL DEFAULT 'da_contattare',
                contacted_at VARCHAR(19) NOT NULL DEFAULT '',
                unsubscribed $int NOT NULL DEFAULT 0,
                token VARCHAR(32) NOT NULL,
                created_at VARCHAR(19) NOT NULL DEFAULT ''
            )$tail");
            $db->exec('CREATE INDEX idx_agent_contacts_agent ON agent_contacts(agent_id, status)');
            $db->exec('CREATE INDEX idx_agent_contacts_token ON agent_contacts(token)');
        }
        if (!$db->tableExists('payments')) {
            // Incassi dei negozi (online da Stripe o registrati a mano). gross = IVA inclusa, net = imponibile.
            $db->exec("CREATE TABLE payments (
                id $pk,
                account_id $int NOT NULL,
                business VARCHAR(255) NOT NULL DEFAULT '',
                source VARCHAR(16) NOT NULL DEFAULT 'stripe',
                ref VARCHAR(120) NOT NULL DEFAULT '',
                ref2 VARCHAR(120) NOT NULL DEFAULT '',
                paid_at VARCHAR(10) NOT NULL,
                gross DOUBLE NOT NULL DEFAULT 0,
                net DOUBLE NOT NULL DEFAULT 0,
                refunded DOUBLE NOT NULL DEFAULT 0,
                status VARCHAR(12) NOT NULL DEFAULT 'paid',
                agent_id $int NULL,
                percent DOUBLE NULL,
                commission DOUBLE NULL,
                commission_paid_at VARCHAR(10) NOT NULL DEFAULT '',
                note VARCHAR(255) NOT NULL DEFAULT '',
                created_at VARCHAR(19) NOT NULL DEFAULT ''
            )$tail");
            $db->exec('CREATE INDEX idx_payments_account ON payments(account_id, paid_at)');
            $db->exec('CREATE INDEX idx_payments_agent ON payments(agent_id, paid_at)');
            $db->exec('CREATE INDEX idx_payments_ref ON payments(ref)');
        }
        if (!$db->columnExists('accounts', 'agent_id')) {
            $db->exec("ALTER TABLE accounts ADD COLUMN agent_id $int NULL");
        }
        if (!$db->columnExists('accounts', 'agent_since')) {
            $db->exec("ALTER TABLE accounts ADD COLUMN agent_since VARCHAR(10) NOT NULL DEFAULT ''");
        }
    }

    // ── Impostazioni ─────────────────────────────────────────────────

    public static function defaultPercent(Db $db): float
    {
        $v = $db->metaGet('agent_percent');
        return $v === null || $v === '' ? self::DEFAULT_PERCENT : (float)$v;
    }

    public static function setDefaultPercent(Db $db, float $p): bool
    {
        if ($p < 0 || $p > 100) {
            return false;
        }
        $db->metaSet('agent_percent', (string)round($p, 2));
        return true;
    }

    public static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . '%';
    }

    public static function euro(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' €';
    }

    // ── Agenti ───────────────────────────────────────────────────────

    /** @return array<int,array<string,mixed>> */
    public static function all(Db $db, bool $activeOnly = false): array
    {
        return $db->all('SELECT * FROM agents' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name');
    }

    /** @return array<string,mixed>|null */
    public static function find(Db $db, int $id): ?array
    {
        return $id > 0 ? $db->row('SELECT * FROM agents WHERE id = ?', [$id]) : null;
    }

    /** Agente attivo dal link personale della sua area. @return array<string,mixed>|null */
    public static function byToken(Db $db, string $token): ?array
    {
        return preg_match('/^[a-f0-9]{48}$/', $token) ? $db->row('SELECT * FROM agents WHERE token = ? AND active = 1', [$token]) : null;
    }

    /** Cookie tecnico che ricorda il codice del link ?ag= fino alla registrazione (90 giorni). */
    public const REF_COOKIE = 'a4m_agente';
    public const REF_DAYS = 90;

    /** Ricorda il codice dell'agente (sessione + cookie tecnico HttpOnly, SameSite=Lax, Secure in https). */
    public static function rememberRef(string $code): void
    {
        Auth::start();
        $_SESSION['agent_ref'] = $code;
        if (!headers_sent()) {
            setcookie(self::REF_COOKIE, $code, ['expires' => time() + self::REF_DAYS * 86400, 'path' => '/', 'secure' => Auth::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE[self::REF_COOKIE] = $code;
    }

    /** Codice ricordato (sessione o cookie), solo se l'agente esiste ed è attivo. */
    public static function rememberedRef(Db $db): string
    {
        Auth::start();
        foreach ([(string)($_SESSION['agent_ref'] ?? ''), (string)($_COOKIE[self::REF_COOKIE] ?? '')] as $c) {
            if ($c !== '' && ($g = self::byCode($db, $c)) !== null) {
                return (string)$g['code'];
            }
        }
        return '';
    }

    /** Dimentica il codice dopo la registrazione o il collegamento. */
    public static function forgetRef(): void
    {
        Auth::start();
        unset($_SESSION['agent_ref']);
        if (isset($_COOKIE[self::REF_COOKIE]) && !headers_sent()) {
            setcookie(self::REF_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => Auth::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        unset($_COOKIE[self::REF_COOKIE]);
    }

    /** Agente attivo dal codice che scrive il cliente (spazi, minuscole e simboli non contano). @return array<string,mixed>|null */
    public static function byCode(Db $db, string $code): ?array
    {
        $c = self::cleanCode($code);
        return $c === '' ? null : $db->row('SELECT * FROM agents WHERE code = ? AND active = 1', [$c]);
    }

    public static function cleanCode(string $c): string
    {
        $ascii = function_exists('iconv') ? (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $c) ?: $c) : $c;
        return substr(strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $ascii)), 0, 30);
    }

    /** Messaggio d'errore se il codice non va bene (formato o già usato), altrimenti stringa vuota. */
    public static function codeError(Db $db, string $c, int $excludeId = 0): string
    {
        if (!preg_match('/^[A-Z0-9]{4,20}$/', $c)) {
            return 'Il codice deve avere da 4 a 20 lettere o numeri (spazi e simboli non contano).';
        }
        if ($db->row('SELECT id FROM agents WHERE code = ? AND id <> ?', [$c, $excludeId]) !== null) {
            return 'Questo codice è già usato da un altro agente: scegline un altro.';
        }
        return '';
    }

    public static function newCode(Db $db, string $name): string
    {
        $base = substr(self::cleanCode((string)preg_replace('/[^A-Za-z]/', '', $name)), 0, 5);
        $base = strlen($base) >= 2 ? $base : 'AG';
        do {
            $c = $base . random_int(100, 999);
        } while ($db->row('SELECT id FROM agents WHERE code = ?', [$c]) !== null);
        return $c;
    }

    /**
     * Crea o aggiorna un agente (dal pannello admin o dal modulo pubblico).
     * @param array<string,mixed> $in
     * @return array{ok:bool,id?:int,error?:string}
     */
    public static function save(Db $db, int $id, array $in, string $origin = 'admin'): array
    {
        $t = static fn(string $k, int $n = 190): string => mb_substr(trim((string)($in[$k] ?? '')), 0, $n);
        $v = [
            'name' => $t('name', 120),
            'email' => strtolower($t('email')),
            'phone' => $t('phone', 40),
            'company' => $t('company', 160),
            'city' => $t('city', 120),
            'notes' => $t('notes', 1000),
        ];
        if ($v['name'] === '') {
            return ['ok' => false, 'error' => 'Scrivi il nome dell\'agente.'];
        }
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'L\'email non è valida.'];
        }
        $pIn = trim(str_replace(',', '.', (string)($in['percent'] ?? '')));
        $v['percent'] = $pIn === '' ? self::defaultPercent($db) : (float)$pIn;
        if ($v['percent'] < 0 || $v['percent'] > 100) {
            return ['ok' => false, 'error' => 'La provvigione deve essere tra 0 e 100%.'];
        }
        $code = self::cleanCode((string)($in['code'] ?? ''));
        if ($code !== '') {
            if (($e = self::codeError($db, $code, $id)) !== '') {
                return ['ok' => false, 'error' => $e];
            }
            $v['code'] = $code;
        }
        if ($id > 0) {
            if (self::find($db, $id) === null) {
                return ['ok' => false, 'error' => 'Agente non trovato.'];
            }
            $v['active'] = empty($in['active']) ? 0 : 1;
            $sets = implode(', ', array_map(static fn(string $k): string => "$k = ?", array_keys($v)));
            $db->exec("UPDATE agents SET $sets WHERE id = ?", [...array_values($v), $id]);
            return ['ok' => true, 'id' => $id];
        }
        $v['code'] ??= self::newCode($db, $v['name']);
        $v += ['token' => bin2hex(random_bytes(24)), 'active' => 1, 'origin' => $origin === 'sito' ? 'sito' : 'admin', 'created_at' => date('Y-m-d H:i:s')];
        $db->exec('INSERT INTO agents (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
        return ['ok' => true, 'id' => $db->lastId()];
    }

    public static function newToken(Db $db, int $id): void
    {
        $db->exec('UPDATE agents SET token = ? WHERE id = ?', [bin2hex(random_bytes(24)), $id]);
    }

    /** Elimina un agente senza provvigioni: i suoi negozi restano senza agente. */
    public static function delete(Db $db, int $id): bool
    {
        if ($db->row('SELECT id FROM payments WHERE agent_id = ? LIMIT 1', [$id]) !== null) {
            return false;
        }
        $db->exec("UPDATE accounts SET agent_id = NULL, agent_since = '' WHERE agent_id = ?", [$id]);
        $db->exec('DELETE FROM agent_contacts WHERE agent_id = ?', [$id]);
        $db->exec('DELETE FROM agents WHERE id = ?', [$id]);
        return true;
    }

    /** @param array<string,mixed> $cfg @param array<string,mixed> $g */
    public static function areaUrl(array $cfg, array $g): string
    {
        return Notify::baseUrl($cfg) . '/area-agente/' . $g['token'];
    }

    /** Link di registrazione dell'agente: chi si registra da qui diventa suo cliente. */
    public static function signupUrl(array $cfg, array $g): string
    {
        return Notify::baseUrl($cfg) . '/registrati?ag=' . rawurlencode((string)$g['code']);
    }

    // ── Negozi dell'agente ───────────────────────────────────────────

    /** Assegna (o toglie con null) l'agente di un negozio: la provvigione vale sui pagamenti da oggi in poi. */
    public static function assign(Db $db, int $accountId, ?int $agentId): bool
    {
        $acct = $db->row('SELECT id, agent_id FROM accounts WHERE id = ?', [$accountId]);
        if ($acct === null || ($agentId !== null && self::find($db, $agentId) === null)) {
            return false;
        }
        if ((int)($acct['agent_id'] ?? 0) === (int)$agentId) {
            return true;
        }
        $db->exec('UPDATE accounts SET agent_id = ?, agent_since = ? WHERE id = ?', [$agentId ?: null, $agentId ? date('Y-m-d') : '', $accountId]);
        return true;
    }

    /** @return array<int,array<string,mixed>> negozi dell'agente con piano e totali */
    public static function clients(Db $db, int $agentId): array
    {
        $rows = $db->all(
            'SELECT a.id, a.business_name, a.email, a.shop_phone, a.shop_whatsapp, a.slug, a.plan_status, a.trial_ends_at, a.paid_until, a.suspended, a.approved, a.agent_since, a.created_at,
                (SELECT COALESCE(SUM(p.net * (1 - CASE WHEN p.gross > 0 THEN p.refunded / p.gross ELSE 0 END)), 0) FROM payments p WHERE p.account_id = a.id AND p.agent_id = ?) AS incassato,
                (SELECT COALESCE(SUM(p.commission), 0) FROM payments p WHERE p.account_id = a.id AND p.agent_id = ?) AS provv
             FROM accounts a WHERE a.agent_id = ? ORDER BY a.business_name',
            [$agentId, $agentId, $agentId]
        );
        foreach ($rows as &$r) {
            $r['plan'] = Auth::plan($r);
            $r['incassato'] = round((float)$r['incassato'], 2);
            $r['provv'] = round((float)$r['provv'], 2);
        }
        unset($r);
        return $rows;
    }

    /** Stato del contratto in parole, con il colore del badge. @param array<string,mixed> $c @return array{0:string,1:string} */
    public static function clientState(array $c): array
    {
        $p = $c['plan'];
        $d = static fn(string $s): string => $s === '' ? '' : date('d/m/Y', (int)strtotime($s));
        return match ($p['state']) {
            'pending' => ['In attesa di approvazione', 'b-pending'],
            'suspended' => ['Sospeso', 'b-suspended'],
            'trial' => ['In prova fino al ' . $d($p['ends_at']), 'b-trial'],
            'active' => [$p['ends_at'] !== '' ? 'Abbonato · rinnovo il ' . $d($p['ends_at']) : 'Abbonato', 'b-active'],
            default => [($c['plan_status'] ?? '') === 'active' ? 'Scaduto il ' . $d($p['ends_at']) : 'Prova scaduta', 'b-expired'],
        };
    }

    // ── Pagamenti e provvigioni ──────────────────────────────────────

    public static function commission(float $net, float $percent): float
    {
        return round($net * $percent / 100, 2);
    }

    /**
     * Registra un incasso (una volta sola per riferimento) e, se il negozio ha un agente, la sua provvigione.
     * @return int|null id del pagamento (anche se già registrato), null se il negozio non esiste o l'importo è zero
     */
    public static function recordPayment(Db $db, int $accountId, string $source, string $ref, float $gross, ?float $net = null, string $paidAt = '', string $note = '', string $ref2 = ''): ?int
    {
        if ($gross <= 0) {
            return null;
        }
        $acct = $db->row('SELECT id, business_name, agent_id, agent_since FROM accounts WHERE id = ?', [$accountId]);
        if ($acct === null) {
            return null;
        }
        $locked = $db->lock('payment');
        try {
            if ($ref !== '' && ($dup = $db->row('SELECT id FROM payments WHERE ref = ?', [$ref])) !== null) {
                if ($ref2 !== '') {
                    $db->exec("UPDATE payments SET ref2 = ? WHERE id = ? AND ref2 = ''", [$ref2, (int)$dup['id']]);
                }
                return (int)$dup['id'];
            }
            $net ??= round($gross / (1 + self::VAT / 100), 2);
            $paidAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAt) ? $paidAt : date('Y-m-d');
            $agentId = null;
            $percent = null;
            $comm = null;
            $g = !empty($acct['agent_id']) ? self::find($db, (int)$acct['agent_id']) : null;
            if ($g !== null && ($acct['agent_since'] === '' || $paidAt >= $acct['agent_since'])) {
                $agentId = (int)$g['id'];
                if ((int)$g['active'] === 1) {
                    $percent = (float)$g['percent'];
                    $comm = self::commission($net, $percent);
                } else {
                    // agente disattivato: il cliente resta suo, ma questo pagamento non matura provvigione
                    $percent = 0.0;
                    $comm = 0.0;
                    $note = trim($note . ' · agente disattivato, nessuna provvigione', ' ·');
                }
            }
            $db->exec(
                'INSERT INTO payments (account_id, business, source, ref, ref2, paid_at, gross, net, status, agent_id, percent, commission, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$accountId, (string)$acct['business_name'], $source, mb_substr($ref, 0, 120), mb_substr($ref2, 0, 120), $paidAt, round($gross, 2), round($net, 2), 'paid', $agentId, $percent, $comm, mb_substr($note, 0, 255), date('Y-m-d H:i:s')]
            );
            return $db->lastId();
        } finally {
            if ($locked) {
                $db->unlock('payment');
            }
        }
    }

    /**
     * Rimborso (anche parziale): $refundedGross è il totale rimborsato fino a ora, IVA inclusa (null = tutto).
     * La provvigione si ricalcola sulla parte rimasta; se era già liquidata la differenza diventa uno storno.
     */
    public static function refund(Db $db, int $paymentId, ?float $refundedGross = null): bool
    {
        $p = $db->row("SELECT * FROM payments WHERE id = ? AND source <> 'storno'", [$paymentId]);
        if ($p === null) {
            return false;
        }
        $gross = (float)$p['gross'];
        $ref = min($gross, max(0.0, $refundedGross ?? $gross));
        $full = $ref >= $gross - 0.005;
        $db->exec('UPDATE payments SET refunded = ?, status = ? WHERE id = ?', [round($ref, 2), $full ? 'refunded' : 'paid', $paymentId]);
        if ($p['agent_id'] === null || $p['percent'] === null) {
            return true;
        }
        $left = $gross > 0 ? (float)$p['net'] * (1 - $ref / $gross) : 0.0;
        $target = $full ? 0.0 : self::commission($left, (float)$p['percent']);
        if ($p['commission_paid_at'] === '') {
            $db->exec('UPDATE payments SET commission = ? WHERE id = ?', [$target, $paymentId]);
            return true;
        }
        $storni = (float)($db->row("SELECT COALESCE(SUM(commission), 0) AS s FROM payments WHERE source = 'storno' AND ref = ?", ['storno:' . $paymentId])['s'] ?? 0);
        $delta = round($target - ((float)$p['commission'] + $storni), 2);
        if (abs($delta) >= 0.01) {
            $db->exec(
                "INSERT INTO payments (account_id, business, source, ref, paid_at, gross, net, status, agent_id, percent, commission, note, created_at) VALUES (?, ?, 'storno', ?, ?, 0, 0, 'paid', ?, ?, ?, ?, ?)",
                [(int)$p['account_id'], (string)$p['business'], 'storno:' . $paymentId, date('Y-m-d'), (int)$p['agent_id'], (float)$p['percent'], $delta,
                    'Storno: rimborso del pagamento del ' . date('d/m/Y', (int)strtotime((string)$p['paid_at'])), date('Y-m-d H:i:s')]
            );
        }
        return true;
    }

    /**
     * Pagamenti registrati prima che il negozio avesse l'agente non contano; qui si collegano quelli rimasti
     * senza agente ma fatti dal giorno dell'assegnazione (per esempio se l'agente è stato assegnato dopo il webhook).
     */
    public static function refresh(Db $db): void
    {
        $rows = $db->all(
            "SELECT p.id, p.net, p.gross, p.refunded, g.id AS gid, g.percent FROM payments p JOIN accounts a ON a.id = p.account_id JOIN agents g ON g.id = a.agent_id
             WHERE g.active = 1 AND p.agent_id IS NULL AND p.source <> 'storno' AND p.status = 'paid' AND (a.agent_since = '' OR p.paid_at >= a.agent_since)"
        );
        foreach ($rows as $r) {
            $left = (float)$r['gross'] > 0 ? (float)$r['net'] * (1 - (float)$r['refunded'] / (float)$r['gross']) : (float)$r['net'];
            $db->exec('UPDATE payments SET agent_id = ?, percent = ?, commission = ? WHERE id = ? AND agent_id IS NULL', [(int)$r['gid'], (float)$r['percent'], self::commission($left, (float)$r['percent']), (int)$r['id']]);
        }
    }

    /** Totali di un agente (o di tutti con null). @return array{n:int,incassato:float,maturate:float,liquidate:float,da_liquidare:float,clienti:int} */
    public static function totals(Db $db, ?int $agentId = null): array
    {
        $w = $agentId ? 'agent_id = ?' : 'agent_id IS NOT NULL';
        $args = $agentId ? [$agentId] : [];
        $r = $db->row(
            "SELECT COUNT(CASE WHEN source <> 'storno' THEN 1 END) AS n,
                COALESCE(SUM(net * (1 - CASE WHEN gross > 0 THEN refunded / gross ELSE 0 END)), 0) AS incassato,
                COALESCE(SUM(commission), 0) AS maturate,
                COALESCE(SUM(CASE WHEN commission_paid_at <> '' THEN commission ELSE 0 END), 0) AS liquidate
             FROM payments WHERE $w",
            $args
        ) ?? [];
        $out = [
            'n' => (int)($r['n'] ?? 0),
            'incassato' => round((float)($r['incassato'] ?? 0), 2),
            'maturate' => round((float)($r['maturate'] ?? 0), 2),
            'liquidate' => round((float)($r['liquidate'] ?? 0), 2),
        ];
        $out['da_liquidare'] = round($out['maturate'] - $out['liquidate'], 2);
        $out['clienti'] = (int)($db->row('SELECT COUNT(*) AS c FROM accounts WHERE ' . ($agentId ? 'agent_id = ?' : 'agent_id IS NOT NULL'), $args)['c'] ?? 0);
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public static function payments(Db $db, int $agentId, int $limit = 300): array
    {
        return $db->all('SELECT * FROM payments WHERE agent_id = ? ORDER BY paid_at DESC, id DESC LIMIT ' . max(1, $limit), [$agentId]);
    }

    /**
     * Segna come pagate all'agente tutte le provvigioni da liquidare (storni compresi, che si scalano).
     * Se il totale da liquidare non è positivo non fa nulla: non si paga mai un importo negativo.
     * Restituisce quante righe ha segnato.
     */
    public static function settle(Db $db, int $agentId, string $date = ''): int
    {
        if (self::totals($db, $agentId)['da_liquidare'] <= 0) {
            return 0;
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
        return $db->exec("UPDATE payments SET commission_paid_at = ? WHERE agent_id = ? AND commission_paid_at = '' AND commission IS NOT NULL AND commission <> 0", [$date, $agentId]);
    }

    public static function unsettle(Db $db, int $agentId, int $paymentId): bool
    {
        return $db->exec("UPDATE payments SET commission_paid_at = '' WHERE id = ? AND agent_id = ?", [$paymentId, $agentId]) > 0;
    }

    // ── Stripe ───────────────────────────────────────────────────────

    /**
     * Registra gli incassi e i rimborsi dagli eventi Stripe (chiamato dal webhook dopo la verifica della firma).
     * Eventi usati: invoice.paid / invoice.payment_succeeded (primo pagamento e rinnovi), checkout.session.completed
     * (primo pagamento, nel caso arrivi prima della fattura) e charge.refunded.
     * @param array<string,mixed> $event
     */
    public static function handleStripe(Db $db, array $event): void
    {
        $type = (string)($event['type'] ?? '');
        $o = $event['data']['object'] ?? null;
        if (!is_array($o)) {
            return;
        }
        if ($type === 'invoice.paid' || $type === 'invoice.payment_succeeded') {
            $paid = (int)($o['amount_paid'] ?? 0);
            if ($paid <= 0) {
                return;
            }
            $acct = self::accountFromInvoice($db, $o);
            if ($acct === null) {
                error_log('[appuntamenti] pagamento Stripe senza negozio: ' . (string)($o['id'] ?? ''));
                return;
            }
            $total = (int)($o['total'] ?? $paid);
            $excl = isset($o['total_excluding_tax']) ? (int)$o['total_excluding_tax'] : null;
            $net = $excl !== null && $total > 0 && $excl < $total ? round($paid / 100 * $excl / $total, 2) : null;
            $ts = (int)($o['status_transitions']['paid_at'] ?? $o['created'] ?? time());
            $pi = $o['payment_intent'] ?? ($o['payments']['data'][0]['payment']['payment_intent'] ?? '');
            self::recordPayment($db, (int)$acct['id'], 'stripe', (string)($o['id'] ?? ''), $paid / 100, $net, date('Y-m-d', $ts),
                ($o['billing_reason'] ?? '') === 'subscription_cycle' ? 'Rinnovo' : 'Abbonamento', is_string($pi) ? $pi : '');
            return;
        }
        if ($type === 'checkout.session.completed') {
            $id = Billing::refAccountId($o);
            $amount = (int)($o['amount_total'] ?? 0);
            if ($id <= 0 || ($o['mode'] ?? '') !== 'subscription' || ($o['payment_status'] ?? '') !== 'paid' || $amount <= 0 || !is_string($o['invoice'] ?? null)) {
                return;
            }
            $tax = (int)($o['total_details']['amount_tax'] ?? 0);
            self::recordPayment($db, $id, 'stripe', (string)$o['invoice'], $amount / 100, $tax > 0 ? ($amount - $tax) / 100 : null, date('Y-m-d', (int)($o['created'] ?? time())), 'Abbonamento');
            return;
        }
        if ($type === 'charge.refunded') {
            $refs = array_values(array_filter([
                is_string($o['invoice'] ?? null) ? $o['invoice'] : '',
                is_string($o['payment_intent'] ?? null) ? $o['payment_intent'] : '',
                (string)($o['id'] ?? ''),
            ]));
            foreach ($refs as $r) {
                $p = $db->row("SELECT id FROM payments WHERE source <> 'storno' AND (ref = ? OR ref2 = ?)", [$r, $r]);
                if ($p !== null) {
                    self::refund($db, (int)$p['id'], (int)($o['amount_refunded'] ?? 0) / 100);
                    return;
                }
            }
        }
    }

    /** @param array<string,mixed> $o @return array<string,mixed>|null */
    private static function accountFromInvoice(Db $db, array $o): ?array
    {
        $sub = $o['subscription'] ?? ($o['parent']['subscription_details']['subscription'] ?? '');
        $meta = max(
            Billing::metaAccountId($o['subscription_details']['metadata'] ?? null),
            Billing::metaAccountId($o['parent']['subscription_details']['metadata'] ?? null),
            Billing::metaAccountId($o['lines']['data'][0]['metadata'] ?? null)
        );
        if (is_string($sub) && $sub !== '' && ($a = $db->row('SELECT id FROM accounts WHERE stripe_subscription_id = ?', [$sub])) !== null) {
            return $a;
        }
        if ($meta > 0 && ($a = $db->row('SELECT id FROM accounts WHERE id = ?', [$meta])) !== null) {
            return $a;
        }
        $cus = $o['customer'] ?? '';
        if (is_string($cus) && $cus !== '') {
            return $db->row('SELECT id FROM accounts WHERE stripe_customer_id = ? ORDER BY id LIMIT 1', [$cus]);
        }
        return null;
    }

    // ── Contatti da proporre ─────────────────────────────────────────

    public static function phone(string $t): string
    {
        $d = Notify::digits($t);
        return $d === '' ? '' : '+' . $d;
    }

    /** Righe incollate da Excel, rubrica o CSV: nome, attività, cellulare, email in qualsiasi ordine. @return array<int,array<string,string>> */
    public static function parseContacts(string $txt): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $txt) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_values(array_filter(array_map('trim', preg_split('/[;\t,|]+/', $line) ?: []), 'strlen'));
            $c = ['name' => '', 'business' => '', 'phone' => '', 'email' => ''];
            $texts = [];
            foreach ($parts as $p) {
                $p = trim($p, " \"'");
                if (filter_var($p, FILTER_VALIDATE_EMAIL)) {
                    $c['email'] = strtolower($p);
                } elseif (preg_match('/^\+?[\d\s\/.\-()]{8,}$/', $p)) {
                    $c['phone'] = self::phone($p);
                } elseif ($p !== '') {
                    $texts[] = $p;
                }
            }
            if ($c['email'] === '' && preg_match('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/', $line, $m)) {
                $c['email'] = strtolower($m[0]);
            }
            $c['name'] = mb_substr($texts[0] ?? '', 0, 120);
            $c['business'] = mb_substr($texts[1] ?? '', 0, 160);
            if ($c['phone'] !== '' || $c['email'] !== '') {
                $out[] = $c;
            }
        }
        return $out;
    }

    /** Aggiunge un contatto se non è già in elenco (stesso cellulare o stessa email). @param array<string,mixed> $c */
    public static function addContact(Db $db, int $agentId, array $c): bool
    {
        $email = strtolower(trim((string)($c['email'] ?? '')));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        $phone = self::phone((string)($c['phone'] ?? ''));
        if ($email === '' && $phone === '') {
            return false;
        }
        $dup = $db->row("SELECT id FROM agent_contacts WHERE agent_id = ? AND ((email <> '' AND email = ?) OR (phone <> '' AND phone = ?))", [$agentId, $email ?: '-', $phone ?: '-']);
        if ($dup !== null) {
            return false;
        }
        $db->exec(
            'INSERT INTO agent_contacts (agent_id, name, business, phone, email, notes, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$agentId, mb_substr(trim((string)($c['name'] ?? '')), 0, 120), mb_substr(trim((string)($c['business'] ?? '')), 0, 160), $phone, $email,
                mb_substr(trim((string)($c['notes'] ?? '')), 0, 500), bin2hex(random_bytes(16)), date('Y-m-d H:i:s')]
        );
        return true;
    }

    /** I contatti che si sono registrati con l'agente diventano "Cliente". */
    public static function markClients(Db $db, int $agentId): void
    {
        $em = [];
        $tel = [];
        foreach ($db->all('SELECT email, shop_email, shop_phone, shop_whatsapp FROM accounts WHERE agent_id = ?', [$agentId]) as $a) {
            foreach ([$a['email'], $a['shop_email']] as $e) {
                if ((string)$e !== '') {
                    $em[strtolower((string)$e)] = 1;
                }
            }
            foreach ([$a['shop_phone'], $a['shop_whatsapp']] as $t) {
                if (($d = Notify::digits((string)$t)) !== '') {
                    $tel[$d] = 1;
                }
            }
        }
        if ($em === [] && $tel === []) {
            return;
        }
        foreach ($db->all("SELECT id, email, phone FROM agent_contacts WHERE agent_id = ? AND status <> 'cliente'", [$agentId]) as $c) {
            if (isset($em[(string)$c['email']]) || isset($tel[Notify::digits((string)$c['phone'])])) {
                $db->exec("UPDATE agent_contacts SET status = 'cliente' WHERE id = ?", [(int)$c['id']]);
            }
        }
    }

    /** Testo della proposta con i segnaposto sostituiti. @param array<string,mixed> $c @param array<string,mixed> $g */
    public static function contactText(array $cfg, string $tpl, array $c, array $g): string
    {
        $name = trim((string)$c['name']) !== '' ? trim((string)$c['name']) : trim((string)$c['business']);
        if ($name === '') {
            $tpl = (string)preg_replace('/ ?\{nome\}/', '', $tpl);
        }
        return strtr($tpl, ['{nome}' => $name, '{attivita}' => trim((string)$c['business']) !== '' ? (string)$c['business'] : 'la tua attività',
            '{agente}' => (string)$g['name'], '{link}' => self::signupUrl($cfg, $g), '{codice}' => (string)$g['code']]);
    }

    /**
     * Invia la proposta via email ai contatti scelti (massimo 100). Salta disiscritti, già clienti e non interessati.
     * @param array<int,int> $ids
     * @return array{0:int,1:int} inviate, saltate
     */
    public static function emailContacts(Db $db, array $cfg, array $g, array $ids, string $subject, string $text): array
    {
        $sent = 0;
        $skipped = 0;
        $ids = array_slice(array_values(array_filter(array_map('intval', $ids))), 0, 100);
        if ($ids === []) {
            return [0, 0];
        }
        $rows = $db->all('SELECT * FROM agent_contacts WHERE agent_id = ? AND id IN (' . implode(',', $ids) . ')', [(int)$g['id']]);
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        foreach ($rows as $c) {
            if ($c['email'] === '' || (int)$c['unsubscribed'] === 1 || in_array($c['status'], ['cliente', 'non_interessato'], true)) {
                $skipped++;
                continue;
            }
            $body = self::contactText($cfg, $text, $c, $g);
            $link = self::signupUrl($cfg, $g);
            $unsub = Notify::baseUrl($cfg) . '/disiscrivi/' . $c['token'];
            $inner = '';
            foreach (preg_split('/\n{2,}/', trim($body)) ?: [] as $p) {
                $inner .= '<p style="margin:0 0 14px;line-height:1.5">' . str_replace($h($link), '<a href="' . $h($link) . '" style="color:#be185d">' . $h($link) . '</a>', nl2br($h($p))) . '</p>';
            }
            $inner .= '<p style="margin:22px 0"><a href="' . $h($link) . '" style="background:#be185d;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:600;display:inline-block">Prova gratis Appuntamenti4me</a></p>'
                . '<p style="margin:24px 0 0;font-size:12px;color:#888">Ricevi questa email perché ' . $h((string)$g['name']) . ' ti ha proposto Appuntamenti4me. '
                . '<a href="' . $h($unsub) . '" style="color:#888">Non voglio ricevere altre email</a></p>';
            $plain = $body . "\n\nPer non ricevere altre email: " . $unsub;
            if (Mailer::send($cfg, (string)$c['email'], self::contactText($cfg, $subject, $c, $g), $plain, Notify::wrap('', $inner), (string)$g['email'], (string)$g['name'] . ' · Appuntamenti4me')) {
                $sent++;
                $db->exec("UPDATE agent_contacts SET status = CASE WHEN status = 'da_contattare' THEN 'contattato' ELSE status END, contacted_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), (int)$c['id']]);
            } else {
                $skipped++;
            }
        }
        return [$sent, $skipped];
    }

    // ── Email agli agenti ────────────────────────────────────────────

    /** Spiegazione della collaborazione con il link all'area (dopo un giorno dalla richiesta, o dall'admin). @param array<string,mixed> $g */
    public static function sendInfo(array $cfg, array $g): bool
    {
        if ((string)$g['email'] === '') {
            return false;
        }
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $h3 = 'font-size:17px;margin:24px 0 6px;color:#9d174d';
        $p = 'margin:0 0 12px;line-height:1.55';
        $pct = self::pct((float)$g['percent']);
        $reg = self::signupUrl($cfg, $g);
        $area = self::areaUrl($cfg, $g);
        $base = Notify::baseUrl($cfg);
        $wa = Site::whatsappUrl('Ciao, sono ' . $g['name'] . ', agente Appuntamenti4me: ho una domanda');
        $inner = '<p style="' . $p . '">Ciao ' . $h((string)$g['name']) . ',</p>'
            . '<p style="' . $p . '">grazie per l\'interesse verso Appuntamenti4me. Come promesso, ecco come funziona la collaborazione.</p>'
            . '<h3 style="' . $h3 . '">1. Tu proponi, noi facciamo il resto</h3>'
            . '<p style="' . $p . '">Presenti Appuntamenti4me a parrucchieri, barbieri, centri estetici, unghie, officine e a chi lavora su appuntamento, e li inviti a provarlo gratis. Attivazione, assistenza, pagamenti e fatture li gestiamo noi: non devi vendere né incassare nulla.</p>'
            . '<h3 style="' . $h3 . '">2. Il tuo codice agente</h3>'
            . '<p style="' . $p . '">Il tuo codice è <b style="font-size:18px;letter-spacing:.05em">' . $h((string)$g['code']) . '</b>. I tuoi clienti lo inseriscono quando si registrano oppure dopo, nella pagina Abbonamento. Da quel momento sono collegati a te.</p>'
            . '<p style="' . $p . '">Ancora più semplice: manda il tuo link personale, che ha il codice già inserito:<br><a href="' . $h($reg) . '" style="color:#be185d">' . $h($reg) . '</a></p>'
            . '<h3 style="' . $h3 . '">3. Quanto guadagni</h3>'
            . '<p style="' . $p . '">Su ogni pagamento dei tuoi clienti guadagni il <b>' . $h($pct) . '</b> dell\'importo IVA esclusa: sul primo abbonamento e su tutti i rinnovi, finché il cliente resta collegato a te. Se un pagamento viene rimborsato, la provvigione si annulla.</p>'
            . '<h3 style="' . $h3 . '">4. La tua area dedicata</h3>'
            . '<p style="' . $p . '">Nella tua area vedi in ogni momento i tuoi clienti con lo stato del contratto, quanto hanno pagato, le provvigioni maturate, quelle già liquidate e quanto ti resta <b>da riscuotere</b>. Puoi anche caricare i contatti delle attività e mandare la proposta via email o WhatsApp con il tuo link già inserito.</p>'
            . '<p style="margin:22px 0"><a href="' . $h($area) . '" style="background:#be185d;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:600;display:inline-block">Apri la mia area agente</a></p>'
            . '<p style="' . $p . 'color:#78716c;font-size:14px">Il link è personale: conservalo e non condividerlo.</p>'
            . '<h3 style="' . $h3 . '">5. Prima di proporlo, guardalo</h3>'
            . '<p style="' . $p . '">C\'è un esempio funzionante da mostrare ai clienti, con agenda, clienti e pagina di prenotazione già compilati: <a href="' . $h($base) . '/esempio" style="color:#be185d">apri l\'esempio</a>.</p>'
            . '<p style="' . $p . '">Nessun vincolo e nessun minimo: guadagni quando i tuoi clienti si abbonano. Per qualsiasi domanda rispondi a questa email' . ($wa !== '' ? ' o scrivici su <a href="' . $h($wa) . '" style="color:#be185d">WhatsApp</a>' : '') . '.</p>'
            . '<p style="' . $p . '">A presto,<br>il team di Appuntamenti4me</p>';
        $plain = "Ciao {$g['name']},\n\nil tuo codice agente è {$g['code']}. Il tuo link di registrazione: $reg\n\n"
            . "Guadagni il $pct (IVA esclusa) su ogni pagamento dei tuoi clienti, primo abbonamento e rinnovi.\n\nLa tua area: $area\n\nIl team di Appuntamenti4me";
        return Mailer::send($cfg, (string)$g['email'], 'Come funziona la collaborazione con Appuntamenti4me', $plain, Notify::wrap('Benvenuto tra gli agenti', $inner), Pages::contactEmail($cfg));
    }

    /** Email breve con il link dell'area (dal pannello admin). @param array<string,mixed> $g */
    public static function sendAreaLink(array $cfg, array $g): bool
    {
        if ((string)$g['email'] === '') {
            return false;
        }
        $text = 'Ciao ' . $g['name'] . ",\n\ndal pulsante qui sotto vedi i tuoi clienti di Appuntamenti4me, gli incassi e le provvigioni (" . self::pct((float)$g['percent']) . " sull'imponibile, IVA esclusa)."
            . "\n\nIl tuo codice agente: " . $g['code'] . "\nIl tuo link per far registrare nuovi clienti: " . self::signupUrl($cfg, $g)
            . "\n\nConserva questa email: il link è personale, non inoltrarlo.";
        return Notify::send($cfg, (string)$g['email'], 'La tua area agente Appuntamenti4me', $text, 'Apri la mia area agente', self::areaUrl($cfg, $g), Pages::contactEmail($cfg));
    }

    /** Cron: spiegazione agli agenti arrivati dal sito da almeno un giorno. Restituisce quante email sono partite. */
    public static function sendPendingInfo(Db $db, array $cfg, ?int $now = null): int
    {
        $limit = date('Y-m-d H:i:s', ($now ?? time()) - self::INFO_DELAY_HOURS * 3600);
        $n = 0;
        foreach ($db->all("SELECT * FROM agents WHERE origin = 'sito' AND active = 1 AND info_sent_at = '' AND email <> '' AND created_at <= ? ORDER BY id LIMIT 50", [$limit]) as $g) {
            if (self::sendInfo($cfg, $g)) {
                $db->exec('UPDATE agents SET info_sent_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int)$g['id']]);
                $n++;
            }
        }
        return $n;
    }
}
