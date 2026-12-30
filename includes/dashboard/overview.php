<?php if(!isset($section)) { http_response_code(404); exit; } // part of dashboard.php ?>
<!-- ===== OVERVIEW DASHBOARD ===== -->
<div class="overview-container">
    <!-- Welcome Section -->
    <div class="welcome-section">
        <div class="welcome-content">
            <h1>
                <i class="fas fa-paw"></i>
                Welcome back, <?php echo htmlspecialchars(explode(' ', $user['full_name'])[0]); ?>!
            </h1>
            <p>
                <i class="fas fa-calendar-check"></i>
                <?php echo date('l, F j, Y'); ?> ·
                <span><?php echo $type_name; ?></span>
            </p>
        </div>
        <div class="welcome-stats">
            <div class="stat-badge">
                <i class="fas fa-cow"></i>
                <span><?php echo $total_cows; ?> Total</span>
            </div>
            <div class="stat-badge">
                <i class="fas fa-clock"></i>
                <span><?php echo $pending_count; ?> Pending</span>
            </div>
        </div>
    </div>

    <?php if($connected && !$user['place_code']): ?>
    <p class="note warn"><strong>Add your permanent address.</strong> Choose your barangay, so your cows are on the map. <a href="dashboard.php?section=account">Open my account</a></p>
    <?php endif; ?>
    <?php $new = $connected ? array_filter(noticesOf((int) $user_id, 10), fn ($n) => !$n['read']) : []; foreach (array_slice($new, 0, 3) as $n): ?>
    <p class="note"><strong><?php echo h($n['title']); ?>.</strong> <?php echo h($n['text']); ?> <a href="dashboard.php?section=notices">Open notifications</a></p>
    <?php endforeach; ?>

    <!-- Smart Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-cow"></i>
            </div>
            <div class="stat-details">
                <h3>All my cows</h3>
                <div class="stat-number"><?php echo $total_cows; ?></div>
                <div class="stat-trend <?php echo $percentage_change >= 0 ? 'trend-up' : 'trend-down'; ?>">
                    <i class="fas fa-<?php echo $percentage_change >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                    <?php echo abs($percentage_change); ?>% vs last month
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-details">
                <h3>Registered cows</h3>
                <div class="stat-number"><?php echo $registered_cows; ?></div>
                <div class="stat-label"><?php echo $connected ? 'Approved and active' : 'Currently active'; ?></div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-pause-circle"></i>
            </div>
            <div class="stat-details">
                <h3>Inactive Cows</h3>
                <div class="stat-number"><?php echo $inactive_cows; ?></div>
                <div class="stat-label">Archived records</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-calendar-plus"></i>
            </div>
            <div class="stat-details">
                <h3>This Month</h3>
                <div class="stat-number"><?php echo $monthly_total; ?></div>
                <div class="stat-label">New registrations</div>
            </div>
        </div>
    </div>

    <!-- Quick Actions Section -->
    <div class="quick-actions-section">
        <div class="section-header">
            <h2>
                <i class="fas fa-clipboard-list"></i>
                <?php echo $connected ? 'Pre-register a cow' : 'Registration Workflow'; ?>

            </h2>
            <span style="color: #651c32; font-size: 0.9rem;">Follow steps in order</span>
        </div>

        <div class="quick-actions-grid">
            <?php if($connected): // farmers only send; the server PC does the rest ?>
            <?php foreach([['fa-camera', 'Take four photos', 'Front, back and both sides'], ['fa-file-image', 'Add the certificate', 'A clear photo of the paper'], ['fa-paper-plane', 'Send for approval', 'The office checks the cow']] as $n => [$icon, $label, $text]): ?>
            <a href="dashboard.php?section=registry" class="action-btn"><span class="step-indicator"><?php echo $n + 1; ?></span><i class="fas <?php echo $icon; ?>"></i><span><?php echo $label; ?></span><small><?php echo $text; ?></small></a>
            <?php endforeach; ?>
            <?php else: ?>
            <a href="dashboard.php?section=registry&step=1" class="action-btn">
                <span class="step-indicator">1</span>
                <i class="fas fa-camera"></i>
                <span>AI Cow Analysis</span>
                <small>Upload cow photo for breed & gender detection</small>
            </a>

            <?php if(isset($_SESSION['step1_complete']) && $_SESSION['step1_complete']): ?>
            <a href="dashboard.php?section=registry&step=2" class="action-btn">
                <span class="step-indicator">2</span>
                <i class="fas fa-file-pdf"></i>
                <span>Certificate Scanner</span>
                <small>Extract document data with OCR</small>
                <span class="pending-badge">Ready</span>
            </a>
            <?php else: ?>
            <div class="action-btn" style="opacity: 0.5; cursor: not-allowed;">
                <span class="step-indicator">2</span>
                <i class="fas fa-file-pdf"></i>
                <span>Certificate Scanner</span>
                <small>Complete Step 1 first</small>
            </div>
            <?php endif; ?>

            <?php if(isset($_SESSION['step1_complete']) && $_SESSION['step1_complete'] && isset($_SESSION['step2_complete']) && $_SESSION['step2_complete']): ?>
            <a href="dashboard.php?section=registry&step=3" class="action-btn">
                <span class="step-indicator">3</span>
                <i class="fas fa-clipboard-check"></i>
                <span><?php echo $connected ? 'Send for approval' : 'Final Registration'; ?></span>
                <small>Choose the purpose and send</small>
                <span class="pending-badge">Ready</span>
            </a>
            <?php else: ?>
            <div class="action-btn" style="opacity: 0.5; cursor: not-allowed;">
                <span class="step-indicator">3</span>
                <i class="fas fa-clipboard-check"></i>
                <span><?php echo $connected ? 'Send for approval' : 'Final Registration'; ?></span>
                <small>Complete Steps 1 & 2 first</small>
            </div>
            <?php endif; ?>

            <?php endif; ?>
            <a href="dashboard.php?section=my_cows" class="action-btn">
                <i class="fas fa-list"></i>
                <span>View My Cows</span>
                <small><?php echo $total_cows; ?> cows</small>
            </a>
            <?php if($connected): ?>
            <a href="dashboard.php?section=rejected" class="action-btn">
                <i class="fas fa-times-circle"></i>
                <span>Rejected registrations</span>
                <small>What was not accepted, and why</small>
            </a>
            <?php endif; ?>
            <a href="get-app.php" class="action-btn">
                <i class="fas fa-download"></i>
                <span>Download the app</span>
                <small>For Android phones</small>
            </a>
        </div>
    </div>

    <!-- Two Column Layout -->
    <div class="dashboard-row">
        <!-- Recent Activity -->
        <div class="recent-activity">
            <div class="section-header">
                <h2>
                    <i class="fas fa-history"></i>
                    Recent Activity
                </h2>
                <a href="dashboard.php?section=my_cows" style="color: #651c32; text-decoration: none; font-size: 0.9rem;">
                    View all <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div class="activity-list">
                <?php
                $recent_sql = "SELECT * FROM cow_registrations WHERE user_id='$user_id' AND record_status = 'active' ORDER BY registered_at DESC LIMIT 5";
                $recent_result = mysqli_query($conn, $recent_sql);

                if($recent_result && mysqli_num_rows($recent_result) > 0):
                    while($recent = mysqli_fetch_assoc($recent_result)):
                        $breed_display = $recent['cow_breed'] ?: 'Breed to be checked';
                        $ai_data = !empty($recent['ai_results']) ? json_decode($recent['ai_results'], true) : [];
                        $confidence = isset($ai_data['confidence']) ? $ai_data['confidence'] . '%' : 'N/A';

                        // Extract status from additional_notes
                        $status_display = 'Registered';
                        if(!empty($recent['additional_notes'])) {
                            if(preg_match('/Selected Status: (.*?)(\n|$)/', $recent['additional_notes'], $matches)) {
                                $status_display = ucwords(str_replace('_', ' ', $matches[1]));
                            }
                        }
                ?>
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas fa-cow"></i>
                    </div>
                    <div class="activity-details">
                        <div class="activity-title"><?php echo htmlspecialchars($recent['cow_id']); ?> <?php echo approvalChip($recent); ?></div>
                        <div class="activity-desc"><?php echo htmlspecialchars("{$breed_display} - {$status_display}"); ?></div>
                        <div class="activity-time">
                            <i class="far fa-clock"></i>
                            <?php echo time_elapsed_string($recent['registered_at']); ?>
                            <?php if($confidence != 'N/A'): ?>
                            <span class="activity-confidence">AI Confidence: <?php echo $confidence; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php
                    endwhile;
                else:
                ?>
                <div class="empty-state">
                    <i class="fas fa-cow"></i>
                    <p>No recent activity</p>
                    <a href="dashboard.php?section=registry&step=1" style="color: #651c32; text-decoration: none; margin-top: 10px; display: inline-block;">
                        Start your first registration <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- System Status -->
        <div class="system-status">
            <div class="section-header">
                <h2>
                    <i class="fas fa-heartbeat"></i>
                    System Status
                </h2>
            </div>

            <div class="status-grid" style="grid-template-columns: repeat(2, 1fr); gap: 15px; margin-bottom: 20px;">
                <?php if(!$connected): ?>
                <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-microchip" style="font-size: 2rem; color: #651c32; margin-bottom: 10px;"></i>
                    <div class="status-label" style="font-size: 0.9rem; color: #666;">AI Engine</div>
                    <div class="status-value" id="aiState" style="font-weight: bold; color: #6e5c64;">Checking…</div>
                </div>
                <?php endif; ?>
                <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-camera" style="font-size: 2rem; color: #651c32; margin-bottom: 10px;"></i>
                    <div class="status-label" style="font-size: 0.9rem; color: #666;">Camera</div>
                    <div class="status-value" id="cameraState" style="font-weight: bold; color: #28a745;">Checking…</div>
                </div>
                <?php if(!$connected): ?>
                <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-file-alt" style="font-size: 2rem; color: #651c32; margin-bottom: 10px;"></i>
                    <div class="status-label" style="font-size: 0.9rem; color: #666;">OCR Service</div>
                    <div class="status-value" id="ocrState" style="font-weight: bold; color: #6e5c64;">Checking…</div>
                </div>
                <?php endif; ?>
                <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                    <i class="fas fa-database" style="font-size: 2rem; color: #651c32; margin-bottom: 10px;"></i>
                    <div class="status-label" style="font-size: 0.9rem; color: #666;">Database</div>
                    <div class="status-value" style="font-weight: bold; color: #28a745;">Connected</div>
                </div>
            </div>

            <div class="last-scan-info" style="display: flex; align-items: center; gap: 10px; padding: 15px; background: #f0f0f0; border-radius: 10px; margin-bottom: 20px;">
                <i class="fas fa-clock" style="color: #651c32;"></i>
                <div>
                    <strong>Last registration</strong><br>
                    <small><?php $last = mysqli_fetch_row(mysqli_query($conn, 'SELECT MAX(registered_at) FROM cow_registrations WHERE user_id = ' . (int) $user_id))[0]; echo $last ? date('h:i A, M j, Y', strtotime($last)) : 'None yet'; ?></small>
                </div>
            </div>

            <?php if($pending_count > 0): ?>
            <div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 12px; color: #856404;">
                <i class="fas fa-exclamation-triangle"></i>
                <strong><?php echo $pending_count; ?> pending registration<?php echo $pending_count > 1 ? 's' : ''; ?></strong>
                <p style="font-size: 0.85rem; margin-top: 5px;">Waiting for approval by a Market Official.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Analytics Section -->
    <div class="analytics-section" style="background: white; border-radius: 24px; padding: 30px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); border: 1px solid rgba(101,28,50,0.1);">
        <div class="section-header">
            <h2>
                <i class="fas fa-chart-line"></i>
                Registration Trends
            </h2>
            <span style="color: #651c32; font-size: 0.9rem;">Last 7 days</span>
        </div>

        <div class="chart-container" style="height: 300px;">
            <canvas id="registrationChart"></canvas>
        </div>
    </div>
