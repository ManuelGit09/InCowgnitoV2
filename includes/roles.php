<?php
/**
 * Website pages for Market Officials: approving cows, registering for a farmer, accounts.
 * The rules themselves are in api/lib.php, so the website and the app always decide the same way.
 */
require_once __DIR__ . '/../api/lib.php';
require_once __DIR__ . '/notices.php';

function h($text): string { return htmlspecialchars((string) $text, ENT_QUOTES); }

/** A secret in every form, so another website cannot press these buttons for a logged-in person */
function formKey(): string
{
    $_SESSION['form_key'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="form_key" value="' . $_SESSION['form_key'] . '">';
}

/** Buttons and forms on the pages below. Returns where to go next, or null when it is another form. */
function rolesPost(array $me): ?string
{
    $do = $_POST['role_action'] ?? null;
    if (!is_string($do)) return null;
    $in = fn (string $k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $back = ['decide' => 'reviews&id=' . rawurlencode($in('id')), 'double_settle' => 'reviews&id=' . rawurlencode($in('id')), 'owner_contact' => 'reviews&id=' . rawurlencode($in('id')), 'message_told' => 'messages', 'set_owner' => 'registry&owner=1'][$do] ?? 'people';
    try {
        if (!hash_equals($_SESSION['form_key'] ?? random_bytes(8), $in('form_key'))) throw new AppError('This page was open too long. Please try again.');
        switch ($do) {
            case 'decide':
                decideCow($me, $in('id'), $in('status'), $in('reason'), $in('breed'), $in('gender'), $in('description'), $in('different') === '1', $in('same_cow') === '1');
                $_SESSION['success'] = h($in('id')) . ['approved' => ' is approved. The owner can now open the certificate.', 'correction' => ' was sent back for correction.', 'rejected' => ' was rejected.'][$in('status')]
                    . ' ' . h(howTold(one(COW . ' WHERE c.cow_id = ?', [$in('id')])));
                return 'reviews';
            case 'double_settle':
                settleDouble($me, $in('id'), $in('other'), $in('keep'), $in('reason'), $in('sure') === '1');
                $_SESSION['success'] = $in('keep') === 'both' ? 'Saved. ' . h($in('id')) . ' and ' . h($in('other')) . ' are different cows. Both stay registered.'
                    : h($in('keep') === $in('id') ? $in('other') : $in('id')) . ' was removed. ' . h($in('keep')) . ' stays registered.';
                return 'reviews&tab=double';
            case 'owner_contact':
                saveContact($me, $in('id'), $in('owner_email'), $in('owner_phone'));
                $_SESSION['success'] = 'The contact of the owner is saved.';
                return $back;
            case 'message_told':
                messageTold($me, (int) $in('id'));
                $_SESSION['success'] = 'Marked as told.';
                return $back;
            case 'set_owner':
                mustBe($me, 'admin');
                $_SESSION['reg_owner'] = ownerFromForm($in);
                return 'registry&step=1';
            case 'user_status':
                setUserStatus($me, (int) $in('id'), $in('status'));
                $_SESSION['success'] = ['active' => 'The account can now be used.', 'suspended' => 'The account is suspended and logged out.', 'declined' => 'The request was declined.'][$in('status')];
                return 'people';
            case 'official_add':
                $password = addOfficial($me, $in('name'), $in('email'));
                $_SESSION['one_time'] = ['name' => $in('name'), 'email' => mb_strtolower($in('email')), 'password' => $password];
                return 'people';
            case 'password_reset':
                $back = 'people&give=' . (int) $in('id');
                if ($in('sure') !== '1') throw new AppError('Tick that you checked the ID and the account');
                $password = newPasswordFor($me, (int) $in('id'));
                $u = one('SELECT full_name, email FROM users WHERE id = ?', [$in('id')]);
                $_SESSION['one_time'] = ['name' => $u['full_name'], 'email' => $u['email'], 'password' => $password, 'id' => (int) $in('id')];
                return 'people';
            case 'password_cancel':
                cancelOneTime($me, (int) $in('id'));
                $_SESSION['success'] = 'The one-time password is cancelled. The password of this person did not change.';
                return 'people';
        }
        throw new AppError('Unknown action');
    } catch (AppError $e) {
        $_SESSION['error'] = h($e->getMessage());
        return $back;
    }
}

/** Who owns the cow that an official is about to register */
function ownerFromForm(callable $in): array
{
    $who = $in('who');
    if ($who === 'self') return ['self' => true];
    if ($in('agreed') !== '1') throw new AppError('The farmer must agree first');
    if ($who === 'account') {
        $u = one("SELECT id, full_name FROM users WHERE id = ? AND user_type = 'user' AND status = 'active'", [$in('owner_id')]) ?? throw new AppError('Choose the farmer');
        return ['id' => (int) $u['id'], 'name' => $u['full_name']];
    }
    $name = mb_substr($in('owner_name'), 0, 150);
    if ($name === '') throw new AppError('Write the name of the farmer');
    $place = addressText($in('place_code'), $in('street')) ?? throw new AppError('Choose the province, municipality and barangay of the farmer');
    [$email, $phone] = ownerContact($in('owner_email'), $in('owner_phone'));
    return ['id' => null, 'name' => $name, 'place' => $place, 'place_code' => $in('place_code'), 'email' => $email, 'phone' => $phone];
}

function waitingCount(): int { return (int) one("SELECT COUNT(*) AS n FROM cow_registrations WHERE approval = 'pending'")['n']; }

/** Cows the server PC has finished come first. The order stays the same otherwise. */
function readyFirst(array $cows): array { usort($cows, fn ($a, $b) => (bool) partsLeft($a) <=> (bool) partsLeft($b)); return $cows; }

/** One cow in a list, the same as a list row in the app */
function reviewRow(array $c, array $me, bool $double = false): void
{
    $photo = array_values(photosOf($c))[0] ?? null;
    $why = $c['approval'] === 'pending' ? cannotDecide($c, $me) : null; ?>
    <a class="review-row" href="dashboard.php?section=reviews&amp;id=<?= rawurlencode($c['cow_id']) ?>">
        <?php if ($photo): ?><img src="<?= h($photo) ?>" alt=""><?php else: ?><span class="icon-tile"><i class="fas fa-cow"></i></span><?php endif; ?>
        <span class="review-text">
            <strong><?= h($c['cow_id']) ?></strong>
            <small><?= h(ownerOf($c)) ?> · <?= h($c['cow_breed'] ?: 'Breed to be checked') ?> · <?= h(day($c['registered_at'])) ?></small>
            <?php if ($why): ?><small>Your own cow: another official must decide</small><?php elseif ($c['decided_name']): ?><small>Decided by <?= h($c['decided_name']) ?></small><?php endif; ?>
        </span>
        <?php if ($double): ?><span class="chip no">Registered twice?</span><?php endif; ?>
        <?php if ($c['approval'] !== 'pending'): echo approvalChip($c); elseif (partsLeft($c)): ?><span class="chip warn">Being checked</span><?php else: ?><span class="chip ok"><?= $why ? 'Checked' : 'Ready to approve' ?></span><?php endif; ?>
    </a><?php
}

function emptyNote(string $text): void { echo '<p class="empty-note"><i class="fas fa-check-circle"></i> ' . h($text) . '</p>'; }

/** Home for Market Officials */
function teamHome(array $me, int $ownCows): void
{
    $n = one("SELECT SUM(approval = 'pending') AS waiting, SUM(approval = 'correction') AS correction, SUM(approval = 'approved') AS approved,
        SUM(approval = 'approved' AND decided_by = ?) AS mine FROM cow_registrations", [$me['id']]);
    $doubles = duplicateMap();
    $newOfficials = (int) one("SELECT COUNT(*) AS n FROM users WHERE status = 'pending'")['n'];
    $transfers = (int) one("SELECT COUNT(*) AS n FROM transfers WHERE status = 'official'")['n'];
    $cows = array_slice(readyFirst(q(COW . " WHERE c.approval = 'pending' ORDER BY c.registered_at, c.id")), 0, 5); ?>
    <div class="overview-container">
        <div class="welcome-section">
            <div class="welcome-content">
                <h1>Welcome back, <?= h(explode(' ', $me['full_name'])[0]) ?>!</h1>
                <p><?= date('l, F j, Y') ?> · <?= TYPES[$me['user_type']] ?></p>
            </div>
        </div>
        <?php if (!aiRunning(5000) || !aiRunning(5001)): ?><p class="note warn"><?= onServerPc() ? 'This is the server PC, but the AI is not running. Open <strong>InCOWgnito</strong> on the desktop. New cows are then checked automatically.' : 'The AI on the server PC is not running. New cows cannot be checked or approved until InCOWgnito is opened there.' ?></p><?php endif; ?>
        <?php if ($doubles): ?><p class="note warn"><?= count($doubles) ?> registrations look like the same cow registered twice. <a href="dashboard.php?section=reviews&amp;tab=double">Compare them</a></p><?php endif; ?>
        <?php if ($newOfficials): ?><p class="note warn"><?= $newOfficials ?> new Market Official account<?= $newOfficials > 1 ? 's are' : ' is' ?> waiting. <a href="dashboard.php?section=people">Check the accounts</a></p><?php endif; ?>
        <?php if ($texts = todoCount()): ?><p class="note warn"><?= $texts ?> owner<?= $texts > 1 ? 's need' : ' needs' ?> a text or a call about a decision. <a href="dashboard.php?section=messages">Messages to owners</a></p><?php endif; ?>
        <?php if ($transfers): ?><p class="note warn"><?= $transfers ?> transfer<?= $transfers > 1 ? 's are' : ' is' ?> waiting for a Market Official. <a href="app/?web=1#/transfers">Open transfers</a></p><?php endif; ?>
        <div class="stats-grid">
            <?php foreach ([['fa-clock', 'Waiting for approval', $n['waiting']], ['fa-edit', 'Needs correction', $n['correction']], ['fa-check-circle', 'Approved cows', $n['approved']], ['fa-user-check', 'Approved by you', $n['mine']]] as [$icon, $label, $value]): ?>
            <div class="stat-card"><div class="stat-icon"><i class="fas <?= $icon ?>"></i></div><div class="stat-details"><h3><?= $label ?></h3><div class="stat-number"><?= (int) $value ?></div></div></div>
            <?php endforeach; ?>
        </div>
        <div class="quick-actions-section" data-cow-list>
            <div class="section-header"><h2>Cows to approve</h2><a class="text-link" href="dashboard.php?section=reviews">View all</a></div>
            <?php foreach ($cows as $c) reviewRow($c, $me, isset($doubles[$c['id']])); if (!$cows) emptyNote('No cows are waiting for approval.'); ?>
        </div>
        <div class="quick-actions-section">
            <div class="section-header"><h2>Quick actions</h2></div>
            <div class="quick-actions-grid">
                <a href="dashboard.php?section=reviews" class="action-btn"><i class="fas fa-clipboard-check"></i><span>Cows to approve</span><small>Approve, send back or reject</small></a>
                <a href="dashboard.php?section=registry&amp;owner=1" class="action-btn"><i class="fas fa-plus"></i><span>Register for a farmer</span><small>Approve it after the server check</small></a>
                <a href="dashboard.php?section=people" class="action-btn"><i class="fas fa-user-shield"></i><span>Accounts</span><small>Officials and farmers</small></a>
                <a href="app/?web=1#/trends" class="action-btn"><i class="fas fa-chart-line"></i><span>Trends and charts</span><small>Registrations and decisions over time</small></a>
                <a href="dashboard.php?section=rejected" class="action-btn"><i class="fas fa-times-circle"></i><span>Rejected registrations</span><small>Rejected, or already registered</small></a>
                <a href="app/?web=1#/verify/reference" class="action-btn"><i class="fas fa-shield-alt"></i><span>Verify ownership</span><small>Check a reference number</small></a>
                <a href="get-app.php" class="action-btn"><i class="fas fa-download"></i><span>Download the app</span><small>For Android phones</small></a>
                <?php if ($ownCows): ?><a href="dashboard.php?section=my_cows" class="action-btn"><i class="fas fa-cow"></i><span>My Cows</span><small>Cows you own yourself</small></a><?php endif; ?>
            </div>
        </div>
    </div><?php
}

function reviewsPage(array $me): void
{
    $tab = in_array($_GET['tab'] ?? '', APPROVAL_TABS, true) ? $_GET['tab'] : 'pending';
    $counts = array_column(q('SELECT approval, COUNT(*) AS n FROM cow_registrations GROUP BY approval'), 'n', 'approval');
    // The oldest waiting cow comes first; decided cows show the newest first.
    $map = duplicateMap();
    $cows = $tab === 'double' ? array_map(fn ($id) => one(COW . ' WHERE c.id = ?', [$id]), array_keys($map)) : q(COW . ' WHERE c.approval = ? ORDER BY ' . ($tab === 'pending' ? 'c.registered_at, c.id' : 'c.decided_at DESC, c.id DESC') . ' LIMIT 100', [$tab]);
    if ($tab === 'pending') $cows = readyFirst($cows); ?>
    <div class="page-header"><h1>Cows to approve</h1><p>The server PC checks each cow first. Then compare the photos and the certificate before you decide.</p></div>
    <div class="status-tabs">
        <?php foreach (['pending' => 'Waiting', 'correction' => 'Needs correction', 'approved' => 'Approved', 'rejected' => 'Rejected', 'double' => 'Registered twice?'] as $key => $label): ?>
        <a class="status-tab <?= $tab === $key ? 'active' : '' ?>" href="dashboard.php?section=reviews&amp;tab=<?= $key ?>"><?= $label ?> <span class="cow-count-badge"><?= $key === 'double' ? count($map) : (int) ($counts[$key] ?? 0) ?></span></a>
        <?php endforeach; ?>
    </div>
    <div class="quick-actions-section" <?= $tab === 'pending' ? 'data-cow-list' : '' ?>>
        <?php foreach ($cows as $c) reviewRow($c, $me, isset($map[$c['id']])); if (!$cows) emptyNote($tab === 'double' ? 'No cow looks registered twice.' : ($tab === 'pending' ? 'No cows are waiting for approval.' : 'Nothing here yet.')); ?>
    </div><?php
}
const APPROVAL_TABS = ['pending', 'correction', 'approved', 'rejected', 'double'];

function reviewPage(array $me, string $id): void
{
    $c = one(COW . ' WHERE c.cow_id = ?', [$id]);
    if (!$c) { echo '<p class="note warn">This cow was not found.</p>'; return; }
    $photos = photosOf($c);
    $paper = json_decode($c['ocr_results'] ?? '', true) ?: [];
    $read = fn ($key) => is_scalar($paper[$key] ?? null) && !in_array($paper[$key], ['', 'HINDI NAKITA', 'N/A'], true) ? (string) $paper[$key] : '';
    $gender = genderOf($c);
    $why = cannotDecide($c, $me);
    $server = onServerPc();
    $doubles = $c['approval'] === 'rejected' ? [] : duplicatesOf($c);
    $parts = [];
    formKey();
    $ai = json_decode($c['ai_results'] ?? '', true) ?: [];
    $seen = is_array($ai['checks'] ?? null) ? $ai['checks'] : [];
    $said = array_combine(VIEWS, array_map(fn ($v) => photoText($ai, $v), VIEWS));
    $problems = is_array($ai['problems'] ?? null) ? $ai['problems'] : [];
    $patches = array_filter(array_map(fn ($x) => count($x['patches']), $ai['coat'] ?? []));
    $doc = $c['document_image'] ? siteUrl() . 'uploads/documents/' . rawurlencode(basename($c['document_image'])) : null;
    $facts = ['Owner' => ownerOf($c), 'Address' => ownerPlace($c), 'Phone' => $c['owner_phone'] ?: $c['user_phone'], 'Email' => $c['owner_email'] ?: $c['user_email'], 'Submitted by' => $c['entered_name'], 'Submitted on' => day($c['registered_at']),
        'Breed' => $c['cow_breed'] ?: 'To be checked', 'Gender' => $gender ?: 'To be checked', 'Purpose' => purposeOf($c)];
    $paperFacts = ['Certificate number' => certificateNo($c), 'Name on the certificate' => $read('buyer_name') ?: $read('owner_name'), 'Address on the certificate' => $read('buyer_address') ?: $read('owner_address'),
        'Seller' => $read('seller_name'), 'Sex on the certificate' => $read('animal_sex'), 'Age on the certificate' => $read('animal_age')];
    $list = function (array $rows) { echo '<dl class="info-card">'; foreach ($rows as $k => $v) if ($v) echo '<div><dt>' . h($k) . '</dt><dd>' . h($v) . '</dd></div>'; echo '</dl>'; }; ?>
    <div class="page-header review-title"><h1><?= h($c['cow_id']) ?></h1><?= approvalChip($c) ?></div>
    <?php foreach ($doubles as $d): $dp = photosOf($d); ?>
    <section class="quick-actions-section double">
        <div class="section-header"><h2>Is this the same cow as <?= h($d['cow_id']) ?>?</h2><?= approvalChip($d) ?></div>
        <p><?= h(implode('. ', $d['why'])) ?>. Owner: <?= h(ownerOf($d)) ?>. Sent on <?= h(day($d['registered_at'])) ?>.</p>
        <div class="double-photos">
            <?php foreach (['right' => 'Right side', 'left' => 'Left side'] as $v => $label): foreach ([[$c['cow_id'], $photos], [$d['cow_id'], $dp]] as [$no, $set]): if (isset($set[$v])): ?>
            <figure><img src="<?= h($set[$v]) ?>" alt="<?= $label ?> of <?= h($no) ?>"><figcaption><?= h($no) ?>, <?= strtolower($label) ?></figcaption></figure>
            <?php endif; endforeach; endforeach; ?>
        </div>
        <a class="btn btn-secondary" href="dashboard.php?section=reviews&amp;id=<?= rawurlencode($d['cow_id']) ?>">Open <?= h($d['cow_id']) ?></a>
        <?php if ($c['approval'] === 'approved' && $d['approval'] === 'approved'): ?>
        <div class="table-container"><table class="double-facts">
            <thead><tr><th scope="col">Compare</th><th scope="col"><?= h($c['cow_id']) ?></th><th scope="col"><?= h($d['cow_id']) ?></th></tr></thead>
            <tbody><?php foreach (doubleFacts($c, $d) as $what => [$one, $two]): ?><tr <?= $one !== $two ? 'class="differs"' : '' ?>><th scope="row"><?= h($what) ?></th><td><?= h($one) ?></td><td><?= h($two) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php if (in_array((int) $me['id'], [(int) $c['user_id'], (int) $d['user_id']], true)): ?><p class="note warn">You own one of these cows, so another Market Official must settle this.</p>
        <?php else: ?>
        <form method="post" class="double-choice">
            <?= formKey() ?><input type="hidden" name="role_action" value="double_settle"><input type="hidden" name="id" value="<?= h($c['cow_id']) ?>"><input type="hidden" name="other" value="<?= h($d['cow_id']) ?>">
            <fieldset>
                <legend>What did you find?</legend>
                <?php foreach ([[$c['cow_id'], $d['cow_id']], [$d['cow_id'], $c['cow_id']]] as [$stay, $go]): ?>
                <label><input type="radio" name="keep" value="<?= h($stay) ?>" required> <span><strong>Same cow. Keep <?= h($stay) ?></strong><small><?= h($go) ?> is removed, its certificate stops being valid, and its owner is told.</small></span></label>
                <?php endforeach; ?>
                <label><input type="radio" name="keep" value="both" required> <span><strong>Different cows. Keep both</strong><small>The warning goes away. Write how you know it.</small></span></label>
            </fieldset>
            <label class="double-reason">Reason <small>(needed when they are different cows)</small><input type="text" name="reason" maxlength="250" placeholder="Example: I saw both cows. The brands are different."></label>
            <label class="double-sure"><input type="checkbox" name="sure" value="1" required> I compared the photos and the papers of both</label>
            <button class="btn btn-primary">Save the decision</button>
        </form>
        <?php endif; ?>
        <?php elseif ($c['approval'] === 'pending' && !$why): ?>
        <form method="post">
            <?= formKey() ?><input type="hidden" name="role_action" value="decide"><input type="hidden" name="id" value="<?= h($c['cow_id']) ?>"><input type="hidden" name="status" value="rejected"><input type="hidden" name="reason" value="This cow is already registered as <?= h($d['cow_id']) ?>.">
            <button class="btn btn-secondary danger">Reject <?= h($c['cow_id']) ?> as a duplicate</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endforeach; ?>
    <div class="review-grid">
        <section class="quick-actions-section">
            <div class="section-header"><h2>Photos</h2></div>
            <div class="review-photos">
                <?php foreach (['front' => 'Front', 'back' => 'Back', 'left' => 'Left side', 'right' => 'Right side'] as $v => $label): ?>
                <figure><?php if (isset($photos[$v])): ?><a href="<?= h($photos[$v]) ?>" target="_blank" rel="noopener"><img src="<?= h($photos[$v]) ?>" alt="<?= $label ?> of the cow"></a><?php else: ?><span class="no-photo">No photo</span><?php endif; ?><figcaption><?= $label ?></figcaption></figure>
                <?php endforeach; ?>
            </div>
            <div class="section-header"><h2>Certificate</h2></div>
            <?php if ($doc && str_ends_with($doc, '.pdf')): ?><a class="btn btn-secondary" href="<?= h($doc) ?>" target="_blank" rel="noopener"><i class="fas fa-file-pdf"></i> Open the certificate</a>
            <?php elseif ($doc): ?><a href="<?= h($doc) ?>" target="_blank" rel="noopener"><img class="review-paper" src="<?= h($doc) ?>" alt="Photo of the certificate"></a>
            <?php else: ?><p class="note warn">No photo of the certificate was sent. Ask to see the paper before you approve.</p><?php endif; ?>
            <?php if (array_filter($paperFacts)) $list($paperFacts); ?>
        </section>
        <div>
            <section class="quick-actions-section">
                <div class="section-header"><h2>Server PC check</h2></div>
                <?php
                foreach (['front' => 'Front', 'back' => 'Back', 'left' => 'Left side', 'right' => 'Right side'] as $v => $label) {
                    if (empty($seen[$v]) && empty($said[$v])) continue;
                    $x = $seen[$v] ?? [];
                    echo '<div class="ai-row"><strong>' . $label . '</strong>';
                    if ($x && !$x['isCow']) echo ' <span class="chip no">No cow found</span>';
                    elseif ($x && $x['breed']) echo ' <span class="chip ok">' . h($x['breed']) . '</span>';
                    if ($x && $x['isCow'] && in_array($x['view'], VIEWS, true) && $x['view'] !== $v) echo ' <span class="chip warn">Looks like the ' . h($x['view']) . '</span>';
                    if (!empty($said[$v])) echo '<p>' . h($said[$v]) . '</p>';
                    echo '</div>';
                }
                if ($patches) echo '<div class="ai-row"><strong>Coat patches</strong><p>' . h(implode(', ', array_map(fn ($side, $n) => "$n on the " . strtolower($side) . ' side', array_keys($patches), $patches))) . '. They are drawn on the certificate.</p></div>';
                $parts = partsToCheck($c);
                $names = ['front' => 'front photo', 'back' => 'back photo', 'left' => 'left photo', 'right' => 'right photo', 'certificate' => 'certificate', 'compare' => 'other cows'];
                foreach ($problems as $part => $p) echo '<p class="note warn"><strong>' . h(ucfirst($names[$part] ?? $part)) . ':</strong> ' . h($p['why']) . '</p>';
                if (!$server && $c['approval'] === 'pending' && partsLeft($c)): ?>
                <p class="note" role="status">The server PC is checking this cow. This page shows the result by itself.</p>
                <script>setInterval(() => { if (!document.activeElement?.matches('textarea, select, input')) location.reload(); }, 8000);</script>
                <?php endif;
                if ($c['approval'] === 'pending' && $server):
                    $new = array_values(array_diff($parts, array_keys($problems)));
                    $all = array_keys($photos);
                    if ($photos) $all[] = 'compare';
                    if ($doc && !str_ends_with($doc, '.pdf')) $all[] = 'certificate'; ?>
                <p id="aiStep" class="note" hidden role="status"></p>
                <button type="button" id="aiRun" class="btn btn-secondary btn-block" <?= $all ? '' : 'disabled' ?>><i class="fas fa-redo-alt"></i> Check again</button>
                <script>
                (() => {
                    const button = document.getElementById('aiRun'), step = document.getElementById('aiStep'), names = <?= json_encode($names) ?>;
                    const check = async (parts, again) => {
                        const problems = {};
                        button.disabled = true; step.hidden = false; step.classList.remove('warn');
                        for (const [i, part] of parts.entries()) {
                            step.textContent = `Checking the ${names[part]} (${i + 1} of ${parts.length}). You do not need to do anything.`;
                            const body = new URLSearchParams({ form_key: <?= json_encode($_SESSION['form_key']) ?>, id: <?= json_encode($c['cow_id']) ?>, part, again });
                            const a = await fetch('ajax/server_check.php', { method: 'POST', body }).then((r) => r.json()).catch(() => null);
                            if (!a?.success) (problems[a?.error ?? 'No answer.'] ??= []).push(names[part]);
                        }
                        // Do not reload over something the official is typing.
                        const typing = document.activeElement?.matches('textarea, select');
                        if (!Object.keys(problems).length && !typing) return location.reload();
                        step.textContent = Object.entries(problems).map(([why, which]) => `${which.join(', ')}: ${why}`).join(' ') || 'The check is finished.';
                        step.classList.toggle('warn', Object.keys(problems).length > 0);
                        button.textContent = 'Reload this page'; button.disabled = false; button.onclick = () => location.reload();
                    };
                    button.onclick = () => check(<?= json_encode($parts ?: $all) ?>, '1');
                    const waiting = <?= json_encode($new) ?>;
                    if (waiting.length) check(waiting, '');
                })();
                </script>
                <?php endif; ?>
            </section>
            <section class="quick-actions-section">
                <div class="section-header"><h2>Registration</h2></div>
                <?php $list($facts); ?>
            </section>
            <?php contactForm($c); ?>
            <section class="quick-actions-section">
                <div class="section-header"><h2>Decision</h2></div>
                <?php if ($c['approval'] !== 'pending'):
                    $list(['Decision' => ['approved' => 'Approved'] [$c['approval']] ?? APPROVALS[$c['approval']], 'Decided by' => $c['decided_name'], 'Date' => day($c['decided_at']), 'Reason' => $c['approval'] === 'approved' ? null : $c['decision_reason']]);
                elseif ($why): ?><p class="note"><?= h($why) ?></p>
                <?php else: ?>
                <form method="post">
                    <?= formKey() ?><input type="hidden" name="role_action" value="decide"><input type="hidden" name="id" value="<?= h($c['cow_id']) ?>">
                    <?php [$ab, $ag] = [seenByAi($c, 'breed'), seenByAi($c, 'gender')]; choose('breed', 'Breed' . ($ab ? " (AI sees $ab)" : ''), BREEDS, $c['cow_breed'] ?: $ab); choose('gender', 'Gender' . ($ag ? " (AI sees $ag)" : ''), ['Female', 'Male'], $gender ?: $ag); ?>
                    <?php if ($ab && $c['cow_breed'] && $ab !== $c['cow_breed']): ?><p class="note warn">The registration says <?= h($c['cow_breed']) ?>, but the AI sees <?= h($ab) ?>. Look at the photos before you approve.</p><?php endif; ?>
                    <?php if ($doubt = breedDoubt($c)): ?><p class="note warn"><strong>Check the breed.</strong> <?= h($doubt) ?></p><?php endif; ?>
                    <?php $sex = ['M' => 'Male', 'L' => 'Male', 'F' => 'Female', 'B' => 'Female'][strtoupper(substr(trim($read('animal_sex')), 0, 1))] ?? '';
                    if ($sex && $ag && $sex !== $ag): ?><p class="note warn">The certificate says <?= $sex ?>, but the AI sees <?= h($ag) ?>. Is this the certificate of this cow?</p><?php endif; ?>
                    <?php $left = partsLeft($c); if ($left): ?><p class="note warn">The check is not finished. You can approve when it is done.</p><?php endif; ?>
                    <?php if (array_filter($doubles, fn ($d) => $d['approval'] === 'approved')): ?><label class="checkbox-label agree"><input type="checkbox" name="different" value="1"> <span>I compared the photos and papers. These are different cows.</span></label><?php endif; ?>
                    <?php if ($mixed = mixedPhotos($c)): ?><p class="note warn"><strong>Are these photos of one cow?</strong> <?= h($mixed) ?></p>
                    <label class="checkbox-label agree"><input type="checkbox" name="same_cow" value="1"> <span>I compared the four photos. They show the same cow.</span></label>
                    <?php else: ?><p class="note">Make sure all four photos show the same cow.</p><?php endif; ?>
                    <div class="form-group"><label for="description">Description on the certificate</label><textarea id="description" name="description" rows="4" maxlength="<?= TEXT_MOST ?>" placeholder="The AI writes this. Correct it if it is wrong."><?= h(descriptionOf($c)) ?></textarea></div>
                    <button class="btn btn-primary btn-block" name="status" value="approved" <?= $left ? 'disabled' : '' ?>><i class="fas fa-check"></i> Approve</button>
                    <div class="form-group reason"><label for="reason">Reason, if you do not approve</label><textarea id="reason" name="reason" rows="3" maxlength="250" placeholder="Example: The certificate photo is blurry"></textarea></div>
                    <div class="two-buttons">
                        <button class="btn btn-secondary" name="status" value="correction"><i class="fas fa-edit"></i> Needs correction</button>
                        <button class="btn btn-secondary danger" name="status" value="rejected"><i class="fas fa-times"></i> Reject</button>
                    </div>
                </form>
                <?php endif; ?>
            </section>
        </div>
    </div>
    <?php if (!$c['user_id'] && $c['approval'] !== 'rejected'): ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>PIN of the owner</h2><a class="text-link" href="app/?web=1#/receipt/<?= rawurlencode($c['cow_id']) ?>"><?= $c['pin_hash'] ? 'Receipt and PIN' : 'Make a PIN' ?></a></div>
        <p class="note"><?= $c['pin_hash'] ? 'The owner has an unused PIN.' : 'The owner has no unused PIN.' ?> This owner has no account. The PIN prints the certificate one time after the cow is approved.</p>
    </section>
    <?php endif; ?>
    <?php $past = historyFor($me, ['search' => $c['cow_id']], 20); ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Decisions on this cow</h2><a class="text-link" href="dashboard.php?section=history&amp;search=<?= rawurlencode($c['cow_id']) ?>">Open in Action history</a></div>
        <?php historyLines($past['lines'], true); if (!$past['lines']) emptyNote('No decision yet.'); ?>
    </section><?php
}

function choose(string $name, string $label, array $options, string $now = ''): void
{
    echo "<div class=\"form-group\"><label for=\"$name\">$label</label><select id=\"$name\" name=\"$name\"><option value=\"\">Choose</option>";
    foreach ($options as $o) echo '<option' . ($o === $now ? ' selected' : '') . ">$o</option>";
    echo '</select></div>';
}

/** An official first says whose cow it is */
function ownerPage(array $me): void
{
    $farmers = q("SELECT id, full_name, place, email FROM users WHERE user_type = 'user' AND status = 'active' ORDER BY full_name"); ?>
    <div class="page-header"><h1>Who owns this cow?</h1><p>You are registering for someone else. After the server PC checked the cow, you or another Market Official can approve it.</p></div>
    <form method="post" class="quick-actions-section owner-form">
        <?= formKey() ?><input type="hidden" name="role_action" value="set_owner">
        <label class="pick"><input type="radio" name="who" value="new" checked> Farmer without an account</label>
        <div class="pick-body">
            <div class="form-group"><label for="owner_name">Full name</label><input id="owner_name" name="owner_name" maxlength="150"></div>
            <?php addressFields('', '', false); ?>
            <?php contactFields(); ?>
        </div>
        <label class="pick"><input type="radio" name="who" value="account"> Farmer with an account</label>
        <div class="pick-body">
            <div class="form-group"><label for="owner_id">Farmer</label><select id="owner_id" name="owner_id"><option value="">Choose</option>
                <?php foreach ($farmers as $f): ?><option value="<?= (int) $f['id'] ?>"><?= h($f['full_name'] . ' · ' . ($f['place'] ?: $f['email'])) ?></option><?php endforeach; ?></select></div>
        </div>
        <label class="pick"><input type="radio" name="who" value="self"> This is my own cow</label>
        <label class="checkbox-label agree"><input type="checkbox" name="agreed" value="1"> <span>The farmer agrees that the municipality keeps these details.</span></label>
        <button class="btn btn-primary btn-block">Continue <i class="fas fa-arrow-right"></i></button>
    </form><?php
}

/** Accounts, for Market Officials only */
function peoplePage(array $me): void
{
    $users = q("SELECT * FROM users ORDER BY FIELD(status, 'pending', 'active', 'suspended'), FIELD(user_type, 'admin', 'user'), full_name");
    $new = array_filter($users, fn ($u) => $u['status'] === 'pending');
    $once = $_SESSION['one_time'] ?? null;
    unset($_SESSION['one_time']);
    $ends = oneTimeEnds();
    $give = current(array_filter($users, fn ($u) => $u['status'] === 'active' && (int) $u['id'] === (int) ($_GET['give'] ?? 0) && (int) $u['id'] !== (int) $me['id']));
    $button = function (array $u, string $status, string $label, string $class = 'btn-action', string $ask = '') {
        echo '<form method="post"' . ($ask ? ' onsubmit="return confirm(\'' . h($ask) . '\')"' : '') . '>' . formKey() . '<input type="hidden" name="id" value="' . (int) $u['id'] . '">'
            . '<input type="hidden" name="role_action" value="' . ($status === 'cancel' ? 'password_cancel' : 'user_status') . '"><button class="' . $class . '" name="status" value="' . $status . '">' . $label . '</button></form>';
    }; ?>
    <div class="page-header"><h1>Accounts</h1><p>Add Market Officials, and suspend accounts. Nobody can sign up as a Market Official.</p></div>
    <?php if ($once): ?>
    <div class="id-card"><span class="eyebrow">One-time password, shown only once</span><strong><?= h($once['password']) ?></strong><p>For <?= h($once['name']) ?> (<?= h($once['email']) ?>). Give it to them in person. It works for <?= ONE_TIME_HOURS ?> hours. When they log in with it, they must choose their own password.</p></div>
    <?php if (isset($once['id'])): ?><div class="person"><span class="review-text"><strong>Wrong account, or pressed by accident?</strong><small>Cancel it. The password of <?= h($once['name']) ?> has not changed.</small></span><span class="person-actions"><?php $button($once, 'cancel', 'Cancel this password', 'btn-action btn-delete'); ?></span></div><?php endif; ?>
    <?php endif; ?>
    <?php if ($give): ?>
    <section class="quick-actions-section">
        <a class="back-link" href="dashboard.php?section=people"><i class="fas fa-arrow-left"></i> All accounts</a>
        <div class="section-header"><h2>Make a one-time password for this person?</h2></div>
        <div class="person"><span class="review-text"><strong><?= h($give['full_name']) ?></strong><small><?= TYPES[$give['user_type']] ?> · <?= h($give['email']) ?><?= $give['place'] ? ' · ' . h($give['place']) : '' ?></small></span></div>
        <p class="note">Their old password keeps working until they choose a new one. You can cancel it until then.</p>
        <form method="post">
            <?= formKey() ?><input type="hidden" name="role_action" value="password_reset"><input type="hidden" name="id" value="<?= (int) $give['id'] ?>">
            <label class="checkbox-label agree"><input type="checkbox" name="sure" value="1" required> <span>I checked the ID. This is the right account.</span></label>
            <div class="person-actions"><button class="btn btn-primary"><i class="fas fa-key"></i> Make the password</button><a class="btn btn-secondary" href="dashboard.php?section=people">No, go back</a></div>
        </form>
    </section>
    <?php endif; ?>
    <?php if ($new): ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Older requests to be a Market Official</h2></div>
        <?php foreach ($new as $u): ?>
        <div class="person"><span class="review-text"><strong><?= h($u['full_name']) ?></strong><small><?= h($u['email']) ?> · asked on <?= h(day($u['created_at'])) ?></small></span>
            <span class="person-actions"><?php $button($u, 'active', 'Approve', 'btn-action btn-view'); $button($u, 'declined', 'Decline', 'btn-action btn-delete', 'Decline and remove this request?'); ?></span></div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Add a Market Official</h2></div>
        <form method="post" class="add-form">
            <?= formKey() ?><input type="hidden" name="role_action" value="official_add">
            <div class="form-group"><label for="official_name">Full name</label><input id="official_name" name="name" maxlength="100" required></div>
            <div class="form-group"><label for="official_email">Email</label><input id="official_email" name="email" type="email" maxlength="190" required></div>
            <button class="btn btn-primary"><i class="fas fa-plus"></i> Add</button>
        </form>
    </section>
    <section class="quick-actions-section">
        <div class="section-header"><h2>All accounts</h2></div>
        <?php foreach ($users as $u): if ($u['status'] === 'pending') continue; $self = (int) $u['id'] === (int) $me['id']; ?>
        <div class="person"><span class="review-text"><strong><?= h($u['full_name']) ?><?= $self ? ' (you)' : '' ?></strong><small><?= TYPES[$u['user_type']] ?> · <?= h($u['email']) ?><?= isset($ends[$u['id']]) ? '<br>One-time password works until ' . date('j M, g:i A', $ends[$u['id']]) : '' ?></small></span>
            <span class="chip <?= $u['status'] === 'active' ? 'ok' : 'no' ?>"><?= $u['status'] === 'active' ? 'Active' : 'Suspended' ?></span>
            <?php if (!$self): ?><span class="person-actions"><?php
                if ($u['status'] === 'active') { if (isset($ends[$u['id']])) $button($u, 'cancel', 'Cancel one-time password'); else echo '<a class="btn-action" href="dashboard.php?section=people&amp;give=' . (int) $u['id'] . '">New password</a>'; $button($u, 'suspended', 'Suspend', 'btn-action btn-delete', 'Suspend this account?'); }
                else $button($u, 'active', 'Allow again'); ?></span><?php endif; ?></div>
        <?php endforeach; ?>
    </section><?php
}

/** Farmers, and officials who are not at the server PC, only send photos. The server PC does the AI work. */
function simpleRegister(array $me): void
{
    $official = $me['user_type'] === 'admin';
    $kept = $_SESSION['cow_images'] ?? [];
    $paper = $_SESSION['document_image'] ?? ''; ?>
    <div class="page-header"><h1><?= $official ? 'Register a cow' : 'Pre-register a cow' ?></h1><p>Send the photos and the certificate. The office identifies the cow, reads the certificate and approves it.</p></div>
    <?php if ($official): $o = $_SESSION['reg_owner']; ?><p class="note">Owner: <strong><?= isset($o['self']) ? 'You' : h($o['name']) ?></strong>. <a href="dashboard.php?section=registry&amp;owner=1">Change</a></p>
    <?php else: ?><p class="note">The cow stays pending, without a certificate, until it is approved.</p><?php endif; ?>
    <form id="simpleForm" class="simple-form">
        <section class="quick-actions-section">
            <div class="section-header"><h2>1. Photos of the cow</h2></div>
            <div class="photo-slots">
                <?php foreach (['front' => 'Front', 'back' => 'Back', 'left' => 'Left side', 'right' => 'Right side'] as $v => $label): $src = !empty($kept[$v]) ? 'uploads/cows/' . rawurlencode(basename($kept[$v])) : ''; ?>
                <button type="button" class="slot <?= $src ? 'done' : '' ?>" data-view="<?= $v ?>" data-title="<?= $label ?> of the cow"><img alt="" <?= $src ? 'src="' . h($src) . '"' : 'hidden' ?>><span><i class="fas fa-camera"></i> <?= $label ?></span></button>
                <?php endforeach; ?>
            </div>
            <p class="photo-choice-note">All four photos must be of the cow you are registering.</p>
            <button type="button" class="btn btn-secondary" id="removePhotos" hidden><i class="fas fa-trash"></i> Remove all photos</button>
        </section>
        <section class="quick-actions-section">
            <div class="section-header"><h2>2. Ownership certificate</h2></div>
            <div class="form-group"><label for="cert_type">Kind of paper</label><select id="cert_type" name="cert_type"><option value="A">Type A, ownership certificate</option><option value="B">Type B, transfer certificate</option></select></div>
            <button type="button" class="slot paper <?= $paper ? 'done' : '' ?>" data-view="paper" data-title="Photo of the certificate"><img alt="" <?= $paper ? 'src="uploads/documents/' . h(rawurlencode(basename($paper))) . '"' : 'hidden' ?>><span><i class="fas fa-file-image"></i> Photo of the certificate</span></button>
        </section>
        <section class="quick-actions-section">
            <div class="section-header"><h2>3. Purpose</h2></div>
            <div class="form-group"><label for="status">What is this cow for?</label><select id="status" name="status">
                <?php foreach (['breeding', 'dairy', 'caring', 'slaughter', 'buy_sell', 'auction', 'other'] as $p): ?><option value="<?= $p ?>"><?= PURPOSES[$p] ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label for="notes">Notes (optional)</label><textarea id="notes" name="notes" rows="2" maxlength="500"></textarea></div>
            <button class="btn btn-primary btn-block" id="simpleSend"><i class="fas fa-paper-plane"></i> Send for approval</button>
        </section>
    </form>
    <script>
    (() => {
        const form = document.getElementById('simpleForm'), send = document.getElementById('simpleSend');
        let busy = 0;
        const slots = [...form.querySelectorAll('.photo-slots .slot')], remove = document.getElementById('removePhotos');
        const others = () => Object.fromEntries(slots.filter((s) => s.matches('.done')).map((s) => [s.dataset.view, s.querySelector('img').src]));
        const showRemove = () => { remove.hidden = !slots.some((s) => s.matches('.done')); };
        remove.onclick = async () => {
            if (busy) return;
            const done = await fetch('upload_cow_image.php', { method: 'POST', body: new URLSearchParams({ clear: 1 }) }).then((r) => r.json()).catch(() => null);
            if (!done?.success) return showNotification('The photos were not removed. Check the connection.', 'error');
            slots.forEach((s) => { s.classList.remove('done'); const i = s.querySelector('img'); i.hidden = true; i.removeAttribute('src'); }); showRemove();
        };
        showRemove();
        form.querySelectorAll('.slot').forEach((slot) => slot.addEventListener('click', async () => {
            const view = slot.dataset.view, file = await askPhoto(slot.dataset.title, view === 'paper' ? '' : view, others());
            if (!file) return;
            busy++; send.disabled = true; slot.classList.add('busy');
            try {
                const c = await smallPhoto(file), body = new FormData();
                if (view === 'paper') body.append('image', c.toDataURL('image/jpeg', .9));
                else { body.append('image', await photoFile(c, view + '.jpg')); body.append('view', view); }
                const a = await fetch(view === 'paper' ? 'ajax/save_certificate.php' : 'upload_cow_image.php', { method: 'POST', body }).then((r) => r.json());
                if (!a.success) throw new Error(a.error);
                const img = slot.querySelector('img'); img.src = c.toDataURL('image/jpeg', .7); img.hidden = false; slot.classList.add('done'); showRemove();
            } catch (e) { showNotification('This photo was not saved. ' + (e instanceof TypeError || e.name === 'InvalidStateError' ? 'Use a JPG or PNG photo and check the connection.' : e.message), 'error'); }
            busy--; slot.classList.remove('busy'); send.disabled = busy > 0;
        }));
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const missing = [...form.querySelectorAll('.photo-slots .slot:not(.done)')].length;
            if (missing) return showNotification(`Add ${missing} more photo${missing > 1 ? 's' : ''} of the cow`, 'warning');
            if (!form.querySelector('.paper.done') && !confirm('Send without a photo of the certificate? The office may send it back.')) return;
            send.disabled = true;
            const a = await fetch('ajax/register_cow_complete.php', { method: 'POST', body: new URLSearchParams(new FormData(form)) }).then((r) => r.json()).catch(() => null);
            if (!a?.success) { send.disabled = false; return showNotification(a?.error ?? 'Not sent. Check the connection and try again.', 'error'); }
            showNotification(`${a.cow_id} is sent. It stays pending until it is approved.`, 'success');
            setTimeout(() => { location.href = 'dashboard.php?section=overview'; }, 1800);
        });
    })();
    </script><?php
}
