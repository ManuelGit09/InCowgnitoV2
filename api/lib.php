<?php
/** Rules and data shared by the app API and the website. Access is always checked here, on the server. */
require_once __DIR__ . '/../includes/db.php';

class AppError extends Exception {}
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/places.php';

function q(string $sql, array $args = [])
{
    global $conn;
    $st = mysqli_prepare($conn, $sql);
    if (!$st) throw new RuntimeException(mysqli_error($conn));
    if ($args) mysqli_stmt_bind_param($st, str_repeat('s', count($args)), ...$args);
    if (!mysqli_stmt_execute($st)) throw new RuntimeException(mysqli_stmt_error($st), mysqli_stmt_errno($st));
    $result = mysqli_stmt_get_result($st);
    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : mysqli_stmt_affected_rows($st);
}
function one(string $sql, array $args = []) { return q($sql, $args)[0] ?? null; }
function lastId(): int { global $conn; return (int) mysqli_insert_id($conn); }

/** Runs everything or nothing */
function together(callable $work)
{
    global $conn;
    mysqli_begin_transaction($conn);
    try { $result = $work(); mysqli_commit($conn); return $result; }
    catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
}

const ROLES = ['user' => 'farmer', 'admin' => 'official'];
const TYPES = ['user' => 'Farmer / Livestock Owner', 'admin' => 'Market Official'];
const APPROVALS = ['pending' => 'Pending review', 'correction' => 'Needs correction', 'rejected' => 'Rejected'];
const TRANSFERS = ['buyer' => 'Waiting for buyer', 'official' => 'Waiting for official', 'completed' => 'Completed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];
const PURPOSES = ['breeding' => 'Breeding', 'dairy' => 'Dairy', 'slaughter' => 'Meat', 'other' => 'Other', 'caring' => 'Caring', 'auction' => 'Auction', 'buy_sell' => 'Buy and sell'];
const VIEWS = ['front', 'back', 'left', 'right'];
const COW = "SELECT c.*, u.full_name AS user_name, u.place AS user_place, u.place_code AS user_place_code, u.phone AS user_phone, u.email AS user_email, e.full_name AS entered_name, d.full_name AS decided_name
    FROM cow_registrations c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN users e ON e.id = COALESCE(c.entered_by, c.user_id) LEFT JOIN users d ON d.id = c.decided_by";

function siteUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || str_ends_with($_SERVER['HTTP_HOST'] ?? '', '.ts.net');
    // SITE_URL can be set when the website has a real address. It is printed in every QR code.
    return getenv('SITE_URL') ?: ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/incowgnito/';
}
/** The address printed in QR codes. "localhost" works only on this PC, so a phone gets the address of this PC on the network. */
function publicUrl(): string
{
    // The online address, set in .htaccess. The automatic check runs outside Apache, so it reads the file.
    if ($online = getenv('PUBLIC_URL')) return $online;
    if (preg_match('/^SetEnv\s+PUBLIC_URL\s+"?([^"\s]+)/m', (string) @file_get_contents(__DIR__ . '/../.htaccess'), $m)) return $m[1];
    $url = siteUrl();
    if (!in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true)) return $url;
    $s = @stream_socket_client('udp://192.0.2.1:9'); // nothing is sent; Windows only picks the network
    $ip = $s ? preg_replace('/:\d+$/', '', (string) stream_socket_get_name($s, false)) : '';
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($ip, '127.') ? "http://$ip/incowgnito/" : $url;
}
function day(?string $date): string { return $date ? date('j M Y', strtotime($date)) : ''; }
function cowStatus(array $c): string { return APPROVALS[$c['approval']] ?? ucfirst($c['record_status']); }
function ownerOf(array $c): string { return $c['user_name'] ?? $c['owner_name'] ?? 'Unknown'; }
function genderOf(array $c): string
{
    $g = $c['gender'] ?: (json_decode($c['ai_description'] ?? '', true)['gender'] ?? '');
    return in_array(strtolower($g), ['male', 'female']) ? ucfirst(strtolower($g)) : '';
}
function purposeOf(array $c): string { return $c['purpose'] ?: (PURPOSES[$c['status']] ?? ucfirst(str_replace('_', ' ', $c['status'] ?? ''))); }
function photosOf(array $c): array
{
    $out = [];
    foreach (VIEWS as $v) if (!empty($c["{$v}_image"])) $out[$v] = siteUrl() . 'uploads/cows/' . rawurlencode(basename($c["{$v}_image"]));
    return $out;
}
function certificateNo(array $c): string
{
    $read = (string) (json_decode($c['ocr_results'] ?? '', true)['top_right_btg_number'] ?? '');
    return $c['certificate_no'] ?: (in_array($read, ['HINDI NAKITA', 'N/A'], true) ? '' : $read);
}

/** What an owner or a Market Official may see about a cow */
function cowView(array $c, array $history, array $health): array
{
    $done = $c['approval'] === 'approved';
    $rows = array_map(fn ($h) => [
        'name' => $h['full_name'] ?? $h['owner_name'] ?? 'Unknown', 'date' => day($h['start_date']),
        'how' => $h['transfer_type'] === 'transfer' ? 'Transferred' : 'Registered',
    ], $history);
    if (!$rows) $rows = [['name' => ownerOf($c), 'date' => day($c['registered_at']), 'how' => 'Registered']];
    foreach ($rows as $i => &$r) $r['role'] = $i ? 'Previous owner' : 'Current owner';
    unset($r);
    return [
        'id' => $c['cow_id'], 'breed' => $c['cow_breed'] ?? '', 'gender' => genderOf($c), 'purpose' => purposeOf($c), 'status' => cowStatus($c),
        'photos' => photosOf($c), 'owner' => ownerOf($c), 'ownerId' => $c['user_id'] ? (int) $c['user_id'] : null,
        'place' => ownerPlace($c), 'placeCode' => $c['user_id'] ? ($c['user_place_code'] ?? '') : ($c['owner_place_code'] ?? ''), 'enteredBy' => $c['entered_name'] ?? '', 'enteredById' => (int) ($c['entered_by'] ?? $c['user_id']),
        'date' => day($c['registered_at']), 'at' => strtotime($c['registered_at']) * 1000, 'cert' => certificateNo($c), 'certType' => $c['certificate_type'] ?? '',
        'document' => $c['document_image'] ? siteUrl() . 'uploads/documents/' . rawurlencode(basename($c['document_image'])) : null,
        'reason' => $done ? null : $c['decision_reason'], 'decidedBy' => $c['decided_name'], 'decidedAt' => $c['decided_at'] ? strtotime($c['decided_at']) * 1000 : null,
        'marks' => json_decode($c['marks'] ?? '', true) ?: [], 'coat' => coatOf($c), 'description' => descriptionOf($c), 'history' => $rows,
        'health' => array_map(fn ($h) => ['type' => $h['type'], 'detail' => $h['detail'], 'date' => $h['record_date']], $health),
        'hasPin' => !empty($c['pin_hash']),
    ];
}

/** The address of the account comes first, because the owner keeps it up to date. */
function ownerPlace(array $c): string { return (string) (!empty($c['user_place_code']) ? $c['user_place'] : ($c['owner_place'] ?: ($c['user_place'] ?? ''))); }

function groupBy(array $rows, string $key): array { $out = []; foreach ($rows as $r) $out[$r[$key]][] = $r; return $out; }

function meView(array $u): array
{
    $photo = $u['profile_picture'] ?? '';
    $has = $photo && !str_starts_with($photo, 'default') && is_file(__DIR__ . '/../uploads/profile_pictures/' . basename($photo));
    return ['id' => (int) $u['id'], 'role' => ROLES[$u['user_type']], 'name' => $u['full_name'], 'email' => $u['email'], 'type' => TYPES[$u['user_type']],
        'phone' => $u['phone'] ?? '', 'place' => $u['place'] ?? '', 'placeCode' => $u['place_code'] ?? '', 'street' => $u['street'] ?? '', 'since' => date('F Y', strtotime($u['created_at'])),
        'photo' => $has ? siteUrl() . 'uploads/profile_pictures/' . rawurlencode(basename($photo)) : null];
}

