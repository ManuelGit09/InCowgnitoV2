<?php if(!isset($section)) { http_response_code(404); exit; } // part of dashboard.php ?>
<!-- ===== 3-STEP REGISTRATION SYSTEM ===== -->
<div class="page-header">
    <h1><?php echo $connected && !$is_team ? 'Pre-register a cow' : 'Register a cow'; ?></h1>
    <p>Three steps. The server PC then checks the cow, and a Market Official approves it.</p>
</div>
<?php if($is_team): $reg_owner = $_SESSION['reg_owner']; ?>
<p class="note">Owner: <strong><?php echo isset($reg_owner['self']) ? 'You' : h($reg_owner['name']); ?></strong><?php if (empty($reg_owner['id']) && ($to = ($reg_owner['email'] ?? '') ?: ($reg_owner['phone'] ?? ''))): ?>. The decision is sent to <strong><?php echo h($to); ?></strong>, so check that it is right<?php endif; ?>. <a href="dashboard.php?section=registry&amp;owner=1">Change</a></p>
<?php elseif($connected): ?>
<p class="note">This is a pre-registration. The cow stays pending, without a certificate, until it is approved.</p>
<?php endif; ?>

<!-- Step Indicator -->
<div class="registry-step-container">
    <div class="registry-step <?php echo $sub_step == '1' ? 'active' : (isset($sub_step) && $sub_step > '1' ? 'completed' : ''); ?>">
        <div class="registry-step-number">1</div>
        <span>AI cow analysis</span>
        <small style="font-size: 11px; margin-top: 5px;">Breed & Gender Detection</small>
    </div>
    <div class="registry-step <?php echo $sub_step == '2' ? 'active' : (isset($sub_step) && $sub_step > '2' ? 'completed' : ''); ?>">
        <div class="registry-step-number">2</div>
        <span>Read the certificate</span>
        <small style="font-size: 11px; margin-top: 5px;">Document Scanning</small>
    </div>
    <div class="registry-step <?php echo $sub_step == '3' ? 'active' : ''; ?>">
        <div class="registry-step-number">3</div>
        <span>Purpose and save</span>
        <small style="font-size: 11px; margin-top: 5px;">Finish the registration</small>
    </div>
</div>

