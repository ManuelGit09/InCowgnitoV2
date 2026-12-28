<?php if(!isset($section)) { http_response_code(404); exit; } // part of dashboard.php ?>
<!-- ===== MY COWS - UPDATED WITH ACTIVE/INACTIVE TABS AND DELETE BUTTONS ===== -->
<div class="page-header" style="margin-bottom: 25px;">
    <h1 style="color: #651c32; font-size: 2rem; margin-bottom: 5px;">My Cows</h1>
    <p style="color: #666; font-size: 1rem;"><?php echo $total_cows; ?> cows, <?php echo $registered_cows; ?> registered</p>
</div>

<!-- Status Tabs -->
<div class="status-tabs">
    <?php
    $current_status = isset($_GET['status']) ? $_GET['status'] : 'active';
    ?>
    <div class="status-tab <?php echo $current_status == 'active' ? 'active' : ''; ?>" onclick="loadCows('active')" id="tab-active">
        Active Cows <span class="cow-count-badge" id="count-active"><?php echo $active_cows; ?></span>
    </div>
    <div class="status-tab <?php echo $current_status == 'inactive' ? 'active' : ''; ?>" onclick="loadCows('inactive')" id="tab-inactive">
        Inactive Cows <span class="cow-count-badge" id="count-inactive"><?php echo $inactive_cows; ?></span>
    </div>
    <div class="status-tab <?php echo $current_status == 'all' ? 'active' : ''; ?>" onclick="loadCows('all')" id="tab-all">
        All Cows <span class="cow-count-badge" id="count-all"><?php echo $total_cows; ?></span>
    </div>
</div>