/** Everything this person may see. The app keeps the last copy for offline use. */
function appState(array $me): array
{
    $id = $me['id'];
    $team = $me['user_type'] !== 'user';
    $official = $me['user_type'] === 'admin';
    $cows = $team ? q(COW . ' ORDER BY c.registered_at DESC, c.id DESC') : q(COW . ' WHERE c.user_id = ? ORDER BY c.registered_at DESC, c.id DESC', [$id]);
    $history = $health = [];
    $doubles = $team ? duplicateMap() : [];
    if ($cows) {
        $in = implode(',', array_map(fn ($c) => (int) $c['id'], $cows));
        $history = groupBy(q("SELECT h.*, u.full_name FROM ownership_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.cow_registration_id IN ($in) AND h.transfer_type <> 'status_change' ORDER BY h.start_date DESC, h.id DESC"), 'cow_registration_id');
        $health = groupBy(q("SELECT * FROM health_records WHERE cow_registration_id IN ($in) ORDER BY record_date DESC, id DESC"), 'cow_registration_id');
    }
    $state = ['me' => meView($me), 'server' => onServerPc(), 'verifyUrl' => publicUrl() . 'verify.php?id=', 'apk' => appVersion(),
        'cows' => array_map(fn ($c) => cowView($c, $history[$c['id']] ?? [], $health[$c['id']] ?? [])
            // Only officials see the other registration, because it can belong to somebody else.
            + ($team ? ['check' => checkView($c), 'contact' => ['email' => $c['owner_email'], 'phone' => $c['owner_phone']]] : []) + (isset($doubles[$c['id']]) ? ['duplicates' => array_map(fn ($d) => ['id' => $d['cow_id'], 'approved' => $d['approval'] === 'approved', 'why' => $d['why']], duplicatesOf($c, $doubles))] : []), $cows),
        'notices' => noticesOf((int) $id, 30), 'messages' => $team ? messagesOut() : [], 'mail' => mailReady(),
        'transfers' => [], 'listings' => [], 'saved' => [], 'chats' => [], 'users' => [], 'reports' => [], 'owners' => [], 'claims' => [], 'verifiedThisWeek' => 0];

    $sql = 'SELECT t.*, c.cow_id, c.cow_breed, s.full_name AS seller, b.full_name AS buyer, d.full_name AS decided FROM transfers t JOIN cow_registrations c ON c.id = t.cow_registration_id
        JOIN users s ON s.id = t.seller_id JOIN users b ON b.id = t.buyer_id LEFT JOIN users d ON d.id = t.decided_by';
    $rows = $official ? q("$sql ORDER BY t.id DESC") : q("$sql WHERE t.seller_id = ? OR t.buyer_id = ? ORDER BY t.id DESC", [$id, $id]);
    $state['transfers'] = array_map(fn ($t) => ['id' => sprintf('TRF-%s-%03d', substr($t['created_at'], 0, 4), $t['id']), 'no' => (int) $t['id'], 'cow' => $t['cow_id'], 'breed' => $t['cow_breed'] ?? '',
        'from' => $t['seller'], 'fromId' => (int) $t['seller_id'], 'to' => $t['buyer'], 'toId' => (int) $t['buyer_id'], 'price' => (float) $t['price'], 'date' => day($t['created_at']),
        'at' => strtotime($t['created_at']) * 1000, 'status' => TRANSFERS[$t['status']], 'decidedBy' => $t['decided'], 'decidedAt' => $t['decided_at'] ? strtotime($t['decided_at']) * 1000 : null], $rows);
    if (!$team) {
        $rows = q("SELECT l.*, c.cow_id, c.cow_breed, c.gender, c.ai_description, c.front_image, c.back_image, c.left_image, c.right_image, u.full_name FROM listings l
            JOIN cow_registrations c ON c.id = l.cow_registration_id JOIN users u ON u.id = l.seller_id
            WHERE l.active = 1 AND c.approval = 'approved' AND c.record_status = 'active' AND c.user_id = l.seller_id AND u.status = 'active' ORDER BY l.id DESC");
        $state['listings'] = array_map(fn ($l) => ['id' => (string) $l['id'], 'cow' => $l['cow_id'], 'seller' => $l['full_name'], 'sellerId' => (int) $l['seller_id'], 'title' => $l['title'], 'breed' => $l['cow_breed'],
            'gender' => genderOf($l), 'price' => (float) $l['price'], 'age' => $l['age'], 'weight' => $l['weight'], 'city' => $l['city'], 'province' => $l['province'], 'photos' => photosOf($l)], $rows);
        $state['saved'] = array_map(fn ($s) => (string) $s['listing_id'], q('SELECT listing_id FROM saved_listings WHERE user_id = ?', [$id]));
        $chats = q('SELECT h.*, l.title, b.full_name AS buyer, s.full_name AS seller FROM chats h JOIN listings l ON l.id = h.listing_id JOIN users b ON b.id = h.buyer_id JOIN users s ON s.id = h.seller_id WHERE h.buyer_id = ? OR h.seller_id = ?', [$id, $id]);
        $texts = $chats ? groupBy(q('SELECT * FROM chat_messages WHERE chat_id IN (' . implode(',', array_column($chats, 'id')) . ') ORDER BY id'), 'chat_id') : [];
        $state['chats'] = array_map(fn ($h) => ['id' => (string) $h['id'], 'listing' => (string) $h['listing_id'], 'title' => $h['title'], 'name' => (int) $h['buyer_id'] === (int) $id ? $h['seller'] : $h['buyer'],
            'messages' => array_map(fn ($m) => ['own' => (int) $m['user_id'] === (int) $id, 'text' => $m['body'], 'time' => date('g:i A', strtotime($m['created_at'])), 'day' => day($m['created_at']), 'at' => strtotime($m['created_at'])], $texts[$h['id']] ?? [])], $chats);
        usort($state['chats'], fn ($a, $b) => (end($b['messages'])['at'] ?? 0) <=> (end($a['messages'])['at'] ?? 0));
        $state['claims'] = array_map(fn ($c) => $c['cow_id'], q("SELECT c.cow_id FROM claims m JOIN cow_registrations c ON c.id = m.cow_registration_id WHERE m.user_id = ? AND m.status = 'waiting'", [$id]));
    } else {
        $claims = groupBy(q("SELECT m.id, m.user_id, c.cow_id, c.owner_name FROM claims m JOIN cow_registrations c ON c.id = m.cow_registration_id WHERE m.status = 'waiting'"), 'user_id');
        foreach (q("SELECT * FROM users WHERE user_type = 'user' ORDER BY full_name") as $u) {
            $state['owners'][] = ['key' => 'u' . $u['id'], 'id' => (int) $u['id'], 'name' => $u['full_name'], 'place' => $u['place'] ?? '', 'phone' => $u['phone'] ?? '', 'email' => $u['email'], 'account' => true,
                'claims' => array_map(fn ($m) => ['id' => (int) $m['id'], 'cow' => $m['cow_id'], 'owner' => $m['owner_name']], $claims[$u['id']] ?? [])];
        }
        foreach (q('SELECT owner_name, MAX(owner_place) AS place, MAX(owner_place_code) AS code, MAX(owner_phone) AS phone, MAX(owner_email) AS email FROM cow_registrations WHERE user_id IS NULL AND owner_name IS NOT NULL GROUP BY owner_name') as $o) {
            $state['owners'][] = ['key' => 'n' . $o['owner_name'], 'id' => null, 'name' => $o['owner_name'], 'place' => $o['place'] ?? '', 'placeCode' => $o['code'] ?? '', 'phone' => $o['phone'] ?? '', 'email' => $o['email'] ?? '', 'account' => false, 'claims' => []];
        }
    }
    if ($official) {
        $state['users'] = array_map(fn ($u) => ['id' => (int) $u['id'], 'name' => $u['full_name'], 'email' => $u['email'], 'type' => TYPES[$u['user_type']],
            'status' => ['active' => 'Active', 'pending' => 'For approval', 'suspended' => 'Suspended'][$u['status']]], q("SELECT * FROM users ORDER BY status = 'pending' DESC, full_name"));
        $state['reports'] = array_map(fn ($r) => ['id' => (int) $r['id'], 'kind' => $r['kind'], 'title' => $r['title'], 'detail' => $r['detail'], 'by' => $r['by_name'] ?? 'Visitor', 'about' => $r['about_name'], 'aboutId' => $r['about_id'] ? (int) $r['about_id'] : null,
            'date' => day($r['created_at']), 'done' => (bool) $r['done']], q('SELECT r.*, b.full_name AS by_name, a.full_name AS about_name FROM reports r LEFT JOIN users b ON b.id = r.by_id LEFT JOIN users a ON a.id = r.about_id ORDER BY r.id DESC LIMIT 200'));
        $state['verifiedThisWeek'] = (int) one('SELECT COUNT(*) AS n FROM verifications WHERE at > NOW() - INTERVAL 7 DAY')['n'];
    }
    return $state;
}

/** The version of the Android app that can be downloaded, or 0 */
function appVersion(): int { return (int) @file_get_contents(__DIR__ . '/../download/version.txt'); }

/** The office where every registration of this system is made and approved */
const REGISTRY_PLACE = 'Padre Garcia, Batangas';

/** What a reference number or QR code shows: if the cow is registered and verified, its purpose, and where and when. Only the owner and officials also see who and which cow. */
function verifyCow(string $id, ?array $me): ?array
{
    $c = one(COW . ' WHERE c.cow_id = ?', [$id]);
    if (!$c) return null;
    $own = $me && $c['user_id'] && (int) $c['user_id'] === (int) $me['id'];
    $full = $own || ($me && $me['user_type'] !== 'user');
    $out = ['id' => $c['cow_id'], 'status' => cowStatus($c), 'registered' => $c['approval'] === 'approved', 'own' => $own, 'full' => $full,
        'purpose' => purposeOf($c), 'where' => REGISTRY_PLACE, 'date' => day($c['registered_at'])];
    if ($full) $out += ['owner' => ownerOf($c), 'cert' => certificateNo($c), 'breed' => $c['cow_breed'] ?? '', 'gender' => genderOf($c), 'photos' => photosOf($c)];
    if ($out['registered']) q('INSERT INTO verifications (cow_registration_id, user_id) VALUES (?, ?)', [$c['id'], $me['id'] ?? null]);
    return $out;
}

/** The PIN of the owner opens the certificate one time, without an account. Then the PIN is gone. Five wrong tries lock it for 15 minutes. */
function certificateWithPin(string $id, string $pin): array
{
    $c = one(COW . ' WHERE c.cow_id = ?', [$id]);
    if (!$c || $c['approval'] !== 'approved') throw new AppError('This cow is not registered yet, so it has no certificate');
    if ($c['pin_locked_until'] && strtotime($c['pin_locked_until']) > time()) throw new AppError('Too many wrong tries. Wait 15 minutes.');
    if (!$c['pin_hash']) throw new AppError('The PIN was already used, or no PIN was made. Ask a Market Official for a new PIN.');
    if (!password_verify($pin, $c['pin_hash'])) {
        q('UPDATE cow_registrations SET pin_locked_until = IF(pin_tries >= 4, NOW() + INTERVAL 15 MINUTE, NULL), pin_tries = IF(pin_tries >= 4, 0, pin_tries + 1) WHERE id = ?', [$c['id']]);
        throw new AppError('Wrong PIN');
    }
    $history = q("SELECT h.*, u.full_name FROM ownership_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.cow_registration_id = ? AND h.transfer_type <> 'status_change' ORDER BY h.start_date DESC, h.id DESC", [$c['id']]);
    $keep = ['id', 'owner', 'breed', 'gender', 'status', 'purpose', 'date', 'place', 'description', 'marks', 'coat', 'photos', 'history']; // only what is printed
    $cow = array_intersect_key(cowView($c, $history, []), array_flip($keep));
    together(function () use ($c) {
        // Two people with the same PIN at the same moment: only the first one gets the certificate.
        $used = q('UPDATE cow_registrations SET pin_hash = NULL, pin_tries = 0, pin_locked_until = NULL WHERE id = ? AND pin_hash = ?', [$c['id'], $c['pin_hash']]);
        if ($used !== 1) throw new AppError('The PIN was already used. Ask a Market Official for a new PIN.');
        logAction([], 'cow', 'Opened the certificate with the PIN', $c['cow_id'], ownerOf($c));
        tellOwner($c, "The PIN of {$c['cow_id']} was used", 'Its certificate was opened for printing, and the PIN no longer works. If this was not you, go to the municipal office.', false);
    });
    return ['cow' => $cow, 'verifyUrl' => publicUrl() . 'verify.php?id='];
}

/** A free COW-2026-0000 number that no cow and no phone is using */
function newReference(): string
{
    for ($i = 0; $i < 200; $i++) {
        $id = sprintf('COW-%s-%04d', date('Y'), random_int(0, 9999));
        if (!one('SELECT 1 AS x FROM cow_registrations WHERE cow_id = ? UNION SELECT 1 FROM reserved_numbers WHERE cow_id = ?', [$id, $id])) return $id;
    }
    throw new AppError('No reference numbers are left for this year');
}

/** Ten wrong tries in 15 minutes stops more guessing */
function tooManyTries(string $who): bool { return one('SELECT COUNT(*) AS n FROM login_attempts WHERE who = ? AND at > NOW() - INTERVAL 15 MINUTE', [$who])['n'] >= 10; }
function countTry(string $who): void { q('INSERT INTO login_attempts (who) VALUES (?)', [$who]); q('DELETE FROM login_attempts WHERE at < NOW() - INTERVAL 1 DAY'); }

/** Finds the account, or explains why it cannot be used */
function checkLogin(string $email, string $password): array
{
    $email = mb_strtolower(trim($email));
    $keys = ['mail:' . $email];
    if (tooManyTries($keys[0])) throw new AppError('Too many wrong tries. Wait 15 minutes.');
    $u = one('SELECT * FROM users WHERE email = ?', [$email]);
    if (!$u || !password_verify($password, $u['password'])) { countTry($keys[0]); throw new AppError('Wrong email or password'); }
    if ($u['status'] === 'pending') throw new AppError('A Market Official must approve this account first');
    if ($u['status'] === 'suspended') throw new AppError('This account is suspended. Contact the municipal office.');
    logAction($u, 'login', 'Logged in');
    return $u;
}
function checkPassword(string $p): void
{
    if (strlen($p) < 8 || !preg_match('/[A-Z]/', $p) || !preg_match('/[a-z]/', $p) || !preg_match('/\d/', $p) || !preg_match('/[^A-Za-z0-9]/', $p)) {
        throw new AppError('Password needs 8 characters with a capital, a small letter, a number and a symbol');
    }
}

function openTransfer(array $c): bool { return (bool) one("SELECT 1 AS x FROM transfers WHERE cow_registration_id = ? AND status IN ('buyer','official')", [$c['id']]); }

/** Checks that the data really is a photo, then saves it under a random name */
function savePhoto(string $dataUrl, string $folder, bool $pdf = false): string
{
    $bytes = base64_decode(preg_replace('#^data:[\w/+.-]+;base64,#', '', $dataUrl), true);
    if (!$bytes || strlen($bytes) > 8 * 1024 * 1024) throw new AppError('A photo is damaged or larger than 8 MB');
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][@getimagesizefromstring($bytes)[2] ?? 0] ?? null;
    if (!$ext && $pdf && str_starts_with($bytes, '%PDF-')) $ext = 'pdf';
    if (!$ext) throw new AppError('Use a JPG or PNG photo');
    $dir = __DIR__ . "/../uploads/$folder/";
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'app_' . bin2hex(random_bytes(16)) . ".$ext";
    if (file_put_contents($dir . $name, $bytes) === false) throw new RuntimeException('Cannot save the photo');
    return $name;
}

