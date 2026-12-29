<?php
// Download page of the Android app. No account is needed.
require_once 'includes/config.php';
require_once 'api/lib.php';
$file = __DIR__ . '/download/InCOWgnito.apk';
$ready = is_file($file);
$h = fn ($v) => htmlspecialchars((string) $v);
$site = publicUrl();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>Download the app - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/app-theme.css?v=8">
</head>
<body>
    <?php include __DIR__ . '/includes/public-nav.php'; ?>
    <main class="auth-section">
        <div class="container"><div class="auth-container">
            <p class="eyebrow">For Android phones</p>
            <h1 class="auth-title">Download the app</h1>
            <p class="auth-subtitle">Register cows without internet. They are sent when the phone reaches the office server.</p>
            <?php if ($ready): ?>
            <a class="btn btn-primary btn-block" href="download/InCOWgnito.apk" download><i class="fas fa-download"></i> Download the app (<?php echo number_format(filesize($file) / 1048576, 1); ?> MB)</a>
            <ol class="steps">
                <li>Press <strong>Download the app</strong>, then open the downloaded file.</li>
                <li>If the phone asks, allow your browser to install apps. The phone asks because this app does not come from the Play Store.</li>
                <li>After installing, press <strong>Connect the app</strong>. You need to do this only once.</li>
            </ol>
            <a class="btn btn-secondary btn-block" href="incowgnito://connect?server=<?php echo rawurlencode($site); ?>"><i class="fas fa-link"></i> Connect the app</a>
            <p class="note">Office server: <strong><?php echo $h($site); ?></strong><br>You can also type this address in the app.</p>
            <div class="scan-here">
                <h2>On a computer?</h2>
                <p>Scan this code with the phone. <?php echo str_starts_with($site, 'https://') ? 'The phone needs internet.' : 'The phone must be on the same Wi-Fi as the office server.'; ?></p>
                <div id="qr" data-url="<?php echo $h($site . 'get-app.php'); ?>" role="img" aria-label="QR code that opens this page on a phone"></div>
            </div>
            <?php else: ?>
            <div class="alert alert-error">The app file is not on the server yet. Ask the office.</div>
            <?php endif; ?>
            <p class="auth-links">iPhone? <a href="app/">Use the app in the browser</a>.</p>
        </div></div>
    </main>
    <?php if ($ready): ?>
    <script src="js/qrcode.js"></script>
    <script>
        const box = document.getElementById('qr'), code = qrcode(0, 'M');
        code.addData(box.dataset.url); code.make();
        box.innerHTML = code.createSvgTag({ cellSize: 5, margin: 10, scalable: true });
    </script>
    <?php endif; ?>
    <script src="js/script.js"></script>
</body>
</html>
