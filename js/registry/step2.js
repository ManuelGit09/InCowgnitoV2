// Registration on the server PC, step 2: certificate and OCR. Needs common.js.
window.selectDocumentType = function(type) {
    currentDocType = type;

    const typeABtn = safeGetElement('typeABtn');
    const typeBBtn = safeGetElement('typeBBtn');
    const docBadge = safeGetElement('docTypeBadge');
    const typeLabel = safeGetElement('selectedTypeLabel');
    const ownershipTemplate = safeGetElement('ownershipTemplate');
    const transferTemplate = safeGetElement('transferTemplate');
    const noTemplate = safeGetElement('noTemplateSelected');

    if (type === 'A') {
        if (typeABtn) {
            typeABtn.classList.add('selected');
            typeABtn.style.backgroundColor = '#651c32';
        }
        if (typeBBtn) {
            typeBBtn.classList.remove('selected');
            typeBBtn.style.backgroundColor = '#651c32';
        }
        if (docBadge) docBadge.innerHTML = 'Ownership certificate';
        if (typeLabel) {
            typeLabel.innerHTML = 'Selected: Ownership Certificate';
            typeLabel.style.color = '#651c32';
        }
        if (ownershipTemplate) ownershipTemplate.style.display = 'block';
        if (transferTemplate) transferTemplate.style.display = 'none';
        if (noTemplate) noTemplate.style.display = 'none';
    } else if (type === 'B') {
        if (typeBBtn) {
            typeBBtn.classList.add('selected');
            typeBBtn.style.backgroundColor = '#651c32';
        }
        if (typeABtn) {
            typeABtn.classList.remove('selected');
            typeABtn.style.backgroundColor = '#651c32';
        }
        if (docBadge) docBadge.innerHTML = 'Transfer certificate';
        if (typeLabel) {
            typeLabel.innerHTML = 'Selected: Transfer Certificate';
            typeLabel.style.color = '#651c32';
        }
        if (transferTemplate) transferTemplate.style.display = 'block';
        if (ownershipTemplate) ownershipTemplate.style.display = 'none';
        if (noTemplate) noTemplate.style.display = 'none';
    }

    const scanBtn = safeGetElement('scanBtn');
    if (scanBtn && isDocumentCaptured) {
        scanBtn.disabled = false;
    }

    fetch(`${SCAN_API_URL}/api/scan/select_type`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ doc_type: type })
    }).then(() => { if (isDocumentCaptured && !ocrResults) scanDocument(); }).catch(e => console.error('Select type error:', e));
};

// The person who approves needs to see the paper, so the photo is kept with the registration.
async function saveCertificatePhoto(base64) {
    const saved = await fetch('ajax/save_certificate.php', { method: 'POST', body: new URLSearchParams({ image: base64 }) }).then(r => r.json()).catch(() => null);
    if (!saved?.success) showNotification(saved?.error || 'The certificate photo was not saved. Please upload it again.', 'error');
}

window.addCertificate = async function() {
    const file = await askPhoto('Photo of the certificate');
    if (!file) return;
    try { await uploadCapturedImage((await smallPhoto(file)).toDataURL('image/jpeg', 0.92), `certificate_${Date.now()}.jpg`); }
    catch (error) { console.error('Certificate photo:', error); showNotification('This photo was not opened. Use a JPG or PNG photo.', 'error'); }
};

async function uploadCapturedImage(base64, filename) {
    try {
        const uploadBtn = safeGetElement('addCertificateBtn');
        const scanBtn = safeGetElement('scanBtn');
        const pictureInfo = safeGetElement('pictureInfo');

        if (uploadBtn) {
            uploadBtn.disabled = true;
            uploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
        }

        const response = await fetch(`${SCAN_API_URL}/api/scan/upload`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                image: base64,
                filename: filename,
                doc_type: currentDocType
            })
        });

        const result = await response.json();

        if (result.success) {
            documentBase64 = base64;
            await saveCertificatePhoto(base64);

            const capturedImg = safeGetElement('capturedImage');
            if (capturedImg) {
                capturedImg.src = base64;
                capturedImg.style.display = 'block';
            }

            const placeholder = safeGetElement('cameraPlaceholder');
            if (placeholder) placeholder.style.display = 'none';

            isDocumentCaptured = true;

            if (pictureInfo) {
                pictureInfo.innerHTML = `<i class="fas fa-check-circle" style="color: #28a745;"></i> Captured: ${filename}`;
            }

            const retakeContainer = safeGetElement('retakeContainer');
            if (retakeContainer) retakeContainer.style.display = 'block';

            if (scanBtn && currentDocType) {
                scanBtn.disabled = false;
                scanDocument(); // the certificate is read without another click
            }
        }

    } catch (error) {
        console.error('Upload error:', error);
    } finally {
        const uploadBtn = safeGetElement('addCertificateBtn');
        if (uploadBtn) {
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="fas fa-camera"></i> Add a photo';
        }
    }
}

