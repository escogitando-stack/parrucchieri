<?php
declare(strict_types=1);

namespace App;

/**
 * Pagine degli agenti: pagina pubblica /agenti, area personale /area-agente/{token},
 * gestione da /admin/agenti, disiscrizione dei contatti e riquadro del codice nella pagina Abbonamento.
 */
final class AgentPages
{
    private static function h(?string $s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    private static function d(string $s, string $f = 'd/m/Y'): string
    {
        return $s === '' ? '' : date($f, (int)strtotime($s));
    }

    /** Messaggio da mostrare dopo il redirect (una volta sola). */
    public static function flash(string $msg, bool $ok = true): void
    {
        Auth::start();
        $_SESSION['ag_flash'] = [$ok, $msg];
    }

    /** @return array{0:bool,1:string} messaggio in attesa (vuoto se non c'è) */
    public static function takeFlash(): array
    {
        Auth::start();
        $f = $_SESSION['ag_flash'] ?? null;
        unset($_SESSION['ag_flash']);
        return is_array($f) ? [(bool)$f[0], (string)$f[1]] : [true, ''];
    }

    private static function flashHtml(): string
    {
        [$ok, $msg] = self::takeFlash();
        return $msg !== '' ? '<p class="' . ($ok ? 'ok' : 'err') . '">' . self::h($msg) . '</p>' : '';
    }

    private static function css(): string
    {
        return '<style>.ag h1{font-size:clamp(24px,4vw,32px);margin:10px 0 4px;letter-spacing:-.01em}.ag h2{text-align:left;font-size:21px;margin:0 0 8px}.ag .sub{text-align:left}'
            . '.ag .card{margin:0 0 16px}.ag .card>p{margin:0 0 10px}.ag .stats{margin:14px 0 18px}.ag .stat.hl{border-color:#be185d;background:#fdf2f8}.ag .stat.hl b{color:#9d174d}'
            . '.copy{display:flex;gap:8px;margin:6px 0 12px}.copy input{flex:1;min-width:0;height:42px;font-size:14px}.copy .mini{white-space:nowrap}'
            . '.row-btns{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 0}.row-btns form{margin:0}.row-btns .btn{padding:10px 16px;font-size:15px}'
            . '.agcode{display:inline-block;font-size:24px;letter-spacing:.06em;background:#fce7f3;color:#9d174d;border-radius:10px;padding:2px 12px;font-weight:700}'
            . '.ag table td small{display:block;color:#78716c;font-size:12px}.ag .tbl{margin:8px 0 0}.ag .num{text-align:right;white-space:nowrap}'
            . '.ag details>summary{cursor:pointer;font-weight:600;color:#be185d;margin:4px 0}.ag textarea{width:100%;padding:10px;border:1px solid #d6d3d1;border-radius:10px;font:15px/1.5 system-ui,sans-serif}'
            . '.ctbar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0}.ctbar select{width:auto;height:38px;font-size:14px}.ctbar label{margin:0}'
            . '.waq{border:1px solid #86efac;background:#f0fdf4;border-radius:12px;padding:14px;margin:0 0 14px}.waq .r{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 0;border-top:1px solid #dcfce7}.waq .r.done{opacity:.5}'
            . '.qrbox{background:#fff;border:1px solid #e7e5e4;border-radius:12px;padding:12px;width:220px;margin-top:10px}.qrbox svg{width:100%;height:auto;display:block}'
            . '.lnk{display:flex;flex-wrap:wrap;gap:6px 14px;margin:0 0 14px;font-size:14px}.lnk a{font-weight:600;text-decoration:none}'
            . '.hint{font-size:13px;color:#78716c;margin:4px 0 0}.hint.okc{color:#15803d}.hint.noc{color:#b91c1c}'
            . '@media(max-width:600px){.copy{flex-direction:column}.ag .card{padding:16px}.ag th,.ag td{padding:8px}}</style>';
    }

    private static function copyJs(): string
    {
        return '<script>document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("[data-copy]");if(!b)return;e.preventDefault();var v=b.getAttribute("data-copy");'
            . 'var done=function(){var t=b.textContent;b.textContent="Copiato ✓";setTimeout(function(){b.textContent=t},1600)};'
            . 'if(navigator.clipboard){navigator.clipboard.writeText(v).then(done,function(){prompt("Copia il link:",v)})}else{prompt("Copia il link:",v)}});</script>';
    }

    /** Script che verifica al volo un codice agente scritto dal cliente (registrazione e abbonamento). */
    public static function codeCheckJs(): string
    {
        return '<script>(function(){var i=document.querySelector("[data-agcheck]"),m=document.querySelector("[data-agmsg]");if(!i||!m)return;var base=m.textContent,cls=m.className,t;'
            . 'function ck(){var v=i.value.trim();if(v===""){m.textContent=base;m.className=cls;i.setCustomValidity("");return}'
            . 'fetch("/codice-agente?c="+encodeURIComponent(v)).then(function(r){return r.json()}).then(function(j){if(i.value.trim()!==v)return;'
            . 'if(j.ok){m.textContent="Codice agente valido ✓";m.className=cls+" okc";i.setCustomValidity("")}else{m.textContent="Questo codice agente non esiste: controlla di averlo scritto giusto o lascia il campo vuoto.";m.className=cls+" noc";i.setCustomValidity("Codice agente non valido")}}).catch(function(){})}'
            . 'i.addEventListener("input",function(){clearTimeout(t);t=setTimeout(ck,350)});if(i.value)ck()})();</script>';
    }

    // ── Pagina pubblica /agenti ──────────────────────────────────────

    /** @return array<int,array{0:string,1:string}> */
    public static function faq(float $pct): array
    {
        $p = Agents::pct($pct);
        return [
            ['Chi può diventare agente di Appuntamenti4me?', 'Agenti di commercio, consulenti, commercialisti, fornitori di prodotti per parrucchieri ed estetiste, web agency e chiunque conosca attività che lavorano su appuntamento.'],
            ['Quanto guadagno?', "Il $p dell'importo IVA esclusa di ogni pagamento dei tuoi clienti: sul primo abbonamento e su tutti i rinnovi, finché il cliente resta collegato a te. Se un pagamento viene rimborsato, la provvigione si annulla."],
            ['Devo vendere o incassare qualcosa?', 'No. Tu proponi Appuntamenti4me e dai il tuo codice o il tuo link: il cliente prova gratis, si abbona e paga direttamente a noi. Assistenza e fatture le gestiamo noi.'],
            ['E se un cliente si è registrato senza il mio codice?', 'Può inserirlo anche dopo, nella pagina Abbonamento del suo account. Da quel giorno i suoi pagamenti ti danno la provvigione.'],
            ['Dove vedo i miei guadagni?', 'Nella tua area personale: clienti con lo stato del contratto, incassi, provvigioni maturate, già liquidate e da riscuotere, aggiornati in tempo reale.'],
        ];
    }

    /**
     * @param array<string,string> $old valori del modulo dopo un errore
     */
    public static function publicPage(array $cfg, float $pct, string $csrf, bool $sent = false, ?string $error = null, array $old = []): string
    {
        $p = self::h(Agents::pct($pct));
        $o = static fn(string $k): string => self::h($old[$k] ?? '');
        $steps = [
            ['Chiedi di diventare agente', 'Compila il modulo e scegli il tuo codice agente, facile da ricordare (per esempio il tuo cognome o il nome della tua azienda).'],
            ['Proponi l\'agenda ai negozi', 'Parrucchieri, barbieri, estetiste, centri unghie, officine: chi si registra con il tuo link o inserisce il tuo codice diventa tuo cliente.'],
            ["Guadagni il $p su ogni pagamento", 'Sul primo abbonamento e su ogni rinnovo, IVA esclusa. Nella tua area vedi in tempo reale quanto hai maturato e quanto ti resta da riscuotere.'],
        ];
        $why = [
            ['euro', 'Un guadagno che si rinnova', "Non una provvigione una tantum: il $p vale anche su tutti i rinnovi dei tuoi clienti."],
            ['sparkles', 'Facile da proporre', 'Prova gratuita senza carta di credito e un esempio funzionante da mostrare dal telefono.'],
            ['chart', 'La tua area personale', 'Clienti, stato dei contratti, incassi, provvigioni maturate, liquidate e da riscuotere.'],
            ['chat', 'Proposte in un tocco', 'Carichi i contatti e invii la proposta via email o WhatsApp con il tuo link già inserito.'],
            ['shield', 'Nessun vincolo', 'Nessun minimo di contratti e nessun costo. Pagamenti, fatture e assistenza li gestiamo noi.'],
            ['users', 'Per chi lavora su appuntamento', 'Agenda con più collaboratori, prenotazioni online, conferme e promemoria automatici.'],
        ];
        $stepsHtml = '';
        foreach ($steps as [$t, $d]) {
            $stepsHtml .= '<div class="card"><h3>' . self::h($t) . '</h3><p>' . $d . '</p></div>';
        }
        $whyHtml = '';
        foreach ($why as [$ic, $t, $d]) {
            $whyHtml .= '<div class="card"><span class="ico">' . Pages::icon($ic) . '</span><h3>' . self::h($t) . '</h3><p>' . self::h($d) . '</p></div>';
        }
        $faq = self::faq($pct);
        $faqHtml = '';
        foreach ($faq as $i => [$q, $a]) {
            $faqHtml .= '<details' . ($i === 0 ? ' open' : '') . '><summary>' . self::h($q) . '</summary><p>' . self::h($a) . '</p></details>';
        }
        if ($sent) {
            $form = '<div class="box" style="background:#fff;border:1px solid #e7e5e4;border-radius:14px;padding:26px"><h3 style="margin:0 0 8px;font-size:20px">Richiesta ricevuta, grazie!</h3>'
                . '<p style="margin:0;color:#57534e">Ti abbiamo mandato una conferma via email. Entro domani ricevi tutte le informazioni sulla collaborazione e il link alla tua area personale.</p></div>';
        } else {
            $err = $error !== null ? '<p class="err">' . self::h($error) . '</p>' : '';
            $form = '<form class="box" method="post" action="/agenti#modulo" style="margin:0">'
                . '<h3 style="margin:0 0 6px;font-size:20px">Diventa agente</h3><p class="sub" style="margin:0 0 6px;font-size:14px">Nessun impegno: ti mandiamo tutte le informazioni per email.</p>' . $err
                . '<input type="hidden" name="csrf" value="' . self::h($csrf) . '">'
                . '<label for="ag-nome">Nome e cognome</label><input id="ag-nome" name="name" value="' . $o('name') . '" required maxlength="120" autocomplete="name">'
                . '<label for="ag-az">Azienda <span class="muted">(facoltativo)</span></label><input id="ag-az" name="company" value="' . $o('company') . '" maxlength="160" autocomplete="organization">'
                . '<label for="ag-email">Email</label><input id="ag-email" type="email" name="email" value="' . $o('email') . '" required autocomplete="email">'
                . '<label for="ag-tel">Cellulare</label><input id="ag-tel" type="tel" name="phone" value="' . $o('phone') . '" required maxlength="40" autocomplete="tel">'
                . '<label for="ag-citta">Zona in cui lavori <span class="muted">(facoltativo)</span></label><input id="ag-citta" name="city" value="' . $o('city') . '" maxlength="120" placeholder="Es. Livorno e provincia" autocomplete="address-level2">'
                . '<label for="ag-cod">Scegli il tuo codice agente</label><input id="ag-cod" name="code" value="' . $o('code') . '" required minlength="4" maxlength="30" placeholder="Es. ROSSI" autocapitalize="characters" autocomplete="off" spellcheck="false" data-codcheck>'
                . '<p class="hint" data-codmsg>I tuoi clienti lo inseriscono quando si registrano. Da 4 a 20 lettere o numeri.</p>'
                . '<label for="ag-msg">Messaggio <span class="muted">(facoltativo)</span></label><textarea id="ag-msg" name="notes" rows="3" maxlength="1000" style="width:100%;padding:10px;border:1px solid #d6d3d1;border-radius:10px;font:16px/1.5 system-ui,sans-serif" placeholder="Di cosa ti occupi, che attività conosci…">' . $o('notes') . '</textarea>'
                . '<div class="hp" aria-hidden="true"><label>Sito web <input name="website" tabindex="-1" autocomplete="off"></label></div>'
                . '<label class="check"><input type="checkbox" name="privacy" value="1" required' . (!empty($old['privacy']) ? ' checked' : '') . '> <span>Ho letto la <a href="/privacy-policy" target="_blank" rel="noopener">Privacy Policy</a> e voglio essere ricontattato.</span></label>'
                . '<button class="btn" type="submit">Invia la richiesta</button></form>';
        }
        $wa = Site::whatsappUrl('Ciao, vorrei informazioni per diventare agente di Appuntamenti4me');
        $body = '<section class="hero"><h1>Diventa agente di Appuntamenti4me e guadagna il ' . $p . ' su ogni abbonamento</h1>'
            . '<p>Proponi l\'agenda online a parrucchieri, estetiste e a chi lavora su appuntamento. Su ogni pagamento dei tuoi clienti, primo abbonamento e rinnovi, ricevi il ' . $p . ' (IVA esclusa).</p>'
            . '<div class="hero-cta"><a class="btn" href="#modulo">Voglio diventare agente</a><a class="btn alt" href="/esempio">Guarda l\'esempio da mostrare ai clienti</a></div></section>'
            . '<section class="blk"><h2>Come funziona</h2><div class="steps">' . $stepsHtml . '</div></section>'
            . '<section class="blk"><h2>Perché conviene</h2><div class="grid">' . $whyHtml . '</div></section>'
            . '<section class="blk" id="modulo" style="scroll-margin-top:16px"><h2>Chiedi di diventare agente</h2><p class="sub">Lasciaci i tuoi dati e scegli il codice: entro un giorno ti mandiamo come funziona la collaborazione e il link alla tua area.</p>'
            . '<div style="max-width:520px;margin:20px auto 0">' . $form . '</div>'
            . ($wa !== '' ? '<p class="note">Preferisci parlarne? <a href="' . self::h($wa) . '" target="_blank" rel="noopener">Scrivici su WhatsApp</a> o a <a href="mailto:' . self::h(Pages::contactEmail($cfg)) . '">' . self::h(Pages::contactEmail($cfg)) . '</a>.</p>' : '')
            . '</section>'
            . '<section class="blk"><h2>Domande frequenti</h2><div class="faq">' . $faqHtml . '</div></section>';
        $js = '<script>(function(){var i=document.querySelector("[data-codcheck]"),m=document.querySelector("[data-codmsg]");if(!i)return;var base=m.textContent,t;'
            . 'function ck(){var v=i.value.trim();if(v.length<4){m.textContent=base;m.className="hint";i.setCustomValidity("");return}'
            . 'fetch("/agenti?codice="+encodeURIComponent(v)).then(function(r){return r.json()}).then(function(j){if(i.value.trim()!==v)return;'
            . 'if(j.errore){m.textContent=j.errore;m.className="hint noc";i.setCustomValidity(j.errore)}else{m.textContent="Disponibile ✓ I tuoi clienti scriveranno "+j.codice;m.className="hint okc";i.setCustomValidity("")}}).catch(function(){})}'
            . 'i.addEventListener("input",function(){clearTimeout(t);t=setTimeout(ck,350)});if(i.value)ck();'
            . 'if(location.hash==="#modulo"){var f=document.getElementById("modulo");if(f)f.scrollIntoView()}})();</script>';
        $url = Notify::baseUrl($cfg) . '/agenti';
        $title = 'Diventa agente Appuntamenti4me: il ' . Agents::pct($pct) . ' su ogni abbonamento';
        $desc = 'Proponi Appuntamenti4me a parrucchieri, estetiste e attività su appuntamento: guadagni il ' . Agents::pct($pct) . ' su ogni pagamento dei tuoi clienti, anche sui rinnovi. Nessun vincolo.';
        $ld = [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebPage', '@id' => $url, 'url' => $url, 'name' => $title, 'description' => $desc, 'inLanguage' => 'it-IT',
                    'breadcrumb' => ['@type' => 'BreadcrumbList', 'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => Notify::baseUrl($cfg) . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Diventa agente', 'item' => $url],
                    ]]],
                ['@type' => 'FAQPage', 'mainEntity' => array_map(static fn(array $f): array => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)],
            ],
        ];
        $head = '<meta name="description" content="' . self::h($desc) . '">' . "\n" . Pages::shareMeta($cfg, $url, $title, $desc)
            . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n"
            . '<style>.hint{font-size:13px;color:#78716c;margin:4px 0 0}.hint.okc{color:#15803d}.hint.noc{color:#b91c1c}</style>';
        return Pages::layout($cfg, $title, $body . $js, false, false, null, $head);
    }

    // ── Area dell'agente ─────────────────────────────────────────────

    public static function invalidLink(array $cfg, string $title = 'Link non valido', string $text = 'Il link non è corretto o è stato disattivato. Chiedi a Appuntamenti4me un nuovo link per la tua area agente.'): string
    {
        return Pages::layout($cfg, $title, '<form class="box"><h1>' . self::h($title) . '</h1><p class="sub">' . self::h($text) . '</p><a class="btn" href="/">Vai alla home</a></form>', true, false, '', '<meta name="robots" content="noindex, nofollow">');
    }

    /**
     * Azioni dell'area agente (contatti). Restituisce dove tornare.
     * @param array<string,mixed> $g @param array<string,mixed> $post
     */
    public static function handleArea(Db $db, array $cfg, array $g, array $post): string
    {
        $id = (int)$g['id'];
        $self = '/area-agente/' . $g['token'];
        $a = (string)($post['a'] ?? '');
        if ($a === 'wa_fatto') {   // segnato dalla pagina mentre si aprono i WhatsApp
            if (Admin::checkCsrf((string)($post['csrf'] ?? ''))) {
                $db->exec("UPDATE agent_contacts SET status = CASE WHEN status = 'da_contattare' THEN 'contattato' ELSE status END, contacted_at = ? WHERE id = ? AND agent_id = ?", [date('Y-m-d H:i:s'), (int)($post['cid'] ?? 0), $id]);
            }
            http_response_code(204);
            exit;
        }
        if (!Admin::checkCsrf((string)($post['csrf'] ?? ''))) {
            self::flash('La pagina era aperta da troppo tempo: riprova adesso.', false);
            return $self . '#contatti';
        }
        $ids = array_values(array_filter(array_map('intval', (array)($post['ids'] ?? []))));
        $mine = static fn(): array => $ids ? $db->all('SELECT id FROM agent_contacts WHERE agent_id = ? AND id IN (' . implode(',', $ids) . ')', [$id]) : [];
        if ($a === 'aggiungi') {
            $ok = Agents::addContact($db, $id, $post);
            self::flash($ok ? 'Contatto aggiunto.' : 'Serve almeno un cellulare o un\'email valida, e il contatto non deve essere già in elenco.', $ok);
        } elseif ($a === 'importa') {
            $tot = 0;
            $new = 0;
            foreach (array_slice(Agents::parseContacts((string)($post['elenco'] ?? '')), 0, 1000) as $c) {
                $tot++;
                $new += Agents::addContact($db, $id, $c) ? 1 : 0;
            }
            self::flash($tot ? "Aggiunti $new contatti" . ($tot > $new ? ' (' . ($tot - $new) . ' erano già in elenco)' : '') . '.' : 'Non ho trovato cellulari o email nel testo incollato.', $tot > 0);
        } elseif ($a === 'stato' && isset(Agents::CONTACT_STATES[(string)($post['stato'] ?? '')])) {
            $n = 0;
            foreach ($mine() as $c) {
                $n += $db->exec('UPDATE agent_contacts SET status = ? WHERE id = ?', [(string)$post['stato'], (int)$c['id']]);
            }
            self::flash($n ? 'Stato aggiornato.' : 'Seleziona almeno un contatto.', $n > 0);
        } elseif ($a === 'elimina') {
            $n = 0;
            foreach ($mine() as $c) {
                $n += $db->exec('DELETE FROM agent_contacts WHERE id = ?', [(int)$c['id']]);
            }
            self::flash($n ? 'Contatti eliminati.' : 'Seleziona almeno un contatto.', $n > 0);
        } elseif ($a === 'email') {
            $subj = mb_substr(trim((string)($post['oggetto'] ?? '')), 0, 150) ?: Agents::EMAIL_SUBJECT;
            $text = mb_substr(trim(str_replace("\r\n", "\n", (string)($post['testo'] ?? ''))), 0, 4000) ?: Agents::EMAIL_TEXT;
            Auth::start();
            $_SESSION['ag_tpl'] = ['oggetto' => $subj, 'testo' => $text];
            if (empty($post['consenso'])) {
                self::flash('Conferma che questi contatti ti conoscono o hanno accettato di ricevere informazioni.', false);
            } elseif ($ids === []) {
                self::flash('Seleziona almeno un contatto.', false);
            } else {
                [$sent, $skip] = Agents::emailContacts($db, $cfg, $g, $ids, $subj, $text);
                self::flash("Email inviate: $sent" . ($skip ? " · non inviate: $skip (senza email, disiscritti, già clienti o non interessati)" : '') . '.', $sent > 0);
            }
        }
        return $self . '#contatti';
    }

    /** CSV dei contatti dell'agente. */
    public static function contactsCsv(Db $db, int $agentId): string
    {
        $o = fopen('php://temp', 'w+');
        fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, ['Nome', 'Attività', 'Cellulare', 'Email', 'Stato', 'Contattato il', 'Disiscritto', 'Note'], ';', '"', '\\');
        foreach ($db->all('SELECT * FROM agent_contacts WHERE agent_id = ? ORDER BY name', [$agentId]) as $c) {
            fputcsv($o, [$c['name'], $c['business'], $c['phone'], $c['email'], Agents::CONTACT_STATES[$c['status']][0] ?? $c['status'],
                self::d((string)$c['contacted_at'], 'd/m/Y H:i'), (int)$c['unsubscribed'] ? 'sì' : '', $c['notes']], ';', '"', '\\');
        }
        rewind($o);
        return (string)stream_get_contents($o);
    }

    /** @param array<string,mixed> $g @param array<string,mixed> $q */
    public static function area(Db $db, array $cfg, array $g, array $q): string
    {
        $id = (int)$g['id'];
        $self = '/area-agente/' . $g['token'];
        $csrf = Admin::csrfToken();
        Agents::refresh($db);
        Agents::markClients($db, $id);
        $T = Agents::totals($db, $id);
        $cl = Agents::clients($db, $id);
        $pg = Agents::payments($db, $id);
        $reg = Agents::signupUrl($cfg, $g);
        $pct = Agents::pct((float)$g['percent']);
        $first = explode(' ', trim((string)$g['name']))[0];
        $subs = count(array_filter($cl, static fn(array $c): bool => $c['plan']['state'] === 'active'));
        $trial = count(array_filter($cl, static fn(array $c): bool => $c['plan']['state'] === 'trial'));
        $wa = 'Ciao! Ti consiglio Appuntamenti4me, l\'agenda online dove i clienti prenotano da soli, con conferme e promemoria automatici. Puoi provarla gratis da qui: ' . $reg . ' (codice agente: ' . $g['code'] . ')';
        $qr = Qr::svg($reg, 220) ?? '';

        $html = self::css() . '<div class="ag"><h1>Ciao ' . self::h($first) . '</h1>'
            . '<p class="sub" style="margin:0">Area agente Appuntamenti4me · provvigione ' . self::h($pct) . ' sull\'imponibile (IVA esclusa) di ogni pagamento dei tuoi clienti</p>'
            . self::flashHtml()
            . '<div class="stats">'
            . '<div class="stat"><b>' . count($cl) . '</b><span>clienti (' . $subs . ' abbonati, ' . $trial . ' in prova)</span></div>'
            . '<div class="stat"><b>' . Agents::euro($T['incassato']) . '</b><span>incassato dai tuoi clienti (IVA esclusa)</span></div>'
            . '<div class="stat"><b>' . Agents::euro($T['maturate']) . '</b><span>provvigioni maturate</span></div>'
            . '<div class="stat"><b>' . Agents::euro($T['liquidate']) . '</b><span>già liquidate</span></div>'
            . '<div class="stat hl"><b>' . Agents::euro($T['da_liquidare']) . '</b><span>da riscuotere</span></div></div>'
            . ($T['da_liquidare'] < 0 ? '<p class="hint" style="margin:-6px 0 14px">Il saldo è negativo per uno storno da rimborso: verrà scalato dal prossimo pagamento delle tue provvigioni.</p>' : '')

            . '<div class="card"><h2>Il tuo codice agente: <span class="agcode">' . self::h((string)$g['code']) . '</span></h2>'
            . '<p>Dallo ai tuoi clienti: lo inseriscono quando si registrano o dopo, nella pagina Abbonamento. Oppure manda il tuo link, che ha il codice già inserito: chi si registra da qui diventa tuo cliente.</p>'
            . '<div class="copy"><input readonly value="' . self::h($reg) . '" aria-label="Il tuo link di registrazione"><button class="mini" type="button" data-copy="' . self::h($reg) . '">Copia il link</button></div>'
            . '<div class="row-btns"><a class="btn" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode($wa) . '">Invia su WhatsApp</a>'
            . '<a class="btn alt" href="mailto:?subject=' . rawurlencode('Appuntamenti4me: agenda e prenotazioni online') . '&body=' . rawurlencode($wa) . '">Invia per email</a>'
            . '<a class="btn alt" href="/esempio" target="_blank" rel="noopener">Esempio da mostrare</a></div>'
            . ($qr !== '' ? '<details style="margin-top:10px"><summary>Mostra il QR code da far inquadrare</summary><div class="qrbox">' . $qr . '</div></details>' : '')
            . '</div>';

        // contatti da proporre
        $fs = isset(Agents::CONTACT_STATES[(string)($q['cs'] ?? '')]) ? (string)$q['cs'] : '';
        $CT = $db->all('SELECT * FROM agent_contacts WHERE agent_id = ?' . ($fs !== '' ? ' AND status = ?' : '') . " ORDER BY (status = 'da_contattare') DESC, created_at DESC, id DESC", $fs !== '' ? [$id, $fs] : [$id]);
        $CTN = [];
        foreach ($db->all('SELECT status, COUNT(*) AS n FROM agent_contacts WHERE agent_id = ? GROUP BY status', [$id]) as $r) {
            $CTN[(string)$r['status']] = (int)$r['n'];
        }
        $waIds = array_values(array_filter(array_map('intval', explode(',', (string)($q['wa'] ?? '')))));
        $WAQ = $waIds ? $db->all("SELECT * FROM agent_contacts WHERE agent_id = ? AND phone <> '' AND id IN (" . implode(',', $waIds) . ') ORDER BY name', [$id]) : [];
        Auth::start();
        $tpl = is_array($_SESSION['ag_tpl'] ?? null) ? $_SESSION['ag_tpl'] : ['oggetto' => Agents::EMAIL_SUBJECT, 'testo' => Agents::EMAIL_TEXT];
        $hid = '<input type="hidden" name="csrf" value="' . self::h($csrf) . '">';

        $html .= '<div class="card" id="contatti"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center"><h2 style="margin:0">I tuoi contatti da proporre</h2>'
            . ($CTN ? '<a class="mini" style="text-decoration:none" href="' . self::h($self) . '?csv=1">Esporta CSV</a>' : '') . '</div>'
            . '<p class="hint" style="margin:6px 0 12px">Inserisci cellulari ed email delle attività a cui vuoi proporre Appuntamenti4me, poi scrivi a tutti insieme: ognuno riceve il tuo link, così chi si registra diventa tuo cliente. Quando un contatto si registra con te diventa "Cliente".</p>';
        if ($WAQ) {
            $html .= '<div class="waq"><b>Invio su WhatsApp: ' . count($WAQ) . ' contatti</b><p class="hint" style="margin:4px 0 8px">Tocca "Apri WhatsApp" per ognuno: il messaggio è già scritto, devi solo premere invio. Il contatto viene segnato come contattato.</p>';
            foreach ($WAQ as $c) {
                $html .= '<div class="r" data-cid="' . (int)$c['id'] . '"><span><b>' . self::h($c['name'] ?: $c['phone']) . '</b><small style="display:block;color:#78716c">' . self::h(trim($c['business'] . ' ' . $c['phone'])) . '</small></span>'
                    . '<a class="mini" style="text-decoration:none;background:#25d366;border-color:#25d366;color:#fff" target="_blank" rel="noopener" data-wa-send href="https://wa.me/' . self::h(Notify::digits((string)$c['phone'])) . '?text=' . rawurlencode(Agents::contactText($cfg, Agents::WA_TEXT, $c, $g)) . '">Apri WhatsApp</a></div>';
            }
            $html .= '<p style="margin:10px 0 0"><a class="mini" style="text-decoration:none" href="' . self::h($self) . '#contatti">Fatto</a></p></div>';
        }
        $html .= '<details' . ($CTN ? '' : ' open') . '><summary>+ Aggiungi un contatto</summary><form method="post" action="' . self::h($self) . '" class="grid2" style="margin:8px 0 12px">' . $hid . '<input type="hidden" name="a" value="aggiungi">'
            . '<label>Nome<input name="name" maxlength="120" placeholder="Mario Bianchi"></label><label>Attività<input name="business" maxlength="160" placeholder="Salone Bianchi"></label>'
            . '<label>Cellulare<input name="phone" type="tel" maxlength="40" placeholder="333 1234567"></label><label>Email<input name="email" type="email" placeholder="info@salonebianchi.it"></label>'
            . '<div><button class="btn" type="submit" style="padding:10px 18px">Aggiungi</button></div></form></details>'
            . '<details><summary>+ Incolla un elenco</summary><form method="post" action="' . self::h($self) . '" style="margin:8px 0 12px">' . $hid . '<input type="hidden" name="a" value="importa">'
            . '<textarea name="elenco" rows="6" placeholder="Una riga per contatto, copiata da Excel, dalla rubrica o da un CSV. Esempio:&#10;Mario Bianchi; Salone Bianchi; 333 1234567; mario@salonebianchi.it&#10;Barberia Da Gino, 3471112233"></textarea>'
            . '<p class="hint">Riconosco da solo cellulari ed email; il primo testo è il nome, il secondo l\'attività. I doppioni vengono saltati.</p>'
            . '<button class="btn" type="submit" style="padding:10px 18px;margin-top:8px">Aggiungi i contatti</button></form></details>';
        if ($CTN) {
            $chips = '<a class="chip' . ($fs === '' ? '" style="border-color:#be185d;color:#be185d' : '') . '" href="' . self::h($self) . '#contatti">Tutti (' . array_sum($CTN) . ')</a>';
            foreach (Agents::CONTACT_STATES as $k => [$l]) {
                if (!empty($CTN[$k])) {
                    $chips .= '<a class="chip' . ($fs === $k ? '" style="border-color:#be185d;color:#be185d' : '') . '" href="' . self::h($self) . '?cs=' . $k . '#contatti">' . self::h($l) . ' (' . $CTN[$k] . ')</a>';
                }
            }
            $opts = '<option value="">Cambia stato…</option>';
            foreach (Agents::CONTACT_STATES as $k => [$l]) {
                $opts .= '<option value="' . $k . '">' . self::h($l) . '</option>';
            }
            $rows = '';
            foreach ($CT as $c) {
                [$sl, $sc] = Agents::CONTACT_STATES[$c['status']] ?? [$c['status'], 'b-suspended'];
                $rows .= '<tr><td><input type="checkbox" name="ids[]" value="' . (int)$c['id'] . '" data-ct data-tel="' . ($c['phone'] !== '' ? 1 : 0) . '" aria-label="Seleziona ' . self::h($c['name'] ?: $c['phone']) . '"></td>'
                    . '<td><b>' . self::h($c['name'] ?: '—') . '</b><small>' . self::h($c['business']) . '</small></td>'
                    . '<td>' . ($c['phone'] !== '' ? '<a href="tel:' . self::h($c['phone']) . '">' . self::h($c['phone']) . '</a>' : '') . '</td>'
                    . '<td>' . self::h($c['email']) . ((int)$c['unsubscribed'] ? ' <span class="badge b-expired">Disiscritto</span>' : '') . '</td>'
                    . '<td><span class="badge ' . $sc . '">' . self::h($sl) . '</span>' . ($c['contacted_at'] !== '' ? '<small>' . self::d((string)$c['contacted_at']) . '</small>' : '') . '</td></tr>';
            }
            $html .= '<div class="chips" style="justify-content:flex-start;margin:14px 0 6px">' . $chips . '</div>'
                . '<form method="post" action="' . self::h($self) . '" id="ctForm">' . $hid
                . '<div class="ctbar"><label class="check"><input type="checkbox" data-ct-all> Seleziona tutti</label><span class="muted" data-ct-n>0 selezionati</span>'
                . '<button type="button" class="mini" data-ct-wa>WhatsApp</button><button type="button" class="mini" data-ct-mail>Email</button>'
                . '<select name="stato" aria-label="Nuovo stato">' . $opts . '</select><button class="mini" name="a" value="stato">Applica</button>'
                . '<button class="mini danger" name="a" value="elimina" data-confirm="Eliminare i contatti selezionati?">Elimina</button></div>'
                . '<div class="tbl"><table><thead><tr><th></th><th>Contatto</th><th>Cellulare</th><th>Email</th><th>Stato</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
                . '<div id="ctmail" hidden style="margin-top:14px;border:1px solid #e7e5e4;border-radius:12px;padding:14px;background:#faf8f7">'
                . '<h3 style="margin:0 0 6px">Email ai contatti selezionati</h3><p class="hint">Partono da Appuntamenti4me' . ((string)$g['email'] !== '' ? ' e le risposte arrivano a <b>' . self::h((string)$g['email']) . '</b>' : '') . '. Puoi usare {nome}, {attivita}, {link} (il tuo link di registrazione) e {codice}. Massimo 100 per volta; in fondo a ogni email c\'è il link per non riceverne altre.</p>'
                . '<label>Oggetto<input name="oggetto" value="' . self::h((string)$tpl['oggetto']) . '" maxlength="150"></label>'
                . '<label>Messaggio<textarea name="testo" rows="11">' . self::h((string)$tpl['testo']) . '</textarea></label>'
                . '<label class="check"><input type="checkbox" name="consenso" value="1"> <span>Confermo che questi contatti mi conoscono o hanno accettato di ricevere informazioni.</span></label>'
                . '<button class="btn" name="a" value="email" style="margin-top:10px">Invia le email</button></div></form>';
        }
        $html .= '</div>';

        // rinnovi da seguire
        $renew = array_values(array_filter($cl, static function (array $c): bool {
            if ($c['plan']['state'] === 'trial') {
                return $c['plan']['days_left'] <= 7;
            }
            if ($c['plan']['state'] === 'active') {
                return $c['plan']['ends_at'] !== '' && strtotime((string)$c['plan']['ends_at']) < time() + 15 * 86400;
            }
            return $c['plan']['state'] === 'expired';
        }));
        if ($renew) {
            $html .= '<div class="card"><h2>Da seguire</h2><p class="hint" style="margin:0 0 8px">Prove in scadenza, rinnovi vicini o abbonamenti scaduti: un contatto aiuta.</p><div class="tbl"><table><tbody>';
            foreach ($renew as $c) {
                [$st, $col] = Agents::clientState($c);
                $html .= '<tr><td><b>' . self::h((string)$c['business_name']) . '</b></td><td><span class="badge ' . $col . '">' . self::h($st) . '</span></td></tr>';
            }
            $html .= '</tbody></table></div></div>';
        }

        // clienti
        $html .= '<div class="card"><h2>I tuoi clienti</h2>';
        if (!$cl) {
            $html .= '<p class="hint">Ancora nessun cliente: condividi il tuo link qui sopra.</p>';
        } else {
            $html .= '<div class="tbl"><table><thead><tr><th>Cliente</th><th>Contratto</th><th class="num">Incassato</th><th class="num">Tua provvigione</th></tr></thead><tbody>';
            foreach ($cl as $c) {
                [$st, $col] = Agents::clientState($c);
                $html .= '<tr><td><b>' . self::h((string)$c['business_name']) . '</b><small>tuo cliente dal ' . self::d((string)($c['agent_since'] ?: $c['created_at'])) . '</small></td>'
                    . '<td><span class="badge ' . $col . '">' . self::h($st) . '</span></td><td class="num">' . Agents::euro($c['incassato']) . '</td><td class="num"><b>' . Agents::euro($c['provv']) . '</b></td></tr>';
            }
            $html .= '<tr><td colspan="2" style="text-align:right;font-weight:600">Totale</td><td class="num"><b>' . Agents::euro($T['incassato']) . '</b></td><td class="num"><b>' . Agents::euro($T['maturate']) . '</b></td></tr></tbody></table></div>';
        }
        $html .= '</div>';

        // pagamenti
        if ($pg) {
            $months = [];
            foreach ($pg as $p) {
                $k = substr((string)$p['paid_at'], 0, 7);
                $months[$k] ??= ['n' => 0, 'inc' => 0.0, 'pr' => 0.0];
                $months[$k]['n'] += $p['source'] === 'storno' ? 0 : 1;
                $months[$k]['inc'] += (float)$p['gross'] > 0 ? (float)$p['net'] * (1 - (float)$p['refunded'] / (float)$p['gross']) : 0;
                $months[$k]['pr'] += (float)$p['commission'];
            }
            $mn = ['', 'Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'];
            $html .= '<div class="card"><h2>Mese per mese</h2><div class="tbl"><table><thead><tr><th>Mese</th><th class="num">Pagamenti</th><th class="num">Incassato</th><th class="num">Provvigioni</th></tr></thead><tbody>';
            foreach (array_slice($months, 0, 12, true) as $k => $m) {
                $html .= '<tr><td>' . $mn[(int)substr($k, 5, 2)] . ' ' . substr($k, 0, 4) . '</td><td class="num">' . $m['n'] . '</td><td class="num">' . Agents::euro($m['inc']) . '</td><td class="num"><b>' . Agents::euro($m['pr']) . '</b></td></tr>';
            }
            $html .= '</tbody></table></div></div>';
            $html .= '<div class="card"><h2>Dettaglio provvigioni</h2><div class="tbl"><table><thead><tr><th>Data</th><th>Cliente</th><th class="num">Imponibile</th><th class="num">Provvigione</th><th>Stato</th></tr></thead><tbody>';
            foreach ($pg as $p) {
                $html .= '<tr><td>' . self::d((string)$p['paid_at']) . '</td><td>' . self::h((string)$p['business']) . '<small>' . self::h((string)$p['note']) . ($p['status'] === 'refunded' ? ' · rimborsato' : ((float)$p['refunded'] > 0 ? ' · rimborsato in parte' : '')) . '</small></td>'
                    . '<td class="num">' . ($p['source'] === 'storno' ? '—' : Agents::euro((float)$p['net'])) . '</td><td class="num"><b>' . Agents::euro((float)$p['commission']) . '</b></td>'
                    . '<td>' . ($p['commission_paid_at'] !== '' ? '<span class="badge b-active">Liquidata il ' . self::d((string)$p['commission_paid_at']) . '</span>' : ((float)$p['commission'] == 0.0 ? '<span class="badge b-suspended">Nessuna</span>' : ((float)$p['commission'] < 0 ? '<span class="badge b-expired">Da scalare</span><small>Storno da rimborso: verrà scalato dal prossimo pagamento</small>' : '<span class="badge b-trial">Da riscuotere</span>'))) . '</td></tr>';
            }
            $html .= '</tbody></table></div></div>';
        }
        $mail = Pages::contactEmail($cfg);
        $html .= '<p class="hint" style="margin:10px 0 30px">La provvigione è calcolata sull\'imponibile (IVA esclusa) di ogni pagamento dei tuoi clienti, dal giorno in cui sono collegati a te, sul primo abbonamento e sui rinnovi. I pagamenti rimborsati non danno provvigione. '
            . 'Il link di questa pagina è personale: non condividerlo. Per domande scrivi a <a href="mailto:' . self::h($mail) . '">' . self::h($mail) . '</a>.</p></div>';
        $js = '<script>(function(){var f=document.getElementById("ctForm");if(f){var bx=f.querySelectorAll("[data-ct]"),n=f.querySelector("[data-ct-n]");'
            . 'var sel=function(){return f.querySelectorAll("[data-ct]:checked")};var up=function(){var k=sel().length;n.textContent=k+(k===1?" selezionato":" selezionati")};'
            . 'f.querySelector("[data-ct-all]").addEventListener("change",function(){var v=this.checked;bx.forEach(function(b){b.checked=v});up()});bx.forEach(function(b){b.addEventListener("change",up)});'
            . 'f.querySelector("[data-ct-wa]").addEventListener("click",function(){var ids=[].map.call(sel(),function(b){return b.dataset.tel==="1"?b.value:null}).filter(Boolean);if(!ids.length){alert("Seleziona almeno un contatto con il cellulare.");return}location.href=' . json_encode($self) . '+"?wa="+ids.join(",")+"#contatti"});'
            . 'f.querySelector("[data-ct-mail]").addEventListener("click",function(){if(!sel().length){alert("Seleziona almeno un contatto.");return}var m=document.getElementById("ctmail");m.hidden=false;m.scrollIntoView({behavior:"smooth"})});'
            . 'f.addEventListener("submit",function(e){var b=e.submitter;if(!b)return;if(["stato","elimina","email"].indexOf(b.value)>-1&&!sel().length){e.preventDefault();alert("Seleziona almeno un contatto.");return}if(b.dataset.confirm&&!confirm(b.dataset.confirm))e.preventDefault()})}'
            . 'document.querySelectorAll("[data-wa-send]").forEach(function(a){a.addEventListener("click",function(){var r=a.closest("[data-cid]"),fd=new FormData();fd.append("a","wa_fatto");fd.append("cid",r.dataset.cid);fd.append("csrf",' . json_encode($csrf) . ');'
            . 'fetch(' . json_encode($self) . ',{method:"POST",body:fd,credentials:"same-origin"});r.classList.add("done");a.textContent="Inviato ✓"})})})();</script>';
        $brand = '<span class="brand" style="display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:18px">' . Site::logoSvg(28) . '<span>Appuntamenti4me</span></span>';
        return Pages::layout($cfg, 'Area agente · ' . (string)$g['name'], $html . self::copyJs() . $js, false, true, '', '<meta name="robots" content="noindex, nofollow">', $brand,
            '<p>© ' . date('Y') . ' Appuntamenti4me · ' . self::h(Site::ownerLine()) . '</p>');
    }

    public static function unsubscribed(array $cfg, bool $ok): string
    {
        $body = $ok
            ? '<form class="box"><h1>Fatto</h1><p class="sub">Non riceverai altre email di presentazione di Appuntamenti4me da questo agente.</p><a class="btn" href="/">Vai alla home</a></form>'
            : '<form class="box"><h1>Link non valido</h1><p class="sub">Il link non è corretto. Se vuoi essere tolto dagli invii scrivi a ' . self::h(Pages::contactEmail($cfg)) . '.</p></form>';
        return Pages::layout($cfg, 'Disiscrizione', $body, true, false, null, '<meta name="robots" content="noindex, nofollow">');
    }

    // ── Pagina Abbonamento del negozio ───────────────────────────────

    /** Riquadro "Codice agente" nella pagina Abbonamento. @param array<string,mixed> $acct */
    public static function billingBox(Db $db, array $acct, string $csrf, string $prefill = ''): string
    {
        $g = !empty($acct['agent_id']) ? Agents::find($db, (int)$acct['agent_id']) : null;
        $box = '<div class="box" id="agente" style="background:#fff;border:1px solid #e7e5e4;border-radius:14px;padding:22px;margin:0 0 20px">';
        if ($g !== null) {
            return $box . '<h3 style="margin:0 0 6px;font-size:17px">Il tuo agente</h3><p style="margin:0;color:#57534e;font-size:15px">Sei seguito da <b>' . self::h((string)$g['name']) . '</b> (codice ' . self::h((string)$g['code']) . '). Per qualsiasi domanda puoi rivolgerti a lui o a noi.</p></div>';
        }
        return $box . '<h3 style="margin:0 0 6px;font-size:17px">Hai un codice agente?</h3><p style="margin:0 0 4px;color:#57534e;font-size:14px">Se qualcuno ti ha consigliato Appuntamenti4me, inserisci il suo codice: resterà il tuo riferimento.</p>'
            . '<form method="post" action="/abbonamento/codice-agente" style="margin:0"><input type="hidden" name="csrf" value="' . self::h($csrf) . '">'
            . '<label for="agc">Codice agente</label><input id="agc" name="codice" value="' . self::h($prefill) . '" maxlength="30" autocapitalize="characters" autocomplete="off" spellcheck="false" required data-agcheck>'
            . '<p class="hint" data-agmsg style="font-size:13px;color:#78716c;margin:4px 0 0">Lo trovi nel messaggio che ti ha mandato l\'agente.</p>'
            . '<button class="btn alt" type="submit" style="width:100%;margin-top:12px">Collega il codice</button></form></div>'
            . '<style>.hint.okc{color:#15803d!important}.hint.noc{color:#b91c1c!important}</style>' . self::codeCheckJs();
    }

    // ── Pannello amministratore ──────────────────────────────────────

    private static function adminLayout(array $cfg, string $title, string $html): string
    {
        return Pages::layout($cfg, $title . ' · Amministrazione', self::css() . '<div class="ag">' . $html . '</div>' . self::copyJs()
            . '<script>document.addEventListener("submit",function(e){var f=e.target;if(f.dataset&&f.dataset.confirm&&!confirm(f.dataset.confirm))e.preventDefault()});</script>',
            false, true, '<a href="/admin">← Amministrazione</a><a href="/admin/agenti">Agenti</a><a href="/logout">Esci</a>', '<meta name="robots" content="noindex, nofollow">');
    }

    /**
     * Azioni dell'admin sugli agenti. Restituisce dove tornare.
     * @param array<string,mixed> $post
     */
    public static function handleAdmin(Db $db, array $cfg, array $post, string $adminEmail): string
    {
        if (!Admin::checkCsrf((string)($post['csrf'] ?? ''))) {
            self::flash('La pagina era aperta da troppo tempo: riprova adesso.', false);
            return '/admin/agenti';
        }
        $a = (string)($post['azione'] ?? '');
        $id = (int)($post['id'] ?? 0);
        $back = $id > 0 ? '/admin/agenti/' . $id : '/admin/agenti';
        $log = static fn(string $what, int $tid, string $name) => Admin::log($db, $adminEmail, $what, $tid, 'Agente: ' . $name, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($a === 'percentuale') {
            $ok = Agents::setDefaultPercent($db, (float)str_replace(',', '.', (string)($post['percent'] ?? '')));
            self::flash($ok ? 'Percentuale predefinita salvata: vale per i nuovi agenti.' : 'Inserisci una percentuale tra 0 e 100.', $ok);
            return '/admin/agenti';
        }
        if ($a === 'salva') {
            $res = Agents::save($db, $id, $post);
            if (!$res['ok']) {
                self::flash((string)$res['error'], false);
                return $back;
            }
            $log($id ? 'agent_save' : 'agent_new', (int)$res['id'], (string)($post['name'] ?? ''));
            self::flash($id ? 'Agente salvato. Una nuova percentuale vale per i prossimi incassi.' : 'Agente creato: mandagli il link della sua area.');
            return '/admin/agenti/' . (int)$res['id'];
        }
        $g = Agents::find($db, $id);
        if ($g === null) {
            self::flash('Agente non trovato.', false);
            return '/admin/agenti';
        }
        switch ($a) {
            case 'nuovo_link':
                Agents::newToken($db, $id);
                self::flash('Nuovo link creato: quello vecchio non funziona più.');
                break;
            case 'invia_link':
                $ok = Agents::sendAreaLink($cfg, $g);
                self::flash($ok ? 'Email con il link inviata a ' . $g['email'] . '.' : 'Invio non riuscito: controlla che l\'agente abbia un\'email.', $ok);
                break;
            case 'invia_info':
                if (Agents::sendInfo($cfg, $g)) {
                    $db->exec('UPDATE agents SET info_sent_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
                    self::flash('Spiegazione della collaborazione inviata a ' . $g['email'] . '.');
                } else {
                    self::flash('Invio non riuscito: controlla che l\'agente abbia un\'email.', false);
                }
                break;
            case 'liquida':
                Agents::refresh($db);
                $n = Agents::settle($db, $id, (string)($post['data'] ?? ''));
                $log('agent_settle', $id, (string)$g['name']);
                self::flash($n ? "Segnate come liquidate le provvigioni di $n pagamenti." : 'Non ci sono provvigioni da liquidare (il saldo è zero o negativo per uno storno: si scala dalla prossima liquidazione).', $n > 0);
                break;
            case 'annulla_liquida':
                Agents::unsettle($db, $id, (int)($post['pid'] ?? 0));
                self::flash('Provvigione rimessa tra quelle da liquidare.');
                break;
            case 'incasso':
                $acct = (int)($post['account_id'] ?? 0);
                $net = round((float)str_replace(',', '.', (string)($post['net'] ?? '')), 2);
                $own = $db->row('SELECT id FROM accounts WHERE id = ? AND agent_id = ?', [$acct, $id]);
                if ($own === null || $net <= 0) {
                    self::flash('Scegli un cliente dell\'agente e scrivi l\'imponibile incassato.', false);
                    break;
                }
                Agents::recordPayment($db, $acct, 'manuale', '', round($net * (1 + Agents::VAT / 100), 2), $net, (string)($post['data'] ?? ''), mb_substr(trim((string)($post['nota'] ?? '')), 0, 200) ?: 'Pagamento registrato a mano');
                $log('agent_payment', $id, (string)$g['name']);
                self::flash('Incasso registrato con la provvigione dell\'agente.');
                break;
            case 'rimborso':
                $p = $db->row("SELECT id FROM payments WHERE id = ? AND agent_id = ? AND source <> 'storno'", [(int)($post['pid'] ?? 0), $id]);
                if ($p !== null && Agents::refund($db, (int)$p['id'])) {
                    $log('agent_refund', $id, (string)$g['name']);
                    self::flash('Pagamento segnato come rimborsato: la provvigione è stata tolta (o stornata se era già liquidata).');
                }
                break;
            case 'elimina':
                if (Agents::delete($db, $id)) {
                    $log('agent_delete', $id, (string)$g['name']);
                    self::flash('Agente eliminato.');
                    return '/admin/agenti';
                }
                self::flash('L\'agente ha provvigioni registrate: disattivalo invece di eliminarlo.', false);
                break;
        }
        return $back;
    }

    public static function adminList(Db $db, array $cfg): string
    {
        Agents::refresh($db);
        $TT = Agents::totals($db);
        $list = Agents::all($db);
        $csrf = Admin::csrfToken();
        $hid = '<input type="hidden" name="csrf" value="' . self::h($csrf) . '">';
        $def = Agents::defaultPercent($db);
        $html = '<h1>Agenti</h1><p class="sub" style="margin:0">Chi propone Appuntamenti4me ai negozi e le sue provvigioni. <a href="/agenti" target="_blank" rel="noopener">Pagina pubblica "Diventa agente" ↗</a></p>' . self::flashHtml()
            . '<div class="stats"><div class="stat"><b>' . count(array_filter($list, static fn(array $g): bool => (int)$g['active'] === 1)) . '</b><span>agenti attivi</span></div>'
            . '<div class="stat"><b>' . $TT['clienti'] . '</b><span>negozi portati</span></div>'
            . '<div class="stat"><b>' . Agents::euro($TT['incassato']) . '</b><span>incassato dai loro clienti (IVA esclusa)</span></div>'
            . '<div class="stat"><b>' . Agents::euro($TT['maturate']) . '</b><span>provvigioni maturate</span></div>'
            . '<div class="stat hl"><b>' . Agents::euro($TT['da_liquidare']) . '</b><span>da liquidare</span></div></div>'
            . '<div class="card"><h2>Elenco</h2>';
        if (!$list) {
            $html .= '<p class="hint">Nessun agente. Creane uno qui sotto o fallo iscrivere dalla pagina pubblica: riceve un link alla sua area, dove vede i suoi clienti e le provvigioni.</p>';
        } else {
            $html .= '<div class="tbl"><table><thead><tr><th>Agente</th><th>Codice</th><th class="num">Clienti</th><th class="num">Maturate</th><th class="num">Da liquidare</th><th></th></tr></thead><tbody>';
            foreach ($list as $g) {
                $t = Agents::totals($db, (int)$g['id']);
                $html .= '<tr><td><a href="/admin/agenti/' . (int)$g['id'] . '"><b>' . self::h((string)$g['name']) . '</b></a>'
                    . ((int)$g['active'] ? '' : ' <span class="badge b-suspended">Disattivato</span>')
                    . ($g['origin'] === 'sito' ? ' <span class="badge b-pending">' . ($g['info_sent_at'] !== '' ? 'Dal sito' : 'Dal sito · nuovo') . '</span>' : '')
                    . '<small>' . self::h(trim($g['company'] . ' ' . $g['email'])) . ' · provvigione ' . self::h(Agents::pct((float)$g['percent'])) . '</small></td>'
                    . '<td>' . self::h((string)$g['code']) . '</td><td class="num">' . $t['clienti'] . '</td><td class="num">' . Agents::euro($t['maturate']) . '</td>'
                    . '<td class="num"><b' . ($t['da_liquidare'] > 0 ? ' style="color:#b45309"' : '') . '>' . Agents::euro($t['da_liquidare']) . '</b></td>'
                    . '<td class="num"><a class="mini" style="text-decoration:none" href="/admin/agenti/' . (int)$g['id'] . '">Apri</a></td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '</div>'
            . '<div class="card"><h2>Nuovo agente</h2><form method="post" action="/admin/agenti">' . $hid . '<input type="hidden" name="azione" value="salva"><input type="hidden" name="id" value="0"><div class="grid2">'
            . '<label>Nome e cognome<input name="name" required maxlength="120"></label>'
            . '<label>Provvigione (%)<input name="percent" inputmode="decimal" value="' . self::h(rtrim(rtrim(number_format($def, 2, '.', ''), '0'), '.')) . '"></label>'
            . '<label>Email<input type="email" name="email"></label><label>Cellulare<input name="phone" placeholder="Per mandargli il link su WhatsApp"></label>'
            . '<label>Codice agente<input name="code" placeholder="Facoltativo: se vuoto lo creiamo noi" style="text-transform:uppercase"></label><label>Azienda<input name="company"></label>'
            . '</div><p style="margin:14px 0 0"><button class="btn" type="submit" style="padding:10px 18px">Crea agente</button></p></form></div>'
            . '<form class="card" method="post" action="/admin/agenti">' . $hid . '<input type="hidden" name="azione" value="percentuale"><h2>Come funzionano le provvigioni</h2>'
            . '<ol style="margin:0 0 12px;padding-left:20px;color:#44403c;font-size:15px;line-height:1.6">'
            . '<li>Un negozio diventa dell\'agente se si registra con il suo link, se scrive il suo codice in registrazione o nella pagina Abbonamento, oppure se glielo assegni da <a href="/admin">Amministrazione</a> → Azioni → Agente.</li>'
            . '<li>Su ogni pagamento del negozio <b>da quel giorno in poi</b> (primo abbonamento e rinnovi) l\'agente matura la sua percentuale sull\'<b>imponibile</b>: per i pagamenti Stripe l\'importo pagato diviso 1,22 (i prezzi Stripe sono IVA inclusa).</li>'
            . '<li>I pagamenti online arrivano da Stripe (evento <code>invoice.paid</code>); quelli fatti con bonifico li registri dalla scheda dell\'agente → "Registra un incasso".</li>'
            . '<li>Se un pagamento viene rimborsato (evento <code>charge.refunded</code> o "Rimborsato" nella scheda) la provvigione si toglie; se era già liquidata compare uno storno negativo.</li>'
            . '<li>Quando paghi l\'agente premi "Segna liquidate": il suo "da riscuotere" torna a zero.</li></ol>'
            . '<div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap"><label style="margin:0">Percentuale predefinita per i nuovi agenti (%)<input name="percent" inputmode="decimal" value="' . self::h(rtrim(rtrim(number_format($def, 2, '.', ''), '0'), '.')) . '" style="max-width:160px"></label><button class="mini">Salva</button></div></form>';
        return self::adminLayout($cfg, 'Agenti', $html);
    }

    /** @param array<string,mixed> $g */
    public static function adminDetail(Db $db, array $cfg, array $g): string
    {
        Agents::refresh($db);
        $id = (int)$g['id'];
        Agents::markClients($db, $id);
        $T = Agents::totals($db, $id);
        $cl = Agents::clients($db, $id);
        $pg = Agents::payments($db, $id);
        $area = Agents::areaUrl($cfg, $g);
        $reg = Agents::signupUrl($cfg, $g);
        $csrf = Admin::csrfToken();
        $hid = '<input type="hidden" name="csrf" value="' . self::h($csrf) . '"><input type="hidden" name="id" value="' . $id . '">';
        $f = static fn(string $act, string $inner, string $confirm = '', string $style = 'display:inline'): string => '<form method="post" action="/admin/agenti" style="' . $style . '"' . ($confirm !== '' ? ' data-confirm="' . self::h($confirm) . '"' : '') . '>' . $hid . '<input type="hidden" name="azione" value="' . $act . '">' . $inner . '</form>';
        $msg = 'Ciao ' . $g['name'] . ', ecco la tua area agente Appuntamenti4me: ' . $area . "\nIl tuo link per registrare nuovi clienti: " . $reg . "\nIl tuo codice agente: " . $g['code'];
        $html = '<h1>' . self::h((string)$g['name']) . ((int)$g['active'] ? '' : ' <span class="badge b-suspended">Disattivato</span>') . '</h1>'
            . '<p class="sub" style="margin:0">Codice <b>' . self::h((string)$g['code']) . '</b> · provvigione ' . self::h(Agents::pct((float)$g['percent'])) . ($g['last_access_at'] !== '' ? ' · ultimo accesso all\'area ' . self::d((string)$g['last_access_at'], 'd/m/Y H:i') : ' · non ha ancora aperto la sua area') . '</p>'
            . self::flashHtml()
            . '<div class="stats"><div class="stat"><b>' . $T['clienti'] . '</b><span>clienti</span></div><div class="stat"><b>' . Agents::euro($T['incassato']) . '</b><span>incassato (IVA esclusa)</span></div>'
            . '<div class="stat"><b>' . Agents::euro($T['maturate']) . '</b><span>maturate</span></div><div class="stat"><b>' . Agents::euro($T['liquidate']) . '</b><span>liquidate</span></div>'
            . '<div class="stat hl"><b>' . Agents::euro($T['da_liquidare']) . '</b><span>da liquidare</span></div></div>';
        if ($g['origin'] === 'sito') {
            $html .= '<div class="card"><h2>Arrivato dal sito</h2><p>Ha chiesto di diventare agente dalla pagina pubblica il ' . self::d((string)$g['created_at'], 'd/m/Y H:i') . ($g['city'] !== '' ? ' · zona: ' . self::h((string)$g['city']) : '') . '. '
                . ($g['info_sent_at'] !== '' ? 'La spiegazione con il link alla sua area è partita il <b>' . self::d((string)$g['info_sent_at'], 'd/m/Y H:i') . '</b>.'
                    : ((int)$g['active'] ? 'La spiegazione con il link alla sua area parte in automatico il <b>' . date('d/m/Y H:i', (int)strtotime((string)$g['created_at']) + Agents::INFO_DELAY_HOURS * 3600) . '</b> circa. Se non va bene, disattivalo prima.' : 'È disattivato: non riceverà la spiegazione.'))
                . '</p>' . ($g['notes'] !== '' ? '<p><i>' . nl2br(self::h((string)$g['notes'])) . '</i></p>' : '')
                . $f('invia_info', '<button class="mini">' . ($g['info_sent_at'] !== '' ? 'Invia di nuovo la spiegazione' : 'Invia adesso la spiegazione') . '</button>') . '</div>';
        }
        $html .= '<div class="card"><h2>Link dell\'agente</h2><p>Area personale (senza password, in sola lettura sui suoi clienti; può gestire i suoi contatti). Se viene condivisa per errore crea un nuovo link.</p>'
            . '<div class="copy"><input readonly value="' . self::h($area) . '" aria-label="Link area agente"><button class="mini" type="button" data-copy="' . self::h($area) . '">Copia</button></div>'
            . '<p>Link di registrazione: chi si registra da qui diventa suo cliente.</p>'
            . '<div class="copy"><input readonly value="' . self::h($reg) . '" aria-label="Link di registrazione"><button class="mini" type="button" data-copy="' . self::h($reg) . '">Copia</button></div>'
            . '<div class="row-btns">' . ($g['phone'] !== '' ? '<a class="mini" style="text-decoration:none;background:#25d366;border-color:#25d366;color:#fff" target="_blank" rel="noopener" href="https://wa.me/' . self::h(Notify::digits((string)$g['phone'])) . '?text=' . rawurlencode($msg) . '">Invia su WhatsApp</a>' : '')
            . $f('invia_link', '<button class="mini"' . ($g['email'] !== '' ? '' : ' disabled title="Manca l\'email"') . '>Invia per email</button>')
            . '<a class="mini" style="text-decoration:none" href="' . self::h($area) . '" target="_blank" rel="noopener">Vedi come la vede l\'agente</a>'
            . $f('nuovo_link', '<button class="mini">Nuovo link</button>', 'Creare un nuovo link? Quello attuale smetterà di funzionare.') . '</div></div>';

        // provvigioni
        $html .= '<div class="card"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center"><h2 style="margin:0">Provvigioni</h2>'
            . ($T['da_liquidare'] > 0 ? $f('liquida', '<input type="date" name="data" value="' . date('Y-m-d') . '" style="width:auto;height:36px;font-size:14px;margin-right:6px"><button class="mini" style="background:#be185d;color:#fff">Segna liquidate · ' . Agents::euro($T['da_liquidare']) . '</button>', 'Segnare come pagate all\'agente tutte le provvigioni da liquidare (' . Agents::euro($T['da_liquidare']) . ')?') : ($T['da_liquidare'] < 0 ? '<span class="hint">Saldo negativo per uno storno da rimborso: si scala dalla prossima liquidazione.</span>' : '')) . '</div>';
        if (!$pg) {
            $html .= '<p class="hint" style="margin-top:10px">Ancora nessun incasso dai clienti di questo agente.</p>';
        } else {
            $html .= '<div class="tbl"><table><thead><tr><th>Data</th><th>Cliente</th><th class="num">Pagato</th><th class="num">Imponibile</th><th class="num">Provvigione</th><th>Stato</th></tr></thead><tbody>';
            foreach ($pg as $p) {
                $storno = $p['source'] === 'storno';
                $html .= '<tr><td>' . self::d((string)$p['paid_at']) . '</td><td>' . self::h((string)$p['business']) . '<small>' . self::h(($p['source'] === 'manuale' ? 'a mano · ' : ($storno ? '' : 'Stripe · ')) . $p['note']) . '</small></td>'
                    . '<td class="num">' . ($storno ? '—' : Agents::euro((float)$p['gross']) . ((float)$p['refunded'] > 0 ? '<small>rimborsati ' . Agents::euro((float)$p['refunded']) . '</small>' : '')) . '</td>'
                    . '<td class="num">' . ($storno ? '—' : Agents::euro((float)$p['net'])) . '</td><td class="num"><b>' . Agents::euro((float)$p['commission']) . '</b><small>' . self::h(Agents::pct((float)$p['percent'])) . '</small></td><td>'
                    . ($p['commission_paid_at'] !== '' ? '<span class="badge b-active">Liquidata il ' . self::d((string)$p['commission_paid_at']) . '</span> ' . $f('annulla_liquida', '<input type="hidden" name="pid" value="' . (int)$p['id'] . '"><button class="mini" title="Rimetti tra le provvigioni da liquidare">Annulla</button>', 'Rimettere questa provvigione tra quelle da liquidare?')
                        : ((float)$p['commission'] == 0.0 ? '<span class="badge b-suspended">Nessuna</span>' : '<span class="badge b-trial">Da liquidare</span>'))
                    . (!$storno && $p['status'] === 'paid' ? ' ' . $f('rimborso', '<input type="hidden" name="pid" value="' . (int)$p['id'] . '"><button class="mini danger">Rimborsato</button>', 'Segnare questo pagamento come rimborsato? La provvigione viene tolta (o stornata se già liquidata).') : ($p['status'] === 'refunded' ? ' <span class="badge b-expired">Rimborsato</span>' : ''))
                    . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        if ($cl) {
            $opts = '';
            foreach ($cl as $c) {
                $opts .= '<option value="' . (int)$c['id'] . '">' . self::h((string)$c['business_name']) . '</option>';
            }
            $html .= '<details style="margin-top:12px"><summary>Registra un incasso fatto a mano (bonifico, contanti)</summary>'
                . $f('incasso', '<div class="grid2" style="margin-top:8px"><label>Cliente<select name="account_id">' . $opts . '</select></label><label>Data<input type="date" name="data" value="' . date('Y-m-d') . '"></label>'
                    . '<label>Imponibile incassato (IVA esclusa, €)<input name="net" inputmode="decimal" required placeholder="220,00"></label><label>Nota<input name="nota" maxlength="200" placeholder="Es. bonifico rinnovo 2027"></label></div>'
                    . '<p style="margin:10px 0 0"><button class="mini" style="background:#be185d;color:#fff">Registra l\'incasso</button></p>', '', 'display:block') . '</details>';
        }
        $html .= '</div>';

        // clienti
        $html .= '<div class="card"><h2>Clienti dell\'agente</h2>';
        if (!$cl) {
            $html .= '<p class="hint">Nessun cliente. Assegnalo da <a href="/admin">Amministrazione</a> → Azioni → Agente, oppure fai registrare i nuovi negozi con il link dell\'agente.</p>';
        } else {
            $html .= '<div class="tbl"><table><thead><tr><th>Negozio</th><th>Contratto</th><th class="num">Incassato</th><th class="num">Provvigioni</th></tr></thead><tbody>';
            foreach ($cl as $c) {
                [$st, $col] = Agents::clientState($c);
                $html .= '<tr><td><a href="/admin?q=' . rawurlencode((string)$c['email']) . '"><b>' . self::h((string)$c['business_name']) . '</b></a><small>' . self::h((string)$c['email']) . ' · dal ' . self::d((string)($c['agent_since'] ?: $c['created_at'])) . '</small></td>'
                    . '<td><span class="badge ' . $col . '">' . self::h($st) . '</span></td><td class="num">' . Agents::euro($c['incassato']) . '</td><td class="num">' . Agents::euro($c['provv']) . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '</div>';

        // contatti
        $CT = $db->all('SELECT * FROM agent_contacts WHERE agent_id = ? ORDER BY created_at DESC, id DESC LIMIT 500', [$id]);
        $html .= '<div class="card"><h2>Contatti da proporre (' . count($CT) . ')</h2>';
        if (!$CT) {
            $html .= '<p class="hint">L\'agente non ha ancora inserito contatti nella sua area.</p>';
        } else {
            $cnt = array_count_values(array_column($CT, 'status'));
            $html .= '<p>' . implode(' · ', array_map(static fn(string $k): string => self::h(Agents::CONTACT_STATES[$k][0] ?? $k) . ': ' . $cnt[$k], array_keys($cnt))) . '</p><details><summary>Vedi l\'elenco</summary><div class="tbl"><table><thead><tr><th>Contatto</th><th>Cellulare</th><th>Email</th><th>Stato</th></tr></thead><tbody>';
            foreach ($CT as $c) {
                [$sl, $sc] = Agents::CONTACT_STATES[$c['status']] ?? [$c['status'], 'b-suspended'];
                $html .= '<tr><td><b>' . self::h($c['name'] ?: '—') . '</b><small>' . self::h((string)$c['business']) . '</small></td><td>' . self::h((string)$c['phone']) . '</td><td>' . self::h((string)$c['email']) . ((int)$c['unsubscribed'] ? ' <span class="badge b-expired">Disiscritto</span>' : '') . '</td><td><span class="badge ' . $sc . '">' . self::h($sl) . '</span></td></tr>';
            }
            $html .= '</tbody></table></div></details>';
        }
        $html .= '</div>';

        // dati
        $v = static fn(string $k): string => self::h((string)$g[$k]);
        $html .= '<div class="card"><h2>Dati dell\'agente</h2><form method="post" action="/admin/agenti">' . $hid . '<input type="hidden" name="azione" value="salva"><div class="grid2">'
            . '<label>Nome e cognome<input name="name" required maxlength="120" value="' . $v('name') . '"></label>'
            . '<label>Provvigione (%)<input name="percent" inputmode="decimal" value="' . self::h(rtrim(rtrim(number_format((float)$g['percent'], 2, '.', ''), '0'), '.')) . '"></label>'
            . '<label>Email<input type="email" name="email" value="' . $v('email') . '"></label><label>Cellulare<input name="phone" value="' . $v('phone') . '"></label>'
            . '<label>Codice agente<input name="code" value="' . $v('code') . '" style="text-transform:uppercase"></label><label>Azienda<input name="company" value="' . $v('company') . '"></label>'
            . '<label>Zona<input name="city" value="' . $v('city') . '"></label>'
            . '<label style="grid-column:1/-1">Note (solo per te)<textarea name="notes" rows="2">' . $v('notes') . '</textarea></label></div>'
            . '<label class="check"><input type="checkbox" name="active" value="1"' . ((int)$g['active'] ? ' checked' : '') . '> <span><b>Attivo</b>: se lo disattivi, la sua area, il suo link e il suo codice smettono di funzionare e i nuovi pagamenti dei suoi clienti non maturano provvigione. I clienti restano collegati a lui e le provvigioni già maturate si possono liquidare; se lo riattivi riprende a guadagnare dai pagamenti successivi.</span></label>'
            . '<p class="hint">La nuova percentuale vale per i prossimi incassi; quelli già registrati restano con la percentuale di allora.</p>'
            . '<p style="margin:12px 0 0"><button class="btn" type="submit" style="padding:10px 18px">Salva</button></p></form>'
            . (!$pg ? '<div style="margin-top:12px">' . $f('elimina', '<button class="mini danger">Elimina agente</button>', 'Eliminare l\'agente ' . $g['name'] . '? I suoi negozi restano senza agente.') . '</div>' : '')
            . '</div>';
        return self::adminLayout($cfg, (string)$g['name'], $html);
    }
}
