<?php
/** Sends the waiting emails with the office's Gmail account. Used by worker.php on the server PC. Loaded by lib.php. */

/** One setting of the .env file. It is read again each time, so a new Gmail password works at once. */
function envValue(string $name): string
{
    $file = getenv('INCOW_ENV') ?: __DIR__ . '/../.env'; // INCOW_ENV is only set when testing
    return is_file($file) && preg_match("/^{$name}[ \\t]*=[ \\t]*(.*?)[ \\t\\r]*$/m", file_get_contents($file), $m) ? trim($m[1], "\"'") : '';
}
function mailReady(): bool { return envValue('MAIL_USER') !== '' && envValue('MAIL_PASSWORD') !== ''; }

class MailStop extends Exception {} // nothing can be sent now: wrong password, no internet, or Gmail's limit

/** Sends one email. Returns null when Gmail took it, or the reason when this address does not work. */
function sendEmail(string $to, string $name, string $subject, string $body): ?string
{
    $from = envValue('MAIL_USER');
    $oneLine = fn (string $s) => trim(preg_replace('/[\r\n\0]+/', ' ', $s)); // a name can never add headers
    // Plain text and an ID with the sender's own domain: spam filters distrust emails without them.
    $word = fn (string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
    // Long headers are folded at letters, not in the middle of one
    $fold = fn (string $s) => preg_match('/^[A-Za-z0-9 :-]{1,60}$/', $oneLine($s)) ? $oneLine($s) : implode("\r\n ", array_map(fn ($part) => $word(implode('', $part)), array_chunk(mb_str_split($oneLine($s)), 14)));
    $mail = 'Date: ' . date('r') . "\r\nFrom: InCOWgnito <$from>\r\nTo: " . $fold($name) . " <$to>\r\nSubject: " . $fold($subject)
        . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . strrchr($from, '@') . ">\r\nAuto-Submitted: auto-generated\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode(preg_replace('/\r?\n/', "\r\n", $body)) . "\r\n";
    $data = fopen('php://temp', 'r+');
    fwrite($data, $mail);
    rewind($data);
    $ch = curl_init(envValue('MAIL_SERVER') ?: 'smtps://smtp.gmail.com:465');
    curl_setopt_array($ch, [CURLOPT_USERNAME => $from, CURLOPT_PASSWORD => str_replace(' ', '', envValue('MAIL_PASSWORD')), CURLOPT_MAIL_FROM => "<$from>", CURLOPT_MAIL_RCPT => ["<$to>"],
        CURLOPT_UPLOAD => true, CURLOPT_INFILE => $data, CURLOPT_INFILESIZE => strlen($mail), CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40, CURLOPT_RETURNTRANSFER => true, CURLOPT_VERBOSE => true, CURLOPT_STDERR => $talk = fopen('php://temp', 'r+')]);
    curl_exec($ch);
    [$problem, $answer] = [curl_errno($ch), (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE)];
    curl_close($ch);
    fclose($data);
    if (!$problem) return null;
    if ($problem === 67 /* log-in refused */ || in_array($answer, [530, 534, 535], true)) throw new MailStop('Gmail did not accept the address or the App Password. Press Gmail in the InCOWgnito window.');
    rewind($talk);
    $full = str_contains((string) stream_get_contents($talk), '5.4.5'); // Gmail allows about 500 emails a day
    if ($answer >= 550 && !$full) return $answer <= 553 ? 'This email address does not work' : 'Gmail refused this email';
    throw new MailStop($full ? 'Gmail reached its limit for today. The other emails are sent tomorrow.' : ($answer >= 400 ? "Gmail does not take emails now ($answer). They are sent later." : 'Gmail could not be reached. The emails are sent when the internet works.'));
}

/** Sends a few waiting emails. Returns what the InCOWgnito window should say, or ''. */
function sendWaiting(int $most = 5): string
{
    // After a week the news is old. An official then tells the owner.
    q("UPDATE outbox SET status = IF(for_official, 'failed', 'todo'), problem = 'The email could not be sent for a week' WHERE status = 'waiting' AND created_at < NOW() - INTERVAL 7 DAY");
    if (!mailReady()) return one("SELECT 1 AS x FROM outbox WHERE status = 'waiting' LIMIT 1") ? 'Emails are waiting. Press Gmail in the InCOWgnito window to set it up.' : '';
    foreach (q("SELECT * FROM outbox WHERE status = 'waiting' AND next_try <= NOW() ORDER BY id LIMIT " . $most) as $m) {
        try { $wrong = sendEmail($m['email'], $m['to_name'], $m['subject'], $m['body']); }
        catch (MailStop $e) {
            // Not the fault of this address: wait longer each time, at most an hour
            q("UPDATE outbox SET tries = LEAST(tries + 1, 100), problem = ?, next_try = NOW() + INTERVAL LEAST(60, POW(2, LEAST(tries, 6))) MINUTE WHERE status = 'waiting' AND next_try <= NOW()", [$e->getMessage()]);
            return $e->getMessage();
        }
        if ($wrong === null) q("UPDATE outbox SET status = 'sent', problem = NULL, done_at = NOW() WHERE id = ?", [$m['id']]);
        else q("UPDATE outbox SET status = IF(for_official, 'failed', 'todo'), problem = ? WHERE id = ?", [$wrong, $m['id']]);
    }
    return '';
}