// ---- Rules used by both the app and the website. $me is always read from the database. ----

const BREEDS = ['Brahman', 'Holstein', 'Native'];
const DECISIONS = ['approved', 'correction', 'rejected'];

function mustBe(array $me, string ...$types): void
{
    if (!in_array($me['user_type'], $types, true) || $me['status'] !== 'active') throw new AppError('Your account cannot do this');
}

/** Why this person may not decide on this cow, or null when they may */
function cannotDecide(array $c, array $me): ?string
{
    if ($c['approval'] !== 'pending') return 'This registration was already decided';
    if ((int) $c['user_id'] === (int) $me['id']) return 'You cannot approve your own cow';
    return null;
}

/** A Market Official approves, sends back or rejects a registration, on the server PC or in the field. Approving waits until the server PC checked the cow. */
function decideCow(array $me, string $id, string $status, string $reason, string $breed, string $gender, ?string $description = null, bool $different = false, bool $sameCow = false): void
{
    mustBe($me, 'admin');
    if (!in_array($status, DECISIONS, true)) throw new AppError('Choose a decision');
    $reason = $status === 'approved' ? null : mb_substr(trim($reason), 0, 250);
    if ($reason === '') throw new AppError('Write the reason, so the owner knows what to do');
    together(function () use ($me, $id, $status, $reason, $breed, $gender, $description, $different, $sameCow) {
        q("SELECT GET_LOCK('incow_decide', 30)"); // two doubles cannot be approved at the same moment
        q('SELECT id FROM cow_registrations WHERE cow_id = ? FOR UPDATE', [$id]); // two people cannot decide at the same time
        $c = one(COW . ' WHERE c.cow_id = ?', [$id]) ?? throw new AppError('Cow not found');
        if ($why = cannotDecide($c, $me)) throw new AppError($why);
        // What the official confirmed comes before what the farmer or the AI wrote.
        if (!canReach($c)) throw new AppError('Add the owner’s email or mobile number first, so the decision can be sent to them');
        $before = $c;
        $breed = in_array($breed, BREEDS, true) ? $breed : (string) $c['cow_breed'];
        $gender = in_array($gender, ['Male', 'Female'], true) ? $gender : genderOf($c);
        if ($status === 'approved') {
            if (!$breed || !$gender) throw new AppError('Choose the breed and gender first');
            if (partsLeft($c)) {
                throw new AppError(aiRunning(5000) && aiRunning(5001) ? 'The server PC is still checking this cow. Wait until it is finished, then approve.' : 'The server PC did not check this cow yet. InCOWgnito must be open on the server PC in the office.');
            }
            $mixed = mixedPhotos($c);
            if ($mixed && !$sameCow) throw new AppError("$mixed Send it back for correction, or tick that you compared the four photos and they show the same cow. If you do not see this tick, update the app.");
            $doubles = array_filter(duplicatesOf($c), fn ($d) => $d['approval'] === 'approved');
            if ($doubles && !$different) throw new AppError('This cow is already registered as ' . implode(', ', array_column($doubles, 'cow_id')) . '. Reject it, or tick that you compared both and they are different cows.');
            if ($doubles) q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [$c['ai_results'] = json_encode(['different' => array_column($doubles, 'cow_id')] + aiOf($c), JSON_UNESCAPED_UNICODE), $c['id']]);
        }
        q('UPDATE cow_registrations SET approval = ?, decision_reason = ?, decided_by = ?, decided_at = NOW(), cow_breed = ?, gender = ? WHERE id = ?', [$status, $reason, $me['id'], $breed, strtolower($gender) ?: null, $c['id']]);
        // The text the official corrected is the one printed on the certificate.
        if ($description !== null && (trim($description) !== '' || descriptionOf($c) !== '')) q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [json_encode(['description' => mb_substr(trim($description), 0, TEXT_MOST)] + aiOf($c), JSON_UNESCAPED_UNICODE), $c['id']]);
        if ($status === 'approved') {
            q("INSERT INTO ownership_history (cow_registration_id, user_id, owner_name, transfer_type, start_date, is_current) SELECT id, user_id, ?, 'initial_registration', registered_at, 1 FROM cow_registrations WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM ownership_history h WHERE h.cow_registration_id = cow_registrations.id AND h.transfer_type <> 'status_change')", [ownerOf($c), $c['id']]);
        }
        $after = one(COW . ' WHERE c.id = ?', [$c['id']]);
        logAction($me, 'cow', ['approved' => 'Approved a cow', 'correction' => 'Sent a cow back for correction', 'rejected' => 'Rejected a cow'][$status], $id, ownerOf($c), [
            'Status' => ['Pending review', $status === 'approved' ? 'Approved' : APPROVALS[$status]], 'Reason' => ['', $reason], 'Breed' => [$before['cow_breed'], $after['cow_breed']], 'Gender' => [genderOf($before), genderOf($after)],
            'Description' => [descriptionOf($before), descriptionOf($after)], 'Compared, different from' => ['', !empty($doubles) ? implode(', ', array_column($doubles, 'cow_id')) : ''],
            'Compared the four photos' => ['', !empty($mixed) ? 'They show the same cow' : '']]);
        tellDecision($after);
    });
}