window.retakePicture = async function() {
    try {
        await fetch(`${SCAN_API_URL}/api/scan/retake`, { method: 'POST' });

        const placeholder = safeGetElement('cameraPlaceholder');
        if (placeholder) {
            placeholder.style.display = 'flex';
            placeholder.innerHTML = `
                <i class="fas fa-camera"></i>
                <span>Connecting to Scanner API (port 5001)...</span>
                <small style="margin-top: 10px; color: #7A6A6A;">Use the camera or upload a photo</small>
            `;
        }

        const capturedImg = safeGetElement('capturedImage');
        if (capturedImg) {
            capturedImg.src = '';
            capturedImg.style.display = 'none';
        }

        isDocumentCaptured = false;
        documentBase64 = null;
        ocrResults = null;

        const pictureInfo = safeGetElement('pictureInfo');
        if (pictureInfo) pictureInfo.innerHTML = 'No document captured yet';

        const retakeContainer = safeGetElement('retakeContainer');
        if (retakeContainer) retakeContainer.style.display = 'none';

        const scanBtn = safeGetElement('scanBtn');
        if (scanBtn) scanBtn.disabled = true;

        const viewDataBtn = safeGetElement('viewDataBtn');
        if (viewDataBtn) viewDataBtn.disabled = true;

        const nextBtn = safeGetElement('nextToStep3Btn');
        if (nextBtn) {
            nextBtn.style.pointerEvents = 'none';
            nextBtn.style.opacity = '0.5';
        }

        const summary = safeGetElement('extractedDataSummary');
        if (summary) summary.style.display = 'none';

    } catch (error) {
        console.error('Retake error:', error);
    }
};

window.scanDocument = async function() {
    if (!isDocumentCaptured) {
        showNotification('Please upload a document first', 'warning');
        return;
    }

    if (!currentDocType) {
        showNotification('Please select document type (A or B)', 'warning');
        return;
    }

    const scanBtn = safeGetElement('scanBtn');
    const scanStatus = safeGetElement('scanStatus');
    const viewDataBtn = safeGetElement('viewDataBtn');
    const nextBtn = safeGetElement('nextToStep3Btn'); // PDF button removed, next button still exists

    if (scanBtn) {
        scanBtn.disabled = true;
        scanBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Reading...';
    }
    if (scanStatus) scanStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> OCR extracting data...';

    try {
        const response = await fetch(`${SCAN_API_URL}/api/scan/scan`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' }
        });

        const result = await response.json();

        if (result.success && result.extracted_data) {
            ocrResults = result.extracted_data;

            // Update the preview with extracted data
            updatePDFPreview(ocrResults);

            // Update extracted fields list
            let fieldsHTML = '';
            let count = 0;
            for (const [key, value] of Object.entries(ocrResults)) {
                if (count < 6 && value && value !== 'HINDI NAKITA' && value !== 'N/A') {
                    fieldsHTML += `<div><strong>${key.replace(/_/g, ' ').toUpperCase()}:</strong> ${value}</div>`;
                    count++;
                }
            }

            const fieldsList = safeGetElement('extractedFieldsList');
            if (fieldsList) fieldsList.innerHTML = fieldsHTML;

            const timeBadge = safeGetElement('processingTimeBadge');
            if (timeBadge) timeBadge.innerHTML = `${(result.processing_time || 1.2).toFixed(1)}s`;

            const summary = safeGetElement('extractedDataSummary');
            if (summary) summary.style.display = 'block';

            // Enable buttons
            if (viewDataBtn) viewDataBtn.disabled = false;
            // confirmBtn (PDF) removed, so no need to enable it

            if (nextBtn) {
                nextBtn.style.pointerEvents = 'auto';
                nextBtn.style.opacity = '1';
            }

            if (scanStatus) scanStatus.innerHTML = 'The certificate was read. Check each field.';

            // Save to session
            await saveStep2Data(ocrResults, currentDocType);

            // Store cow_id in session (reuse existing if present)
            await storeCowId();

        } else {
            throw new Error(result.message || 'OCR extraction failed');
        }

    } catch (error) {
        console.error('OCR failed:', error);
        if (scanStatus) scanStatus.innerHTML = 'The certificate could not be read. Open InCOWgnito on the desktop, then try again.';
    } finally {
        if (scanBtn) {
            scanBtn.disabled = false;
            scanBtn.innerHTML = '<i class="fas fa-microchip"></i> Read with AI';
        }
    }
};

