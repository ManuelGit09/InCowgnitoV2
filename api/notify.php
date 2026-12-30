<?php
/** Notifications in the account, messages to owners by email or text, and the action history. Loaded by lib.php. */

// ---- Action history ----

/** Decisions on registrations, as they are written in the log. Only these are shown: the log also keeps the other actions. */
const HISTORY_DECISIONS = [
    'approved' => ['Approved', ['Approved a cow']],
    'rejected' => ['Rejected', ['Rejected a cow', 'Removed a double registration']],
    'correction' => ['Sent back for correction', ['Sent a cow back for correction']],
];

/** Where the person did it */
function doneVia(): string
{
    if (PHP_SAPI === 'cli') return 'Automatic check';
    if (onServerPc()) return 'Server PC';
    return defined('APP_API') && empty($GLOBALS['in']['web']) ? 'App' : 'Website';
}

/** Adds one line to the history. changes: [name => [old, new]], only what really changed is kept. */
function logAction(array $who, string $kind, string $action, ?string $cow = null, string $target = '', array $changes = []): void
{
    $kept = [];
    foreach ($changes as $name => [$old, $new]) if (trim((string) $old) !== trim((string) $new)) $kept[] = [$name, (string) $old, (string) $new];
    q('INSERT INTO action_log (user_id, who, role, via, kind, action, cow_id, target, changes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $who['id'] ?? null, $who['full_name'] ?? 'System', $who['user_type'] ?? 'system', $who['via'] ?? doneVia(), $kind, $action, $cow, mb_substr($target, 0, 190), $kept ? json_encode($kept, JSON_UNESCAPED_UNICODE) : null]);
}

/** Decisions on registrations and who made them, newest first. Farmers see those of their own cows, Market Officials see all. want: decision, search, from, to, before */
function historyFor(array $me, array $want, int $limit = 40): array
{
    $where = [];
    $args = [];
    $add = function (string $sql, ...$values) use (&$where, &$args) { $where[] = $sql; array_push($args, ...$values); };
    $labels = [];
    foreach (HISTORY_DECISIONS as $key => [$label, $actions]) if (!isset(HISTORY_DECISIONS[$want['decision'] ?? '']) || $want['decision'] === $key) foreach ($actions as $a) $labels[$a] = [$key, $label];
    $add('action IN (' . implode(', ', array_fill(0, count($labels), '?')) . ')', ...array_keys($labels));
    if ($me['user_type'] !== 'admin') $add('cow_id IN (SELECT cow_id FROM cow_registrations WHERE user_id = ?)', $me['id']);
    if (($find = trim((string) ($want['search'] ?? ''))) !== '') {
        $like = '%' . addcslashes($find, '%_\\') . '%';
        $add('(cow_id LIKE ? OR target LIKE ? OR who LIKE ?)', $like, $like, $like);
    }
    $date = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d\d-\d\d$/', $d);
    if ($date($want['from'] ?? '')) $add('at >= ?', $want['from']);
    if ($date($want['to'] ?? '')) $add('at < ? + INTERVAL 1 DAY', $want['to']);
    if (ctype_digit((string) ($want['before'] ?? ''))) $add('id < ?', $want['before']);
    $rows = q('SELECT * FROM action_log WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1), $args);
    return ['more' => count($rows) > $limit, 'lines' => array_map(function ($r) use ($me, $labels) {
        $changes = array_column(json_decode($r['changes'] ?? '', true) ?: [], 2, 0);
        $reason = $changes['Reason'] ?? (isset($changes['Kept']) ? "Registered twice. The valid registration is {$changes['Kept']}." : '');
        [$decision, $label] = $labels[$r['action']];
        return ['id' => (int) $r['id'], 'at' => strtotime($r['at']) * 1000, 'decision' => $decision, 'action' => $label, 'cow' => $r['cow_id'], 'target' => $r['target'],
            'who' => $r['who'], 'mine' => (int) $r['user_id'] === (int) $me['id'], 'via' => $r['via'],
            'changes' => $reason === '' ? [] : [['name' => 'Reason', 'old' => '', 'new' => $reason]]];
    }, array_slice($rows, 0, $limit))];
}

// ---- Notifications and messages ----

/** Notice in the account, and an email. link: a page of the app, for example /cows/COW-2026-0001. once: not again within a day. */
function tellUser(int $id, string $title, string $text, string $link = '', ?string $cow = null, bool $email = true, bool $once = false): void
{
    $u = one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$u) return;
    if ($once && one('SELECT 1 AS x FROM notifications WHERE user_id = ? AND title = ? AND body = ? AND created_at > NOW() - INTERVAL 1 DAY', [$id, $title, $text])) return;
    q('INSERT INTO notifications (user_id, cow_id, title, body, link) VALUES (?, ?, ?, ?, ?)', [$id, $cow, $title, $text, $link]);
    if ($email) sendOut($u['full_name'], $u['email'], $u['phone'], $title, $text, $cow, publicUrl() . 'dashboard.php?section=notices', $u['user_type'] === 'admin');
}

/** Keeps a message to send. With an email, worker.php sends it. With only a mobile number, an official must send the text. */
function sendOut(string $name, ?string $email, ?string $phone, string $title, string $text, ?string $cow, string $page, bool $official = false, bool $once = false): void
{
    $email = filter_var($email ?: '', FILTER_VALIDATE_EMAIL) ? $email : null;
    if (!$email && !$phone) return;
    $body = $email ? "Hello $name,\n\n$text\n" . ($cow ? "\nReference number: $cow" : '') . "\nOpen: $page\n\nInCOWgnito, municipal cattle registry\nThis message was sent by the system. For questions, go to the municipal office."
        : "InCOWgnito: $title. $text $page";
    if ($once && one('SELECT 1 AS x FROM outbox WHERE COALESCE(email, phone) = ? AND body = ? AND created_at > NOW() - INTERVAL 1 DAY', [$email ?: $phone, $body])) return;
    q('INSERT INTO outbox (to_name, email, phone, for_official, cow_id, subject, body, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$name, $email, $phone ?: null, $official ? 1 : 0, $cow, mb_substr("InCOWgnito: $title", 0, 190), $body, $email ? 'waiting' : 'todo']);
}

/** Tells the owner of a cow, with or without an account. $c comes from the COW query. phone: also when an official must text by hand. */
function tellOwner(array $c, string $title, string $text, bool $phone = true, bool $once = false): void
{
    if ($c['user_id']) tellUser((int) $c['user_id'], $title, $text, "/cows/{$c['cow_id']}", $c['cow_id'], true, $once);
    elseif ($c['owner_email'] || $phone) sendOut(ownerOf($c), $c['owner_email'], $c['owner_phone'], $title, $text, $c['cow_id'], publicUrl() . 'verify.php?id=' . rawurlencode($c['cow_id']), false, $once);
}
function canReach(array $c): bool { return $c['user_id'] || $c['owner_email'] || $c['owner_phone']; }

/** One line for the official after a decision: how the owner will know */
function howTold(array $c): string
{
    $email = $c['user_id'] ? 'user_email' : 'owner_email';
    $mail = filter_var($c[$email] ?? '', FILTER_VALIDATE_EMAIL) ? (mailReady() ? 'by email' : 'by email after Gmail is set up on the server PC') : '';
    if ($c['user_id']) return 'The owner is told in their account' . ($mail ? " and $mail" : '') . '.';
    return $mail ? "The owner is told $mail." : 'The owner has only a mobile number. Open Messages to owners and send the text.';
}

/** The decision, in words for the owner */
function tellDecision(array $c): void
{
    $reason = trim((string) $c['decision_reason']);
    $reason .= $reason !== '' && !preg_match('/[.!?]$/u', $reason) ? '.' : '';
    [$title, $text] = match ($c['approval']) {
        'approved' => ["{$c['cow_id']} is approved", 'Your cow is now registered. ' . ($c['user_id'] ? 'You can open and print its certificate.' : ($c['pin_hash'] ? 'With your PIN you can print the certificate one time from the link. You can also ask for a printed copy at the municipal office.' : 'You can ask for the printed certificate, or a PIN to print it yourself one time, at the municipal office.'))],
        'correction' => ["{$c['cow_id']} needs a correction", "Reason: $reason " . ($c['user_id'] ? 'Open the cow, correct it and send it again.' : 'Please go to the municipal office to correct it.')],
        'rejected' => ["{$c['cow_id']} was not accepted", "Reason: $reason If you think this is wrong, bring your papers to the municipal office."],
        default => ["{$c['cow_id']} was received", 'It is waiting for the check and the decision of a Market Official. You will get a message when it is decided.'],
    };
    tellOwner($c, $title, $text, $c['approval'] !== 'pending');
}

/** Saves or corrects how an owner without an account can be reached, then sends what they missed */
function saveContact(array $me, string $id, string $email, string $phone): void
{
    mustBe($me, 'admin');
    [$email, $phone] = ownerContact($email, $phone);
    together(function () use ($me, $id, $email, $phone) {
        q('SELECT id FROM cow_registrations WHERE cow_id = ? FOR UPDATE', [$id]);
        $c = one(COW . ' WHERE c.cow_id = ?', [$id]) ?? throw new AppError('Cow not found');
        if ($c['user_id']) throw new AppError('This owner has an account. They change their own email and number.');
        q('UPDATE cow_registrations SET owner_email = ?, owner_phone = ? WHERE id = ?', [$email, $phone, $c['id']]);
        logAction($me, 'cow', 'Changed the contact of an owner', $id, ownerOf($c), ['Email' => [$c['owner_email'], $email], 'Mobile number' => [$c['owner_phone'], $phone]]);
        if (!canReach($c) && $c['approval'] !== 'pending') tellDecision(['owner_email' => $email, 'owner_phone' => $phone] + $c);
    });
}
/** Email or mobile number of an owner without an account. One of them is needed. Returns [email, phone]. */
function ownerContact(string $email, string $phone): array
{
    [$email, $phone] = [mb_strtolower(trim($email)), trim($phone)];
    if ($email === '' && $phone === '') throw new AppError('Write the owner’s email or mobile number. The decision is sent there.');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new AppError('This email address is not complete');
    if ($phone !== '') {
        $phone = preg_replace('/^(\+?63|0)?(?=9\d{9}$)/', '0', preg_replace('/[\s().-]/', '', $phone));
        if (!preg_match('/^09\d{9}$/', $phone)) throw new AppError('Write the mobile number like 0917 123 4567');
    }
    return [$email ?: null, $phone ?: null];
}

/** The Market Officials in charge of a registration: who decided it, or who entered it. Otherwise all of them. */
function inCharge(array $c): array
{
    foreach ([$c['decided_by'], $c['entered_by']] as $id) if ($id && one("SELECT 1 AS x FROM users WHERE id = ? AND user_type = 'admin' AND status = 'active'", [$id])) return [(int) $id];
    return allOfficials();
}
function allOfficials(): array { return array_map('intval', array_column(q("SELECT id FROM users WHERE user_type = 'admin' AND status = 'active'"), 'id')); }

/** A new registration: the owner knows it arrived, and the officials know it is waiting */
function tellRegistered(array $by, string $cow): void
{
    $c = one(COW . ' WHERE c.cow_id = ?', [$cow]);
    logAction($by, 'cow', (int) $c['user_id'] === (int) $by['id'] ? 'Registered their own cow' : 'Registered a cow for an owner', $cow, ownerOf($c));
    tellDecision($c);
}

/** A farmer signed up */
function tellNewAccount(int $id): void
{
    $u = one('SELECT * FROM users WHERE id = ?', [$id]);
    logAction($u, 'account', 'Created an account', null, TYPES[$u['user_type']]);
}

/** Every step of a transfer: the other person is told, and at the end both */
function tellTransfer(array $me, array $t, string $answer, string $new): void
{
    $cow = one('SELECT cow_id FROM cow_registrations WHERE id = ?', [$t['cow_registration_id']])['cow_id'];
    $no = sprintf('TRF-%s-%03d', substr($t['created_at'], 0, 4), $t['id']);
    $name = fn (int $id) => one('SELECT full_name FROM users WHERE id = ?', [$id])['full_name'];
    [$seller, $buyer] = [(int) $t['seller_id'], (int) $t['buyer_id']];
    logAction($me, 'transfer', ['accept' => 'Accepted a transfer', 'decline' => 'Declined a transfer', 'cancel' => 'Cancelled a transfer', 'approve' => 'Approved a transfer', 'reject' => 'Rejected a transfer'][$answer], $cow, "$no, {$name($seller)} to {$name($buyer)}",
        ['Status' => [TRANSFERS[$t['status']], $new], 'Owner' => $answer === 'approve' ? [$name($seller), $name($buyer)] : ['', '']]);
    $say = fn (int $id, string $title, string $text) => tellUser($id, $title, $text, "/transfers/$no", $cow);
    if ($answer === 'accept') {
        $say($seller, "{$me['full_name']} accepted the transfer of $cow", 'A Market Official must still approve it.');
        foreach (allOfficials() as $o) if (!in_array($o, [$seller, $buyer], true)) tellUser($o, "The transfer of $cow waits for a decision", "{$name($seller)} to {$name($buyer)}. The buyer accepted.", "/transfers/$no", $cow, false);
    } elseif ($answer === 'decline') $say($seller, "{$me['full_name']} declined the transfer of $cow", 'You are still the owner.');
    elseif ($answer === 'cancel') $say($buyer, "The transfer of $cow was cancelled", "{$me['full_name']} cancelled it.");
    elseif ($answer === 'approve') {
        $say($seller, "The transfer of $cow is approved", "{$name($buyer)} is now the owner.");
        $say($buyer, "$cow is now yours", 'A Market Official approved the transfer. You can open the certificate in My Cows.');
    } else foreach ([$seller, $buyer] as $id) $say($id, "The transfer of $cow was rejected", 'A Market Official did not approve it. For questions, go to the municipal office.');
}

const ALREADY_REGISTERED = 'A cow was not accepted: already registered';
/** Somebody sent a cow that is already registered. It was refused: the owner, the official in charge and the official who sent it get the reason. Returns how the owner is told. */
function tellSentAgain(array $by, array $old, string $why, ?int $ownerId, string $ownerName, ?string $email, ?string $phone): string
{
    $own = $ownerId && (int) $old['user_id'] === $ownerId || (!$ownerId && !$old['user_id'] && mb_strtolower(trim($ownerName)) === mb_strtolower((string) $old['owner_name']));
    $title = ALREADY_REGISTERED;
    $text = $own ? "This cow is already registered as {$old['cow_id']}. Reason: $why. You do not need to send it again." // only the same owner sees the other number
        : "This cow is already in the registry. Reason: $why. If it is your cow, bring your certificate and your ID to the municipal office.";
    if ($ownerId) tellUser($ownerId, $title, $text, $own ? "/cows/{$old['cow_id']}" : '', $own ? $old['cow_id'] : null, true, true);
    else sendOut($ownerName, $email, $phone, $title, $text, $own ? $old['cow_id'] : null, publicUrl() . 'verify.php', false, true);
    $name = $ownerId ? (string) (one('SELECT full_name FROM users WHERE id = ?', [$ownerId])['full_name'] ?? '') : $ownerName;
    $self = (int) $by['id'] === (int) $ownerId;
    $told = $self ? 'The reason is also in your notifications and in your email.' : ($ownerId ? "$name gets the reason in their account and by email."
        : ($email ? "The reason is sent to $email." : ($phone ? "Send the reason to $phone: open Messages to owners." : 'There is no email or mobile number, so the owner is not told.')));
    $officials = inCharge($old);
    foreach ($officials as $id) tellUser($id, "{$old['cow_id']} was sent a second time", "{$by['full_name']} tried to register it again" . ($self ? '' : " for $name") . ". It was refused. Reason: $why. " . ($self ? 'The owner was told.' : $told), "/reviews/{$old['cow_id']}", $old['cow_id'], true, true);
    if ($by['user_type'] === 'admin' && !$self && !in_array((int) $by['id'], $officials, true)) tellUser((int) $by['id'], "The cow of $name was not accepted", "It is already registered as {$old['cow_id']}. Reason: $why. $told", "/reviews/{$old['cow_id']}", $old['cow_id'], true, true);
    logAction($by, 'cow', 'Tried to register a cow again', $old['cow_id'], $name, ['Reason' => ['', $why]]);
    return $told;
}

/** After the automatic check: a waiting cow looks like one that is already registered. Each pair is told once. */
function tellDoubles(int $id): void
{
    $c = one(COW . ' WHERE c.id = ?', [$id]);
    if (!$c || $c['approval'] !== 'pending' || partsLeft($c)) return;
    $told = (array) (aiOf($c)['told'] ?? []);
    $new = array_values(array_filter(duplicatesOf($c), fn ($d) => !in_array($d['cow_id'], $told, true)));
    if (!$new) return;
    together(function () use ($id, $new) {
        $now = one('SELECT * FROM cow_registrations WHERE id = ? FOR UPDATE', [$id]);
        $ai = aiOf($now ?? []);
        if (!$now || array_diff(array_column($new, 'cow_id'), (array) ($ai['told'] ?? [])) === []) return; // the page and the worker finished together
        $ai['told'] = array_values(array_unique([...(array) ($ai['told'] ?? []), ...array_column($new, 'cow_id')]));
        q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [json_encode($ai, JSON_UNESCAPED_UNICODE), $id]);
        $c = one(COW . ' WHERE c.id = ?', [$id]);
        $why = implode('. ', array_unique(array_merge(...array_column($new, 'why'))));
        $mine = array_filter($new, fn ($d) => $c['user_id'] ? $d['user_id'] === $c['user_id'] : !$d['user_id'] && mb_strtolower((string) $d['owner_name']) === mb_strtolower((string) $c['owner_name']));
        tellOwner($c, "{$c['cow_id']} may already be registered", 'The check found the same cow in the registry' . ($mine ? ' as ' . implode(', ', array_column($mine, 'cow_id')) : '')
            . ". Reason: $why. A Market Official compares both and decides. Keep your certificate ready.");
        $officials = array_unique(array_merge(inCharge($c), ...array_map('inCharge', $new)));
        foreach ($officials as $o) tellUser($o, "{$c['cow_id']} may be registered twice", 'It looks like ' . implode(', ', array_column($new, 'cow_id')) . ". Reason: $why. Compare both before you decide. The owner was told.", "/reviews/{$c['cow_id']}", $c['cow_id']);
        logAction([], 'cow', 'Found a cow that may be registered twice', $c['cow_id'], implode(', ', array_column($new, 'cow_id')), ['Reason' => ['', $why]]);
    });
}

// ---- What the pages show ----

/**
 * Registrations that the server refused because the cow is already registered. They were never saved, so they have no record of their own.
 * Officials see all, from the action log. Farmers see their own, from the notice they got: it never shows the number of somebody else's cow.
 */
function refusedFor(array $me, int $limit = 100): array
{
    if ($me['user_type'] !== 'admin') {
        return array_map(fn ($n) => ['id' => (int) $n['id'], 'at' => strtotime($n['created_at']) * 1000, 'title' => 'Already registered' . ($n['cow_id'] ? " as {$n['cow_id']}" : ''), 'text' => $n['body'], 'by' => '', 'link' => $n['link'] ?: null],
            q('SELECT * FROM notifications WHERE user_id = ? AND title = ? ORDER BY id DESC LIMIT ' . $limit, [$me['id'], ALREADY_REGISTERED]));
    }
    $out = [];
    foreach (q("SELECT * FROM action_log WHERE action = 'Tried to register a cow again' ORDER BY id DESC LIMIT 300") as $r) {
        $key = "{$r['cow_id']}|{$r['target']}|{$r['user_id']}"; // the same cow sent several times is one line
        if (isset($out[$key])) { $out[$key]['tries']++; continue; }
        $why = array_column(json_decode($r['changes'] ?? '', true) ?: [], 2, 0)['Reason'] ?? 'Not given';
        $out[$key] = ['id' => (int) $r['id'], 'at' => strtotime($r['at']) * 1000, 'title' => ($r['target'] ?: 'Owner not given') . " · already registered as {$r['cow_id']}", 'text' => "Reason: $why.", 'by' => $r['who'], 'link' => "/reviews/{$r['cow_id']}", 'tries' => 1];
    }
    return array_slice(array_map(fn ($x) => ['text' => $x['text'] . ($x['tries'] > 1 ? " Sent {$x['tries']} times." : '')] + $x, array_values($out)), 0, $limit);
}

function unreadCount(int $user): int { return (int) one('SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND is_read = 0', [$user])['n']; }
function noticesOf(int $user, int $limit = 50): array
{
    return array_map(fn ($n) => ['id' => (int) $n['id'], 'title' => $n['title'], 'text' => $n['body'], 'link' => $n['link'], 'at' => strtotime($n['created_at']) * 1000, 'read' => (bool) $n['is_read']],
        q('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . $limit, [$user]));
}
/** until: the newest notice the person saw. A newer one stays unread. */
function readNotices(int $user, int $until): void { q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0 AND id <= ?', [$user, $until]); }

/** Messages to owners: first those an official must send by hand, then the last ones */
function messagesOut(int $limit = 60): array
{
    return array_map(fn ($m) => ['id' => (int) $m['id'], 'name' => $m['to_name'], 'email' => $m['email'], 'phone' => $m['phone'], 'cow' => $m['cow_id'], 'title' => preg_replace('/^InCOWgnito: /', '', $m['subject']),
        'text' => $m['body'], 'status' => $m['status'], 'problem' => $m['problem'], 'at' => strtotime($m['done_at'] ?? $m['created_at']) * 1000, 'by' => $m['by_name']],
        q("SELECT m.*, u.full_name AS by_name FROM outbox m LEFT JOIN users u ON u.id = m.done_by WHERE m.for_official = 0 ORDER BY m.status = 'todo' DESC, m.id DESC LIMIT " . $limit));
}
function todoCount(): int { return (int) one("SELECT COUNT(*) AS n FROM outbox WHERE status = 'todo'")['n']; }

/** The official texted or called this owner */
function messageTold(array $me, int $id): void
{
    mustBe($me, 'admin');
    $m = one('SELECT * FROM outbox WHERE id = ?', [$id]) ?? throw new AppError('Message not found');
    if (q("UPDATE outbox SET status = 'told', done_at = NOW(), done_by = ? WHERE id = ? AND status = 'todo'", [$me['id'], $id]) !== 1) throw new AppError('This owner was already told');
    logAction($me, 'cow', 'Told an owner by text or call', $m['cow_id'], $m['to_name'], ['Message' => ['', preg_replace('/^InCOWgnito: /', '', $m['subject'])]]);
}
