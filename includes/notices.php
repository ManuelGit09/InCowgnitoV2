<?php
/** Website pages: notifications, action history, and messages to owners. The data comes from api/notify.php. */

function momentOf(int $ms): string { return date('j M Y, g:i A', intdiv($ms, 1000)); }

/** A page of the app, opened from the website. Cows to approve have their own website page. */
function pageOf(string $link): string
{
    if (preg_match('#^/reviews/(COW-[\d-]+)$#', $link, $m)) return 'dashboard.php?section=reviews&id=' . $m[1];
    return ['/account' => 'dashboard.php?section=account', '/users' => 'dashboard.php?section=people'][$link] ?? 'app/?web=1#' . $link;
}

function noticesPage(array $me): void
{
    $all = noticesOf((int) $me['id'], 100);
    if ($all) readNotices((int) $me['id'], $all[0]['id']); ?>
    <div class="page-header"><h1>Notifications</h1><p><?= $me['user_type'] === 'admin' ? 'Cows, transfers and accounts that need you.' : 'Every decision about your cows and transfers.' . (mailReady() ? ' They are also sent to your email.' : '') ?></p></div>
    <div class="quick-actions-section">
        <?php foreach ($all as $n): $tag = $n['link'] ? 'a' : 'div'; ?>
        <<?= $tag ?> class="review-row notice"<?= $n['link'] ? ' href="' . h(pageOf($n['link'])) . '"' : '' ?>>
            <span class="review-text"><strong><?= h($n['title']) ?></strong><span><?= h($n['text']) ?></span><small><?= momentOf($n['at']) ?></small></span>
            <?php if (!$n['read']): ?><span class="chip warn">New</span><?php endif; ?>
        </<?= $tag ?>>
        <?php endforeach; if (!$all) emptyNote('No notifications yet.'); ?>
    </div><?php
}

/** Decisions of the history. short: on the page of one cow */
function historyLines(array $lines, bool $short = false): void
{
    foreach ($lines as $l): ?>
    <div class="history-line">
        <time><?= momentOf($l['at']) ?></time>
        <div class="review-text">
            <span><span class="chip <?= ['approved' => 'ok', 'rejected' => 'no', 'correction' => 'warn'][$l['decision']] ?>"><?= h($l['action']) ?></span></span>
            <?php if (!$short): ?><strong><a href="dashboard.php?section=history&amp;search=<?= rawurlencode($l['cow']) ?>"><?= h($l['cow']) ?></a><?= $l['target'] !== '' ? ' · ' . h($l['target']) : '' ?></strong><?php endif; ?>
            <span>Decided by <b><?= h($l['who']) ?></b><?= $l['mine'] ? ' (you)' : '' ?></span>
            <?php foreach ($l['changes'] as $c): ?><small><?= h($c['name']) ?>: <?= h($c['new']) ?></small><?php endforeach; ?>
        </div>
    </div>
    <?php endforeach;
}

function historyPage(array $me): void
{
    $official = $me['user_type'] === 'admin';
    $want = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', array_intersect_key($_GET, array_flip(['decision', 'search', 'from', 'to', 'before']))), 'strlen');
    $found = historyFor($me, $want);
    $now = fn (string $k) => $want[$k] ?? ''; ?>
    <div class="page-header"><h1>Action history</h1><p><?= $official ? 'Each registration that was approved, rejected or sent back, and who decided.' : 'The decisions on your cows, and who decided.' ?></p></div>
    <form class="quick-actions-section history-filter" method="get">
        <input type="hidden" name="section" value="history">
        <div class="form-group"><label for="decision">Decision</label><select id="decision" name="decision"><option value="">All decisions</option><?php foreach (HISTORY_DECISIONS as $key => [$label]): ?><option value="<?= $key ?>"<?= $now('decision') === $key ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="search"><?= $official ? 'Cow, owner or official' : 'Cow or official' ?></label><input id="search" name="search" maxlength="100" value="<?= h($now('search')) ?>" placeholder="COW-<?= date('Y') ?>-0000"></div>
        <div class="form-group"><label for="from">From</label><input id="from" name="from" type="date" value="<?= h($now('from')) ?>"></div>
        <div class="form-group"><label for="to">To</label><input id="to" name="to" type="date" value="<?= h($now('to')) ?>"></div>
        <button class="btn btn-primary">Show</button>
        <?php if ($want): ?><a class="btn btn-secondary" href="dashboard.php?section=history">Clear</a><?php endif; ?>
    </form>
    <div class="quick-actions-section">
        <?php historyLines($found['lines']); if (!$found['lines']) emptyNote($want ? 'Nothing was found. Change or clear the filters.' : 'No decisions yet.'); ?>
        <?php if ($found['more']): ?><a class="btn btn-secondary btn-block" href="dashboard.php?<?= h(http_build_query(['section' => 'history', 'before' => end($found['lines'])['id']] + $want)) ?>">Older decisions</a><?php endif; ?>
    </div><?php
}