<!-- STEP 1: COW.PY - AI cow analysis -->
<?php if($sub_step == '1'): ?>
<div id="step1Container">
    <div style="display: flex; gap: 30px; background: white; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); overflow: hidden; flex-wrap: wrap;">

        <!-- LEFT PANEL - COW.PY -->
        <div class="cowpy-left-panel">
            <div class="cowpy-title">AI cow analysis</div>
            <div id="aiStatusLabel" class="cowpy-status">
                <i class="fas fa-spinner fa-spin"></i> Connecting to Cow AI API (port 5000)...
            </div>

            <div class="cowpy-section">
                <div class="cowpy-section-title">1. Select Cow View</div>
                <div class="cowpy-view-grid">
                    <button id="frontViewBtn" class="cowpy-view-btn" onclick="selectView('front')">Front view</button>
                    <button id="backViewBtn" class="cowpy-view-btn" onclick="selectView('back')">Back view</button>
                    <button id="leftViewBtn" class="cowpy-view-btn" onclick="selectView('left')">Left side</button>
                    <button id="rightViewBtn" class="cowpy-view-btn" onclick="selectView('right')">Right side</button>
                </div>
                <div id="selectedViewLabel" style="color: #651c32; font-weight: bold; margin-top: 10px; text-align: center;">No view selected</div>
                <div id="modelDetectionLabel" style="color: #666; font-size: 11px; font-style: italic; margin-top: 5px; text-align: center;">Model detection: Not analyzed</div>
            </div>

            <div class="cowpy-section">
                <div class="cowpy-section-title">2. Add Photo</div>
                <button id="addPhotoBtn" class="cowpy-view-btn" style="width: 100%;" onclick="addPhoto()" disabled>
                    <i class="fas fa-camera"></i> Add a photo
                </button>
                <button id="removePhotosBtn" class="cowpy-view-btn" style="width: 100%; margin-top: 8px;" onclick="removePhotos()">
                    <i class="fas fa-trash"></i> Remove all photos
                </button>
                <div id="photoLabel" style="color: #666; font-size: 11px; margin-top: 10px;">No photo added</div>
            </div>

            <div class="cowpy-section">
                <div class="cowpy-section-title">3. Analyze Image</div>
                <button id="analyzeBtn" class="cowpy-view-btn" style="width: 100%;" onclick="analyzeAllViews()">
                    <i class="fas fa-microchip"></i> Analyze with AI
                </button>
                <div id="analysisStatus" style="color: #666; font-size: 12px; text-align: center; margin-top: 10px;">Ready</div>
            </div>

            <div class="cowpy-section">
                <div class="cowpy-section-title">Photo Status</div>
                <div class="cowpy-photo-status-grid">
                    <div id="frontStatus" style="color: #651c32;">Front: missing</div>
                    <div id="backStatus" style="color: #651c32;">Back: missing</div>
                    <div id="leftStatus" style="color: #651c32;">Left: missing</div>
                    <div id="rightStatus" style="color: #651c32;">Right: missing</div>
                </div>
            </div>

            <div class="cowpy-section">
                <div class="cowpy-section-title">AI detection results</div>
                <div id="profileBreedLabel" style="color: #666; font-size: 12px; margin-bottom: 5px;">Breed: Not analyzed</div>
                <div id="profileGenderLabel" style="color: #666; font-size: 12px;">Gender: Not analyzed</div>
                <div id="profileConfidenceLabel" style="color: #666; font-size: 12px; margin-top: 5px;">Confidence: -</div>
            </div>
        </div>

        <!-- RIGHT PANEL - COW.PY -->
        <div style="flex: 1; padding: 25px; background-color: white; min-width: 300px;">
            <input type="hidden" id="step1_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">

            <div class="cowpy-image-display" id="imageDisplay">
                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; color: #651c32; width: 100%; height: 100%;">
                    <i class="fas fa-camera" style="font-size: 3rem; opacity: 0.5; margin-bottom: 10px;"></i>
                    <span>Select a view and add photo</span>
                </div>
            </div>

            <div style="border: 2px solid #651c32; border-radius: 10px; padding: 20px; background-color: white; min-height: 300px;">
                <div id="analysisTitle" style="font-size: 18px; font-weight: bold; color: #651c32; text-align: center; margin-bottom: 10px;">No photo analyzed yet</div>
                <div id="analysisConfidence" style="color: #666; text-align: center; margin-bottom: 15px;"></div>
                <div id="analysisDescription" style="min-height: 200px; padding: 15px; background-color: #f5f5f5; border-radius: 8px; color: #333; font-size: 13px; line-height: 1.6; border: 1px solid #e0e0e0; white-space: pre-wrap;">
                    Results show here after the check.
                </div>
            </div>

            <!-- Removed PDF button, only Start new remains -->
            <div style="margin-top: 20px; text-align: center;">
                <button onclick="clearAll()" class="btn btn-secondary">
                    <i class="fas fa-redo-alt"></i> Start new
                </button>
            </div>
        </div>
    </div>

    <!-- STEP NAVIGATION -->
    <div class="step-navigation">
        <div></div>
        <a href="dashboard.php?section=registry&step=2" id="nextToStep2Btn" class="step-btn next" style="pointer-events: none; opacity: 0.5;">
            Next: read the certificate <i class="fas fa-arrow-right"></i>
        </a>
    </div>
</div>

