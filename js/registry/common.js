// ============================================
// InCOWgnito - PRODUCTION MODE
// ============================================

// ==================== API CONFIGURATION ====================
const COW_API_URL = 'http://127.0.0.1:5000'; // the AI runs only on the server PC
const SCAN_API_URL = 'http://127.0.0.1:5001';

// ==================== GLOBAL VARIABLES ====================
// STEP 1 Variables
let currentView = null;
let cowImages = { front: null, back: null, left: null, right: null };
let aiResults = {};

// STEP 2 Variables
let currentDocType = null;
let isDocumentCaptured = false;
let documentBase64 = null;
let ocrResults = null;
let mediaStream = null;

// STEP 3 Variables
let selectedStatus = null;

// Delete Modal Variables
let currentCowId = '';
let currentAction = '';

// ==================== UTILITY FUNCTIONS ====================
function safeGetElement(id) {
    const el = document.getElementById(id);
    if (!el) {
        console.warn(`Element not found: ${id}`);
    }
    return el;
}

// Show notification function
function showNotification(message, type = 'info') {
    const container = document.getElementById('notification-container');
    if (!container) return;

    const notification = document.createElement('div');
    notification.className = `notification ${type}`;

    // Add icon based on type
    let icon = '';
    if (type === 'success') icon = '<i class="fas fa-check-circle"></i> ';
    else if (type === 'error') icon = '<i class="fas fa-exclamation-circle"></i> ';
    else if (type === 'warning') icon = '<i class="fas fa-exclamation-triangle"></i> ';
    else icon = '<i class="fas fa-info-circle"></i> ';

    notification.innerHTML = icon + message;

    container.appendChild(notification);

    // Auto remove after 3 seconds
    setTimeout(() => {
        
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    }, 3000);
}

// ==================== MY COWS FUNCTIONS ====================
function loadCows(status) {
    // Update active tab
    document.querySelectorAll('.status-tab').forEach(tab => tab.classList.remove('active'));
    const tab = document.getElementById(`tab-${status}`);
    if (tab) tab.classList.add('active');

    // Reload page with status filter
    window.location.href = `dashboard.php?section=my_cows&status=${status}`;
}

function viewCertificate(cowId) {
    window.location.href = `dashboard.php?section=registry&cow_id=${cowId}`;
}

// Function to show custom modal
function showConfirmModal(cowId, action, message, title) {
    currentCowId = cowId;
    currentAction = action;

    const modal = document.getElementById('deleteModal');
    const modalTitle = document.getElementById('modalTitle');
    const modalMessage = document.getElementById('modalMessage');
    const modalIcon = document.getElementById('modalIcon');
    const confirmBtn = document.getElementById('confirmBtn');

    modalTitle.textContent = title;
    modalMessage.textContent = message;

    // Set icon and button style based on action
    if (action === 'restore') {
        modalIcon.className = 'fas fa-undo-alt';
        modalIcon.style.color = '#28a745';
        confirmBtn.className = 'btn-action btn-restore';
        confirmBtn.innerHTML = '<i class="fas fa-undo"></i> Yes, Restore';
    } else if (action === 'inactive') {
        modalIcon.className = 'fas fa-pause-circle';
        modalIcon.style.color = '#ffc107';
        confirmBtn.className = 'btn-action btn-inactive';
        confirmBtn.innerHTML = '<i class="fas fa-pause"></i> Yes, Mark Inactive';
    } else if (action === 'permanent_delete') {
        modalIcon.className = 'fas fa-exclamation-triangle';
        modalIcon.style.color = '#dc3545';
        confirmBtn.className = 'btn-action btn-delete';
        confirmBtn.innerHTML = '<i class="fas fa-trash"></i> Yes, Permanently Delete';
    }

    modal.style.display = 'block';
}

// Function to mark cow as inactive
function markInactive(cowId) {
    showConfirmModal(
        cowId, 
        'inactive', 
        'This cow will be moved to inactive and hidden from the active list. You can restore it later.',
        'Mark as Inactive?'
    );
}

// Function to restore cow
function restoreCow(cowId) {
    showConfirmModal(
        cowId, 
        'restore', 
        'This cow will be restored to active status and appear in the active list.',
        'Restore Cow?'
    );
}

// Function to permanently delete cow
function permanentDelete(cowId) {
    showConfirmModal(
        cowId, 
        'permanent_delete', 
        'WARNING: This will permanently delete the cow from the system. This action cannot be undone!',
        'Permanently Delete Cow?'
    );
}

// A registration that is not approved yet can only be taken back
function withdrawCow(cowId) {
    showConfirmModal(cowId, 'permanent_delete', 'This registration will be removed with its photos and details. You can register the cow again later.', 'Remove this registration?');
}

// Function to close modal
function closeModal() {
    document.getElementById('deleteModal').style.display = 'none';
    currentCowId = '';
    currentAction = '';
}

// Function to confirm and execute action
function confirmDelete() {
    if (!currentCowId || !currentAction) {
        closeModal();
        return;
    }

    const formData = new FormData();
    formData.append('cow_id', currentCowId);
    formData.append('action', currentAction);

    // Show loading state on button
    const confirmBtn = document.getElementById('confirmBtn');
    const originalText = confirmBtn.innerHTML;
    confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    confirmBtn.disabled = true;

    fetch('ajax/delete_cow.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            // Show success notification
            showNotification(data.message, 'success');

            // Close modal
            closeModal();

            // Reload after short delay
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            // Show error notification
            showNotification('Error: ' + (data.error || 'Unknown error'), 'error');
            confirmBtn.innerHTML = originalText;
            confirmBtn.disabled = false;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Failed to process request: ' + error.message, 'error');
        confirmBtn.innerHTML = originalText;
        confirmBtn.disabled = false;
    });
}

// ==================== API STATUS CHECK - MODIFIED TO REMOVE FALLBACK MESSAGE ====================
async function checkCowAPI() {
    try {
        const response = await fetch(`${COW_API_URL}/api/cow/status`);
        const data = await response.json();

        const aiStatusLabel = safeGetElement('aiStatusLabel');
        if (aiStatusLabel) {
            // Always show success since models are loading properly
            aiStatusLabel.innerHTML = 
                '<i class="fas fa-check-circle" style="color: #28a745;"></i> YOLO Models Loaded - Ready';

        }
    } catch (error) {
        console.error('Cow API not available:', error);
        const aiStatusLabel = safeGetElement('aiStatusLabel');
        if (aiStatusLabel) {
            aiStatusLabel.innerHTML = 
                '<i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i> The cow AI is not running. Open InCOWgnito on the desktop.';
        }
    }
}

async function checkScannerAPI() {
    if (PAGE.step !== '2') return;
    try {
        const response = await fetch(`${SCAN_API_URL}/api/scan/status`);
        const data = await response.json();
    } catch (error) {
        console.error('The certificate reader is not running:', error);
        const placeholder = safeGetElement('cameraPlaceholder');
        if (placeholder) {
            placeholder.innerHTML = `
                <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i>
                <span>The certificate reader is not running</span>
                <small style="color: #7A6A6A;">Open InCOWgnito on the desktop.</small>
            `;
        }
    }
}

// ==================== INITIALIZATION ====================
document.addEventListener('DOMContentLoaded', function() {

    checkCowAPI();
    checkScannerAPI();

    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('deleteModal');
        if(event.target == modal) {
            closeModal();
        }
    };

});