</div>

<script>
                // Real status: asks each service instead of always saying "Online"
const showState = (id, on, yes, no) => { const e = document.getElementById(id); e.textContent = on ? yes : no; e.style.color = on ? '#1f7a4d' : '#a3222f'; };
[['aiState', 5000], ['ocrState', 5001]].forEach(([id, port]) => document.getElementById(id) && fetch(`http://127.0.0.1:${port}/`, { mode: 'no-cors', signal: AbortSignal.timeout(5000) }).then(() => showState(id, true, 'Online'), () => showState(id, false, '', 'Offline')));
if (navigator.mediaDevices?.enumerateDevices) navigator.mediaDevices.enumerateDevices().then(d => showState('cameraState', d.some(x => x.kind === 'videoinput'), 'Available', 'Not found'));
else showState('cameraState', false, '', 'Not allowed here');

// Registration Chart
const ctx = document.getElementById('registrationChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php 
            $labels = [];
            $values = [];
            for($i = 6; $i >= 0; $i--) {
                $date = date('Y-m-d', strtotime("-$i days"));
                $labels[] = date('D', strtotime($date));

                $count_sql = "SELECT COUNT(*) as count FROM cow_registrations WHERE user_id='$user_id' AND DATE(registered_at) = '$date' AND record_status = 'active'";
                $count_result = mysqli_query($conn, $count_sql);
                $count_data = mysqli_fetch_assoc($count_result);
                $values[] = $count_data['count'] ?? 0;
            }
            echo json_encode($labels);
        ?>,
        datasets: [{
            label: 'Registrations',
            data: <?php echo json_encode($values); ?>,
            borderColor: '#651c32',
            backgroundColor: 'rgba(101,28,50, 0.1)',
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1
                }
            }
        }
    }
});
</script>
