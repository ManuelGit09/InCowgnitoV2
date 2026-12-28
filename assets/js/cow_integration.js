/**
 * Cow AI Integration Module
 * Handles communication with Flask Cow AI API
 */

const CowAI = {
    API_URL: 'http://localhost:5000/api/cow',
    modelsLoaded: false,
    
    /**
     * Check if AI models are loaded
     */
    async checkStatus() {
        try {
            const response = await fetch(`${this.API_URL}/status`);
            const data = await response.json();
            this.modelsLoaded = data.models_loaded;
            return data;
        } catch (error) {
            console.error('Failed to check Cow AI status:', error);
            return { status: 'error', models_loaded: false };
        }
    },
    
    /**
     * Load AI models
     */
    async loadModels() {
        try {
            const response = await fetch(`${this.API_URL}/load_models`, {
                method: 'POST'
            });
            return await response.json();
        } catch (error) {
            console.error('Failed to load models:', error);
            throw error;
        }
    },
    
    /**
     * Analyze single cow image
     */
    async analyzeCow(imageBase64, view) {
        if (!this.modelsLoaded) {
            const status = await this.checkStatus();
            if (!status.models_loaded) {
                throw new Error('AI models not loaded yet. Please wait.');
            }
        }
        
        try {
            const response = await fetch(`${this.API_URL}/analyze`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    image: imageBase64,
                    view: view
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('Analysis failed:', error);
            throw error;
        }
    },
    
    /**
     * Analyze multiple cow views
     */
    async analyzeMultiple(images) {
        if (!this.modelsLoaded) {
            const status = await this.checkStatus();
            if (!status.models_loaded) {
                throw new Error('AI models not loaded yet. Please wait.');
            }
        }
        
        try {
            const response = await fetch(`${this.API_URL}/analyze_multiple`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    images: images
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('Multiple analysis failed:', error);
            throw error;
        }
    },
    
    /**
     * Generate cow profile PDF
     */
    async generatePDF(outputPath = '') {
        try {
            const response = await fetch(`${this.API_URL}/generate_pdf`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    output_path: outputPath
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('PDF generation failed:', error);
            throw error;
        }
    }
};

/**
 * Document Scanner Integration Module
 * Handles communication with Flask Scanner API
 */

const DocumentScanner = {
    API_URL: 'http://localhost:5001/api/scan',
    initialized: false,
    
    /**
     * Initialize scanner with API key
     */
    async init(apiKey) {
        try {
            const response = await fetch(`${this.API_URL}/init`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    api_key: apiKey
                })
            });
            
            const data = await response.json();
            this.initialized = data.success;
            return data;
        } catch (error) {
            console.error('Scanner initialization failed:', error);
            throw error;
        }
    },
    
    /**
     * Check scanner status
     */
    async checkStatus() {
        try {
            const response = await fetch(`${this.API_URL}/status`);
            return await response.json();
        } catch (error) {
            console.error('Failed to check scanner status:', error);
            return { status: 'error' };
        }
    },
    
    /**
     * Capture image from camera
     */
    async captureImage() {
        try {
            const response = await fetch(`${this.API_URL}/capture`, {
                method: 'POST'
            });
            return await response.json();
        } catch (error) {
            console.error('Failed to capture image:', error);
            throw error;
        }
    },
    
    /**
     * Upload image file
     */
    async uploadImage(imageBase64, filename) {
        try {
            const response = await fetch(`${this.API_URL}/upload`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    image: imageBase64,
                    filename: filename
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('Failed to upload image:', error);
            throw error;
        }
    },
    
    /**
     * Retake/reset picture
     */
    async retakePicture() {
        try {
            const response = await fetch(`${this.API_URL}/retake`, {
                method: 'POST'
            });
            return await response.json();
        } catch (error) {
            console.error('Failed to retake picture:', error);
            throw error;
        }
    },
    
    /**
     * Select document type
     */
    async selectDocumentType(docType) {
        try {
            const response = await fetch(`${this.API_URL}/select_type`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    doc_type: docType
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('Failed to select document type:', error);
            throw error;
        }
    },
    
    /**
     * Scan document and extract data
     */
    async scanDocument() {
        try {
            const response = await fetch(`${this.API_URL}/scan`, {
                method: 'POST'
            });
            return await response.json();
        } catch (error) {
            console.error('Failed to scan document:', error);
            throw error;
        }
    },
    
    /**
     * Generate certificate PDF
     */
    async generatePDF() {
        try {
            const response = await fetch(`${this.API_URL}/generate_pdf`, {
                method: 'POST'
            });
            return await response.json();
        } catch (error) {
            console.error('Failed to generate PDF:', error);
            throw error;
        }
    },
    
    /**
     * Update extracted data (after editing)
     */
    async updateExtractedData(data) {
        try {
            const response = await fetch(`${this.API_URL}/edit_data`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    data: data
                })
            });
            
            return await response.json();
        } catch (error) {
            console.error('Failed to update data:', error);
            throw error;
        }
    },
    
    /**
     * Get current extracted data
     */
    async getExtractedData() {
        try {
            const response = await fetch(`${this.API_URL}/get_data`);
            return await response.json();
        } catch (error) {
            console.error('Failed to get data:', error);
            throw error;
        }
    }
};

/**
 * Utility Functions for Image Processing
 */
const ImageUtils = {
    /**
     * Convert file to base64
     */
    fileToBase64(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.readAsDataURL(file);
            reader.onload = () => resolve(reader.result);
            reader.onerror = error => reject(error);
        });
    },
    
    /**
     * Resize image to max dimensions
     */
    resizeImage(file, maxWidth = 800, maxHeight = 600) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.readAsDataURL(file);
            reader.onload = (e) => {
                const img = new Image();
                img.src = e.target.result;
                img.onload = () => {
                    const canvas = document.createElement('canvas');
                    let width = img.width;
                    let height = img.height;
                    
                    if (width > height) {
                        if (width > maxWidth) {
                            height *= maxWidth / width;
                            width = maxWidth;
                        }
                    } else {
                        if (height > maxHeight) {
                            width *= maxHeight / height;
                            height = maxHeight;
                        }
                    }
                    
                    canvas.width = width;
                    canvas.height = height;
                    
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);
                    
                    resolve(canvas.toDataURL('image/jpeg', 0.9));
                };
                img.onerror = reject;
            };
            reader.onerror = reject;
        });
    },
    
    /**
     * Capture from video element
     */
    captureFromVideo(videoElement) {
        const canvas = document.createElement('canvas');
        canvas.width = videoElement.videoWidth;
        canvas.height = videoElement.videoHeight;
        
        const ctx = canvas.getContext('2d');
        ctx.drawImage(videoElement, 0, 0, canvas.width, canvas.height);
        
        return canvas.toDataURL('image/jpeg', 0.9);
    }
};