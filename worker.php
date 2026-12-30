<?php
/**
 * The automatic check. The InCOWgnito program on the server PC opens this (desktop/services.py).
 * Every few seconds it looks for registrations that were not checked yet and lets the AI
 * identify the cow, describe it, mark its coat patches, read the certificate and look for doubles.
 * It also sends the waiting emails (api/mail.php), and makes cows inactive that nobody confirmed for one year (api/active.php).
 * Run it once by hand with: php worker.php --once
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
set_time_limit(0);
error_reporting(E_ERROR | E_PARSE); // a closed database is explained in plain words below
require_once __DIR__ . '/api/lib.php';

$once = in_array('--once', $argv, true);
$only = fopen(sys_get_temp_dir() . '/incowgnito_worker_' . $db_name . '.lock', 'c');
if (!flock($only, LOCK_EX | LOCK_NB)) exit("The automatic check is already running.\n");
$say = function (string $text) { echo date('H:i:s') . "  $text\n"; };
$say('Automatic check is on.');

$last = $lastMail = '';
do {
    $note = '';
    if (!$conn || !@mysqli_ping($conn)) {
        $say('The database is not running. Trying again in 10 seconds.');
        if ($once) exit(1);
        sleep(10);
        require __DIR__ . '/includes/db.php';
        continue;
    }
    try {
        // Approved cows are included, so a cow approved while the AI was closed still gets its description and patches.
        foreach (q("SELECT * FROM cow_registrations WHERE approval IN ('pending', 'approved') AND record_status = 'active' ORDER BY approval = 'pending' DESC, id") as $c) {
            foreach (partsToTry($c) as $part) {
                try {
                    checkPart((int) $c['id'], $part);
                    $say("{$c['cow_id']}  $part: done");
                } catch (AiOff $e) { $note = $e->getMessage(); }
                catch (AppError $e) { $say("{$c['cow_id']}  $part: " . $e->getMessage()); }
            }
        }
    } catch (Throwable $e) { $note = 'Stopped for a moment: ' . $e->getMessage(); }
    yearlyCheck();
    try { $mail = sendWaiting(); } catch (Throwable $e) { $mail = 'Emails stopped for a moment: ' . $e->getMessage(); }
    if ($mail !== $lastMail && $mail !== '') $say($mail);
    $lastMail = $mail;
    if ($note !== $last && $note !== '') $say($note);
    $last = $note;
    if (!$once) sleep(5);
} while (!$once);