<!-- STEP 2: SCAN.PY - OCR EXTRACTION -->
<?php elseif($sub_step == '2'): ?>
<div class="scanner-container">

    <!-- LEFT PANEL - Camera & Controls -->
    <div class="scanner-left-panel">
        <div class="scanner-title">Certificate scanner</div>

        <!-- Camera Section -->
        <div class="camera-section">
            <div class="camera-display" id="cameraDisplay">
                <div class="camera-placeholder" id="cameraPlaceholder">
                    <i class="fas fa-camera"></i>
                    <span>Connecting to Scanner API (port 5001)...</span>
                    <small style="margin-top: 10px; color: #7A6A6A;">Use the camera or upload a photo</small>
                </div>
                <img id="capturedImage" style="display: none; max-width: 100%; max-height: 100%; object-fit: contain;">
            </div>

            <button id="addCertificateBtn" class="scanner-btn" style="width: 100%;" onclick="addCertificate()">
                <i class="fas fa-camera"></i> Add a photo
            </button>

            <div id="retakeContainer" style="margin-top: 10px; display: none;">
                <button id="retakeBtn" class="scanner-btn" style="width: 100%; background-color: #6c757d;" onclick="retakePicture()">
                    <i class="fas fa-redo-alt"></i> Take again
                </button>
            </div>

            <div id="pictureInfo" class="picture-info" style="margin-top: 10px;">
                No document captured yet
            </div>
        </div>

        <!-- Kind of paper -->
        <div class="scanner-section">
            <div class="scanner-section-title">
                <i class="fas fa-file-alt"></i> Kind of paper
            </div>
            <div class="doc-type-grid">
                <button id="typeABtn" class="scanner-btn" onclick="selectDocumentType('A')">
                    <i class="fas fa-file-contract"></i> Ownership
                </button>
                <button id="typeBBtn" class="scanner-btn" onclick="selectDocumentType('B')">
                    <i class="fas fa-file-signature"></i> Transfer
                </button>
            </div>
            <div id="selectedTypeLabel" class="status-label">
                No document type selected
            </div>
        </div>

        <!-- SCAN DOCUMENT -->
        <div class="scanner-section">
            <div class="scanner-section-title">
                <i class="fas fa-search"></i> Read the certificate
            </div>
            <button id="scanBtn" class="scanner-btn primary" style="width: 100%;" onclick="scanDocument()" disabled>
                <i class="fas fa-microchip"></i> Read with AI
            </button>
            <div id="scanStatus" class="info-label" style="margin-top: 10px;">
                Ready
            </div>
        </div>

        <!-- Result - ONLY ONE SET OF BUTTONS (View fields ONLY, PDF REMOVED) -->
        <div class="scanner-section">
            <div class="scanner-section-title">
                <i class="fas fa-actions"></i> Result
            </div>
            <div style="display: flex; gap: 10px; margin-top: 10px;">
                <button id="viewDataBtn" class="scanner-btn" onclick="viewExtractedData()" style="flex: 1; background-color: #651c32;" disabled>
                    <i class="fas fa-eye"></i> View fields
                </button>
            </div>
        </div>

        <!-- Navigation -->
        <div style="margin-top: 15px; display: flex; gap: 10px;">
            <a href="dashboard.php?section=registry&step=1" class="step-btn prev" style="flex: 1;">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <a href="dashboard.php?section=registry&step=3" id="nextToStep3Btn" class="step-btn next" style="flex: 1; pointer-events: none; opacity: 0.5;">
                Next: purpose <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- RIGHT PANEL - PDF PREVIEW -->
    <div class="scanner-right-panel">
        <div class="pdf-preview-container">
            <div class="pdf-preview-header">
                <span class="pdf-preview-title"><i class="fas fa-file-pdf"></i> Certificate preview</span>
                <span class="pdf-preview-badge" id="docTypeBadge">No document</span>
            </div>

            <div class="pdf-scrollable" id="pdfScrollable">

                <!-- Ownership Certificate Template -->
                <div id="ownershipTemplate" style="display: none;">
                    <div class="pdf-content">
                        <div class="header-line">
                            <span>Accountable Form No. 52</span>
                            <span>ORIGINAL</span>
                        </div>
                        <div class="header-line">
                            <span>Revised January 1992</span>
                            <span id="btgNumberDisplay">No. __________</span>
                        </div>

                        <div class="government-header">
                            <h1>REPUBLIC OF THE PHILIPPINES</h1>
                            <h2>PROVINCE OF BATANGAS</h2>
                            <h2>MUNICIPALITY OF PADRE GARCIA</h2>
                        </div>

                        <div class="title">
                            <h1>KATIBAYAN NG PAGMAMAY-ARI</h1>
                            <h2>NG MALALAKING BAKA</h2>
                            <p>(Certificate of Ownership of Large Cattle)</p>
                        </div>

                        <div class="section">
                            <div class="section-title">I. MGA DETALYE NG SERTIPIKADO (Certificate Details)</div>
                            <div class="field">
                                <span class="field-label">Petsa (Date):</span>
                                <span class="field-value" id="transactionDateDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">II. MGA IMPORMASYON NG MAY-ARI (Owner Information)</div>
                            <div class="field">
                                <span class="field-label">Pangalan (Name):</span>
                                <span class="field-value" id="ownerNameDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Tirahan (Address):</span>
                                <span class="field-value" id="ownerAddressDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">III. MGA DETALYE NG HAYOP (Cattle Details)</div>
                            <div class="field">
                                <span class="field-label">Uri ng Hayop (Type of Cattle):</span>
                                <span class="field-value" id="animalTypeDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Kasarian (Sex):</span>
                                <span class="field-value" id="animalSexDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Gulang (Age):</span>
                                <span class="field-value" id="animalAgeDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Palatandaan ng Bayan (Municipality Brand):</span>
                                <span class="field-value" id="municipalityBrandDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Palatandaan ng May-ari (Owner Brand):</span>
                                <span class="field-value" id="ownerBrandDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">IV. MGA PABATID (NOTICES)</div>
                            <p style="font-size: 11px; line-height: 1.4; margin: 10px 0;">
                                Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517
                                ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng
                                paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay
                                limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning
                                Pampangasiwaan)
                            </p>
                        </div>

                        <div class="footer">
                            • Official Document • Municipality of Padre Garcia, Batangas •
                        </div>
                    </div>
                </div>

                <!-- Transfer Certificate Template -->
                <div id="transferTemplate" style="display: none;">
                    <div class="pdf-content">
                        <div class="header-line">
                            <span>Accountable Form No. 52</span>
                            <span>ORIGINAL</span>
                        </div>
                        <div class="header-line">
                            <span>Revised January 1992</span>
                            <span id="transferBtgNumberDisplay">No. __________</span>
                        </div>

                        <div class="government-header">
                            <h1>REPUBLIC OF THE PHILIPPINES</h1>
                            <h2>PROVINCE OF BATANGAS</h2>
                            <h2>MUNICIPALITY OF PADRE GARCIA</h2>
                        </div>

                        <div class="title">
                            <h1>KATIBAYAN NG PAGLILIPAT</h1>
                            <h2>NG PAGMAMAY-ARI</h2>
                            <h2>NG MALALAKING BAKA</h2>
                            <p>(Certificate of Transfer of Ownership of Large Cattle)</p>
                        </div>

                        <div class="section">
                            <div class="section-title">I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)</div>
                            <div class="field">
                                <span class="field-label">Petsa (Date):</span>
                                <span class="field-value" id="transferDateDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Nagbibili (Seller):</span>
                                <span class="field-value" id="sellerNameDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Tirahan ng Nagbibili:</span>
                                <span class="field-value" id="sellerAddressDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Bumibili (Buyer):</span>
                                <span class="field-value" id="buyerNameDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Tirahan ng Bumibili:</span>
                                <span class="field-value" id="buyerAddressDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Halaga (Price):</span>
                                <span class="field-value" id="purchasePriceDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)</div>
                            <div class="field">
                                <span class="field-label">Kasarian (Sex):</span>
                                <span class="field-value" id="transferAnimalSexDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Edad (Age):</span>
                                <span class="field-value" id="transferAnimalAgeDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">III. MGA DETALYE NG DOKUMENTO (Document Details)</div>
                            <div class="field">
                                <span class="field-label">Orihinal na Katibayan Blg.:</span>
                                <span class="field-value" id="originalCertNoDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Lugar ng Pagkakaloob:</span>
                                <span class="field-value" id="placeOfIssuanceDisplay">_________________</span>
                            </div>
                            <div class="field">
                                <span class="field-label">Petsa ng Pagkakaloob:</span>
                                <span class="field-value" id="originalCertDateDisplay">_________________</span>
                            </div>
                        </div>

                        <div class="section">
                            <div class="section-title">IV. MGA PABATID (NOTICES)</div>
                            <p style="font-size: 11px; line-height: 1.4; margin: 10px 0;">
                                Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517
                                ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng
                                paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay
                                limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning
                                Pampangasiwaan)
                            </p>
                        </div>

                        <div class="footer">
                            • Official Document • Municipality of Padre Garcia, Batangas •
                        </div>
                    </div>
                </div>

                <!-- Placeholder -->
                <div id="noTemplateSelected" style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 100px 20px;">
                    <i class="fas fa-file-pdf" style="font-size: 64px; color: #651c32; opacity: 0.3;"></i>
                    <h3 style="color: #651c32; margin-top: 20px;">No paper chosen</h3>
                    <p style="color: #7A6A6A;">Choose the kind of paper to start</p>
                </div>
            </div>

            <!-- EXTRACTION SUMMARY -->
            <div id="extractedDataSummary" style="display: none; margin-top: 15px; padding: 15px; background-color: #651c32; color: white; border-radius: 8px;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span style="font-weight: bold;"><i class="fas fa-check-circle"></i> Certificate read</span>
                    <span id="processingTimeBadge" style="background-color: #28a745; padding: 3px 10px; border-radius: 20px; font-size: 11px;">0.0s</span>
                </div>
                <div id="extractedFieldsList" style="font-size: 12px; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Hidden input for step2 cow_id -->
