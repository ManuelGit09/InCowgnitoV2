/**
 * Main Dashboard Integration
 * Connects the PHP dashboard with Python AI services
 */

class DashboardIntegration {
    constructor() {
        this.cowImages = {
            front: null,
            back: null,
            left: null,
            right: null
        };
        
        this.aiResults = {
            analyses: {},
            consolidated: null
        };
        
        this.scanResults = null;
        this.documentType = null;
        
        this.init();
    }
    
    async init() {
        console.log('🚀 Initializing Dashboard Integration...');
        
        // Check if APIs are available
        await this.checkAPIs();
        
        // Initialize event listeners
        this.initEventListeners();
        
        // Initialize camera if available
        this.initCameras();
    }
    
    async checkAPIs() {
        // Check Cow AI API
        try {
            const cowStatus = await CowAI.checkStatus();
            console.log('🐄 Cow AI Status:', cowStatus);
            
            if (!cowStatus.models_loaded) {
                await CowAI.loadModels();
                console.log('⏳ Loading Cow AI models...');
            }
        } catch (error) {
            console.error('❌ Cow AI API not available. Make sure cow_api.py is running on port 5000');
            this.showAPIError('Cow AI');
        }
        
        // Check Document Scanner API
        try {
            const scanStatus = await DocumentScanner.checkStatus();
            console.log('📄 Scanner Status:', scanStatus);
        } catch (error) {
            console.error('❌ Scanner API not available. Make sure scan_api.py is running on port 5001');
            this.showAPIError('Document Scanner');
        }
    }
    
    showAPIError(apiName) {
        const alert = document.createElement('div');
        alert.className = 'alert alert-error';
        alert.innerHTML = `
            <strong>⚠️ ${apiName} API not available!</strong><br>
            Please start the Flask server:
            <code style="display:block; margin-top:10px; padding:10px; background:#f0f0f0;">
            cd C:\\xampp\\htdocs\\Thesis\\api && python ${apiName.toLowerCase()}_api.py
            </code>
        `;
        
        const container = document.querySelector('.dashboard-content');
        if (container) {
            container.prepend(alert);
        }
    }
    
