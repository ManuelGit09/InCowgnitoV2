<?php
/** Active and inactive cows. A registered cow stays active for one year. Its owner must press Active again within that year, otherwise it becomes inactive. Loaded by lib.php. */

const REMIND_DAYS = 30; // the owner is told this many days before
/** The year starts when the cow was registered (approved), and again each time somebody confirms it */
const ACTIVE_FROM = 'COALESCE(c.confirmed_at, c.decided_at, c.registered_at)';

/** The last day of the year of a registered cow, as a time. Null for a cow that is not approved. */
function activeUntil(array $c): ?int
{
    return $c['approval'] === 'approved' ? strtotime('+1 year', strtotime($c['confirmed_at'] ?? $c['decided_at'] ?? $c['registered_at'])) : null;
}

/** Active: starts a new year, also when the cow is already active. Only the owner can do this, or an official when the owner has no account. Returns the new last day. */
function setActive(array $me, string $id, bool $on): string
{
    return together(function () use ($me, $id, $on) {
        q('SELECT id FROM cow_registrations WHERE cow_id = ? FOR UPDATE', [$id]);
        $c = one(COW . ' WHERE c.cow_id = ?', [$id]);
        $may = $c && ($c['user_id'] ? (int) $c['user_id'] === (int) $me['id'] : $me['user_type'] === 'admin');
        if (!$may) throw new AppError($c && $me['user_type'] === 'admin' ? 'Only the owner of this cow can change this' : 'Cow not found');
        if ($c['approval'] !== 'approved') throw new AppError('This cow is not approved yet');
        if (!$on && openTransfer($c)) throw new AppError('Cancel the transfer first');
        $old = ucfirst($c['record_status']);
        if ($on) q("UPDATE cow_registrations SET record_status = 'active', deleted_at = NULL, confirmed_at = NOW(), reminded_at = NULL WHERE id = ?", [$c['id']]);
        else {
            q("UPDATE cow_registrations SET record_status = 'inactive', deleted_at = NOW() WHERE id = ?", [$c['id']]);
            q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$c['id']]);
        }
        $until = date('j M Y', activeUntil(one('SELECT * FROM cow_registrations WHERE id = ?', [$c['id']])));
        logAction($me, 'cow', $on && $old === 'Active' ? 'Confirmed that a cow is active' : 'Changed a cow to ' . ($on ? 'active' : 'inactive'), $id, ownerOf($c),
            ['Record' => [$old, $on ? 'Active' : 'Inactive'], 'Active until' => $on ? [date('j M Y', activeUntil($c)), $until] : ['', '']]);
        return $until;
    });
}

/** Reminds owners, and makes cows inactive when their year is over. Runs in worker.php and when a page is opened, so it does not depend on one of them. */
function yearlyCheck(): void
{
    $system = ['via' => 'Automatic check'];
    $year = ACTIVE_FROM . ' + INTERVAL 1 YEAR';
    $how = fn (array $c) => $c['user_id'] ? 'open the cow and press Active' : 'ask a Market Official at the municipal office to mark it as active';
    try {
        // A cow in a transfer waits until the transfer is finished.
        foreach (q(COW . " WHERE c.approval = 'approved' AND c.record_status = 'active' AND $year <= NOW()
            AND NOT EXISTS (SELECT 1 FROM transfers t WHERE t.cow_registration_id = c.id AND t.status IN ('buyer', 'official'))") as $c) {
            together(function () use ($c, $system, $year, $how) {
                // Two pages at the same moment: only the first one changes the cow and tells the owner.
                if (q("UPDATE cow_registrations c SET c.record_status = 'inactive', c.deleted_at = NOW() WHERE c.id = ? AND c.record_status = 'active' AND $year <= NOW()", [$c['id']]) !== 1) return;
                q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$c['id']]);
                logAction($system, 'cow', 'Changed a cow to inactive', $c['cow_id'], ownerOf($c), ['Record' => ['Active', 'Inactive'], 'Reason' => ['', 'Not confirmed as active for one year']]);
                tellOwner($c, "{$c['cow_id']} is now inactive", 'Nobody confirmed for one year that this cow is still active. It is still registered, but it cannot be sold or transferred. If you still have the cow, ' . $how($c) . '.');
            });
        }
        foreach (q(COW . " WHERE c.approval = 'approved' AND c.record_status = 'active' AND c.reminded_at IS NULL AND $year > NOW() AND $year <= NOW() + INTERVAL " . REMIND_DAYS . ' DAY') as $c) {
            together(function () use ($c, $how) {
                if (q('UPDATE cow_registrations SET reminded_at = NOW() WHERE id = ? AND reminded_at IS NULL', [$c['id']]) !== 1) return;
                tellOwner($c, "Do you still have {$c['cow_id']}?", 'If yes, ' . $how($c) . ' before ' . date('j F Y', activeUntil($c)) . '. Otherwise the cow becomes inactive.');
            });
        }
    } catch (Throwable $e) { error_log('InCOWgnito yearly check: ' . $e->getMessage()); } // the page itself must still open
}