/** Market Officials approve new officials, and suspend or restore accounts */
function setUserStatus(array $me, int $id, string $to): void
{
    mustBe($me, 'admin');
    $u = one('SELECT * FROM users WHERE id = ?', [$id]) ?? throw new AppError('User not found');
    if ((int) $u['id'] === (int) $me['id']) throw new AppError('You cannot change your own account here');
    $names = ['active' => 'Active', 'pending' => 'For approval', 'suspended' => 'Suspended', 'declined' => 'Declined and removed'];
    together(function () use ($me, $id, $to, $u, $names) {
        $page = publicUrl() . 'login.php';
        $say = fn (string $title, string $text) => sendOut($u['full_name'], $u['email'], $u['phone'], $title, $text, null, $page, $u['user_type'] === 'admin');
        if ($to === 'declined' && $u['status'] === 'pending') {
            q("DELETE FROM users WHERE id = ? AND status = 'pending'", [$id]);
            $say('Your account request was declined', 'A Market Official did not accept your request for a Market Official account. For questions, go to the municipal office.');
        } elseif ($to === 'active' || ($to === 'suspended' && $u['status'] === 'active')) {
            q('UPDATE users SET status = ? WHERE id = ?', [$to, $id]);
            if ($to === 'suspended') $say('Your account is suspended', 'You cannot log in now. For questions, go to the municipal office.');
            elseif ($u['status'] !== 'active') $say($u['status'] === 'pending' ? 'Your account is approved' : 'Your account is active again', 'You can log in now.');
        } else throw new AppError('This account was already changed');
        if ($to === 'suspended') q('DELETE FROM app_tokens WHERE user_id = ?', [$id]);
        logAction($me, 'account', ['active' => $u['status'] === 'pending' ? 'Approved an account' : 'Restored an account', 'suspended' => 'Suspended an account', 'declined' => 'Declined an account'][$to], null, "{$u['full_name']}, {$u['email']}", ['Status' => [$names[$u['status']], $names[$to]]]);
    });
}

