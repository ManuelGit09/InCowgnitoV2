<?php
// Public check of a cow. The QR code on certificates and receipts opens this page. No account is needed.
require_once 'includes/config.php';

$id = strtoupper(trim((string) ($_GET['id'] ?? '')));
$ready = connectedToApp();
$cow = null;
$problem = '';
if ($id !== '') {
    if (!$ready) $problem = 'Checking is not ready yet.';
    elseif (!preg_match('/^COW-\d{4}-\d{3,}$/', $id)) $problem = 'Use the format COW-2026-0000.';
    else {
        require_once 'api/lib.php';
        yearlyCheck();
        $me = isset($_SESSION['user_id']) ? one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['user_id']]) : null;
        $cow = verifyCow($id, $me);
        // The owner's own QR code opens the certificate. Everyone else sees the check below.
        if ($cow && $cow['own'] && $cow['registered']) { header('Location: app/?web=1#/cows/' . rawurlencode($id) . '/certificate'); exit; }
        if (!$cow) $problem = "$id is not in the registry. If the receipt is new, the phone that made it may not have synced yet.";
    }
}
$h = fn ($v) => htmlspecialchars((string) $v);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>Verify ownership - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/app-theme.css?v=7">
</head>
<body>
    <?php include __DIR__ . '/includes/public-nav.php'; ?>
    <main class="auth-section">
        <div class="container"><div class="auth-container">
            <?php if ($cow): ?><a class="back-link" href="verify.php"><i class="fas fa-arrow-left"></i> Check another cow</a><?php endif; ?>
            <?php if ($cow): $done = $cow['registered']; ?>
                <p class="eyebrow"><?php echo $done ? 'Registry match' : 'Registration status'; ?></p>
                <h1 class="auth-title"><?php echo $done ? 'Registered and verified' : 'Not registered yet'; ?></h1>
                <p class="auth-subtitle"><?php echo $done ? 'This cow is in the digital cattle registry.' : 'This cow is not verified. Do not use the receipt as proof of ownership.'; ?></p>
                <section class="id-card">
                    <span class="eyebrow">Reference number</span>
                    <strong><?php echo $h($cow['id']); ?></strong>
                    <?php if ($cow['full']): ?><p><?php echo $h(implode(' · ', array_filter([$cow['breed'], $cow['gender']]))); ?></p><?php endif; ?>
                </section>
                <dl class="info-card">
                    <?php if ($cow['full']): ?><div><dt>Owner</dt><dd><?php echo $h($cow['owner']); ?></dd></div><?php endif; ?>
                    <div><dt>Registered</dt><dd><?php echo $done ? 'Yes' : 'Not yet'; ?></dd></div>
                    <div><dt>Verified by a Market Official</dt><dd><?php echo $done ? 'Yes' : 'Not yet'; ?></dd></div>
                    <div><dt>Status</dt><dd><?php echo $h($cow['status']); ?></dd></div>
                    <div><dt>Purpose</dt><dd><?php echo $h($cow['purpose'] ?: 'Not given'); ?></dd></div>
                    <div><dt><?php echo $done ? 'Registered at' : 'Sent to'; ?></dt><dd><?php echo $h($cow['where']); ?></dd></div>
                    <div><dt><?php echo $done ? 'Registered on' : 'Sent on'; ?></dt><dd><?php echo $h($cow['date']); ?></dd></div>
                </dl>
                <?php if ($done && $cow['full'] && $cow['photos']): ?>
                <div class="photo-row"><?php foreach ($cow['photos'] as $view => $url): ?><img src="<?php echo $h($url); ?>" alt="<?php echo ucfirst($view); ?> view"><?php endforeach; ?></div>
                <?php endif; ?>
                <?php if ($done && !$cow['full']): ?>
                <a class="btn btn-primary btn-block" href="app/?web=1#/print/<?php echo $h($cow['id']); ?>"><i class="fas fa-print"></i> Print the certificate with a PIN</a>
                <?php if (!$me): ?>
                <a class="btn btn-secondary btn-block" href="login.php?cow=<?php echo $h($cow['id']); ?>"><i class="fas fa-sign-in-alt"></i> I have an account. Log in</a>
                <a class="btn btn-secondary btn-block" id="inApp" href="incowgnito://verify/<?php echo $h($cow['id']); ?>" hidden><i class="fas fa-mobile-alt"></i> Open in the InCOWgnito app</a>
                <script src="js/verify-owner.js" data-cow="<?php echo $h($cow['id']); ?>"></script>
                <?php endif; ?>
                <p class="note">Only the owner and Market Officials can see the owner’s name, the photos and the certificate. An owner without an account can print the certificate one time with the PIN.</p>
                <?php endif; ?>
            <?php else: ?>
                <p class="eyebrow">Digital ownership registry</p>
                <h1 class="auth-title">Verify ownership</h1>
                <p class="auth-subtitle">Type the reference number printed on the receipt or certificate.</p>
                <?php if ($problem): ?><div class="alert alert-error"><?php echo $h($problem); ?></div><?php endif; ?>
                <form method="GET" action="verify.php">
                    <div class="form-group"><label for="id">Reference number</label><input type="text" id="id" name="id" placeholder="COW-2026-0000" autocapitalize="characters" value="<?php echo $h($id); ?>" required></div>
                    <button class="btn btn-primary btn-block"><i class="fas fa-shield-alt"></i> Check reference</button>
                </form>
                <p class="note">You will see if the cow is registered and verified, its purpose, and where and when it was registered.</p>
            <?php endif; ?>
        </div></div>
    </main>
    <script src="js/script.js"></script>
</body>
</html>