<!-- Cows Table -->
<div id="cows-table-container">
    <?php
    // Get cows based on status filter
    $status_filter = "record_status = 'active'"; // Default to active
    if(isset($_GET['status'])) {
        if($_GET['status'] == 'inactive') {
            $status_filter = "record_status = 'inactive'";
        } elseif($_GET['status'] == 'all') {
            $status_filter = "record_status IN ('active', 'inactive')";
        }
    }

    $cows_sql = "SELECT c.* 
                 FROM cow_registrations c 
                 WHERE c.user_id = '$user_id' AND $status_filter 
                 ORDER BY 
                     CASE c.record_status 
                         WHEN 'active' THEN 1 
                         WHEN 'inactive' THEN 2 
                         ELSE 3 
                     END,
                     c.registered_at DESC";
    $cows_result = mysqli_query($conn, $cows_sql);
    ?>

    <div style="background: white; border-radius: 20px; padding: 25px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); overflow-x: auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Cow ID</th>
                    <th>Breed</th>
                    <th>Registration Date</th>
                    <th>Purpose</th>
                    <th>Approval</th>
                    <th>Record</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if(mysqli_num_rows($cows_result) > 0): ?>
                    <?php while($cow = mysqli_fetch_assoc($cows_result)): ?>
                        <?php
                        // Extract breed from ai_results if available
                        $breed = $cow['cow_breed'] ?: 'To be checked';
                        if(empty($cow['cow_breed']) && !empty($cow['ai_results'])) {
                            $ai_data = json_decode($cow['ai_results'], true);
                            if($ai_data && isset($ai_data['breed'])) {
                                $breed = $ai_data['breed'];
                            }
                        }
                        ?>
                        <tr id="cow-row-<?php echo $cow['id']; ?>">
                            <td data-label="Reference"><strong style="color: #651c32;"><?php echo htmlspecialchars($cow['cow_id']); ?></strong></td>
                            <td data-label="Breed"><?php echo htmlspecialchars($breed); ?></td>
                            <td data-label="Registered"><?php echo date('M d, Y', strtotime($cow['registered_at'])); ?></td>
                            <td data-label="Purpose">
                                <?php 
                                // Extract status from additional_notes
                                $display_status = 'Pending';
                                if(!empty($cow['additional_notes'])) {
                                    if(preg_match('/Selected Status: (.*?)(\n|$)/', $cow['additional_notes'], $matches)) {
                                        $display_status = $matches[1];
                                    }
                                }
                                echo htmlspecialchars($connected ? purposeOf($cow) : ucwords(str_replace('_', ' ', $display_status)));
                                ?>
                            </td>
                            <td data-label="Approval"><span><?php echo approvalChip($cow); ?><?php if($connected && $cow['approval'] !== 'approved' && $cow['decision_reason']): ?><small class="why"><?php echo h($cow['decision_reason']); ?></small><?php endif; ?></span></td>
                            <td data-label="Record">
                                <?php
                                $status_class = '';
                                $status_text = '';
                                if($connected && $cow['approval'] !== 'approved') {
                                    $status_class = 'status-inactive';
                                    $status_text = 'Not yet';
                                } elseif($cow['record_status'] == 'active') {
                                    $status_class = 'status-active';
                                    $status_text = 'Active';
                                } elseif($cow['record_status'] == 'inactive') {
                                    $status_class = 'status-inactive';
                                    $status_text = 'Inactive';
                                } else {
                                    $status_class = 'status-deleted';
                                    $status_text = 'Deleted';
                                }
                                ?>
                                <span class="cow-status <?php echo $status_class; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                            <td class="cow-actions">
                                <button class="btn-action btn-view" onclick="viewCertificate('<?php echo $cow['id']; ?>')">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <?php if($connected && $cow['approval'] === 'approved'): ?>
                                <a class="btn-action" href="app/?web=1#/cows/<?php echo rawurlencode($cow['cow_id']); ?>/certificate"><i class="fas fa-certificate"></i> Certificate</a>
                                <?php endif; ?>

                                <?php if($connected && $cow['approval'] !== 'approved'): ?>
                                    <?php if($cow['approval'] === 'correction'): ?>
                                    <a class="btn-action" href="app/?web=1#/cows/<?php echo rawurlencode($cow['cow_id']); ?>"><i class="fas fa-edit"></i> Correct it</a>
                                    <?php endif; ?>
                                    <button class="btn-action btn-delete" onclick="withdrawCow('<?php echo $cow['cow_id']; ?>')">
                                        <i class="fas fa-trash"></i> <?php echo $cow['approval'] === 'rejected' ? 'Remove' : 'Withdraw'; ?>

                                    </button>
                                <?php elseif($cow['record_status'] == 'active'): ?>
                                    <button class="btn-action btn-inactive" onclick="markInactive('<?php echo $cow['cow_id']; ?>')">
                                        <i class="fas fa-pause"></i> Inactive
                                    </button>
                                    <button class="btn-action btn-delete" onclick="permanentDelete('<?php echo $cow['cow_id']; ?>')">
                                        <i class="fas fa-trash"></i> Delete Permanently
                                    </button>
                                <?php elseif($cow['record_status'] == 'inactive'): ?>
                                    <button class="btn-action btn-restore" onclick="restoreCow('<?php echo $cow['cow_id']; ?>')">
                                        <i class="fas fa-undo"></i> Restore
                                    </button>
                                    <button class="btn-action btn-delete" onclick="permanentDelete('<?php echo $cow['cow_id']; ?>')">
                                        <i class="fas fa-trash-alt"></i> Permanent
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-cow" style="font-size: 64px; color: #ccc; margin-bottom: 15px;"></i>
                            <p style="font-size: 18px; color: #666; margin-bottom: 5px;">No cows found in this category</p>
                            <p style="color: #999; margin-bottom: 20px;">
                                <?php if($current_status == 'active'): ?>
                                    You don't have any active cows. Start by registering a new cow.
                                <?php elseif($current_status == 'inactive'): ?>
                                    No inactive cows. When you mark cows as inactive, they'll appear here.
                                <?php else: ?>
                                    Your registry is empty. Start by registering your first cow.
                                <?php endif; ?>
                            </p>
                            <a href="dashboard.php?section=registry&step=1" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Register New Cow
                            </a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
