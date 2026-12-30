<?php
/**
 * One-time passwords. A Market Official makes one after checking the ID of the person.
 * It opens only the page where the person chooses their own password. Until that is done the old password
 * keeps working, so an official who picked the wrong account can cancel it and nothing has changed. Loaded by lib.php.
 */

const ONE_TIME_HOURS = 24;

/** Makes the password that is shown once. An older one stops working. */
function makeOneTime(array $me, int $user): string
{
    $password = 'Cow-' . bin2hex(random_bytes(4));
    endOneTime($user, 'cancelled');
    q('INSERT INTO one_time_passwords (user_id, password_hash, given_by) VALUES (?, ?, ?)', [$user, password_hash($password, PASSWORD_DEFAULT), $me['id']]);
    return $password;
}

/** Ends the waiting one-time password, and also the page of somebody who is just choosing a password. Returns how many were waiting. */
function endOneTime(int $user, string $as): int
{
    q("UPDATE password_resets SET status = 'ended' WHERE user_id = ?", [$user]);
    return q("UPDATE one_time_passwords SET status = ? WHERE user_id = ? AND status = 'waiting'", [$as, $user]);
}

/** The waiting one-time password of an account, or null */
function oneTimeOf(int $user): ?array
{
    return one("SELECT * FROM one_time_passwords WHERE user_id = ? AND status = 'waiting' AND created_at > NOW() - INTERVAL " . ONE_TIME_HOURS . ' HOUR ORDER BY id DESC', [$user]);
}

/** user number => the time until which its one-time password works. For the list of accounts. */
function oneTimeEnds(): array
{
    return array_map(fn ($t) => strtotime($t) + ONE_TIME_HOURS * 3600, array_column(q("SELECT user_id, created_at FROM one_time_passwords WHERE status = 'waiting' AND created_at > NOW() - INTERVAL " . ONE_TIME_HOURS . ' HOUR'), 'created_at', 'user_id'));
}

/** A Market Official gives a one-time password. Nothing changes for the person until they use it. */
function newPasswordFor(array $me, int $id): string
{
    mustBe($me, 'admin');
    return together(function () use ($me, $id) {
        $u = one("SELECT * FROM users WHERE id = ? AND status = 'active' AND id <> ? FOR UPDATE", [$id, $me['id']]) ?? throw new AppError('User not found');
        q('DELETE FROM login_attempts WHERE who = ?', ['mail:' . $u['email']]); // they often tried the forgotten password too many times
        logAction($me, 'account', 'Gave a one-time password', null, "{$u['full_name']}, {$u['email']}");
        return makeOneTime($me, $id);
    });
}

/** The official pressed it by accident or picked the wrong account */
function cancelOneTime(array $me, int $id): void
{
    mustBe($me, 'admin');
    together(function () use ($me, $id) {
        $u = one('SELECT * FROM users WHERE id = ? FOR UPDATE', [$id]) ?? throw new AppError('User not found');
        if (!endOneTime($id, 'cancelled')) throw new AppError('This one-time password was already used or cancelled');
        logAction($me, 'account', 'Cancelled a one-time password', null, "{$u['full_name']}, {$u['email']}");
    });
}

/** The person logged in with it: a key that only opens the page to choose a new password, for one hour */
function chooseKey(array $u): string
{
    $key = bin2hex(random_bytes(32));
    together(function () use ($u, $key) {
        q("UPDATE password_resets SET status = 'ended' WHERE user_id = ?", [$u['id']]);
        q("INSERT INTO password_resets (user_id, token_hash, status, sent_at, way) VALUES (?, ?, 'sent', NOW(), 'official')", [$u['id'], hash('sha256', $key)]);
    });
    return $key;
}

/** Saves the password that a person chose themselves. A waiting one-time password and links stop working. */
function savePassword(array $u, string $password): void
{
    checkPassword($password);
    if (($once = oneTimeOf((int) $u['id'])) && password_verify($password, $once['password_hash'])) throw new AppError('Choose another password, not the one-time password');
    q('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    endOneTime((int) $u['id'], 'used');
}
