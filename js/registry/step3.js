// Registration on the server PC, step 3: purpose and saving. Needs common.js.
window.onload = function() {

    // Check what's in the session
    fetch('check_session.php')
    .then(response => response.json())
    .then(data => {

        // Show image status on the page
        let statusDiv = document.getElementById('imageStatus');
        if (!statusDiv) {
            statusDiv = document.createElement('div');
            statusDiv.id = 'imageStatus';
            statusDiv.className = 'image-status';

            // Insert at the top of the registration summary
            const summary = document.getElementById('registrationSummary');
            if (summary) {
                summary.parentNode.insertBefore(statusDiv, summary.nextSibling);
            }
        }

        if (data.step1_count > 0) {
            statusDiv.innerHTML = `<i class="fas fa-check-circle"></i>  ${data.step1_count} cow image(s) ready for registration`;
            statusDiv.className = 'image-status success';
        } else {
            statusDiv.innerHTML = `<i class="fas fa-exclamation-triangle"></i>  No photos yet. Go back to step 1 and add them.`;
            statusDiv.className = 'image-status error';
        }
    })
    .catch(error => {
        console.error('Error checking session:', error);
        let statusDiv = document.getElementById('imageStatus');
        if (statusDiv) {
            statusDiv.innerHTML = `<i class="fas fa-exclamation-circle"></i>  The photos could not be checked. Make sure step 1 is finished.`;
            statusDiv.className = 'image-status warning';
        }
    });
};

window.selectStatus = function(status) {
    selectedStatus = status;

    document.querySelectorAll('.status-card').forEach(card => {
        card.classList.remove('selected');
    });

    const statusCard = safeGetElement(`status_${status}`);
    if (statusCard) statusCard.classList.add('selected');

    const otherInput = safeGetElement('otherStatusInput');
    if (otherInput) {
        if (status === 'other') {
            otherInput.classList.add('active');
        } else {
            otherInput.classList.remove('active');
        }
    }

    // Enable register button
    const registerBtn = safeGetElement('finalRegisterBtn');
    if (registerBtn) {
        registerBtn.disabled = false;
    }
};

// UPDATED registerCowToDatabase function
window.registerCowToDatabase = async function() {
    if (!selectedStatus) {
        showNotification('Please select a cow status/purpose', 'warning');
        return;
    }

    const registerBtn = safeGetElement('finalRegisterBtn');
    if (registerBtn) {
        registerBtn.disabled = true;
        registerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Registering...';
    }

    try {
        // Get values from PHP session
        const breed = PAGE.breed;
        const gender = PAGE.gender;
        const age = PAGE.age;

        const formData = new FormData();
        formData.append('breed', breed);
        formData.append('gender', gender);
        formData.append('age', age);
        formData.append('weight', '');
        formData.append('health_status', 'Healthy');
        formData.append('status', selectedStatus);

        const otherStatusText = safeGetElement('otherStatusText');
        if (otherStatusText) {
            formData.append('other_status', selectedStatus === 'other' ? otherStatusText.value || '' : '');
        }

        const notes = safeGetElement('registrationNotes');
        if (notes) {
            formData.append('notes', notes.value || '');
        }

        // Use the cow ID from session (generated in step 1/2)
        let cowId = document.getElementById('step3_cow_id')?.value || '';
        if (!cowId) {
            // Fallback: generate new ID
            const year = new Date().getFullYear();
            const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
            cowId = `COW-${year}-${random}`;
        }
        formData.append('cow_id', cowId);

        const response = await fetch('ajax/register_cow_complete.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.success) {
            showNotification(result.pending
                ? `${result.cow_id} is saved. It stays pending until a Market Official approves it.`
                : `${result.cow_id} is now in your registry.`, 'success');

            // Clear session data
            await fetch('dashboard.php?section=registry&step=3', {
                method: 'POST',
                body: new URLSearchParams({ clear_session: '1' })
            });

            // Also clear sessionStorage
            sessionStorage.removeItem('step1_descriptions');

            // Back to Home, where the cow shows as pending
            setTimeout(() => {
                window.location.href = 'dashboard.php?section=overview';
            }, 2000);
        } else {
            throw new Error(result.error || 'Registration failed');
        }

    } catch (error) {
        console.error('Registration failed:', error);
        showNotification('Registration failed: ' + error.message, 'error');

        if (registerBtn) {
            registerBtn.disabled = false;
            registerBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Try again';
        }
    }
};
