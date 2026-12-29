<?php
/**
 * App API. Every request is a POST with JSON: {"action": "...", ...}
 * The log-in key is sent in the X-App-Token header. The website's cookie is only read by "website_session".
 */
ini_set('display_errors', '0');
set_time_limit(180);
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *'); // safe: cookies are never accepted from other sites
header('Access-Control-Allow-Headers: Content-Type, X-App-Token');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
const APP_API = true; // for the history: done with the app
require __DIR__ . '/lib.php';

function send(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (!$conn) send(['ok' => false, 'error' => 'The database is not running'], 503);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') send(['ok' => false, 'error' => 'Use POST'], 405);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) send(['ok' => false, 'error' => 'Bad request'], 400);
$tokenHash = hash('sha256', $_SERVER['HTTP_X_APP_TOKEN'] ?? '');
$me = one('SELECT u.* FROM app_tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND u.status = "active" AND t.last_used > NOW() - INTERVAL 180 DAY', [$tokenHash]);

/** Trimmed text from the request */
function text(string $key, int $max = 190, bool $required = false): string
{
    global $in;
    $v = is_scalar($in[$key] ?? null) ? trim((string) $in[$key]) : '';
    if ($required && $v === '') throw new AppError('Please fill in all the details');
    return mb_substr($v, 0, $max);
}
function pick(string $key, array $allowed, string $else = ''): string { $v = text($key); return in_array($v, $allowed, true) ? $v : $else; }
function need(string ...$types): void
{
    global $me;
    if (!in_array($me['user_type'], $types, true)) throw new AppError('Your account cannot do this');
}
function cow(string $id): array
{
    global $me;
    $c = one(COW . ' WHERE c.cow_id = ?', [$id]);
    if (!$c || ($me['user_type'] === 'user' && (int) $c['user_id'] !== (int) $me['id'])) throw new AppError('Cow not found');
    return $c;
}
function ownCow(string $id): array
{
    global $me;
    $c = cow($id);
    if ((int) $c['user_id'] !== (int) $me['id']) throw new AppError('This is not your cow');
    if ($c['approval'] !== 'approved') throw new AppError('This cow is not approved yet');
    return $c;
}

function newToken(array $u): string
{
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO app_tokens (token_hash, user_id) VALUES (?, ?)', [hash('sha256', $token), $u['id']]);
    return $token;
}
/** Keeps ten numbers on each phone for registering without internet */
function numbersFor(string $hash): array
{
    q('DELETE FROM reserved_numbers WHERE token_hash = ? AND cow_id NOT LIKE ?', [$hash, 'COW-' . date('Y') . '-%']);
    for ($n = one('SELECT COUNT(*) AS n FROM reserved_numbers WHERE token_hash = ?', [$hash])['n']; $n < 10; $n++) {
        q('INSERT IGNORE INTO reserved_numbers (cow_id, token_hash) VALUES (?, ?)', [newReference(), $hash]);
    }
    return array_column(q('SELECT cow_id FROM reserved_numbers WHERE token_hash = ?', [$hash]), 'cow_id');
}
$open = [
    'login' => function () {
        $u = checkLogin(text('email'), (string) ($GLOBALS['in']['password'] ?? ''));
        return ['token' => newToken($u)];
    },
    // Opening the app from the website: uses the website's own log-in. Other sites cannot read the answer.
    'website_session' => function () {
        session_start(['read_and_close' => true]);
        $u = isset($_SESSION['user_id']) ? one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['user_id']]) : null;
        if (!$u) throw new AppError('Please log in');
        return ['token' => newToken($u)];
    },
    'signup' => function () {
        $official = pick('type', ['Farmer / Livestock Owner', 'Market Official']) === 'Market Official';
        $email = mb_strtolower(text('email'));
        $password = (string) ($GLOBALS['in']['password'] ?? '');
        $name = text('name', 100, true);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new AppError('Enter a valid email address');
        checkPassword($password);
        $place = addressText(text('place_code', 10), text('street', 90)) ?? throw new AppError('Choose the province, municipality and barangay of your permanent address. If you do not see them, update the app.');
        if (one('SELECT 1 AS x FROM users WHERE email = ?', [$email])) throw new AppError('This email already has an account');
        q('INSERT INTO users (place, place_code, street, full_name, email, password, user_type, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$place, text('place_code', 10), text('street', 90) ?: null, $name, $email, password_hash($password, PASSWORD_DEFAULT), $official ? 'admin' : 'user', $official ? 'pending' : 'active']);
        tellNewAccount(lastId());
        return ['official' => $official];
    },
    // The owner has no account, only the reference number and the PIN
    'certificate_once' => fn () => certificateWithPin(strtoupper(text('id')), text('pin', 6)),
    'reset_request' => function () {
        $who = 'reset:' . visitor();
        if (tooManyTries($who)) throw new AppError('Too many requests. Wait 15 minutes.');
        countTry($who);
        $u = one('SELECT id, full_name FROM users WHERE email = ?', [mb_strtolower(text('email', 190, true))]);
        if ($u && !one("SELECT 1 AS x FROM reports WHERE about_id = ? AND title = 'Password reset request' AND done = 0", [$u['id']])) {
            q("INSERT INTO reports (kind, title, detail, about_id) VALUES ('Message', 'Password reset request', ?, ?)", ["{$u['full_name']} asked for a new password. Check their ID first.", $u['id']]);
            foreach (allOfficials() as $o) if ($o !== (int) $u['id']) tellUser($o, 'Password reset request', "{$u['full_name']} asked for a new password. Check their ID first.", '/reports', null, false);
        }
        return []; // the same answer whether or not the account exists
    },
];

