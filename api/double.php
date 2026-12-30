<?php
/**
 * Two approved cows that look like the same cow. A Market Official compares them and settles it:
 * one stays registered and the other is removed, or both stay because they are different cows.
 */

/** $keep: the number of the cow that stays, or 'both' */
function settleDouble(array $me, string $id, string $other, string $keep, string $reason, bool $sure): void
{
    mustBe($me, 'admin');
    if (!in_array($keep, [$id, $other, 'both'], true)) throw new AppError('Choose what to do with the two registrations');
    if (!$sure) throw new AppError('Tick that you compared the photos and the papers');
    $reason = mb_substr(trim($reason), 0, 250);
    if ($keep === 'both' && $reason === '') throw new AppError('Write how you know that they are different cows');
    together(function () use ($me, $id, $other, $keep, $reason) {
        q("SELECT GET_LOCK('incow_decide', 30)");
        $a = one(COW . ' WHERE c.cow_id = ?', [$id]) ?? throw new AppError('Cow not found');
        $b = one(COW . ' WHERE c.cow_id = ?', [$other]) ?? throw new AppError('Cow not found');
        if (in_array((int) $me['id'], [(int) $a['user_id'], (int) $b['user_id']], true)) throw new AppError('Another Market Official must do this, because you own one of these cows');
        if ($a['approval'] !== 'approved' || !array_filter(duplicatesOf($a), fn ($d) => $d['cow_id'] === $other && $d['approval'] === 'approved')) throw new AppError('This was already settled, or one of the two is not approved');
        if ($keep === 'both') {
            $ai = aiOf($a);
            $ai['different'] = array_values(array_unique([...(is_array($ai['different'] ?? null) ? $ai['different'] : []), $other]));
            q('UPDATE cow_registrations SET ai_results = ? WHERE id = ?', [json_encode($ai, JSON_UNESCAPED_UNICODE), $a['id']]);
            logAction($me, 'cow', 'Compared two cows: they are different', $id, ownerOf($a), ['Compared, different from' => ['', $other], 'Reason' => ['', $reason]]);
            return;
        }
        $gone = $keep === $id ? $b : $a;
        if (openTransfer($gone)) throw new AppError("{$gone['cow_id']} is being transferred. Finish or cancel the transfer first.");
        q("UPDATE cow_registrations SET approval = 'rejected', decision_reason = ?, decided_by = ?, decided_at = NOW() WHERE id = ?", ["Registered twice. The valid registration is $keep.", $me['id'], $gone['id']]);
        q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$gone['id']]);
        logAction($me, 'cow', 'Removed a double registration', $gone['cow_id'], ownerOf($gone), ['Status' => ['Approved', 'Rejected'], 'Kept' => ['', $keep], 'Reason' => ['', $reason]]);
        tellOwner($gone, "{$gone['cow_id']} was removed", "This cow was registered twice. The valid registration is $keep. The certificate of {$gone['cow_id']} is no longer valid.");
    });
}

/** What an official needs to choose which one stays: ['Owner' => [of a, of b], ...] */
function doubleFacts(array $a, array $b): array
{
    $of = fn (array $c) => ['Owner' => ownerOf($c), 'Certificate number' => certificateNo($c) ?: 'Not given', 'Breed' => $c['cow_breed'] ?: 'Not given', 'Gender' => genderOf($c) ?: 'Not given', 'Sent on' => day($c['registered_at']),
        'Now' => openTransfer($c) ? 'Being transferred' : (one('SELECT 1 AS x FROM listings WHERE cow_registration_id = ? AND active = 1', [$c['id']]) ? 'For sale in the marketplace' : ($c['record_status'] === 'active' ? 'Active' : 'Inactive'))];
    return array_merge_recursive(array_map(fn ($v) => [$v], $of($a)), array_map(fn ($v) => [$v], $of($b)));
}
