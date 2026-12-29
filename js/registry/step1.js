// Registration on the server PC, step 1: cow photos and AI. Needs common.js.
window.selectView = function(view) {
    currentView = view;
    const selectedLabel = safeGetElement('selectedViewLabel');
    if (selectedLabel) selectedLabel.innerHTML = `Selected: ${view.toUpperCase()}`;

    ['front', 'back', 'left', 'right'].forEach(v => {
        const btn = safeGetElement(`${v}ViewBtn`);
        if (btn) {
            btn.style.backgroundColor = v === view ? '#004d00' : '#651c32';
            btn.style.border = v === view ? '3px solid #651c32' : 'none';
        }
    });

    const addBtn = safeGetElement('addPhotoBtn');
    if (addBtn) addBtn.disabled = false;
    if (!cowImages[view]) addPhoto();
};

/**
 * NEW FUNCTION: Save description for a specific view to session
 * This ensures each view's description is saved immediately after analysis
 */
async function saveFullStep1DataForView(view, description) {
    try {
        // Get existing descriptions from sessionStorage first (client-side backup)
        let descriptions = {};
        const storedDesc = sessionStorage.getItem('step1_descriptions');
        if (storedDesc) {
            try {
                descriptions = JSON.parse(storedDesc);
            } catch (e) {
                console.warn('Failed to parse stored descriptions', e);
            }
        }

        // Add the new description
        descriptions[view] = description;

        const detected_view = aiResults[view]?.detected_view || view;

        const formData = new FormData();
        formData.append('save_step1_full', '1');
        formData.append('descriptions', JSON.stringify(descriptions));
        formData.append('detected_view', detected_view);

        const response = await fetch('dashboard.php?section=registry&step=1', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();
        if (result.success) {
            // Store in sessionStorage for redundancy
            sessionStorage.setItem('step1_descriptions', JSON.stringify(descriptions));
        } else {
            console.error('Failed to save description');
        }
    } catch (error) {
        console.error('Failed to save description:', error);
    }
}

window.removePhotos = async function() {
    if (!confirm('Remove all photos of this cow?')) return;
    const done = await fetch('upload_cow_image.php', { method: 'POST', body: new URLSearchParams({ clear: 1 }) }).then((r) => r.json()).catch(() => null);
    if (!done?.success) return showNotification('The photos were not removed. Check the connection.', 'error');
    sessionStorage.removeItem('step1_descriptions');
    location.reload();
};

window.addPhoto = async function() {
    if (!currentView) return showNotification('Please select a view first', 'warning');
    const view = currentView;
    const file = await askPhoto(view === 'left' || view === 'right' ? `${view === 'left' ? 'Left' : 'Right'} side of the cow` : `${view === 'front' ? 'Front' : 'Back'} of the cow`, view, cowImages);
    if (!file) return;
    try {
        const canvas = await smallPhoto(file);
        const body = new FormData();
        body.append('image', await photoFile(canvas, `${view}.jpg`));
        body.append('view', view);
        const saved = await fetch('upload_cow_image.php', { method: 'POST', body }).then((r) => r.json());
        if (!saved.success) throw new Error(saved.error);

        const base64 = canvas.toDataURL('image/jpeg', 0.9);
        const picture = Object.assign(new Image(), { src: base64, alt: `${view} of the cow` });
        picture.style.cssText = 'max-width:100%; max-height:100%; object-fit:contain;';
        safeGetElement('imageDisplay')?.replaceChildren(picture);
        const label = safeGetElement('photoLabel');
        if (label) label.textContent = `${view.toUpperCase()}: ${file.name}`;
        cowImages[view] = base64;
        await analyzeImage(view, base64);
    } catch (error) {
        console.error('Photo not saved:', error);
        showNotification('This photo was not saved. Use a JPG or PNG photo.', 'error');
    }
};

window.analyzeImage = async function(view, base64) {
    const analysisTitle = safeGetElement('analysisTitle');
    const analysisDesc = safeGetElement('analysisDescription');
    const analysisConf = safeGetElement('analysisConfidence');

    if (analysisTitle) analysisTitle.innerHTML = 'Checking the photo...';
    if (analysisDesc) analysisDesc.innerHTML = 'Finding the breed and gender...';

    try {

        const response = await fetch(`${COW_API_URL}/api/cow/analyze`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                image: base64,
                view: view
            })
        });

        const result = await response.json();

        if (result.success) {
            if (result.is_cow) {
                aiResults[view] = result;

                let descText = result.description || 
                    `${view.toUpperCase()}:\nYOLO Analysis: ${result.breed} cow (${result.gender})`;

                if (analysisTitle) {
                    analysisTitle.innerHTML = 'Photo checked';
                    analysisTitle.style.color = '#28a745';
                }

                if (analysisDesc) {
                    analysisDesc.innerHTML = descText;
                }

                const breedLabel = safeGetElement('profileBreedLabel');
                const genderLabel = safeGetElement('profileGenderLabel');
                const confLabel = safeGetElement('profileConfidenceLabel');

                if (breedLabel) breedLabel.innerHTML = `Breed: ${result.breed}`;
                if (genderLabel) genderLabel.innerHTML = `Gender: ${result.gender}`;

                if (result.confidence) {
                    const confPercent = Math.round(result.confidence * 100);
                    if (confLabel) confLabel.innerHTML = `Confidence: ${confPercent}%`;
                    if (analysisConf) analysisConf.innerHTML = `Confidence: ${confPercent}%`;
                }

                const statusEl = safeGetElement(`${view}Status`);
                if (statusEl) {
                    statusEl.innerHTML = `${view.charAt(0).toUpperCase() + view.slice(1)}: ready`;
                    statusEl.style.color = 'green';
                }

                if (result.detected_view) {
                    const label = safeGetElement('modelDetectionLabel');
                    if (label) {
                        if (result.detected_view === view) {
                            label.innerHTML = `Side: ${result.detected_view}, correct`;
                            label.style.color = 'green';
                        } else {
                            label.innerHTML = `Side: looks like the ${result.detected_view}`;
                            label.style.color = 'orange';
                        }
                    }
                }

                const nextBtn = safeGetElement('nextToStep2Btn');
                if (nextBtn) {
                    nextBtn.style.pointerEvents = 'auto';
                    nextBtn.style.opacity = '1';
                }

                // Store cow ID after successful analysis
                await storeCowIdAfterAnalysis();

                // Save basic data (breed, gender, confidence)
                await saveStep1Data(result);

                // ===== CRITICAL: Save full description data immediately for this view =====
                // This ensures each view's description is saved right after analysis
                if (result.description) {
                    await saveFullStep1DataForView(view, result.description);
                }

            } else {
                if (analysisTitle) {
                    analysisTitle.innerHTML = 'This is not a cow';
                    analysisTitle.style.color = '#dc3545';
                }
                if (analysisDesc) {
                    analysisDesc.innerHTML = 
                        `YOLO Detection: This image does not contain a cow.\n\n` +
                        `Classification: ${result.cow_class || 'not_cow'}\n` +
                        `Confidence: ${Math.round((result.confidence || 0) * 100)}%`;
                }
            }
        } else {
            throw new Error(result.error || 'Analysis failed');
        }

    } catch (error) {
        console.error('YOLO Analysis failed:', error);
        if (analysisTitle) {
            analysisTitle.innerHTML = 'The check failed';
            analysisTitle.style.color = '#dc3545';
        }
        if (analysisDesc) {
            analysisDesc.innerHTML = `Error: ${error.message}\n\nMake sure app_cow.py is running on port 5000.`;
        }
    }
};

