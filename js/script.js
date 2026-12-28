// ============================================
// InCOWgnito JavaScript - COMPLETE FIXED VERSION
// ============================================

document.addEventListener('DOMContentLoaded', function() {
    console.log('InCOWgnito System Initialized');
    
    // Mobile menu toggle
    const hamburger = document.querySelector('.hamburger');
    if (hamburger) {
        hamburger.addEventListener('click', function() {
            const navMenu = document.querySelector('.nav-menu');
            this.classList.toggle('active');
            navMenu.classList.toggle('active');
        });
        
        // Close menu when clicking on a link
        document.querySelectorAll('.nav-menu a').forEach(n => {
            n.addEventListener('click', () => {
                hamburger.classList.remove('active');
                navMenu.classList.remove('active');
            });
        });
    }
    
    // Handle anchor links when page loads
    handleAnchorLinksOnLoad();
    
    // Handle navigation clicks
    setupNavigation();
    
    // Form validation
    setupFormValidation();
    
    // Toggle password visibility
    setupPasswordToggle();
    
    // Contact form submission
    setupContactForm();
});

// ============================================
// HELPER FUNCTIONS
// ============================================

function handleAnchorLinksOnLoad() {
    // Check if URL has an anchor/hash
    if (window.location.hash) {
        const hash = window.location.hash.substring(1);
        const targetElement = document.getElementById(hash);
        
        if (targetElement) {
            // Wait a bit for page to load, then scroll to section
            setTimeout(() => {
                window.scrollTo({
                    top: targetElement.offsetTop - 80,
                    behavior: 'smooth'
                });
            }, 100);
        }
    }
}

function setupNavigation() {
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            
            // If it's an anchor link on the same page
            if (href.includes('#')) {
                e.preventDefault();
                
                const parts = href.split('#');
                const page = parts[0];
                const anchor = parts[1];
                
                if (page === '' || page === 'index.php') {
                    // On index.php or same page
                    if (anchor) {
                        const targetElement = document.getElementById(anchor);
                        if (targetElement) {
                            window.scrollTo({
                                top: targetElement.offsetTop - 80,
                                behavior: 'smooth'
                            });
                            
                            // Update URL without reloading
                            history.pushState(null, null, '#' + anchor);
                            
                            // Highlight active link
                            navLinks.forEach(l => l.classList.remove('active'));
                            this.classList.add('active');
                        }
                    }
                } else {
                    // Different page with anchor, navigate to it
                    window.location.href = href;
                }
            }
        });
    });
    
    // Highlight active section based on scroll (only on index.php)
    if (window.location.pathname.includes('index.php') || 
        window.location.pathname.endsWith('/') || 
        window.location.pathname.endsWith('/Thesis/')) {
        
        window.addEventListener('scroll', function() {
            let current = '';
            const sections = document.querySelectorAll('section[id]');
            const scrollPosition = window.scrollY + 100;
            
            sections.forEach(section => {
                const sectionTop = section.offsetTop;
                const sectionHeight = section.clientHeight;
                
                if (scrollPosition >= sectionTop && 
                    scrollPosition < sectionTop + sectionHeight) {
                    current = section.getAttribute('id');
                }
            });
            
            navLinks.forEach(link => {
                link.classList.remove('active');
                const href = link.getAttribute('href');
                if (href === 'index.php#' + current || href === '#' + current) {
                    link.classList.add('active');
                }
            });
        });
    }
}

function setupFormValidation() {
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.style.borderColor = '#f44336';
                    
                    // Add error message
                    if (!field.nextElementSibling || !field.nextElementSibling.classList.contains('error-message')) {
                        const errorMsg = document.createElement('div');
                        errorMsg.className = 'error-message';
                        errorMsg.style.color = '#f44336';
                        errorMsg.style.fontSize = '0.9rem';
                        errorMsg.style.marginTop = '5px';
                        errorMsg.textContent = 'This field is required';
                        field.parentNode.appendChild(errorMsg);
                    }
                } else {
                    field.style.borderColor = '#800000';
                    
                    // Remove error message
                    const errorMsg = field.parentNode.querySelector('.error-message');
                    if (errorMsg) {
                        errorMsg.remove();
                    }
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Please fill in all required fields correctly.');
            }
        });
    });
}

function setupPasswordToggle() {
    const togglePasswordBtns = document.querySelectorAll('.toggle-password');
    togglePasswordBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const passwordField = this.previousElementSibling;
            const icon = this.querySelector('i');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    });
}

function setupContactForm() {
    const contactForm = document.getElementById('contactForm');
    if (contactForm) {
        contactForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Get form values
            const name = document.getElementById('contact_name').value;
            const email = document.getElementById('contact_email').value;
            const subject = document.getElementById('contact_subject').value;
            const message = document.getElementById('contact_message').value;
            
            // Simple validation
            if (!name || !email || !subject || !message) {
                alert('Please fill in all fields.');
                return;
            }
            
            // Show success message
            alert('Thank you for your message! We will get back to you soon.');
            
            // Reset form
            contactForm.reset();
        });
    }
}

// ============================================
// GLOBAL FUNCTIONS FOR OTHER PAGES
// ============================================

// Tab switching for registry (if exists)
window.openTab = function(evt, tabName) {
    const tabContents = document.querySelectorAll('.tab-content');
    const tabButtons = document.querySelectorAll('.tab-btn');
    
    // Hide all tab contents
    tabContents.forEach(content => {
        content.classList.remove('active');
    });
    
    // Remove active class from all buttons
    tabButtons.forEach(button => {
        button.classList.remove('active');
    });
    
    // Show current tab and add active class to button
    document.getElementById(tabName).classList.add('active');
    evt.currentTarget.classList.add('active');
};

// Camera functionality stubs
window.startCamera = function() {
    alert('Camera functionality will be integrated with Python AI backend.');
};

window.analyzeImages = function() {
    alert('AI analysis will be processed by Python backend.');
};

window.extractText = function() {
    alert('OCR extraction will be handled by Python backend.');
};

// Clear form function
window.clearForm = function() {
    if (confirm('Are you sure you want to clear all data?')) {
        const forms = document.querySelectorAll('form');
        forms.forEach(form => {
            form.reset();
        });
        
        // Clear image previews if exists
        const imagePreviews = document.querySelectorAll('.image-preview');
        imagePreviews.forEach(preview => {
            preview.innerHTML = '<i class="fas fa-plus"></i><span>No image</span>';
        });
        
        // Clear results if exists
        const results = document.querySelectorAll('.ai-results, .ocr-results');
        results.forEach(result => {
            result.innerHTML = '<p>Upload data to see results</p>';
        });
    }
};

// Start camera for documents
window.startDocumentCamera = function() {
    alert('Document camera will be integrated with Python OCR backend.');
};

// Handle image upload
window.handleImageUpload = function(event) {
    alert('Image upload will be processed by Python AI backend.');
};

// Handle document upload
window.handleDocumentUpload = function(event) {
    alert('Document upload will be processed by Python OCR backend.');
};