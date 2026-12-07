<?php
declare(strict_types=1);

namespace App;

/**
 * Abbonamento con Stripe (Checkout + Customer Portal + webhook), senza librerie esterne.
 * Le chiavi stanno in server/config.php, sezione "stripe".
 */
final class Billing
{
    /** @param array<string,mixed> $cfg */
    public static function enabled(array $cfg): bool
    {
        $s = $cfg['stripe'] ?? [];
        return !empty($s['secret_key']) && !empty($s['webhook_secret']);
    }

    /**
     * @param array<string,mixed> $cfg
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private static function stripe(array $cfg, string $method, string $path, array $fields = []): array
    {
        $ch = curl_init('https://api.stripe.com/v1/' . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => (string)($cfg['stripe']['secret_key'] ?? '') . ':',
            CURLOPT_POSTFIELDS => $method === 'GET' ? null : http_build_query($fields),
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || $status >= 400) {
            $msg = is_array($data) ? (string)($data['error']['message'] ?? 'errore') : 'nessuna risposta';
            throw new \RuntimeException("Stripe: $msg (HTTP $status)");
        }
        return $data;
    }

    /**
     * Prova le chiavi: chiede a Stripe i dati dell'account. Restituisce [ok, messaggio].
     * @param array<string,mixed> $cfg
     * @return array{0:bool,1:string}
     */
    public static function testConnection(array $cfg): array
    {
        if (empty($cfg['stripe']['secret_key'])) {
            return [false, 'Chiave segreta non impostata.'];
        }
        try {
            $a = self::stripe($cfg, 'GET', 'account');
        } catch (\Throwable $e) {
            return [false, $e->getMessage()];
        }
        $name = (string)($a['settings']['dashboard']['display_name'] ?? $a['business_profile']['name'] ?? $a['id'] ?? '');
        $mode = str_starts_with((string)$cfg['stripe']['secret_key'], 'sk_test_') || str_starts_with((string)$cfg['stripe']['secret_key'], 'rk_test_') ? 'modalità di PROVA' : 'modalità REALE';
        return [true, 'Collegato a Stripe' . ($name !== '' ? ' (' . $name . ')' : '') . ' in ' . $mode . '.'];
    }

    /** Pagina di pagamento ospitata da Stripe: restituisce l'indirizzo a cui mandare il cliente. */
    public static function checkoutUrl(array $cfg, array $acct, string $plan, string $baseUrl): string
    {
        return self::checkoutUrlForPrice($cfg, $acct, (string)($cfg['stripe'][$plan === 'annuale' ? 'price_yearly' : 'price_monthly'] ?? ''), $baseUrl);
    }

    /** Come checkoutUrl, per un codice prezzo Stripe preciso (quello del piano scelto). */
    public static function checkoutUrlForPrice(array $cfg, array $acct, string $price, string $baseUrl): string
    {
        if ($price === '') {
            throw new \RuntimeException('Piano non configurato');
        }
        $fields = [
            'mode' => 'subscription',
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'client_reference_id' => self::REF . $acct['id'],
            'metadata' => ['app' => self::APP, 'account_id' => (string)$acct['id']],
            'success_url' => $baseUrl . '/abbonamento?esito=ok',
            'cancel_url' => $baseUrl . '/abbonamento?esito=annullato',
            'allow_promotion_codes' => 'true',
            'subscription_data' => ['metadata' => ['app' => self::APP, 'account_id' => (string)$acct['id']]],
        ];
        if (!empty($acct['stripe_customer_id'])) {
            $fields['customer'] = (string)$acct['stripe_customer_id'];
        } else {
            $fields['customer_email'] = (string)$acct['email'];
        }
        return (string)self::stripe($cfg, 'POST', 'checkout/sessions', $fields)['url'];
    }

    /** Pagina Stripe dove il cliente cambia carta, scarica fatture o disdice. */
    public static function portalUrl(array $cfg, array $acct, string $baseUrl): string
    {
        return (string)self::stripe($cfg, 'POST', 'billing_portal/sessions', [
            'customer' => (string)$acct['stripe_customer_id'],
            'return_url' => $baseUrl . '/abbonamento',
        ])['url'];
    }

