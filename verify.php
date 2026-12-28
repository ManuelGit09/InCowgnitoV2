<?php
// Public check of a cow. The QR code on certificates and receipts opens this page. No account is needed.
require_once 'includes/config.php';

$id = strtoupper(trim((string) ($_REQUEST['id'] ?? '')));
$ready = connectedToApp();
$cow = $details = null;
$problem = '';
if ($id !== '') {
    if (!$ready) $problem = 'Checking is not ready yet.';
    elseif (!preg_match('/^COW-\d{4}-\d{3,}$/', $id)) $problem = 'Use the format COW-2026-0000.';
    else {
        require_once 'api/lib.php';
        $me = isset($_SESSION['user_id']) ? one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['user_id']]) : null;
        $cow = verifyCow($id, $me);
        // The owner's own QR code opens the certificate. Everyone else sees the check below.
        if ($cow && $cow['own'] && $cow['registered']) { header('Location: app/?web=1#/cows/' . rawurlencode($id) . '/certificate'); exit; }
        if (!$cow) $problem = "$id is not in the registry. If the receipt is new, the phone that made it may not have synced yet.";
        elseif ($cow['registered'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try { $details = openWithPin($id, (string) ($_POST['pin'] ?? '')); } catch (AppError $e) { $problem = $e->getMessage(); }
        }
    }
}
$h = fn ($v) => htmlspecialchars((string) $v);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify ownership - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/app-theme.css?v=3">
</head>
<body>
    <main class="auth-section">
        <div class="container"><div class="auth-container">
            <a class="back-link" href="<?php echo $cow ? 'verify.php' : (isset($_SESSION['user_id']) ? 'dashboard.php' : 'home.php'); ?>"><i class="fas fa-arrow-left"></i> <?php echo $cow ? 'Check another cow' : 'Home'; ?></a>
            <?php if ($cow && $cow['registered']): ?>
                <p class="eyebrow">Registry match</p>
                <h1 class="auth-title">Ownership verified</h1>
                <p class="auth-subtitle">This cow is in the digital cattle registry.</p>
                <section class="id-card">
                    <span class="eyebrow">Registration ID</span>
                    <strong><?php echo $h($cow['id']); ?></strong>
                    <p><?php echo $h(implode(' · ', array_filter([$cow['breed'], $cow['gender']]))); ?></p>
                </section>
                <dl class="info-card">
                    <div><dt>Registered owner</dt><dd><?php echo $h($cow['owner']); ?></dd></div>
                    <div><dt>Ownership status</dt><dd><?php echo $cow['status'] === 'Active' ? 'Active ownership' : 'Inactive'; ?></dd></div>
                    <?php if ($details): ?>
                    <div><dt>Purpose</dt><dd><?php echo $h($details['purpose']); ?></dd></div>
                    <div><dt>Registration date</dt><dd><?php echo $h($details['date']); ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Verified on</dt><dd><?php echo date('j M Y, g:i A'); ?></dd></div>
                </dl>
                <?php if ($cow['photos']): ?>
                <div class="photo-row"><?php foreach ($cow['photos'] as $view => $url): ?><img src="<?php echo $h($url); ?>" alt="<?php echo ucfirst($view); ?> view"><?php endforeach; ?></div>
                <?php endif; ?>
                <?php if (!$cow['full']): ?>
                <p class="note">The name is partly hidden. Only the owner and Market Officials can see the full name or open the certificate.</p>
                <?php if (!$me): ?>
                <a class="btn btn-primary btn-block" href="login.php?cow=<?php echo $h($cow['id']); ?>"><i class="fas fa-certificate"></i> This is my cow. Open the certificate</a>
                <a class="btn btn-secondary btn-block" id="inApp" href="incowgnito://verify/<?php echo $h($cow['id']); ?>" hidden><i class="fas fa-mobile-alt"></i> Open in the InCOWgnito app</a>
                <script src="js/verify-owner.js" data-cow="<?php echo $h($cow['id']); ?>"></script>
                <?php endif; ?>
                <?php if (!$details): ?>
                <?php if ($problem): ?><div class="alert alert-error"><?php echo $h($problem); ?></div><?php endif; ?>
                <form method="POST" action="verify.php">
                    <input type="hidden" name="id" value="<?php echo $h($cow['id']); ?>">
                    <div class="form-group"><label for="pin">Owner’s PIN (optional)</label><input type="password" id="pin" name="pin" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="6 digits" required></div>
                    <button class="btn btn-secondary btn-block">Open more details</button>
                </form>
                <?php endif; endif; ?>
            <?php elseif ($cow): ?>
                <p class="eyebrow">Registration status</p>
                <h1 class="auth-title">Not registered yet</h1>
                <p class="auth-subtitle">This cow is not verified. Do not use the receipt as proof of ownership.</p>
                <dl class="info-card"><div><dt>Reference</dt><dd><?php echo $h($cow['id']); ?></dd></div><div><dt>Status</dt><dd><?php echo $h($cow['status']); ?></dd></div></dl>
            <?php else: ?>
                <p class="eyebrow">Digital ownership registry</p>
                <h1 class="auth-title">Verify ownership</h1>
                <p class="auth-subtitle">Type the reference number printed on the receipt or certificate.</p>
                <?php if ($problem): ?><div class="alert alert-error"><?php echo $h($problem); ?></div><?php endif; ?>
                <form method="GET" action="verify.php">
                    <div class="form-group"><label for="id">Reference number</label><input type="text" id="id" name="id" placeholder="COW-2026-0000" autocapitalize="characters" value="<?php echo $h($id); ?>" required></div>
                    <button class="btn btn-primary btn-block"><i class="fas fa-shield-alt"></i> Check reference</button>
                </form>
                <p class="note">Other owners’ names are partly hidden, for example JU*N D.</p>
            <?php endif; ?>
        </div></div>
    </main>
</body>
</html>