/** A Market Official adds another one. Returns the first password, which is shown once. */
function addOfficial(array $me, string $name, string $email): string
{
    mustBe($me, 'admin');
    $name = mb_substr(trim($name), 0, 100);
    $email = mb_strtolower(trim($email));
    if ($name === '') throw new AppError('Write the full name');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new AppError('Enter a valid email address');
    if (one('SELECT 1 AS x FROM users WHERE email = ?', [$email])) throw new AppError('This email already has an account');
    $password = 'Cow-' . bin2hex(random_bytes(4));
    together(function () use ($me, $name, $email, $password) {
        q("INSERT INTO users (full_name, email, password, user_type) VALUES (?, ?, ?, 'admin')", [$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        logAction($me, 'account', 'Added a Market Official', null, "$name, $email");
    });
    return $password;
}

function newPasswordFor(array $me, int $id): string
{
    mustBe($me, 'admin');
    $u = one("SELECT * FROM users WHERE id = ? AND status = 'active' AND id <> ?", [$id, $me['id']]) ?? throw new AppError('User not found');
    $password = 'Cow-' . bin2hex(random_bytes(4));
    together(function () use ($me, $u, $password) {
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        q('DELETE FROM app_tokens WHERE user_id = ?', [$u['id']]);
        logAction($me, 'account', 'Gave a new password', null, "{$u['full_name']}, {$u['email']}");
        // The password itself is never sent. It is given in person.
        tellUser((int) $u['id'], 'Your password was changed', 'A Market Official gave you a new password. If you did not ask for it, go to the municipal office.', '/account');
    });
    return $password;
}

// ---- Work that only the server PC does: identifying, describing (BLIP) and reading certificates (OCR) ----

/** True when the person sits at the PC that runs XAMPP and the AI. A phone or another computer has a different address. */
function onServerPc(): bool
{
    // A tunnel or proxy makes everyone look like this PC, so those visitors are refused.
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_VIA', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PROTO', 'HTTP_TAILSCALE_FUNNEL_REQUEST'] as $sign) if (!empty($_SERVER[$sign])) return false;
    // The office opens the website as "localhost" or by number. An online address (a name) is never the server PC.
    $host = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: '';
    if ($host !== 'localhost' && !filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) return false;
    $from = preg_replace('/^::ffff:/i', '', $_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($from, ['127.0.0.1', '::1'], true) || ($from !== '' && $from === preg_replace('/^::ffff:/i', '', $_SERVER['SERVER_ADDR'] ?? ''));
}
/** Address of the visitor. Behind the tunnel everyone comes from this PC, so the tunnel's own note is used. */
function visitor(): string
{
    $from = $_SERVER['REMOTE_ADDR'] ?? '';
    $list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    return in_array($from, ['127.0.0.1', '::1'], true) && trim(end($list)) !== '' ? trim(end($list)) : $from;
}
function mustBeServerPc(): void { if (!onServerPc()) throw new AppError('Only the server PC in the office can do this'); }
/** Is the AI (port 5000) or the certificate reader (port 5001) running on this PC? */
function aiRunning(int $port): bool { $s = @fsockopen('127.0.0.1', $port, $no, $text, 1); if ($s) fclose($s); return (bool) $s; }

/** Calls one of the Python AI services on this PC. Returns null when it is not running. */
function ai(string $url, array $body, int $seconds = 60): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => $seconds,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body)]);
    $answer = curl_exec($ch);
    curl_close($ch);
    return is_string($answer) ? json_decode($answer, true) : null;
}
function lookAtCow(string $photo, string $view): ?array
{
    $r = ai((getenv('COW_AI') ?: 'http://127.0.0.1:5000') . '/api/cow/analyze', ['image' => $photo, 'view' => $view]);
    if (!$r || empty($r['success'])) return null;
    $breed = ucfirst(strtolower($r['breed'] ?? ''));
    $gender = ucfirst(strtolower($r['gender'] ?? ''));
    return ['isCow' => (bool) $r['is_cow'], 'breed' => in_array($breed, ['Brahman', 'Holstein', 'Native']) ? $breed : '', 'gender' => in_array($gender, ['Male', 'Female']) ? $gender : '',
        'view' => strtolower((string) ($r['detected_view'] ?? '')), 'confidence' => (float) $r['confidence'], 'description' => (string) ($r['description'] ?? '')];
}

/** Coat patches and marks of a photo, placed on the drawing of the certificate. Empty when none can be found. */
function findCoat(string $photo, string $view): ?array
{
    $r = ai((getenv('COW_AI') ?: 'http://127.0.0.1:5000') . '/api/cow/patches', ['image' => $photo, 'side' => ucfirst($view)]);
    if ($view === 'front' && isset($r['coat']['base'])) return null; // an AI program from before the update answers with a side
    return is_array($r['coat'] ?? null) ? $r['coat'] : null;
}

/** The AI programs are closed. The check waits, and does not count as a failed try. */
class AiOff extends AppError {}

function readCertificate(string $photo, string $type): ?array
{
    try { return readPaper($photo, $type); } catch (AppError $e) { return null; }
}
/** Reads a certificate with Gemini, or says in plain words why it could not */
function readPaper(string $photo, string $type): array
{
    $base = (getenv('SCAN_AI') ?: 'http://127.0.0.1:5001') . '/api/scan/';
    // The scanner service holds one page at a time, so requests wait for each other here.
    $lock = fopen(sys_get_temp_dir() . '/incowgnito_scan.lock', 'c');
    flock($lock, LOCK_EX);
    if (!ai($base . 'init', [])) throw new AiOff('The certificate reader is not running. Open InCOWgnito on the desktop of the server PC.');
    $copy = 'app_' . bin2hex(random_bytes(6)) . '.jpg';
    $up = ai($base . 'upload', ['image' => $photo, 'filename' => $copy, 'doc_type' => $type === 'Type B' ? 'B' : 'A']);
    if (empty($up['success'])) throw new AppError('The certificate photo could not be opened');
    $r = ai($base . 'scan', [], 120);
    @unlink(__DIR__ . '/../uploads/' . $copy); // the scanner's own copy; the real photo stays in uploads/documents
    if (empty($r['success'])) {
        $why = strtolower((string) ($r['message'] ?? ''));
        $has = fn (string ...$words) => (bool) array_filter($words, fn ($w) => str_contains($why, $w));
        throw new AppError(match (true) {
            !$r => 'Gemini took too long. Check the internet connection.',
            $has('api key', 'api_key', 'permission', '401', '403') => 'Gemini did not accept the API key. Press Gemini key in the InCOWgnito window on the server PC.',
            $has('quota', '429', 'rate') => 'The Gemini key reached its limit. Try later, or press Gemini key in the InCOWgnito window and save another key.',
            $has('not found', '404') => 'Gemini does not know this model. Ask your technician to change GEMINI_MODEL.',
            $has('connect', 'unavailable', 'timeout', 'deadline', '503') => 'Gemini could not be reached. Check the internet connection.',
            default => 'The certificate could not be read',
        });
    }
    $seen = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', is_array($r['extracted_data'] ?? null) ? $r['extracted_data'] : []);
    if (!array_filter($seen, 'isRead')) throw new AppError('No details could be read on this photo. Is it a clear photo of the certificate?');
    return $seen;
}
/** The reader writes one of these when a field is empty on the paper */
function isRead(string $text): bool { return !in_array(strtoupper(trim($text)), ['', 'HINDI NAKITA', 'N/A', 'NONE', 'NULL'], true); }

const TRIES = 3;
function aiOf(array $c): array { return json_decode($c['ai_results'] ?? '', true) ?: []; }