/** Every registration that was not accepted: rejected by an official, or refused because the cow is already registered */
function rejectedPage(array $me): void
{
    $official = $me['user_type'] === 'admin';
    $cows = q(COW . " WHERE c.approval = 'rejected'" . ($official ? '' : ' AND c.user_id = ?') . ' ORDER BY c.decided_at DESC, c.id DESC LIMIT 200', $official ? [] : [$me['id']]);
    $refused = refusedFor($me); ?>
    <div class="page-header"><h1>Rejected registrations</h1><p><?= $official ? 'Rejected by a Market Official, or refused because the cow is already registered.' : 'Your registrations that were not accepted, and why.' ?></p></div>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Rejected by an official (<?= count($cows) ?>)</h2></div>
        <?php foreach ($cows as $c): $photo = array_values(photosOf($c))[0] ?? null; ?>
        <a class="review-row" href="<?= h(pageOf(($official ? '/reviews/' : '/cows/') . $c['cow_id'])) ?>">
            <?php if ($photo): ?><img src="<?= h($photo) ?>" alt=""><?php else: ?><span class="icon-tile"><i class="fas fa-cow"></i></span><?php endif; ?>
            <span class="review-text"><strong><?= h($c['cow_id']) ?><?= $official ? ' · ' . h(ownerOf($c)) : '' ?></strong><span>Reason: <?= h($c['decision_reason'] ?: 'Not given') ?></span>
                <small><?= $c['decided_name'] ? 'Decided by ' . h($c['decided_name']) . ' · ' : '' ?><?= h(day($c['decided_at'] ?: $c['registered_at'])) ?></small></span>
            <span class="chip no">Rejected</span>
        </a>
        <?php endforeach; if (!$cows) emptyNote('No registration was rejected.'); ?>
    </section>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Refused: already registered (<?= count($refused) ?>)</h2></div>
        <?php foreach ($refused as $r): $tag = $r['link'] ? 'a' : 'div'; ?>
        <<?= $tag ?> class="review-row"<?= $r['link'] ? ' href="' . h(pageOf($r['link'])) . '"' : '' ?>>
            <span class="review-text"><strong><?= h($r['title']) ?></strong><span><?= h($r['text']) ?></span><small><?= $r['by'] ? 'Sent by ' . h($r['by']) . ' · ' : '' ?><?= momentOf($r['at']) ?></small></span>
            <span class="chip no">Refused</span>
        </<?= $tag ?>>
        <?php endforeach; if (!$refused) emptyNote('No cow was sent a second time.'); ?>
    </section><?php
}