$actions = [
    'state' => fn () => [],
    // Asked by the Android app while it is closed
    'ready' => fn () => ($me['user_type'] === 'admin' ? readyCows($me) : ['ready' => [], 'checking' => 0]) + ['notices' => array_values(array_filter(noticesOf((int) $me['id'], 5), fn ($n) => !$n['read'])), 'apk' => appVersion()],
    'notices_read' => function () { readNotices((int) $GLOBALS['me']['id'], (int) text('until')); return []; },
    'history' => fn () => ['history' => historyFor($GLOBALS['me'], array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $GLOBALS['in']))],
    'message_told' => function () { messageTold($GLOBALS['me'], (int) text('id')); return []; },
    'owner_contact' => function () { saveContact($GLOBALS['me'], text('id'), text('email'), text('phone', 40)); return []; },
    'logout' => function () { q('DELETE FROM app_tokens WHERE token_hash = ?', [$GLOBALS['tokenHash']]); return ['bye' => true]; },

    // ---- Registering ----
    'analyze' => fn () => ['result' => lookAtCow((string) ($GLOBALS['in']['photo'] ?? ''), pick('view', VIEWS, 'front'))],
    'read_certificate' => fn () => ['result' => readCertificate((string) ($GLOBALS['in']['photo'] ?? ''), text('type'))],
    'register' => function () {
        global $in, $me, $tokenHash;
        $app = text('app_ref', 40, true);
        // A phone that lost the connection may send the same registration twice.
        $same = one('SELECT cow_id FROM cow_registrations WHERE app_ref = ? AND entered_by = ?', [$app, $me['id']]);
        if ($same) return ['id' => $same['cow_id']];
        $old = null;
        if ($fix = text('fix')) {
            $old = cow($fix);
            if ($old['approval'] !== 'correction') throw new AppError('This registration does not need a correction');
            if ((int) $old['user_id'] !== (int) $me['id'] && (int) $old['entered_by'] !== (int) $me['id']) throw new AppError('You did not submit this registration');
        }
        $photos = is_array($in['photos'] ?? null) ? $in['photos'] : [];
        foreach (VIEWS as $v) if (empty($photos[$v]) && empty($old["{$v}_image"])) throw new AppError('Take all four photos first');
        $breed = pick('breed', ['Brahman', 'Holstein', 'Native']);
        $gender = pick('gender', ['Male', 'Female']);
        $purpose = pick('purpose', ['Breeding', 'Dairy', 'Meat', 'Other'], 'Other');
        $owner = $me['user_type'] === 'user' ? null : text('owner', 150, true);
        // A farmer chosen from the list has an account; anyone else is saved by name.
        $ownerId = $me['user_type'] === 'user' ? $me['id'] : (one("SELECT id FROM users WHERE id = ? AND user_type = 'user'", [text('ownerId')])['id'] ?? null);
        [$email, $phone] = [null, text('phone', 40) ?: null];
        // The decision must reach an owner without an account. An app from before this rule sends no email field:
        // its registration is kept, and the contact is asked before the decision.
        if (!$old && !$ownerId && isset($in['email'])) [$email, $phone] = ownerContact(text('email'), text('phone', 40));
        $sent = [];
        foreach (VIEWS as $v) $sent[$v] = !empty($photos[$v]) ? (string) $photos[$v] : basename($old["{$v}_image"]);
        refuseSecondTime($sent, text('cert', 100), $old ? ((int) $old['user_id'] ?: null) : ($ownerId ? (int) $ownerId : null), (string) ($old ? $old['owner_name'] : $owner), $me['user_type'] === 'admin', (int) ($old['id'] ?? 0),
            ['by' => $me, 'email' => $old ? $old['owner_email'] : $email, 'phone' => $old ? $old['owner_phone'] : $phone]);
        $files = [];
        foreach (VIEWS as $v) $files[$v] = !empty($photos[$v]) ? savePhoto((string) $photos[$v], 'cows') : $old["{$v}_image"];
        $doc = !empty($in['document']) ? savePhoto((string) $in['document'], 'documents', true) : ($old['document_image'] ?? null);
        $status = array_search($purpose, PURPOSES) ?: 'other';
        $fields = [
            'user_id' => $old ? $old['user_id'] : $ownerId, 'cow_breed' => $breed, 'gender' => strtolower($gender) ?: null, 'purpose' => $purpose, 'status' => $status,
            'additional_notes' => "Selected Status: $status\n", 'ai_description' => json_encode(['breed' => $breed, 'gender' => strtolower($gender), 'confidence' => 0]),
            'ai_results' => json_encode(['breed' => $breed, 'gender' => strtolower($gender), 'descriptions' => []]),
            'front_image' => $files['front'], 'back_image' => $files['back'], 'left_image' => $files['left'], 'right_image' => $files['right'], 'document_image' => $doc,
            'certificate_type' => pick('certType', ['Type A', 'Type B']) ?: null, 'certificate_no' => text('cert', 100) ?: null, 'app_ref' => $app, 'entered_by' => $me['id'],
            'approval' => 'pending', 'decision_reason' => null, 'decided_by' => null, 'decided_at' => null,
        ];
        if (!empty($in['document'])) $fields['ocr_results'] = null; // a new paper must be read again
        if (!$old) $fields += ['owner_name' => $ownerId ? null : $owner, 'owner_place' => text('place', 255) ?: ($me['user_type'] === 'user' ? $me['place'] : null),
            'owner_place_code' => !$ownerId && placeOf(text('placeCode', 10)) ? text('placeCode', 10) : null, 'owner_phone' => $phone, 'owner_email' => $email];
        return together(function () use ($fields, $old, $tokenHash, $me) {
            if ($old) {
                q('UPDATE cow_registrations SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($fields))) . ' WHERE id = ?', [...array_values($fields), $old['id']]);
                logAction($me, 'cow', 'Corrected a cow and sent it again', $old['cow_id'], ownerOf($old), ['Status' => ['Needs correction', 'Pending review'], 'Certificate number' => [$old['certificate_no'], $fields['certificate_no']], 'Breed' => [$old['cow_breed'], $fields['cow_breed']]]);
                foreach ($old['decided_by'] ? inCharge($old) : [] as $o) tellUser($o, "{$old['cow_id']} was corrected", 'It was sent again. Look at it when the check is finished.', "/reviews/{$old['cow_id']}", $old['cow_id'], false);
                return ['id' => $old['cow_id']];
            }
            $want = text('id', 50);
            $mine = one('SELECT cow_id FROM reserved_numbers WHERE cow_id = ? AND token_hash = ?', [$want, $tokenHash]);
            $free = $mine && !one('SELECT 1 AS x FROM cow_registrations WHERE cow_id = ?', [$want]);
            $fields['cow_id'] = $free ? $want : newReference();
            $pin = text('pin', 6);
            if (preg_match('/^\d{6}$/', $pin)) $fields['pin_hash'] = password_hash($pin, PASSWORD_DEFAULT);
            q('INSERT INTO cow_registrations (' . implode(', ', array_keys($fields)) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($fields));
            q('DELETE FROM reserved_numbers WHERE cow_id = ?', [$want]);
            tellRegistered($me, $fields['cow_id']);
            return ['id' => $fields['cow_id']];
        });
    },
    'pin_new' => function () {
        global $me;
        $c = cow(text('id'));
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        q('UPDATE cow_registrations SET pin_hash = ?, pin_tries = 0, pin_locked_until = NULL WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $c['id']]);
        logAction($me, 'cow', 'Made a new PIN', $c['cow_id'], ownerOf($c));
        if ((int) $c['user_id'] !== (int) $me['id']) tellOwner($c, "New PIN for {$c['cow_id']}", 'A Market Official made a new PIN. The old PIN no longer works. If you did not ask for it, go to the municipal office.', false);
        return ['pin' => $pin];
    },

    // ---- Looking up ----
    'verify' => fn () => ['cow' => verifyCow(strtoupper(text('id')), $GLOBALS['me'])],

    // ---- Approving ----
    'decide' => function () {
        decideCow($GLOBALS['me'], text('id'), text('status'), text('reason', 250), text('breed'), text('gender'), isset($GLOBALS['in']['description']) ? text('description', 160) : null, !empty($GLOBALS['in']['different']), !empty($GLOBALS['in']['same_cow']));
        return [];
    },

    // ---- Own cows ----
    'set_active' => function () {
        $c = ownCow(text('id'));
        $on = !empty($GLOBALS['in']['active']);
        if (!$on && openTransfer($c)) throw new AppError('Cancel the transfer first');
        q('UPDATE cow_registrations SET record_status = ?, deleted_at = IF(?, NULL, NOW()) WHERE id = ?', [$on ? 'active' : 'inactive', $on ? 1 : 0, $c['id']]);
        if (!$on) q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$c['id']]);
        logAction($GLOBALS['me'], 'cow', 'Changed a cow to ' . ($on ? 'active' : 'inactive'), $c['cow_id'], ownerOf($c), ['Record' => [ucfirst($c['record_status']), $on ? 'Active' : 'Inactive']]);
        return [];
    },
    'marks' => function () {
        global $in, $me;
        need('user', 'admin');
        $c = $me['user_type'] === 'admin' ? cow(text('id')) : ownCow(text('id'));
        $marks = [];
        foreach (array_slice(is_array($in['marks'] ?? null) ? $in['marks'] : [], 0, 60) as $m) {
            if (!in_array($m['tool'] ?? '', ['Brand', 'Scar', 'Cowlick', 'Slit ear'], true) || !in_array($m['side'] ?? '', ['Left', 'Right'], true) || !is_array($m['points'] ?? null)) continue;
            $points = [];
            foreach (array_slice($m['points'], 0, 400) as $p) if (is_array($p) && count($p) === 2) $points[] = [max(0, min(800, (int) $p[0])), max(0, min(573, (int) $p[1]))];
            if ($points) $marks[] = ['tool' => $m['tool'], 'side' => $m['side'], 'points' => $points];
        }
        q('UPDATE cow_registrations SET marks = ? WHERE id = ?', [json_encode($marks), $c['id']]);
        // Patches the AI marked by mistake, for example a shadow, can be taken off the certificate.
        if (is_array($in['wrongPatches'] ?? null)) removePatches((int) $c['id'], $in['wrongPatches']);
        $count = fn (array $all) => implode(', ', array_map(fn ($tool, $n) => "$n $tool", array_keys($n = array_count_values(array_column($all, 'tool'))), $n)) ?: 'None';
        logAction($me, 'cow', 'Changed the marks of a cow', $c['cow_id'], ownerOf($c), ['Marks' => [$count(json_decode($c['marks'] ?? '', true) ?: []), $count($marks)], 'Coat patches taken off' => ['', implode(', ', array_filter((array) ($in['wrongPatches'] ?? []), 'is_string'))]]);
        return [];
    },
    'health_add' => function () {
        global $me;
        need('user', 'admin');
        $c = $me['user_type'] === 'admin' ? cow(text('id')) : ownCow(text('id'));
        $type = pick('type', ['Weight', 'Vaccination', 'Treatment', 'Check-up', 'Note'], 'Note');
        $detail = text('detail', 250, true);
        if ($type === 'Weight' && !((float) $detail > 0)) throw new AppError('Enter the weight in kg');
        $date = DateTime::createFromFormat('!Y-m-d', text('date'));
        if (!$date || $date > new DateTime()) throw new AppError('Choose a date that is not in the future');
        q('INSERT INTO health_records (cow_registration_id, type, detail, record_date, added_by) VALUES (?, ?, ?, ?, ?)', [$c['id'], $type, $type === 'Weight' ? (float) $detail : $detail, $date->format('Y-m-d'), $me['id']]);
        logAction($me, 'cow', 'Added a health record', $c['cow_id'], ownerOf($c), [$type => ['', $detail . ($type === 'Weight' ? ' kg' : '')]]);
        return [];
    },

    // ---- Transfers: the buyer accepts, then a Market Official approves ----
    'transfer_start' => function () {
        global $me;
        need('user');
        $buyer = one("SELECT * FROM users WHERE email = ? AND user_type = 'user' AND status = 'active'", [mb_strtolower(text('email', 190, true))]);
        if (!$buyer) throw new AppError('No farmer account uses this email');
        if ((int) $buyer['id'] === (int) $me['id']) throw new AppError('You already own this cow');
        return together(function () use ($me, $buyer) {
            q('SELECT id FROM cow_registrations WHERE cow_id = ? FOR UPDATE', [text('id')]);
            $c = ownCow(text('id'));
            if ($c['record_status'] !== 'active') throw new AppError('Only active cows can be transferred');
            if (openTransfer($c)) throw new AppError('This cow already has a transfer');
            q('INSERT INTO transfers (cow_registration_id, seller_id, buyer_id, price) VALUES (?, ?, ?, ?)', [$c['id'], $me['id'], $buyer['id'], max(0, (float) text('price'))]);
            $no = sprintf('TRF-%s-%03d', date('Y'), lastId());
            logAction($me, 'transfer', 'Started a transfer', $c['cow_id'], "$no, to {$buyer['full_name']}");
            tellUser((int) $buyer['id'], "{$me['full_name']} wants to transfer a cow to you", "Look at {$c['cow_id']}, then accept or decline. A Market Official approves it after you accept.", "/transfers/$no", $c['cow_id']);
            return ['transfer' => $no];
        });
    },
    'transfer_answer' => function () {
        global $me;
        $answer = pick('answer', ['accept', 'decline', 'cancel', 'approve', 'reject']);
        return together(function () use ($me, $answer) {
            $t = one('SELECT * FROM transfers WHERE id = ? FOR UPDATE', [text('no')]);
            if (!$t) throw new AppError('Transfer not found');
            $id = (int) $me['id'];
            $seller = (int) $t['seller_id'] === $id;
            $buyer = (int) $t['buyer_id'] === $id;
            $can = [
                'accept' => $buyer && $t['status'] === 'buyer', 'decline' => $buyer && $t['status'] === 'buyer',
                'cancel' => $seller && in_array($t['status'], ['buyer', 'official']),
                'approve' => $me['user_type'] === 'admin' && !$seller && !$buyer && $t['status'] === 'official',
                'reject' => $me['user_type'] === 'admin' && !$seller && !$buyer && $t['status'] === 'official',
            ][$answer] ?? false;
            if (!$can) throw new AppError('This transfer cannot be changed by you now');
            $new = ['accept' => 'official', 'decline' => 'rejected', 'cancel' => 'cancelled', 'approve' => 'completed', 'reject' => 'rejected'][$answer];
            $official = in_array($answer, ['approve', 'reject']);
            q('UPDATE transfers SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ?', [$new, $official ? $id : null, $t['id']]);
            tellTransfer($me, $t, $answer, TRANSFERS[$new]);
            if ($answer === 'approve') {
                $c = one(COW . ' WHERE c.id = ? FOR UPDATE', [$t['cow_registration_id']]);
                if ((int) $c['user_id'] !== (int) $t['seller_id'] || $c['record_status'] !== 'active') throw new AppError('The seller no longer owns this cow');
                if (!one("SELECT 1 AS x FROM ownership_history WHERE cow_registration_id = ? AND transfer_type <> 'status_change'", [$c['id']])) {
                    q("INSERT INTO ownership_history (cow_registration_id, user_id, owner_name, start_date) VALUES (?, ?, ?, ?)", [$c['id'], $c['user_id'], ownerOf($c), $c['registered_at']]);
                }
                q('UPDATE ownership_history SET is_current = 0, end_date = NOW() WHERE cow_registration_id = ? AND is_current = 1', [$c['id']]);
                q("INSERT INTO ownership_history (cow_registration_id, user_id, owner_name, transfer_type, transfer_date, start_date, is_current) SELECT ?, id, full_name, 'transfer', NOW(), NOW(), 1 FROM users WHERE id = ?", [$c['id'], $t['buyer_id']]);
                // The old owner's PIN and address stop working for the new owner's cow.
                q('UPDATE cow_registrations SET user_id = ?, owner_name = NULL, owner_place = NULL, owner_place_code = NULL, owner_phone = NULL, owner_email = NULL, pin_hash = NULL WHERE id = ?', [$t['buyer_id'], $c['id']]);
                q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$c['id']]);
            }
            return [];
        });
    },

    // ---- Market ----
    'listing_add' => function () {
        global $me;
        need('user');
        $c = ownCow(text('id'));
        if ($c['record_status'] !== 'active' || openTransfer($c) || one('SELECT 1 AS x FROM listings WHERE cow_registration_id = ? AND active = 1', [$c['id']])) throw new AppError('This cow cannot be listed now');
        $price = (float) text('price');
        if ($price <= 0 || $price > 99999999) throw new AppError('Enter the price');
        q('INSERT INTO listings (cow_registration_id, seller_id, title, price, age, weight, city, province) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$c['id'], $me['id'], $c['cow_breed'] . (genderOf($c) === 'Male' ? ' bull' : ' cow'), $price, text('age', 40, true), text('weight', 30, true) . ' kg', text('city', 100, true), text('province', 100)]);
        $no = lastId();
        logAction($me, 'market', 'Listed a cow for sale', $c['cow_id'], '', ['Price' => ['', number_format($price)]]);
        return ['listing' => (string) $no];
    },
    'listing_remove' => function () {
        global $me;
        if (q('UPDATE listings SET active = 0 WHERE id = ? AND seller_id = ? AND active = 1', [text('id'), $me['id']]) === 1) logAction($me, 'market', 'Removed a listing', one('SELECT c.cow_id FROM listings l JOIN cow_registrations c ON c.id = l.cow_registration_id WHERE l.id = ?', [text('id')])['cow_id']);
        return [];
    },
    'listing_save' => function () {
        global $me, $in;
        if (empty($in['on'])) q('DELETE FROM saved_listings WHERE user_id = ? AND listing_id = ?', [$me['id'], text('id')]);
        elseif (one('SELECT 1 AS x FROM listings WHERE id = ?', [text('id')])) q('INSERT IGNORE INTO saved_listings (user_id, listing_id) VALUES (?, ?)', [$me['id'], text('id')]);
        return [];
    },
    'chat_send' => function () {
        global $me;
        need('user');
        $body = text('text', 2000, true);
        if ($chat = text('chat')) {
            $h = one('SELECT id FROM chats WHERE id = ? AND (buyer_id = ? OR seller_id = ?)', [$chat, $me['id'], $me['id']]);
        } else {
            $l = one('SELECT id, seller_id FROM listings WHERE id = ? AND active = 1 AND seller_id <> ?', [text('listing'), $me['id']]);
            if ($l) q('INSERT IGNORE INTO chats (listing_id, buyer_id, seller_id) VALUES (?, ?, ?)', [$l['id'], $me['id'], $l['seller_id']]);
            $h = $l ? one('SELECT id FROM chats WHERE listing_id = ? AND buyer_id = ?', [$l['id'], $me['id']]) : null;
        }
        if (!$h) throw new AppError('This chat is not available');
        q('INSERT INTO chat_messages (chat_id, user_id, body) VALUES (?, ?, ?)', [$h['id'], $me['id'], $body]);
        return ['chat' => (string) $h['id']];
    },
    'report_listing' => function () {
        global $me;
        $l = one('SELECT * FROM listings WHERE id = ?', [text('id')]) ?: throw new AppError('Listing not found');
        if (!one('SELECT 1 AS x FROM reports WHERE by_id = ? AND about_id = ? AND title = ? AND done = 0', [$me['id'], $l['seller_id'], "Listing: {$l['title']}"])) {
            q("INSERT INTO reports (kind, title, detail, by_id, about_id) VALUES ('Report', ?, 'Reported from the listing page.', ?, ?)", ["Listing: {$l['title']}", $me['id'], $l['seller_id']]);
            logAction($me, 'market', 'Reported a listing', null, $l['title']);
            foreach (allOfficials() as $o) tellUser($o, 'A listing was reported', $l['title'], '/reports', null, false);
        }
        return [];
    },

    // ---- Linking a cow that an official registered ----
    'claim' => function () {
        global $me;
        need('user');
        $c = one('SELECT * FROM cow_registrations WHERE cow_id = ?', [strtoupper(text('id'))]);
        if (!$c || $c['user_id']) throw new AppError($c && (int) $c['user_id'] === (int) $me['id'] ? 'This cow is already in My Cows' : 'No unlinked cow has this number');
        if (!one("SELECT 1 AS x FROM claims WHERE user_id = ? AND cow_registration_id = ? AND status = 'waiting'", [$me['id'], $c['id']])) {
            q('INSERT INTO claims (user_id, cow_registration_id) VALUES (?, ?)', [$me['id'], $c['id']]);
            logAction($me, 'cow', 'Asked to link a cow', $c['cow_id'], (string) $c['owner_name']);
            foreach (inCharge($c) as $o) tellUser($o, "{$me['full_name']} asks for {$c['cow_id']}", "It is recorded for {$c['owner_name']}. Check the receipt and the ID before you accept.", "/owners/u{$me['id']}", $c['cow_id'], false);
        }
        return [];
    },
    'claim_answer' => function () {
        global $me, $in;
        need('admin');
        return together(function () use ($me, $in) {
            $m = one("SELECT * FROM claims WHERE id = ? AND status = 'waiting' FOR UPDATE", [text('no')]) ?: throw new AppError('This request was already answered');
            $yes = !empty($in['yes']);
            if ($yes && q('UPDATE cow_registrations SET user_id = ?, owner_name = NULL WHERE id = ? AND user_id IS NULL', [$m['user_id'], $m['cow_registration_id']]) !== 1) throw new AppError('This cow already has an account');
            if ($yes) q('UPDATE ownership_history SET user_id = ? WHERE cow_registration_id = ? AND is_current = 1 AND user_id IS NULL', [$m['user_id'], $m['cow_registration_id']]);
            q('UPDATE claims SET status = ?, decided_by = ? WHERE id = ?', [$yes ? 'accepted' : 'declined', $me['id'], $m['id']]);
            $c = one(COW . ' WHERE c.id = ?', [$m['cow_registration_id']]);
            $farmer = one('SELECT full_name FROM users WHERE id = ?', [$m['user_id']])['full_name'];
            logAction($me, 'cow', $yes ? 'Linked a cow to an account' : 'Declined a request to link a cow', $c['cow_id'], $farmer, $yes ? ['Owner' => ['No account', $farmer]] : []);
            tellUser((int) $m['user_id'], $yes ? "{$c['cow_id']} is now in My Cows" : "Your request for {$c['cow_id']} was declined", $yes ? 'A Market Official linked it to your account.' : 'Bring your receipt and your ID to the municipal office.', $yes ? "/cows/{$c['cow_id']}" : '', $c['cow_id']);
            return [];
        });
    },

    // ---- Market Officials ----
    'user_status' => function () { setUserStatus($GLOBALS['me'], (int) text('id'), text('status')); return []; },
    'official_add' => fn () => ['password' => addOfficial($GLOBALS['me'], text('name', 100), text('email'))],
    'password_reset' => fn () => ['password' => newPasswordFor($GLOBALS['me'], (int) text('id'))],
    'report_done' => function () {
        need('admin');
        if (q('UPDATE reports SET done = 1 WHERE id = ? AND done = 0', [text('id')]) === 1) logAction($GLOBALS['me'], 'account', 'Finished a report or message', null, one('SELECT title FROM reports WHERE id = ?', [text('id')])['title']);
        return [];
    },

    // ---- Account ----
    'profile' => function () {
        global $me, $in;
        $email = mb_strtolower(text('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new AppError('Enter a valid email address');
        if (one('SELECT 1 AS x FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])) throw new AppError('Another account uses this email');
        // Apps from before the address lists send only a text. It never replaces an address with a barangay.
        [$place, $code, $street] = [$me['place'], $me['place_code'], $me['street']];
        if (isset($in['place_code'])) {
            [$code, $street] = [text('place_code', 10), text('street', 90) ?: null];
            $place = addressText($code, (string) $street) ?? throw new AppError('Choose the province, municipality and barangay of your permanent address');
        } elseif (!$code) $place = text('place') ?: null;
        q('UPDATE users SET full_name = ?, email = ?, phone = ?, place = ?, place_code = ?, street = ? WHERE id = ?', [text('name', 100, true), $email, text('phone', 40) ?: null, $place, $code, $street, $me['id']]);
        logAction($me, 'account', 'Changed their profile', null, '', ['Name' => [$me['full_name'], text('name', 100)], 'Email' => [$me['email'], $email], 'Mobile number' => [$me['phone'], text('phone', 40)], 'Address' => [$me['place'], $place], 'Photo' => ['', !empty($in['photo']) ? 'New photo' : '']]);
        if (!empty($in['photo'])) q('UPDATE users SET profile_picture = ? WHERE id = ?', [savePhoto((string) $in['photo'], 'profile_pictures'), $me['id']]);
        return [];
    },
    'password' => function () {
        global $me, $in, $tokenHash;
        if (tooManyTries('pw:' . $me['id'])) throw new AppError('Too many wrong tries. Wait 15 minutes.');
        if (!password_verify((string) ($in['old'] ?? ''), $me['password'])) { countTry('pw:' . $me['id']); throw new AppError('The current password is wrong'); }
        checkPassword((string) ($in['new'] ?? ''));
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash((string) $in['new'], PASSWORD_DEFAULT), $me['id']]);
        logAction($me, 'account', 'Changed their password');
        q('DELETE FROM app_tokens WHERE user_id = ? AND token_hash <> ?', [$me['id'], $tokenHash]); // other phones must log in again
        return [];
    },
];

try {
    $action = is_string($in['action'] ?? null) ? $in['action'] : '';
    if (isset($open[$action])) {
        $data = $open[$action]();
        if (!isset($data['token'])) send(['ok' => true] + $data);
        $tokenHash = hash('sha256', $data['token']);
        $me = one('SELECT u.* FROM app_tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ?', [$tokenHash]);
        send(['ok' => true] + $data + ['state' => appState($me), 'numbers' => numbersFor($tokenHash)]);
    }
    if (!$me) send(['ok' => false, 'login' => true, 'error' => 'Please log in again'], 401);
    if (!isset($actions[$action])) send(['ok' => false, 'error' => 'Unknown action'], 400);
    $data = $actions[$action]();
    if (isset($data['bye'])) send(['ok' => true]);
    q('UPDATE app_tokens SET last_used = NOW() WHERE token_hash = ?', [$tokenHash]);
    $extra = in_array($action, ['ready', 'history', 'analyze', 'read_certificate', 'verify'], true) ? []
        : ['state' => appState(one('SELECT * FROM users WHERE id = ?', [$me['id']]))] + (in_array($action, ['state', 'register'], true) ? ['numbers' => numbersFor($tokenHash)] : []);
    send(['ok' => true] + $data + $extra);
} catch (AppError $e) {
    send(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('InCOWgnito API: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    send(['ok' => false, 'error' => 'Something went wrong on the server'], 500);
}
