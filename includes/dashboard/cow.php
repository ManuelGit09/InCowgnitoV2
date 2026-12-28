<?php if(!isset($section)) { http_response_code(404); exit; } // part of dashboard.php ?>
<!-- ===== VIEW CERTIFICATE - REDESIGNED WITH IMAGE-DESCRIPTION PAIRS ===== -->
<div class="certificate-view-container">
    <div class="certificate-header">
        <h2>Cow record: <?php echo htmlspecialchars($view_cow['cow_id']); ?></h2>
        <?php 
        $cert_status = 'Pending';
        if(!empty($view_cow['additional_notes'])) {
            if(preg_match('/Selected Status: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)) {
                $cert_status = ucwords(str_replace('_', ' ', $matches[1]));
            }
        }
        ?>
        <span><?php echo approvalChip($view_cow); ?> <span class="certificate-badge"><?php echo htmlspecialchars($cert_status); ?></span></span>
    </div>

    <?php if(!empty($view_cow['decision_reason']) && ($view_cow['approval'] ?? '') !== 'approved'): ?>
    <p class="note warn"><strong>Reason:</strong> <?php echo htmlspecialchars($view_cow['decision_reason']); ?> <a href="app/?web=1#/cows/<?php echo rawurlencode($view_cow['cow_id']); ?>">Open in the app</a></p>
    <?php endif; ?>

    <!-- Step 1 & Step 2 Data Cards -->
    <div class="certificate-grid">
        <!-- AI cow analysis Results (from ai_results) + Images -->
        <div class="certificate-card">
            <h3><i class="fas fa-camera"></i> AI cow analysis</h3>
            <?php 
            $ai_data = json_decode($view_cow['ai_results'], true);
            if (!empty($ai_data)): 
                $breed = $ai_data['breed'] ?? $view_cow['cow_breed'];
                $gender = $ai_data['gender'] ?? 'N/A';
                $descriptions = $ai_data['descriptions'] ?? [];
            ?>
            <div class="certificate-field">
                <div class="label">Breed</div>
                <div class="value"><?php echo htmlspecialchars($breed); ?></div>
            </div>
            <div class="certificate-field">
                <div class="label">Gender</div>
                <div class="value"><?php echo htmlspecialchars($gender); ?></div>
            </div>

            <!-- Images with their corresponding descriptions - REDESIGNED SECTION -->
            <div style="margin-top: 20px;">
                <h4 style="color:#651c32; margin-bottom: 15px;"><i class="fas fa-images"></i> Cow Images & Analysis</h4>

                <?php 
                $image_fields = [
                    'front' => ['field' => 'front_image', 'label' => 'Front View', 'icon' => 'fa-camera-front'],
                    'back' => ['field' => 'back_image', 'label' => 'Back View', 'icon' => 'fa-camera-retro'],
                    'left' => ['field' => 'left_image', 'label' => 'Left Side', 'icon' => 'fa-arrow-left'],
                    'right' => ['field' => 'right_image', 'label' => 'Right Side', 'icon' => 'fa-arrow-right']
                ];

                $has_images = false;

                foreach ($image_fields as $view_key => $view_info):
                    $field = $view_info['field'];
                    if (!empty($view_cow[$field])):
                        $has_images = true;
                        $filename = $view_cow[$field];

                        // If filename already contains 'uploads/cows/', strip it
                        if (strpos($filename, 'uploads/cows/') === 0) {
                            $filename = substr($filename, strlen('uploads/cows/'));
                        }

                        $image_path = 'uploads/cows/' . $filename;
                        $full_path = dirname(__DIR__, 2) . '/' . $image_path;
                        $display_url = BASE_URL . $image_path;

                        // Get description for this view
                        $description = '';
                        if (!empty($descriptions) && isset($descriptions[$view_key])) {
                            $description = nl2br(htmlspecialchars($descriptions[$view_key]));
                        } elseif (!empty($ai_data) && isset($ai_data['descriptions'][$view_key])) {
                            $description = nl2br(htmlspecialchars($ai_data['descriptions'][$view_key]));
                        } else {
                            $description = '<em class="text-muted">No description available for this view</em>';
                        }
                ?>

                <!-- Image with Description Card - NEW DESIGN -->
                <div class="image-desc-card">
                    <div class="image-desc-grid">
                        <!-- Image Section -->
                        <div class="image-section">
                            <?php if (file_exists($full_path)): ?>
                                <img src="<?php echo $display_url; ?>" 
                                     alt="<?php echo $view_info['label']; ?>">
                            <?php else: ?>
                                <div class="image-placeholder">
                                    <i class="fas fa-image"></i>
                                    <p style="font-size: 0.9rem;">Image not found</p>
                                    <small><?php echo htmlspecialchars($filename); ?></small>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Description Section -->
                        <div class="description-section">
                            <h5>
                                <i class="fas <?php echo $view_info['icon']; ?>" style="margin-right: 8px;"></i>
                                <?php echo $view_info['label']; ?> Analysis
                            </h5>
                            <div class="description-content">
                                <?php echo $description; ?>
                            </div>

                            <?php 
                            // Show view detection if available
                            if (isset($ai_data['detected_view']) && $ai_data['detected_view'] === $view_key): 
                            ?>
                            <div class="detection-badge">
                                <span>
                                    <i class="fas fa-check-circle"></i> Detected as <?php echo $view_info['label']; ?>
                                </span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php 
                    endif;
                endforeach; 

                if (!$has_images): 
                ?>
                <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 8px;">
                    <i class="fas fa-images" style="font-size: 48px; color: #651c3240;"></i>
                    <p class="text-muted" style="margin-top: 15px;">No images uploaded for this cow.</p>
                </div>
                <?php endif; ?>
            </div>

            <?php else: ?>
                <p class="text-muted">The cow has not been checked yet</p>
            <?php endif; ?>
        </div>

        <!-- Certificate details Results (from ocr_results) -->
        <div class="certificate-card">
            <h3><i class="fas fa-file-pdf"></i> Certificate details</h3>
            <?php 
            $ocr_data = json_decode($view_cow['ocr_results'], true);
            if (!empty($ocr_data)): 
                $is_transfer = isset($ocr_data['seller_name']) || isset($ocr_data['buyer_name']);
            ?>
                <?php if ($is_transfer): ?>
                    <!-- Transfer Certificate Fields -->
                    <div class="certificate-field"><div class="label">Document Type</div><div class="value">Transfer Certificate</div></div>
                    <div class="certificate-field"><div class="label">BTG Number</div><div class="value"><?php echo htmlspecialchars($ocr_data['top_right_btg_number'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Transfer Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['transfer_date'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Seller Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['seller_name'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Seller Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['seller_address'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Buyer Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['buyer_name'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Buyer Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['buyer_address'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Purchase Price</div><div class="value">₱<?php echo htmlspecialchars($ocr_data['purchase_price'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Animal Sex</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_sex'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Animal Age</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_age'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Original Certificate No.</div><div class="value"><?php echo htmlspecialchars($ocr_data['original_certificate_no'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Original Certificate Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['original_certificate_date'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Place of Issuance</div><div class="value"><?php echo htmlspecialchars($ocr_data['place_of_issuance'] ?? 'N/A'); ?></div></div>
                <?php else: ?>
                    <!-- Ownership Certificate Fields -->
                    <div class="certificate-field"><div class="label">Document Type</div><div class="value">Ownership Certificate</div></div>
                    <div class="certificate-field"><div class="label">BTG Number</div><div class="value"><?php echo htmlspecialchars($ocr_data['top_right_btg_number'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Transaction Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['transaction_date'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Owner Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_name'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Owner Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_address'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Animal Type</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_type'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Animal Sex</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_sex'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Animal Age</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_age'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Municipality Brand</div><div class="value"><?php echo htmlspecialchars($ocr_data['municipality_brand'] ?? 'N/A'); ?></div></div>
                    <div class="certificate-field"><div class="label">Owner Brand</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_brand'] ?? 'N/A'); ?></div></div>
                <?php endif; ?>
            <?php else: ?>
                <p class="text-muted">The certificate has not been read yet</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Registration details -->
    <div style="margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 12px;">
        <h3 style="color: #651c32; margin-bottom: 15px;"><i class="fas fa-clipboard-check"></i> Registration details</h3>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
            <div>
                <div class="certificate-field" style="margin-bottom: 0;">
                    <div class="label">Registration Date</div>
                    <div class="value"><?php echo date('F j, Y', strtotime($view_cow['registered_at'])); ?></div>
                </div>
            </div>
            <div>
                <div class="certificate-field" style="margin-bottom: 0;">
                    <div class="label">Record Status</div>
                    <div class="value">
                        <?php 
                        $status_class = '';
                        $status_text = '';
                        if($view_cow['record_status'] == 'active') {
                            $status_class = 'status-active';
                            $status_text = 'Active';
                        } elseif($view_cow['record_status'] == 'inactive') {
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
                    </div>
                </div>
            </div>
            <div>
                <div class="certificate-field" style="margin-bottom: 0;">
                    <div class="label">Selected Status</div>
                    <div class="value"><?php 
                        $status_display = 'Pending';
                        if(!empty($view_cow['additional_notes'])) {
                            if(preg_match('/Selected Status: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)) {
                                $status_display = ucwords(str_replace('_', ' ', $matches[1]));
                            }
                        }
                        echo htmlspecialchars($status_display); 
                    ?></div>
                </div>
            </div>
            <?php 
            if(!empty($view_cow['additional_notes'])) {
                if(preg_match('/Other Status Details: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)): 
            ?>
            <div>
                <div class="certificate-field" style="margin-bottom: 0;">
                    <div class="label">Other Status Details</div>
                    <div class="value"><?php echo htmlspecialchars($matches[1]); ?></div>
                </div>
            </div>
            <?php 
                endif;
            }
            ?>
        </div>

        <?php 
        // Extract user notes (excluding OCR data and status)
        $user_notes = '';
        if(!empty($view_cow['additional_notes'])) {
            $lines = explode("\n", $view_cow['additional_notes']);
            foreach($lines as $line) {
                if(strpos($line, 'User Notes:') === 0) {
                    $user_notes = substr($line, 11);
                    break;
                }
            }
        }
        if(!empty($user_notes)): 
        ?>
        <div style="margin-top: 15px;">
            <div class="certificate-field">
                <div class="label">Additional Notes</div>
                <div class="value" style="font-weight: normal;"><?php echo nl2br(htmlspecialchars($user_notes)); ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="certificate-actions">
        <a href="dashboard.php?section=my_cows" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to My Cows
        </a>
        <?php if(!$connected || $view_cow['approval'] === 'approved'): ?><button class="btn btn-secondary" onclick="window.print()">
            <i class="fas fa-print"></i> Print this record
        </button><?php else: ?><p class="note">The certificate and printing open after approval.</p><?php endif; ?>
        <?php if($connected && $view_cow['approval'] === 'approved'): ?>
        <a class="btn btn-primary" href="app/?web=1#/cows/<?php echo rawurlencode($view_cow['cow_id']); ?>/certificate"><i class="fas fa-certificate"></i> Official certificate</a>
        <?php endif; ?>
    </div>
</div>