    /** Controlla la firma inviata da Stripe (tolleranza 5 minuti). */
    public static function verifySignature(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $t = (int)$v;
            } elseif ($k === 'v1') {
                $sigs[] = $v;
            }
        }
        if ($t === null || !$sigs || abs(($now ?? time()) - $t) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
        foreach ($sigs as $s) {
            if (hash_equals($expected, $s)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sullo stesso conto Stripe ci sono altri siti: i loro eventi arrivano anche qui.
     * Un pagamento è nostro solo se porta il nostro riferimento (a4m-ID) o i nostri metadati (app = appuntamenti4me).
     */
    public const APP = 'appuntamenti4me';
    public const REF = 'a4m-';

    /** Negozio indicato dal riferimento della sessione di pagamento, 0 se non è nostra. @param array<string,mixed> $obj */
    public static function refAccountId(array $obj): int
    {
        return preg_match('/^a4m-(\d+)$/', (string)($obj['client_reference_id'] ?? ''), $m) ? (int)$m[1] : 0;
    }

    /** Negozio indicato dai metadati, 0 se non sono nostri. @param mixed $meta */
    public static function metaAccountId($meta): int
    {
        return is_array($meta) && ($meta['app'] ?? '') === self::APP ? (int)($meta['account_id'] ?? 0) : 0;
    }

    /**
     * Applica un evento Stripe già verificato allo stato del negozio.
     *
     * Registra anche l'incasso (e la provvigione dell'agente) o il rimborso: vedi Agents::handleStripe.
     *
     * @param array<string,mixed> $event
     */
    public static function handleEvent(Db $db, array $event): void
    {
        self::applyPlan($db, $event);
        Agents::handleStripe($db, $event);
    }

    /** @param array<string,mixed> $event */
    private static function applyPlan(Db $db, array $event): void
    {
        $type = (string)($event['type'] ?? '');
        $obj = $event['data']['object'] ?? [];
        if (!is_array($obj)) {
            return;
        }
        if ($type === 'checkout.session.completed') {
            $id = self::refAccountId($obj);
            if ($id > 0 && ($obj['mode'] ?? '') === 'subscription') {
                $db->exec(
                    "UPDATE accounts SET plan_status = 'active', stripe_customer_id = ?, stripe_subscription_id = ? WHERE id = ?",
                    [(string)($obj['customer'] ?? ''), (string)($obj['subscription'] ?? ''), $id]
                );
            }
            return;
        }
        if ($type === 'customer.subscription.updated' || $type === 'customer.subscription.deleted' || $type === 'customer.subscription.created') {
            $status = (string)($obj['status'] ?? '');
            $live = $type !== 'customer.subscription.deleted' && in_array($status, ['active', 'trialing'], true);
            $dead = $type === 'customer.subscription.deleted' || in_array($status, ['canceled', 'unpaid', 'incomplete_expired'], true);
            if (!$live && !$dead) {
                return; // past_due, incomplete, paused: Stripe sta riprovando, vale la scadenza già pagata (+3 giorni di tolleranza)
            }
            $acct = $db->row('SELECT id FROM accounts WHERE stripe_subscription_id = ?', [(string)($obj['id'] ?? '')]);
            if ($acct === null && $live && ($mid = self::metaAccountId($obj['metadata'] ?? null)) > 0) {
                $acct = $db->row('SELECT id FROM accounts WHERE id = ?', [$mid]);
            }
            if ($acct === null) {
                return;
            }
            $end = (int)($obj['current_period_end'] ?? ($obj['items']['data'][0]['current_period_end'] ?? 0));
            $db->exec(
                'UPDATE accounts SET plan_status = ?, paid_until = ?, stripe_customer_id = ?, stripe_subscription_id = ? WHERE id = ?',
                [
                    $live ? 'active' : 'expired',
                    $live && $end > 0 ? date('Y-m-d H:i:s', $end) : '',
                    (string)($obj['customer'] ?? ''),
                    (string)($obj['id'] ?? ''),
                    (int)$acct['id'],
                ]
            );
        }
    }
}
