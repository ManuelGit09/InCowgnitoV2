<?php
/** Forgotten passwords: a link by email that works once within an hour, or a request to a Market Official. Loaded by lib.php. */

/** The active account of this email, or the reason why its password cannot be changed */
function accountForReset(string $email): array
{
    $who = 'reset:' . visitor(); // also stops a person who tries many emails to find accounts
    if (tooManyTries($who)) throw new AppError('Too many requests. Wait 15 minutes.');
    countTry($who);
    $u = one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]) ?? throw new AppError('No account uses this email. Check the spelling.');
    if ($u['status'] === 'pending') throw new AppError('A Market Official must approve this account first');
    if ($u['status'] !== 'active') throw new AppError('This account is suspended. Contact the municipal office.');
    return $u;
}

/** Sends the link at once. Only a fingerprint of it is kept. */
function sendResetLink(string $email): void
{
    $u = accountForReset($email);
    if (!mailReady()) throw new AppError('Emails are not set up yet. Ask a Market Official for a new password.');
    $old = one("SELECT COUNT(*) AS n, SUM(created_at > NOW() - INTERVAL 2 MINUTE) AS fresh FROM password_resets WHERE user_id = ? AND way = 'email' AND sent_at IS NOT NULL AND created_at > NOW() - INTERVAL 1 HOUR", [$u['id']]);
    if ($old['fresh']) throw new AppError('A link was sent just now. Look in your email and in Spam. You can ask again after 2 minutes.');
    if ($old['n'] >= 5) throw new AppError('Too many links were sent. Try again after one hour, or ask a Market Official.');
    $token = bin2hex(random_bytes(32));
    try {
        $wrong = sendEmail($u['email'], $u['full_name'], 'InCOWgnito: Choose a new password', "Hello {$u['full_name']},\n\nSomeone asked for a new password for your InCOWgnito account. Open this link to choose one:\n\n"
            . publicUrl() . "reset-password.php?key=$token\n\nThe link works once, for one hour. If you did not ask for it, ignore this email. Your password stays the same.\n\nInCOWgnito, municipal cattle registry");
    } catch (MailStop $e) {
        error_log('InCOWgnito reset link: ' . $e->getMessage());
        throw new AppError('The email could not be sent now. Try again later, or ask a Market Official for a new password.');
    }
    if ($wrong !== null) throw new AppError("$wrong. Ask a Market Official for a new password.");
    together(function () use ($u, $token) { // only the newest link works
        q("UPDATE password_resets SET status = 'ended' WHERE user_id = ?", [$u['id']]);
        q("INSERT INTO password_resets (user_id, token_hash, status, sent_at) VALUES (?, ?, 'sent', NOW())", [$u['id'], hash('sha256', $token)]);
    });
}

/** A Market Official checks the ID of the person, then gives a new password */
function askOfficialForPassword(string $email): void
{
    $u = accountForReset($email);
    if (one("SELECT 1 AS x FROM reports WHERE about_id = ? AND title = 'Password reset request' AND done = 0", [$u['id']])) return; // they were told already
    $text = "{$u['full_name']} asked for a new password. Check their ID first.";
    q("INSERT INTO reports (kind, title, detail, about_id) VALUES ('Message', 'Password reset request', ?, ?)", [$text, $u['id']]);
    foreach (allOfficials() as $o) if ($o !== (int) $u['id']) tellUser($o, 'Password reset request', $text, '/reports', null, false);
}

/** The account of a link that still works, or null */
function accountOfLink(string $token, string $lock = ''): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return null;
    return one("SELECT u.*, r.way FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.token_hash = ? AND r.status = 'sent' AND r.sent_at > NOW() - INTERVAL 1 HOUR AND u.status = 'active' $lock", [hash('sha256', $token)]);
}

/** Saves the new password of a person who opened the link in the email, or who logged in with a one-time password. Returns the account. */
function setPasswordWithLink(string $token, string $password, string $again): array
{
    if ($password !== $again) throw new AppError('The passwords are not the same');
    checkPassword($password);
    return together(function () use ($token, $password) {
        $u = accountOfLink($token, 'FOR UPDATE') ?? throw new AppError('This page does not work anymore. Log in with the one-time password again, or ask for a new link.');
        savePassword($u, $password);
        q('DELETE FROM app_tokens WHERE user_id = ?', [$u['id']]); // the app must log in again on every phone
        q('DELETE FROM login_attempts WHERE who = ?', ['mail:' . $u['email']]);
        q("UPDATE reports SET done = 1 WHERE about_id = ? AND title = 'Password reset request'", [$u['id']]);
        $once = $u['way'] === 'official';
        logAction($u, 'account', $once ? 'Chose a new password after a one-time password' : 'Changed a forgotten password by email link');
        tellUser((int) $u['id'], 'Your password was changed', 'You chose a new password with ' . ($once ? 'the one-time password from a Market Official' : 'the link in your email') . '. If this was not you, go to the municipal office.', '/account');
        return $u;
    });
}