/** Emails and texts to owners. Officials send the texts by hand. */
function messagesPage(): void
{
    $all = messagesOut(100);
    $todo = array_filter($all, fn ($m) => $m['status'] === 'todo');
    $rest = array_filter($all, fn ($m) => $m['status'] !== 'todo');
    $look = ['waiting' => ['warn', 'Email is waiting'], 'sent' => ['ok', 'Email sent'], 'told' => ['ok', 'Told by an official'], 'failed' => ['no', 'Not sent']]; ?>
    <div class="page-header"><h1>Messages to owners</h1><p>Emails are sent by the server PC. Owners with only a mobile number need a text or a call from you.</p></div>
    <?php if (!mailReady()): ?><p class="note warn"><strong>Emails are not sent yet.</strong> On the server PC, open the InCOWgnito window and press <strong>Gmail</strong>. Waiting emails are then sent.</p><?php endif; ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>To text or call</h2></div>
        <?php foreach ($todo as $m): ?>
        <div class="person">
            <span class="review-text"><strong><?= h($m['name']) ?>, <?= h($m['phone'] ?: 'no mobile number') ?></strong><?php if ($m['problem']): ?><small><?= h($m['problem']) ?>: <?= h($m['email']) ?></small><?php endif; ?><span class="message-text"><?= h($m['text']) ?></span></span>
            <span class="person-actions">
                <?php if ($m['phone']): ?><a class="btn-action phone-only" href="sms:<?= h($m['phone']) ?>?body=<?= rawurlencode($m['text']) ?>">Open in Messages</a><?php endif; ?>
                <button type="button" class="btn-action" data-copy="<?= h($m['text']) ?>">Copy the text</button>
                <form method="post"><?= formKey() ?><input type="hidden" name="role_action" value="message_told"><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn-action btn-view">Mark as told</button></form>
            </span>
        </div>
        <?php endforeach; if (!$todo) emptyNote('No owner is waiting for a text or a call.'); ?>
    </section>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Sent and waiting</h2></div>
        <?php foreach ($rest as $m): [$tone, $label] = $look[$m['status']]; ?>
        <div class="person"><span class="review-text"><strong><?= h($m['title']) ?></strong><small><?= h($m['name']) ?> · <?= h($m['email'] ?: $m['phone']) ?> · <?= momentOf($m['at']) ?><?= $m['by'] ? ' · ' . h($m['by']) : '' ?></small><?php if ($m['problem'] && $m['status'] === 'waiting'): ?><small><?= h($m['problem']) ?></small><?php endif; ?></span><span class="chip <?= $tone ?>"><?= $label ?></span></div>
        <?php endforeach; if (!$rest) emptyNote('No messages yet.'); ?>
    </section>
    <script>
    document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(b.dataset.copy); showNotification('The text is copied.', 'success'); }
        catch { showNotification('This browser cannot copy. Select the text and copy it.', 'warning'); }
    }));
    </script><?php
}

/** On the page of one cow: how its owner is reached. An owner without an account needs an email or a mobile number. */
function contactForm(array $c): void
{
    if ($c['user_id']) return; ?>
    <section class="quick-actions-section">
        <div class="section-header"><h2>Contact of the owner</h2></div>
        <?php if (!canReach($c)): ?><p class="note warn"><strong><?= h(ownerOf($c)) ?> has no email or mobile number.</strong> Add one, so the decision can be sent.</p><?php endif; ?>
        <form method="post">
            <?= formKey() ?><input type="hidden" name="role_action" value="owner_contact"><input type="hidden" name="id" value="<?= h($c['cow_id']) ?>">
            <?php contactFields((string) $c['owner_email'], (string) $c['owner_phone']); ?>
            <button class="btn btn-secondary btn-block">Save the contact</button>
        </form>
    </section><?php
}
function contactFields(string $email = '', string $phone = ''): void
{ ?>
    <div class="form-group"><label for="owner_email">Email</label><input id="owner_email" name="owner_email" type="email" maxlength="190" value="<?= h($email) ?>" placeholder="name@gmail.com"></div>
    <div class="form-group"><label for="owner_phone">Mobile number</label><input id="owner_phone" name="owner_phone" type="tel" maxlength="40" value="<?= h($phone) ?>" placeholder="0917 123 4567"></div>
    <p class="field-note">One of the two is needed. The decision is sent there. The email is used first.</p><?php
}