// Function to update PDF preview with extracted data
function updatePDFPreview(data) {
    if (currentDocType === 'A') {
        const btgDisplay = safeGetElement('btgNumberDisplay');
        const transDate = safeGetElement('transactionDateDisplay');
        const ownerName = safeGetElement('ownerNameDisplay');
        const ownerAddr = safeGetElement('ownerAddressDisplay');
        const animalType = safeGetElement('animalTypeDisplay');
        const animalSex = safeGetElement('animalSexDisplay');
        const animalAge = safeGetElement('animalAgeDisplay');
        const municipalityBrand = safeGetElement('municipalityBrandDisplay');
        const ownerBrand = safeGetElement('ownerBrandDisplay');

        if (btgDisplay) btgDisplay.innerHTML = 'No. ' + (data.top_right_btg_number || '__________');
        if (transDate) transDate.innerHTML = data.transaction_date || '_________________';
        if (ownerName) ownerName.innerHTML = data.owner_name || '_________________';
        if (ownerAddr) ownerAddr.innerHTML = data.owner_address || '_________________';
        if (animalType) animalType.innerHTML = data.animal_type || '_________________';
        if (animalSex) animalSex.innerHTML = data.animal_sex || '_________________';
        if (animalAge) animalAge.innerHTML = data.animal_age || '_________________';
        if (municipalityBrand) municipalityBrand.innerHTML = data.municipality_brand || '_________________';
        if (ownerBrand) ownerBrand.innerHTML = data.owner_brand || '_________________';
    } else {
        const btgDisplay = safeGetElement('transferBtgNumberDisplay');
        const transDate = safeGetElement('transferDateDisplay');
        const sellerName = safeGetElement('sellerNameDisplay');
        const sellerAddr = safeGetElement('sellerAddressDisplay');
        const buyerName = safeGetElement('buyerNameDisplay');
        const buyerAddr = safeGetElement('buyerAddressDisplay');
        const price = safeGetElement('purchasePriceDisplay');
        const sex = safeGetElement('transferAnimalSexDisplay');
        const age = safeGetElement('transferAnimalAgeDisplay');
        const certNo = safeGetElement('originalCertNoDisplay');
        const place = safeGetElement('placeOfIssuanceDisplay');
        const certDate = safeGetElement('originalCertDateDisplay');

        if (btgDisplay) btgDisplay.innerHTML = 'No. ' + (data.top_right_btg_number || '__________');
        if (transDate) transDate.innerHTML = data.transfer_date || '_________________';
        if (sellerName) sellerName.innerHTML = data.seller_name || '_________________';
        if (sellerAddr) sellerAddr.innerHTML = data.seller_address || '_________________';
        if (buyerName) buyerName.innerHTML = data.buyer_name || '_________________';
        if (buyerAddr) buyerAddr.innerHTML = data.buyer_address || '_________________';
        if (price) price.innerHTML = data.purchase_price || '_________________';
        if (sex) sex.innerHTML = data.animal_sex || '_________________';
        if (age) age.innerHTML = data.animal_age || '_________________';
        if (certNo) certNo.innerHTML = data.original_certificate_no || '_________________';
        if (place) place.innerHTML = data.place_of_issuance || '_________________';
        if (certDate) certDate.innerHTML = data.original_certificate_date || '_________________';
    }
}