async function saveStep1Data(result) {
    try {
        const formData = new FormData();
        formData.append('save_step1_data', '1');
        formData.append('breed', result.breed);
        formData.append('gender', result.gender);
        formData.append('confidence', result.confidence || result.breed_confidence || 0);

        await fetch('dashboard.php?section=registry&step=1', {
            method: 'POST',
            body: formData
        });

    } catch (error) {
        console.error('Failed to save step1 data:', error);
    }
}

// UPDATED: Enhanced saveFullStep1Data function to be more robust
async function saveFullStep1Data() {
    const descriptions = {};
    for (let view in aiResults) {
        if (aiResults[view] && aiResults[view].description) {
            descriptions[view] = aiResults[view].description;
        }
    }

    // Also save to sessionStorage for redundancy
    sessionStorage.setItem('step1_descriptions', JSON.stringify(descriptions));

    const detected_view = aiResults[currentView]?.detected_view || '';
    const formData = new FormData();
    formData.append('save_step1_full', '1');
    formData.append('descriptions', JSON.stringify(descriptions));
    formData.append('detected_view', detected_view);

    try {
        const response = await fetch('dashboard.php?section=registry&step=1', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();
        if (result.success) {
        } else {
            console.error('Failed to save full step1 data');
        }
    } catch (error) {
        console.error('Failed to save full step1 data:', error);
    }
}

// UPDATED storeCowIdAfterAnalysis to reuse existing ID
async function storeCowIdAfterAnalysis() {
    // Check if we already have a cow ID (from hidden input)
    let cowId = document.getElementById('step1_cow_id')?.value;
    if (!cowId) {
        const year = new Date().getFullYear();
        const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
        cowId = `COW-${year}-${random}`;
    }
    document.getElementById('step1_cow_id').value = cowId;

    const formData = new FormData();
    formData.append('store_cow_id', '1');
    formData.append('cow_id', cowId);
    await fetch('dashboard.php?section=registry&step=1', {
        method: 'POST',
        body: formData
    });
    return cowId;
}

window.analyzeAllViews = async function() {
    const images = [];
    for (const [view, base64] of Object.entries(cowImages)) {
        if (base64) {
            images.push({ view, image: base64 });
        }
    }

    if (images.length === 0) {
        showNotification('Please upload at least one cow image', 'warning');
        return;
    }

    const analyzeBtn = safeGetElement('analyzeBtn');
    if (analyzeBtn) {
        analyzeBtn.disabled = true;
        analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking...';
    }

    try {
        const response = await fetch(`${COW_API_URL}/api/cow/analyze_multiple`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ images })
        });

        const result = await response.json();

        if (result.success && result.consolidated) {
            const breedLabel = safeGetElement('profileBreedLabel');
            const genderLabel = safeGetElement('profileGenderLabel');
            const confLabel = safeGetElement('profileConfidenceLabel');

            if (breedLabel) breedLabel.innerHTML = `Breed: ${result.consolidated.breed.name}`;
            if (genderLabel) genderLabel.innerHTML = `Gender: ${result.consolidated.gender.gender}`;

            const avgConf = Math.round(
                (result.consolidated.breed.confidence + result.consolidated.gender.confidence) / 2 * 100
            );
            if (confLabel) confLabel.innerHTML = `Confidence: ${avgConf}%`;

            // Store per-view results in aiResults (assuming API provides them)
            if (result.per_view) {
                aiResults = result.per_view;
            }

            const nextBtn = safeGetElement('nextToStep2Btn');
            if (nextBtn) {
                nextBtn.style.pointerEvents = 'auto';
                nextBtn.style.opacity = '1';
            }

            // Store cow ID after successful analysis
            await storeCowIdAfterAnalysis();

            // NEW: Save full data including descriptions
            await saveFullStep1Data();
        }

    } catch (error) {
        console.error('Multi-view analysis failed:', error);
    } finally {
        if (analyzeBtn) {
            analyzeBtn.disabled = false;
            analyzeBtn.innerHTML = '<i class="fas fa-microchip"></i> Analyze with AI';
        }
    }
};

// Clear all function
window.clearAll = function() {
    if (confirm('Are you sure you want to start a new registration? All current data will be cleared.')) {
        fetch('dashboard.php?section=registry&step=1', {
            method: 'POST',
            body: new URLSearchParams({ clear_session: '1' })
        })
        .then(() => {
            // Also clear sessionStorage
            sessionStorage.removeItem('step1_descriptions');
            location.reload();
        });
    }
};