/** What the server PC has not checked yet: photos without a result, and a certificate that was not read. */
function partsToCheck(array $c): array
{
    $ai = aiOf($c);
    $todo = array_filter(VIEWS, fn ($v) => $c["{$v}_image"] && empty($ai['checks'][$v]));
    $paper = (string) $c['document_image'];
    $read = array_filter(json_decode($c['ocr_results'] ?? '', true) ?: [], fn ($v) => is_scalar($v) && isRead((string) $v));
    // Comparing with the other cows comes after the photos were looked at.
    if (!array_diff($todo, array_keys($ai['problems'] ?? [])) && photoFiles($c) && empty($ai['compared'])) $todo[] = 'compare';
    if ($paper !== '' && !str_ends_with(strtolower($paper), '.pdf') && !$read) $todo[] = 'certificate';
    return array_values($todo);
}
/** What the server PC still has to do before a cow can be approved. A part that failed three times no longer holds it up. */
function partsLeft(array $c): array
{
    $problems = aiOf($c)['problems'] ?? [];
    return array_values(array_filter(partsToCheck($c), fn ($part) => ($problems[$part]['tries'] ?? 0) < TRIES));
}
/** The result of the server PC's check, for officials in the app */
function checkView(array $c): array
{
    $ai = aiOf($c);
    $paper = json_decode($c['ocr_results'] ?? '', true) ?: [];
    $read = fn (string ...$keys) => array_values(array_filter(array_map(fn ($k) => is_scalar($paper[$k] ?? null) && isRead((string) $paper[$k]) ? (string) $paper[$k] : '', $keys)))[0] ?? '';
    return [
        'left' => $c['approval'] === 'pending' ? partsLeft($c) : [], 'breed' => seenByAi($c, 'breed'), 'gender' => seenByAi($c, 'gender'),
        'breedDoubt' => breedDoubt($c), 'mixed' => mixedPhotos($c),
        'problems' => array_map(fn ($part, $p) => ['part' => $part, 'why' => $p['why']], array_keys($ai['problems'] ?? []), array_values($ai['problems'] ?? [])),
        'wrongSide' => array_values(array_filter(VIEWS, fn ($v) => ($x = $ai['checks'][$v] ?? null) && (!$x['isCow'] || (in_array($x['view'] ?? '', VIEWS, true) && $x['view'] !== $v)))),
        'paper' => array_filter(['Number' => certificateNo($c), 'Name' => $read('buyer_name', 'owner_name'), 'Address' => $read('buyer_address', 'owner_address'), 'Sex' => $read('animal_sex'), 'Age' => $read('animal_age')]),
    ];
}
/** For one Market Official: cows the server PC finished, with the result, and how many it is still checking. Their own cows are for somebody else. */
function readyCows(array $me): array
{
    mustBe($me, 'admin');
    $ready = [];
    $checking = 0;
    $doubles = duplicateMap();
    foreach (q(COW . " WHERE c.approval = 'pending' ORDER BY c.registered_at, c.id") as $c) {
        if (cannotDecide($c, $me)) continue;
        if (partsLeft($c)) { $checking++; continue; }
        $found = array_filter([seenByAi($c, 'breed') ?: $c['cow_breed'], strtolower(seenByAi($c, 'gender') ?: genderOf($c)), certificateNo($c) ? 'certificate ' . certificateNo($c) : '']);
        $ready[] = ['id' => $c['cow_id'], 'text' => ($found ? ucfirst(implode(', ', $found)) . '.' : 'Look at the photos.') . (isset($doubles[$c['id']]) ? ' It may be registered twice.' : '') . (mixedPhotos($c) ? ' The photos may show different cows.' : '')];
    }
    return ['ready' => $ready, 'checking' => $checking];
}
/** Parts to try now. After a failure the next try waits 2 minutes, then 10; after three failures a person must press the button. */
function partsToTry(array $c): array
{
    $problems = aiOf($c)['problems'] ?? [];
    return array_values(array_filter(partsToCheck($c), function ($part) use ($problems) {
        $p = $problems[$part] ?? null;
        return !$p || ($p['tries'] < TRIES && time() - $p['at'] > ($p['tries'] > 1 ? 600 : 120));
    }));
}

/** A Market Official at the server PC checks one part of a waiting registration */
function serverCheck(array $me, string $id, string $part, bool $again = false): void
{
    mustBe($me, 'admin');
    mustBeServerPc();
    $c = one(COW . ' WHERE c.cow_id = ?', [$id]) ?? throw new AppError('Cow not found');
    if ($c['approval'] !== 'pending') throw new AppError('This registration was already decided');
    checkPart((int) $c['id'], $part, $again);
}

/** Runs the AI on one photo, or reads the certificate, and keeps the result. Used by the review page and by worker.php. */
function checkPart(int $id, string $part, bool $again = false): void
{
    $paper = $part === 'certificate';
    if (!$paper && $part !== 'compare' && !in_array($part, VIEWS, true)) throw new AppError('Unknown photo');
    // The page and the worker may want the same photo. The second one waits, then finds it done.
    $lock = "incow_{$id}_$part";
    if (!one('SELECT GET_LOCK(?, 200) AS ok', [$lock])['ok']) throw new AppError('This is being checked now');
    try {
        $c = one('SELECT * FROM cow_registrations WHERE id = ?', [$id]) ?? throw new AppError('Cow not found');
        if ($part === 'compare') { if ($again || in_array($part, partsToCheck($c), true)) compareWithOthers($c); tellDoubles($id); return; }
        $name = basename((string) $c[$paper ? 'document_image' : "{$part}_image"]);
        if ($name === '') throw new AppError('This photo is missing');
        if (!$again && !in_array($part, partsToCheck($c), true)) return;
        $file = __DIR__ . '/../uploads/' . ($paper ? 'documents/' : 'cows/') . $name;
        try {
            if (!is_file($file)) throw new AppError('This photo is missing');
            if ($paper && str_ends_with(strtolower($name), '.pdf')) throw new AppError('A PDF must be read by you');
            $photo = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($file));
            $coat = null;
            if ($paper) $result = readPaper($photo, (string) $c['certificate_type']);
            else {
                if (!aiRunning((int) (parse_url(getenv('COW_AI') ?: '', PHP_URL_PORT) ?: 5000))) throw new AiOff('The cow AI is not running. Open InCOWgnito on the desktop of the server PC.');
                $result = lookAtCow($photo, $part) ?? throw new AppError('The AI could not check this photo');
                // A photo of the other side would put the patches on the wrong half of the cow.
                $turned = in_array($result['view'], ['left', 'right'], true) && $result['view'] !== $part;
                if ($result['isCow'] && !$turned && in_array($part, ['front', 'left', 'right'], true)) $coat = findCoat($photo, $part);
            }
        } catch (AiOff $e) { throw $e; }
        catch (AppError $e) { saveCheck($id, $name, $part, null, null, $e->getMessage()); tellDoubles($id); throw $e; }
        saveCheck($id, $name, $part, $result, $coat);
        tellDoubles($id);
    } finally { q('SELECT RELEASE_LOCK(?)', [$lock]); }
}

function saveCheck(int $id, string $name, string $part, ?array $result, ?array $coat, string $problem = ''): void
{
    together(function () use ($id, $name, $part, $result, $coat, $problem) {
        // Read again under a lock: other parts may have been saved while the AI was working.
        $c = one('SELECT * FROM cow_registrations WHERE id = ? FOR UPDATE', [$id]);
        $paper = $part === 'certificate';
        if (!$c || basename((string) $c[$paper ? 'document_image' : "{$part}_image"]) !== $name) return; // the owner sent a new photo
        $all = aiOf($c);
        foreach (['descriptions', 'checks', 'problems', 'coat'] as $k) if (!is_array($all[$k] ?? null)) $all[$k] = [];
        if ($problem !== '') $all['problems'][$part] = ['why' => $problem, 'at' => time(), 'tries' => ($all['problems'][$part]['tries'] ?? 0) + 1];
        else {
            unset($all['problems'][$part]);
            if ($paper) q('UPDATE cow_registrations SET ocr_results = ? WHERE id = ?', [json_encode($result, JSON_UNESCAPED_UNICODE), $id]);
            else {
                $all['checks'][$part] = $result;
                $all['descriptions'][$part] = $result['isCow'] ? $result['description'] : '';
                unset($all['coat'][ucfirst($part)]);
                if ($coat) $all['coat'][ucfirst($part)] = $coat;
            }
        }
        $c['ai_results'] = json_encode($all, JSON_UNESCAPED_UNICODE);
        q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [$c['ai_results'], $id]);
        // All photos are done: fill in what the owner left empty. A Market Official still confirms it.
        if ($c['approval'] === 'pending' && !array_diff(partsToCheck($c), ['certificate', 'compare'])) {
            $gender = strtolower(seenByAi($c, 'gender'));
            q("UPDATE cow_registrations SET cow_breed = IF(COALESCE(cow_breed, '') = '', ?, cow_breed), gender = COALESCE(NULLIF(gender, ''), ?) WHERE id = ?", [seenByAi($c, 'breed') ?: $c['cow_breed'], $gender ?: null, $id]);
        }
    });
}