<input type="hidden" id="step2_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">

<!-- STEP 3: COW STATUS & DATABASE REGISTRATION -->
<?php elseif($sub_step == '3'): ?>
<div class="status-container">
    <div class="status-header">
        <i class="fas fa-clipboard-check"></i>
        <div>
            <h2>Step 3: Purpose and sending</h2>
            <p style="color: #666; margin-top: 5px;">Select the current purpose/status of this cow and complete registration</p>
        </div>
    </div>

    <!-- Session Data Summary -->
    <div id="registrationSummary" class="summary-card">
        <div class="summary-title">
            <i class="fas fa-cow"></i> Registration Summary
        </div>
        <div class="summary-grid" id="summaryGrid">
            <div class="summary-item">
                <strong>AI analysis</strong>
                <span id="summaryBreed"><?php echo $_SESSION['step1_breed'] ?? 'Not analyzed'; ?></span>
                <small id="summaryGender" style="display: block; color: #666; margin-top: 3px;">
                    <?php echo $_SESSION['step1_gender'] ?? ''; ?> 
                    (<?php echo isset($_SESSION['step1_confidence']) ? round($_SESSION['step1_confidence'] * 100) . '% confidence' : ''; ?>)
                </small>
            </div>
            <div class="summary-item">
                <strong>Certificate</strong>
                <span id="summaryOwner"><?php echo $_SESSION['step2_owner'] ?? 'No document'; ?></span>
                <small id="summaryDocType" style="display: block; color: #666; margin-top: 3px;">
                    <?php 
                    if(isset($_SESSION['step2_doc_type'])) {
                        echo $_SESSION['step2_doc_type'] == 'A' ? 'Ownership Certificate' : 'Transfer Certificate';
                    }
                    ?>
                </small>
            </div>
            <div class="summary-item">
                <strong>Current owner</strong>
                <span id="summaryCurrentOwner"><?php echo htmlspecialchars($is_team && !isset($_SESSION['reg_owner']['self']) ? $_SESSION['reg_owner']['name'] : $user['full_name']); ?></span>
            </div>
        </div>
    </div>

    <!-- Hidden input to store cow ID from previous steps -->
    <input type="hidden" id="step3_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">

    <!-- Image Status Display (will be populated by JavaScript) -->
    <div id="imageStatusContainer"></div>

    <!-- Cow Status Selection -->
    <h3 style="margin-bottom: 20px; color: #333;">Select Cow Status / Purpose</h3>
    <p style="color: #666; margin-bottom: 20px;">This status will be recorded and tracked in the cow's history.</p>

    <div class="status-grid" id="statusGrid">
        <div class="status-card" onclick="selectStatus('buy_sell')" id="status_buy_sell">
            <i class="fas fa-hand-holding-usd"></i>
            <h3>Buy and Sell</h3>
            <p>Ownership transfer / Trading</p>
        </div>
        <div class="status-card" onclick="selectStatus('breeding')" id="status_breeding">
            <i class="fas fa-heart"></i>
            <h3>Breeding</h3>
            <p>Reproduction / Mating</p>
        </div>
        <div class="status-card" onclick="selectStatus('caring')" id="status_caring">
            <i class="fas fa-hand-holding-heart"></i>
            <h3>Caring / Raising</h3>
            <p>Growing / Fattening</p>
        </div>
        <div class="status-card" onclick="selectStatus('slaughter')" id="status_slaughter">
            <i class="fas fa-cut"></i>
            <h3>Slaughter</h3>
            <p>Meat processing</p>
        </div>
        <div class="status-card" onclick="selectStatus('auction')" id="status_auction">
            <i class="fas fa-gavel"></i>
            <h3>Auction / Market Sale</h3>
            <p>Public bidding</p>
        </div>
        <div class="status-card" onclick="selectStatus('other')" id="status_other">
            <i class="fas fa-ellipsis-h"></i>
            <h3>Other</h3>
            <p>Specify purpose</p>
        </div>
    </div>

    <!-- Other Status Input -->
    <div id="otherStatusInput" class="status-other-input">
        <div class="form-group">
            <label class="form-label">Specify Other Status/Purpose:</label>
            <input type="text" id="otherStatusText" class="form-control" placeholder="e.g., Quarantine, Training, etc.">
        </div>
    </div>

    <!-- Additional Notes -->
    <div style="margin-top: 20px;">
        <div class="form-group">
            <label class="form-label">Additional Notes (Optional):</label>
            <textarea id="registrationNotes" class="form-control" rows="3" placeholder="Enter any additional information about this registration..."></textarea>
        </div>
    </div>

    <!-- Registration Button -->
    <div style="margin-top: 30px;">
        <button id="finalRegisterBtn" class="register-btn" onclick="registerCowToDatabase()" disabled>
            <i class="fas fa-paper-plane"></i> <?php echo $connected ? 'Send for approval' : 'Register cow'; ?>

        </button>
        <p style="text-align: center; color: #666; font-size: 12px; margin-top: 10px;">
            <i class="fas fa-info-circle"></i> The cow stays pending until it is approved
        </p>
    </div>

    <!-- Navigation -->
    <div style="margin-top: 30px; display: flex; gap: 10px;">
        <a href="dashboard.php?section=registry&step=2" class="step-btn prev" style="flex: 1;">
            <i class="fas fa-arrow-left"></i> Back to the certificate
        </a>
        <a href="dashboard.php?section=registry&step=1" class="step-btn prev" style="flex: 1; background-color: #6c757d;">
            <i class="fas fa-redo-alt"></i> Start again
        </a>
    </div>
</div>
<?php endif; ?>