    initEventListeners() {
        // STEP 1: Cow Image Upload Listeners
        document.querySelectorAll('.view-input').forEach(input => {
            input.addEventListener('change', async (e) => {
                const view = e.target.dataset.view;
                const file = e.target.files[0];
                
                if (file) {
                    // Show loading state
                    this.showImageLoading(view);
                    
                    // Convert to base64 and resize
                    const base64 = await ImageUtils.resizeImage(file);
                    
                    // Store image
                    this.cowImages[view] = base64;
                    
                    // Preview image
                    this.previewImage(view, base64);
                    
                    // Automatically analyze with AI
                    await this.analyzeCowView(view, base64);
                }
            });
        });
        
        // Analyze All Button
        const analyzeBtn = document.getElementById('analyzeBtn');
        if (analyzeBtn) {
            analyzeBtn.addEventListener('click', async () => {
                await this.analyzeAllCowViews();
            });
        }
        
        // Next to Step 2
        const nextBtn = document.getElementById('nextToStep2');
        if (nextBtn) {
            nextBtn.addEventListener('click', async () => {
                if (this.aiResults.consolidated) {
                    // Pass AI results to Step 2
                    this.passAIResultsToOCR();
                    
                    // Switch to step 2
                    document.getElementById('step1').classList.remove('active');
                    document.getElementById('step2').classList.add('active');
                    
                    // Update step indicators
                    document.querySelectorAll('.step')[0].classList.remove('active');
                    document.querySelectorAll('.step')[1].classList.add('active');
                } else {
                    alert('Please analyze cow images first');
                }
            });
        }
        
        // Back to Step 1
        const backBtn = document.getElementById('backToStep1');
        if (backBtn) {
            backBtn.addEventListener('click', () => {
                document.getElementById('step2').classList.remove('active');
                document.getElementById('step1').classList.add('active');
                
                document.querySelectorAll('.step')[1].classList.remove('active');
                document.querySelectorAll('.step')[0].classList.add('active');
            });
        }
        
        // Document Type Selection
        const docTypeBtns = document.querySelectorAll('.option-btn[data-option="doc-camera"], .option-btn[data-option="doc-upload"]');
        docTypeBtns.forEach(btn => {
            btn.addEventListener('click', async () => {
                const option = btn.dataset.option;
                let docType = 'A'; // Default
                
                if (option === 'doc-camera') {
                    docType = 'A'; // Ownership
                } else {
                    docType = 'B'; // Transfer
                }
                
                this.documentType = docType;
                
                try {
                    await DocumentScanner.selectDocumentType(docType);
                } catch (error) {
                    console.error('Failed to select document type:', error);
                }
            });
        });
        
        // Capture Document Button
        const captureDocBtn = document.querySelector('#doc-camera-view .btn-primary');
        if (captureDocBtn) {
            captureDocBtn.addEventListener('click', async () => {
                await this.captureDocument();
            });
        }
        
        // Upload Document Button
        const uploadDocInput = document.querySelector('#doc-upload-view input[type="file"]');
        if (uploadDocInput) {
            uploadDocInput.addEventListener('change', async (e) => {
                const file = e.target.files[0];
                if (file) {
                    await this.uploadDocument(file);
                }
            });
        }
        
        // Extract OCR Button
        const extractBtn = document.getElementById('extractOCR');
        if (extractBtn) {
            extractBtn.addEventListener('click', async () => {
                await this.extractOCR();
            });
        }
        
        // Form Submission
        const registryForm = document.getElementById('cowRegistryForm');
        if (registryForm) {
            registryForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                await this.submitRegistration();
            });
        }
    }
    
    initCameras() {
        // Initialize Cow Camera
        this.initCowCamera();
        
        // Initialize Document Camera
        this.initDocumentCamera();
    }
    
    async initCowCamera() {
        const cameraPlaceholder = document.querySelector('#camera-view .camera-placeholder');
        const startBtn = document.querySelector('#camera-view .btn-secondary');
        const captureBtn = document.querySelector('#camera-view .btn-primary');
        
        if (!cameraPlaceholder || !startBtn || !captureBtn) return;
        
        let stream = null;
        let videoElement = null;
        
        startBtn.addEventListener('click', async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ 
                    video: { width: 640, height: 480 } 
                });
                
                // Create video element
                videoElement = document.createElement('video');
                videoElement.srcObject = stream;
                videoElement.autoplay = true;
                videoElement.playsInline = true;
                videoElement.style.width = '100%';
                videoElement.style.height = '100%';
                videoElement.style.objectFit = 'cover';
                
                // Replace placeholder
                cameraPlaceholder.innerHTML = '';
                cameraPlaceholder.appendChild(videoElement);
                
                startBtn.disabled = true;
                startBtn.innerHTML = '<i class="fas fa-video"></i> Camera Started';
                
            } catch (error) {
                console.error('Failed to start camera:', error);
                alert('Could not access camera. Please check permissions.');
            }
        });
        
        captureBtn.addEventListener('click', async () => {
            if (!videoElement) {
                alert('Please start the camera first');
                return;
            }
            
            // Capture frame
            const canvas = document.createElement('canvas');
            canvas.width = videoElement.videoWidth;
            canvas.height = videoElement.videoHeight;
            
            const ctx = canvas.getContext('2d');
            ctx.drawImage(videoElement, 0, 0, canvas.width, canvas.height);
            
            // Convert to base64
            const base64 = canvas.toDataURL('image/jpeg', 0.9);
            
            // Find which view slot is selected
            const activeView = document.querySelector('.image-slot.selected');
            if (activeView) {
                const view = activeView.dataset.view;
                
                // Update image slot
                this.cowImages[view] = base64;
                this.previewImage(view, base64);
                
                // Analyze
                await this.analyzeCowView(view, base64);
            } else {
                alert('Please select a view slot first (Front, Back, Left, or Right)');
            }
        });
    }
    
    async initDocumentCamera() {
        const cameraPlaceholder = document.querySelector('#doc-camera-view .camera-placeholder');
        const startBtn = document.querySelector('#doc-camera-view .btn-secondary');
        const captureBtn = document.querySelector('#doc-camera-view .btn-primary');
        
        if (!cameraPlaceholder || !startBtn || !captureBtn) return;
        
        let stream = null;
        let videoElement = null;
        
        startBtn.addEventListener('click', async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ 
                    video: { width: 1280, height: 720 } 
                });
                
                videoElement = document.createElement('video');
                videoElement.srcObject = stream;
                videoElement.autoplay = true;
                videoElement.playsInline = true;
                videoElement.style.width = '100%';
                videoElement.style.height = '100%';
                videoElement.style.objectFit = 'cover';
                
                cameraPlaceholder.innerHTML = '';
                cameraPlaceholder.appendChild(videoElement);
                
                startBtn.disabled = true;
                startBtn.innerHTML = '<i class="fas fa-video"></i> Camera Ready';
                
            } catch (error) {
                console.error('Failed to start document camera:', error);
                alert('Could not access camera. Please check permissions.');
            }
        });
        
        captureBtn.addEventListener('click', async () => {
            if (!videoElement) {
                alert('Please start the camera first');
                return;
            }
            
            // Capture frame
            const canvas = document.createElement('canvas');
            canvas.width = videoElement.videoWidth;
            canvas.height = videoElement.videoHeight;
            
            const ctx = canvas.getContext('2d');
            ctx.drawImage(videoElement, 0, 0, canvas.width, canvas.height);
            
            const base64 = canvas.toDataURL('image/jpeg', 0.9);
            
            // Upload to scanner
            try {
                const result = await DocumentScanner.uploadImage(base64, 'document_capture.jpg');
                if (result.success) {
                    alert('Document captured successfully!');
                }
            } catch (error) {
                console.error('Failed to upload document:', error);
            }
        });
    }
    
    showImageLoading(view) {
        const slot = document.querySelector(`.image-slot[data-view="${view}"]`);
        if (slot) {
            const placeholder = slot.querySelector('.image-placeholder');
            placeholder.innerHTML = `
                <i class="fas fa-spinner fa-spin"></i>
                <span>Analyzing...</span>
            `;
        }
    }
    
    previewImage(view, base64) {
        const slot = document.querySelector(`.image-slot[data-view="${view}"]`);
        if (slot) {
            const placeholder = slot.querySelector('.image-placeholder');
            placeholder.innerHTML = `<img src="${base64}" alt="${view} view" style="width:100%;height:100%;object-fit:cover;">`;
            
            // Mark as selected
            document.querySelectorAll('.image-slot').forEach(s => s.classList.remove('selected'));
            slot.classList.add('selected');
        }
    }
    
    async analyzeCowView(view, base64) {
        try {
            const result = await CowAI.analyzeCow(base64, view);
            
            if (result.success) {
                // Store result
                this.aiResults.analyses[view] = result;
                
                // Update analysis display
                this.updateCowAnalysisDisplay(view, result);
                
                console.log(`✅ ${view} view analyzed:`, result.breed, result.gender);
            }
        } catch (error) {
            console.error(`Failed to analyze ${view} view:`, error);
            
            // Show error in analysis display
            const analysisItem = document.querySelector(`.analysis-item[data-view="${view}"] .analysis-text`);
            if (analysisItem) {
                analysisItem.innerHTML = `<p style="color:red;">❌ Analysis failed: ${error.message}</p>`;
            }
        }
    }
    
    async analyzeAllCowViews() {
        // Check which views have images
        const images = [];
        
        for (const [view, base64] of Object.entries(this.cowImages)) {
            if (base64) {
                images.push({
                    view: view,
                    image: base64
                });
            }
        }
        
        if (images.length === 0) {
            alert('Please upload cow images first');
            return;
        }
        
        // Show loading state
        const analyzeBtn = document.getElementById('analyzeBtn');
        analyzeBtn.disabled = true;
        analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Analyzing All Views...';
        
        try {
            const result = await CowAI.analyzeMultiple(images);
            
            if (result.success) {
                // Store consolidated results
                this.aiResults.consolidated = result.consolidated;
                
                // Update all analysis displays
                for (const [view, description] of Object.entries(result.descriptions)) {
                    if (result.analyses[view]) {
                        this.updateCowAnalysisDisplay(view, result.analyses[view]);
                    }
                }
                
                // Show consolidated results
                this.showConsolidatedResults(result.consolidated);
                
                console.log('✅ All views analyzed successfully!');
                console.log('Breed:', result.consolidated.breed.name);
                console.log('Gender:', result.consolidated.gender.gender);
                console.log('Confidence:', result.consolidated.breed.confidence);
                
                alert(`✅ Analysis Complete!\n\nBreed: ${result.consolidated.breed.name}\nGender: ${result.consolidated.gender.gender}\nConfidence: ${Math.round(result.consolidated.breed.confidence * 100)}%`);
            }
        } catch (error) {
            console.error('Failed to analyze all views:', error);
            alert('Analysis failed: ' + error.message);
        } finally {
            analyzeBtn.disabled = false;
            analyzeBtn.innerHTML = '<i class="fas fa-robot"></i> Analyze with AI';
        }
    }
    
    updateCowAnalysisDisplay(view, result) {
        const analysisItem = document.querySelector(`.analysis-item[data-view="${view}"]`);
        if (analysisItem) {
            const analysisText = analysisItem.querySelector('.analysis-text');
            
            let confidenceColor = '#28a745'; // green
            if (result.confidence < 0.5) confidenceColor = '#dc3545'; // red
            else if (result.confidence < 0.7) confidenceColor = '#ffc107'; // yellow
            
            analysisText.innerHTML = `
                <p><strong>Breed:</strong> ${result.breed}</p>
                <p><strong>Gender:</strong> ${result.gender}</p>
                <p><strong>Confidence:</strong> <span style="color: ${confidenceColor}; font-weight: bold;">${Math.round(result.confidence * 100)}%</span></p>
                <p style="margin-top: 10px; font-style: italic; color: #666;">${result.description.split('\n')[1] || result.description}</p>
            `;
        }
    }
    
    showConsolidatedResults(consolidated) {
        // Create or update consolidated results section
        let consolidatedDiv = document.querySelector('.consolidated-results');
        
        if (!consolidatedDiv) {
            consolidatedDiv = document.createElement('div');
            consolidatedDiv.className = 'consolidated-results';
            consolidatedDiv.style.cssText = `
                background: #800000;
                color: white;
                padding: 20px;
                border-radius: 10px;
                margin-top: 20px;
            `;
            
            const aiAnalysisDiv = document.querySelector('.ai-analysis');
            if (aiAnalysisDiv) {
                aiAnalysisDiv.appendChild(consolidatedDiv);
            }
        }
        
        const breedConfidence = Math.round(consolidated.breed.confidence * 100);
        const genderConfidence = Math.round(consolidated.gender.confidence * 100);
        const avgConfidence = Math.round((breedConfidence + genderConfidence) / 2);
        
        consolidatedDiv.innerHTML = `
            <h4 style="color: white; margin-bottom: 15px; font-size: 1.2rem;">
                <i class="fas fa-check-circle"></i> Consolidated Analysis Results
            </h4>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <div>
                    <strong style="opacity: 0.9;">🐄 Breed:</strong>
                    <span style="font-size: 1.2rem; display: block; margin-top: 5px;">${consolidated.breed.name}</span>
                </div>
                <div>
                    <strong style="opacity: 0.9;">⚥ Gender:</strong>
                    <span style="font-size: 1.2rem; display: block; margin-top: 5px;">${consolidated.gender.gender}</span>
                </div>
                <div>
                    <strong style="opacity: 0.9;">📊 Confidence:</strong>
                    <span style="font-size: 1.2rem; display: block; margin-top: 5px;">${avgConfidence}%</span>
                </div>
                <div>
                    <strong style="opacity: 0.9;">👁️ Views Analyzed:</strong>
                    <span style="font-size: 1.2rem; display: block; margin-top: 5px;">${consolidated.view_count}</span>
                </div>
            </div>
        `;
        
        // Auto-fill the breed and gender in the OCR step
        const breedField = document.querySelector('input[name="cow_id"]');
        if (breedField) {
            breedField.value = `PH-${consolidated.breed.name.toUpperCase().substring(0, 3)}-${Date.now().toString().slice(-4)}`;
        }
        
        const colorField = document.querySelector('input[name="color_marking"]');
        if (colorField && consolidated.matched_features && consolidated.matched_features.color) {
            colorField.value = consolidated.matched_features.color.expected || '';
        }
    }
    
    passAIResultsToOCR() {
        // Auto-fill OCR fields with AI results
        if (this.aiResults.consolidated) {
            const consolidated = this.aiResults.consolidated;
            
            // Auto-fill breed/cow type
            const breedField = document.querySelector('input[name="cow_id"]');
            if (breedField) {
                breedField.value = `PH-${consolidated.breed.name.toUpperCase().substring(0, 3)}-${Date.now().toString().slice(-4)}`;
            }
            
            // Auto-fill color/markings
            const colorField = document.querySelector('input[name="color_marking"]');
            if (colorField && consolidated.matched_features && consolidated.matched_features.color) {
                colorField.value = consolidated.matched_features.color.expected || '';
            }
            
            // Auto-fill sex/gender
            const sexField = document.querySelector('input[name="dam"]'); // Using dam as placeholder
            if (sexField) {
                sexField.placeholder = `Gender: ${consolidated.gender.gender}`;
            }
            
            // Auto-fill health status with breed info
            const healthField = document.querySelector('textarea[name="health_status"]');
            if (healthField) {
                healthField.value = `${consolidated.breed.name} breed, identified via AI physique analysis.`;
            }
        }
    }
    
    async captureDocument() {
        try {
            const result = await DocumentScanner.captureImage();
            
            if (result.success) {
                alert('✅ Document captured successfully!');
            }
        } catch (error) {
            console.error('Failed to capture document:', error);
            alert('Failed to capture document: ' + error.message);
        }
    }
    
    async uploadDocument(file) {
        try {
            const base64 = await ImageUtils.fileToBase64(file);
            const result = await DocumentScanner.uploadImage(base64, file.name);
            
            if (result.success) {
                alert('✅ Document uploaded successfully!');
            }
        } catch (error) {
            console.error('Failed to upload document:', error);
            alert('Failed to upload document: ' + error.message);
        }
    }
    
    async extractOCR() {
        if (!this.documentType) {
            alert('Please select document type first (A for Ownership, B for Transfer)');
            return;
        }
        
        const extractBtn = document.getElementById('extractOCR');
        extractBtn.disabled = true;
        extractBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Extracting...';
        
        try {
            const result = await DocumentScanner.scanDocument();
            
            if (result.status === 'SUCCESS') {
                this.scanResults = result;
                
                // Auto-fill form fields
                this.autoFillOCRFields(result.extracted_data);
                
                alert('✅ Document extracted successfully!');
            } else if (result.error) {
                alert('❌ Extraction failed: ' + (result.message || result.error));
            }
        } catch (error) {
            console.error('Failed to extract OCR:', error);
            alert('Failed to extract document: ' + error.message);
        } finally {
            extractBtn.disabled = false;
            extractBtn.innerHTML = '<i class="fas fa-search"></i> Extract Text with OCR';
        }
    }
    
    autoFillOCRFields(data) {
        if (!data) return;
        
        // Auto-fill based on document type
        if (this.documentType === 'A') {
            // Type A: Ownership Certificate
            document.querySelector('input[name="cow_id"]').value = data.cow_id || `BTG-${data.top_right_btg_number || '0000'}`;
            document.querySelector('input[name="registration_number"]').value = data.registration_number || `REG-${data.top_right_btg_number || '0000'}`;
            document.querySelector('input[name="color_marking"]').value = data.animal_type || '';
            document.querySelector('textarea[name="ownership_details"]').value = `Owner: ${data.owner_name || ''}\nAddress: ${data.owner_address || ''}`;
            
        } else if (this.documentType === 'B') {
            // Type B: Transfer Certificate
            document.querySelector('input[name="cow_id"]').value = `BTG-${data.top_right_btg_number || '0000'}`;
            document.querySelector('input[name="registration_number"]').value = data.original_certificate_no || '';
            document.querySelector('textarea[name="ownership_details"]').value = `Seller: ${data.seller_name || ''}\nBuyer: ${data.buyer_name || ''}\nPrice: ₱${data.purchase_price || ''}\nDate: ${data.transfer_date || ''}`;
        }
        
        // Common fields
        if (data.animal_sex) {
            const gender = data.animal_sex.toLowerCase().includes('male') ? 'Male' : 'Female';
            // Could set a hidden field or display
        }
        
        if (data.animal_age) {
            // Could set age field if exists
        }
    }
    
    async submitRegistration() {
        // Collect all form data
        const form = document.getElementById('cowRegistryForm');
        const formData = new FormData(form);
        
        // Add AI results
        const registrationData = {
            user_id: window.userId,
            ai_analysis: this.aiResults.consolidated,
            cow_images: this.cowImages,
            document_scan: this.scanResults,
            form_fields: Object.fromEntries(formData)
        };
        
        console.log('Submitting registration:', registrationData);
        
        // Submit via AJAX
        try {
            const response = await fetch('process_registration.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(registrationData)
            });
            
            const result = await response.json();
            
            if (result.success) {
                alert('✅ Cow registered successfully!');
                window.location.href = 'dashboard.php?section=my_cows';
            } else {
                alert('❌ Registration failed: ' + result.message);
            }
        } catch (error) {
            console.error('Failed to submit registration:', error);
            alert('Failed to submit registration: ' + error.message);
        }
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    window.dashboardIntegration = new DashboardIntegration();
});