const TEXT_MOST = 240; // three lines on the certificate

/** What BLIP said about two or more photos. It sometimes sees horns that are not there, so one photo is not enough. */
function sureOf(array $ai): array
{
    $said = [];
    foreach ($ai['descriptions'] ?? [] as $text) if (is_string($text) && preg_match('/\bcow with (?:a |an )?([^.]+)\./i', $text, $m)) $said[] = strtolower(trim($m[1]));
    return array_keys(array_filter(array_count_values($said), fn ($times) => $times > 1));
}

/** The description of one photo, without what is only a guess, and with the marks found in it */
function photoText(array $ai, string $view): string
{
    $text = is_string($ai['descriptions'][$view] ?? null) ? trim(preg_replace(['/^[A-Z]+:\s*/', '/,? and the colou?r of [^.]*/i'], '', trim($ai['descriptions'][$view]))) : '';
    $sure = sureOf($ai);
    $text = trim(preg_replace_callback('/\bA cow with (?:a |an )?([^.]+)\.\s*/i', fn ($m) => in_array(strtolower(trim($m[1])), $sure, true) ? $m[0] : '', $text));
    foreach ($ai['coat'][ucfirst($view)]['marks'] ?? [] as $m) $text .= ($text ? ' ' : '') . "{$m['name']} on the {$m['area']}.";
    return $text;
}

/** What the server PC measured in the photos: coat colour, brands, white marks and large patches, then what BLIP said about two or more photos */
function seenOnCow(array $ai): string
{
    $coat = $ai['coat'] ?? [];
    $sides = array_intersect_key($coat, ['Left' => 1, 'Right' => 1]);
    if (!$sides) return '';
    $list = fn (array $words) => count($words) > 1 ? implode(', ', array_slice($words, 0, -1)) . ' and ' . end($words) : (string) reset($words);
    // [name => [side => [areas]]] as text: "Brand on both sides: thigh."
    $where = function (string $kind) use ($sides) {
        $all = [];
        foreach ($sides as $side => $x) foreach ($x[$kind] ?? [] as $p) {
            if ($kind === 'patches' && $p['percent'] < 3 && $p['area'] !== 'tail') continue; // hooves and shadows
            if (!in_array($p['area'], $all[$p['name']][$side] ?? [], true)) $all[$p['name']][$side][] = $p['area'];
        }
        $text = [];
        foreach ($all as $name => $at) {
            $what = $kind === 'patches' ? "$name patches" : $name;
            if ($kind === 'patches' && array_unique(array_merge(...array_values($at))) === ['tail']) { $text[] = "$name tail"; continue; }
            $some = fn (array $areas) => implode(', ', array_slice($areas, 0, 4));
            $same = count($at) === 2 && !array_diff($at['Left'], $at['Right']) && !array_diff($at['Right'], $at['Left']);
            $text[] = $same ? "$what on both sides: " . $some($at['Left']) : implode('. ', array_map(fn ($side, $areas) => "$what on the " . strtolower($side) . ' side: ' . $some($areas), array_keys($at), $at));
        }
        return $text;
    };
    $parts = [ucfirst(strtolower($list(array_values(array_unique(array_column($sides, 'name')))))) . ' coat'];
    foreach ($where('marks') as $t) $parts[] = $t;
    foreach ($coat['Front']['marks'] ?? [] as $m) $parts[] = "{$m['name']} on the {$m['area']}";
    foreach ($where('patches') as $t) $parts[] = $t;
    foreach (sureOf($ai) as $what) if (!preg_match('/rope|chain|halter/i', $what)) $parts[] = ucfirst($what);
    $text = '';
    foreach ($parts as $p) if (mb_strlen($text . $p) + 2 <= TEXT_MOST) $text .= ($text ? ' ' : '') . $p . '.';
    return $text;
}

/** One short text for the certificate: what the official confirmed, or what the AI said about the clearest side */
function descriptionOf(array $c): string
{
    $ai = aiOf($c);
    if (isset($ai['description'])) return (string) $ai['description'];
    if ($seen = seenOnCow($ai)) return $seen;
    foreach (['right', 'left', 'front', 'back'] as $v) {
        $text = $ai['descriptions'][$v] ?? '';
        if (is_string($text) && ($text = trim(preg_replace(['/^[A-Z]+:\s*/', "/\s*'\s*s\b/", '/\s+/'], ['', "'s", ' '], trim($text)))) !== '') return mb_strimwidth($text, 0, 160, '…');
    }
    return '';
}
/** The patches of both sides, in the way the drawing needs them. Null when nothing was found. */
function coatOf(array $c): ?array
{
    $coat = aiOf($c)['coat'] ?? [];
    if (!$coat) return null;
    foreach (['Right', 'Left'] as $side) {
        $out[$side] = ($coat[$side] ?? ['base' => '#ffffff', 'patches' => []]) + ['marks' => []];
        // The drawing shows the face too, so a mark on the forehead is on both sides.
        foreach ($coat['Front']['marks'] ?? [] as $m) $out[$side]['marks'][] = ['d' => $side === 'Left' ? $m['left'] : $m['d']] + $m;
    }
    return $out;
}

// ---- One cow, one registration ----

function photoFiles(array $c): array
{
    $files = [];
    foreach (VIEWS as $v) if (!empty($c["{$v}_image"])) $files[$v] = basename($c["{$v}_image"]);
    return $files;
}
/** Only the digits count, so "BTG-0246806" and "246806" are the same paper */
function certKey(string $number): string
{
    $digits = isRead($number) ? ltrim(preg_replace('/\D/', '', $number), '0') : '';
    return strlen($digits) >= 4 ? $digits : '';
}
function certKeys(array $c): array
{
    $read = json_decode($c['ocr_results'] ?? '', true) ?: [];
    $all = array_map(fn ($n) => is_scalar($n) ? certKey((string) $n) : '', [$c['certificate_no'], $read['top_right_btg_number'] ?? '', $read['original_certificate_no'] ?? '']);
    return array_values(array_unique(array_filter($all)));
}

/** Compares photos with every other cow. photos: file names or data addresses. Null when the AI did not answer. */
function compareCow(array $photos, int $except, bool $deep): ?array
{
    $cows = [];
    foreach (q("SELECT cow_id, front_image, back_image, left_image, right_image FROM cow_registrations WHERE approval <> 'rejected' AND id <> ?", [$except]) as $o) if ($files = photoFiles($o)) $cows[$o['cow_id']] = $files;
    if (!$cows || !$photos) return [];
    $r = ai((getenv('COW_AI') ?: 'http://127.0.0.1:5000') . '/api/cow/same', ['photos' => $photos, 'cows' => $cows, 'deep' => $deep], 170);
    return is_array($r['found'] ?? null) ? $r['found'] : null;
}

/** The automatic check keeps which other cows look the same */
function compareWithOthers(array $c): void
{
    $found = compareCow(photoFiles($c), (int) $c['id'], true);
    if ($found === null && !aiRunning((int) (parse_url(getenv('COW_AI') ?: '', PHP_URL_PORT) ?: 5000))) throw new AiOff('The cow AI is not running. Open InCOWgnito on the desktop of the server PC.');
    together(function () use ($c, $found) {
        $now = one('SELECT * FROM cow_registrations WHERE id = ? FOR UPDATE', [$c['id']]);
        if (!$now || photoFiles($now) !== photoFiles($c)) return; // the owner sent new photos
        $ai = aiOf($now);
        if ($found === null) $ai['problems']['compare'] = ['why' => 'The cow could not be compared with the other cows', 'at' => time(), 'tries' => ($ai['problems']['compare']['tries'] ?? 0) + 1];
        else {
            unset($ai['problems']['compare']);
            $ai['compared'] = time();
            $ai['same'] = [];
            foreach ($found as $number => $m) {
                $other = one('SELECT * FROM cow_registrations WHERE cow_id = ?', [$number]);
                if ($other) $ai['same'][$number] = $m + ['files' => photoFiles($other)];
            }
        }
        q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [json_encode($ai, JSON_UNESCAPED_UNICODE), $c['id']]);
    });
    if ($found === null) throw new AppError('The cow could not be compared with the other cows');
}