window.viewExtractedData = function() {
    if (!ocrResults) return;

    const modal = document.createElement('div');
    modal.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.7);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 10000;
    `;

    const container = document.createElement('div');
    container.style.cssText = `
        background: white;
        padding: 30px;
        border-radius: 15px;
        width: 90%;
        max-width: 800px;
        max-height: 90vh;
        overflow-y: auto;
    `;

    const title = document.createElement('h2');
    title.innerHTML = 'Correct the fields';
    title.style.cssText = 'color: #651c32; margin-bottom: 20px; text-align: center;';
    container.appendChild(title);

    const form = document.createElement('div');
    form.style.cssText = 'display: grid; grid-template-columns: 1fr 2fr; gap: 15px; margin-bottom: 20px;';

    const fields = currentDocType === 'A' ? [
        { label: 'BTG Number', key: 'top_right_btg_number' },
        { label: 'Transaction Date', key: 'transaction_date' },
        { label: 'Owner Name', key: 'owner_name' },
        { label: 'Owner Address', key: 'owner_address' },
        { label: 'Animal Type', key: 'animal_type' },
        { label: 'Animal Sex', key: 'animal_sex' },
        { label: 'Animal Age', key: 'animal_age' },
        { label: 'Municipality Brand', key: 'municipality_brand' },
        { label: 'Owner Brand', key: 'owner_brand' }
    ] : [
        { label: 'BTG Number', key: 'top_right_btg_number' },
        { label: 'Transfer Date', key: 'transfer_date' },
        { label: 'Seller Name', key: 'seller_name' },
        { label: 'Seller Address', key: 'seller_address' },
        { label: 'Buyer Name', key: 'buyer_name' },
        { label: 'Buyer Address', key: 'buyer_address' },
        { label: 'Purchase Price', key: 'purchase_price' },
        { label: 'Animal Sex', key: 'animal_sex' },
        { label: 'Animal Age', key: 'animal_age' },
        { label: 'Original Certificate No.', key: 'original_certificate_no' },
        { label: 'Original Certificate Date', key: 'original_certificate_date' },
        { label: 'Place of Issuance', key: 'place_of_issuance' }
    ];

    const inputs = {};

    fields.forEach(field => {
        const label = document.createElement('div');
        label.innerHTML = field.label + ':';
        label.style.cssText = 'font-weight: bold; color: #651c32; align-self: center;';
        form.appendChild(label);

        const input = document.createElement('input');
        input.type = 'text';
        input.value = ocrResults[field.key] || '';
        input.style.cssText = 'padding: 8px; border: 2px solid #e0e0e0; border-radius: 5px; font-size: 14px;';
        form.appendChild(input);

        inputs[field.key] = input;
    });

    container.appendChild(form);

    const buttonDiv = document.createElement('div');
    buttonDiv.style.cssText = 'display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;';

    const saveBtn = document.createElement('button');
    saveBtn.innerHTML = 'Save changes';
    saveBtn.style.cssText = 'background: #28a745; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer;';
    saveBtn.onclick = async function() {
        for (const [key, input] of Object.entries(inputs)) {
            ocrResults[key] = input.value;
        }
        updatePDFPreview(ocrResults);
        // Save to session so it persists to the database later
        await saveStep2Data(ocrResults, currentDocType);
        showNotification('OCR data updated and saved', 'success');
        document.body.removeChild(modal);
    };

    const cancelBtn = document.createElement('button');
    cancelBtn.innerHTML = 'Cancel';
    cancelBtn.style.cssText = 'background: #6c757d; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer;';
    cancelBtn.onclick = function() {
        document.body.removeChild(modal);
    };

    buttonDiv.appendChild(cancelBtn);
    buttonDiv.appendChild(saveBtn);
    container.appendChild(buttonDiv);

    modal.appendChild(container);
    document.body.appendChild(modal);
};

// PDF Generation for Step 2 - REMOVED

// UPDATED storeCowId to reuse existing ID from hidden input
async function storeCowId() {
    // Check if we already have a cow ID from step 2 hidden input (which is populated from session)
    let cowId = document.getElementById('step2_cow_id')?.value;
    if (!cowId) {
        const year = new Date().getFullYear();
        const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
        cowId = `COW-${year}-${random}`;
    }
    document.getElementById('step2_cow_id').value = cowId;

    // Store in session via AJAX
    const formData = new FormData();
    formData.append('store_cow_id', '1');
    formData.append('cow_id', cowId);
    await fetch('dashboard.php?section=registry&step=2', {
        method: 'POST',
        body: formData
    });
}

// MODIFIED: saveStep2Data now includes full_data
async function saveStep2Data(data, docType) {
    try {
        const formData = new FormData();
        formData.append('save_step2_data', '1');
        formData.append('owner_name', data.owner_name || data.seller_name || '');
        formData.append('doc_type', docType);
        formData.append('animal_age', data.animal_age || '');
        formData.append('full_data', JSON.stringify(data)); // NEW: save full OCR data

        await fetch('dashboard.php?section=registry&step=2', {
            method: 'POST',
            body: formData
        });

    } catch (error) {
        console.error('Failed to save step2 data:', error);
    }
}