/** All cows that may be registered twice: id => [other id => reasons]. Rejected cows do not count. */
function duplicateMap(): array
{
    $rows = q("SELECT id, cow_id, front_image, back_image, left_image, right_image, certificate_no, ocr_results,
        JSON_EXTRACT(ai_results, '$.same') AS same, JSON_EXTRACT(ai_results, '$.different') AS different FROM cow_registrations WHERE approval <> 'rejected'");
    $byNumber = array_column($rows, null, 'cow_id');
    $map = $papers = [];
    $add = function (array $a, array $b, string $why) use (&$map) {
        // An official already compared these two
        if (in_array($b['cow_id'], json_decode($a['different'] ?? '', true) ?: [], true) || in_array($a['cow_id'], json_decode($b['different'] ?? '', true) ?: [], true)) return;
        $map[$a['id']][$b['id']][$why] = $why;
        $map[$b['id']][$a['id']][$why] = $why;
    };
    foreach ($rows as $c) {
        foreach (certKeys($c) as $key) {
            foreach ($papers[$key] ?? [] as $other) $add($c, $other, "The certificate number is the same ($key)");
            $papers[$key][] = $c;
        }
        foreach (json_decode($c['same'] ?? '', true) ?: [] as $number => $m) {
            $other = $byNumber[$number] ?? null;
            if (!$other || $m['files'] != photoFiles($other)) continue;
            if ($m['same']) $add($c, $other, count($m['same']) > 1 ? 'The same photos were used' : 'One photo is the same');
            if ($m['alike']) $add($c, $other, 'The coat looks the same');
        }
    }
    return $map;
}
/** The other registrations of this cow, with the reasons */
function duplicatesOf(array $c, ?array $map = null): array
{
    $found = ($map ?? duplicateMap())[$c['id']] ?? [];
    $out = [];
    foreach ($found as $id => $why) $out[] = one(COW . ' WHERE c.id = ?', [$id]) + ['why' => array_values($why)];
    return $out;
}

/**
 * Stops a cow that is sent a second time. The photos decide for everyone. The certificate number decides only for the same owner:
 * somebody else with the same paper goes to the office, where an official sees both.
 */
function refuseSecondTime(array $photos, string $certificate, ?int $ownerId, string $ownerName, bool $official, int $except = 0, array $sender = []): void
{
    // sender: who sends it, and the email and phone of an owner without an account. They and the official in charge get the reason.
    $refuse = function (array $o, string $why) use ($ownerId, $ownerName, $official, $sender) {
        if ($sender) together(fn () => tellSentAgain($sender['by'], $o, $why, $ownerId, $ownerName, $sender['email'] ?? null, $sender['phone'] ?? null));
        if (!$official && (int) $o['user_id'] !== $ownerId) throw new AppError('These photos are already used in another registration. Take new photos of your cow, or ask the office for help.');
        throw new AppError("This cow is already registered as {$o['cow_id']}. It was not sent again." . ($o['approval'] === 'correction' ? ' Open that cow and correct it.' : ''));
    };
    if ($key = certKey($certificate)) {
        foreach (q("SELECT * FROM cow_registrations WHERE approval <> 'rejected' AND id <> ? AND (user_id = ? OR (user_id IS NULL AND LOWER(owner_name) = LOWER(?)))", [$except, $ownerId, trim($ownerName)]) as $o) {
            if (in_array($key, certKeys($o), true)) $refuse($o, "The certificate number is the same ($key)");
        }
    }
    foreach (compareCow($photos, $except, false) ?? [] as $number => $m) if (count($m['same']) > 1) $refuse(one('SELECT * FROM cow_registrations WHERE cow_id = ?', [$number]), 'The same photos were used');
}

/** An official takes back a cow that was approved twice. The other registration stays. */
function removeDuplicate(array $me, string $id, string $keep): void
{
    mustBe($me, 'admin');
    mustBeServerPc();
    together(function () use ($me, $id, $keep) {
        q("SELECT GET_LOCK('incow_decide', 30)");
        $c = one(COW . ' WHERE c.cow_id = ?', [$id]) ?? throw new AppError('Cow not found');
        if ((int) $c['user_id'] === (int) $me['id']) throw new AppError('Another Market Official must do this, because you own this cow');
        if (!array_filter(duplicatesOf($c), fn ($d) => $d['cow_id'] === $keep && $d['approval'] === 'approved')) throw new AppError('These two are not the same cow, or the other one is not approved');
        if (openTransfer($c)) throw new AppError('This cow is being transferred. Finish or cancel the transfer first.');
        q("UPDATE cow_registrations SET approval = 'rejected', decision_reason = ?, decided_by = ?, decided_at = NOW() WHERE id = ?", ["Registered twice. The valid registration is $keep.", $me['id'], $c['id']]);
        q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$c['id']]);
        logAction($me, 'cow', 'Removed a double registration', $id, ownerOf($c), ['Status' => ['Approved', 'Rejected'], 'Kept' => ['', $keep]]);
        tellOwner($c, "$id was removed", "This cow was registered twice. The valid registration is $keep. The certificate of $id is no longer valid.");
    });
}

/** Takes wrong patches and marks off the certificate. ids: for example ['L2'] */
function removePatches(int $id, array $ids): void
{
    if (!$ids) return;
    together(function () use ($id, $ids) {
        $ai = aiOf(one('SELECT ai_results FROM cow_registrations WHERE id = ? FOR UPDATE', [$id]));
        foreach ($ai['coat'] ?? [] as $side => $coat) foreach (['patches', 'marks'] as $k) $ai['coat'][$side][$k] = array_values(array_filter($coat[$k] ?? [], fn ($p) => !in_array($p['id'], $ids, true)));
        q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [json_encode($ai, JSON_UNESCAPED_UNICODE), $id]);
    });
}

/** The breed or gender that most photos agree on */
/** Why an official must look at the breed. breed.pt calls most Brahman cows Native, so that answer alone is not enough. */
function breedDoubt(array $c): string
{
    $seen = array_unique(array_filter(array_column(aiOf($c)['checks'] ?? [], 'breed')));
    if (in_array('Native', $seen, true)) return 'The AI often calls a Brahman "Native". Look at the hump, the ears and the loose skin under the neck, then choose the breed.';
    return count($seen) > 1 ? 'The AI saw ' . implode(' and ', $seen) . ' in different photos. Look at the cow, then choose the breed.' : '';
}
/** Why the four photos may show different cows, or ''. It compares the coat colours in the descriptions of the photos. Cows of the same colour cannot be told apart, so an official always looks too. */
function mixedPhotos(array $c): string
{
    $coats = [];
    foreach (aiOf($c)['descriptions'] ?? [] as $view => $text) {
        if (!is_string($text)) continue;
        $has = fn (string $words) => (bool) preg_match("/\\b($words)\\b/i", $text);
        $coat = array_keys(array_filter(['black' => $has('black'), 'brown' => $has('brown|red|tan'), 'white' => $has('white|gr[ae]y')]));
        if ($coat) $coats[$view] = implode(' and ', $coat);
    }
    foreach ($coats as $a => $one) foreach ($coats as $b => $two) {
        // Brown can look black in the shade, and one side of a brown and white cow can be all brown or all white.
        if (in_array([$one, $two], [['white', 'black'], ['white', 'black and white'], ['white', 'brown'], ['brown', 'black and white'], ['brown and white', 'black and white']], true))
            return "The AI sees a $one cow in the $a photo, but a $two cow in the $b photo.";
    }
    return '';
}
function seenByAi(array $c, string $what): string
{
    $votes = array_count_values(array_filter(array_column((json_decode($c['ai_results'] ?? '', true)['checks'] ?? []), $what)));
    arsort($votes);
    return (string) (array_key_first($votes) ?? '');
}
