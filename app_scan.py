"""
app_scan.py - Document Scanner API for PHP Dashboard
Uses scan_engine.py - SHARED LOGIC with desktop app
FIXED: Added proper capture endpoint, error handling, and CORS
"""

from flask import Flask, request, jsonify
from flask_cors import CORS
import base64
import cv2
import numpy as np
from PIL import Image
from datetime import datetime
import os
import sys
import traceback

# Add current directory to path
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

# Import the shared engine (same one used by scan.py!)
try:
    from scan_engine import DocumentScannerEngine, REPORTLAB_AVAILABLE
    print("✅ Scan engine imported successfully")
except ImportError as e:
    print(f"❌ Failed to import scan_engine: {e}")
    print("   Make sure scan_engine.py is in the same directory")
    sys.exit(1)

app = Flask(__name__)
# Allow all origins for development
CORS(app, origins=['http://localhost', 'http://127.0.0.1', 'http://localhost/Thesis', '*'])

print("\n" + "="*70)
print("📄 INCOWGNITO SCANNER API - FOR PHP DASHBOARD")
print("="*70)

# ===== CONFIGURATION =====
from dotenv import load_dotenv
load_dotenv()  # reads GEMINI_API_KEY from .env
API_KEY = os.getenv("GEMINI_API_KEY", "")
if not API_KEY:
    print("WARNING: GEMINI_API_KEY is not set. Copy .env.example to .env and add your key.")
scanner = None
scanner_initialized = False

# ===== INITIALIZE SCANNER =====
try:
    print("🔄 Initializing Document Scanner Engine...")
    scanner = DocumentScannerEngine(API_KEY)
    scanner_initialized = True
    print(f"✅ Scanner initialized successfully!")
    print(f"   ✓ Gemini OCR ready")
    print(f"   ✓ PDF generation: {'✅ Available' if REPORTLAB_AVAILABLE else '❌ Not installed'}")
except Exception as e:
    print(f"❌ Scanner initialization failed: {e}")
    traceback.print_exc()
    scanner = None
    scanner_initialized = False

# Create necessary folders
for folder in ['temp', 'taken_pictures', 'scan_results', 'uploads', 'generated_pdfs']:
    try:
        os.makedirs(folder, exist_ok=True)
        print(f"✅ Created folder: {folder}")
    except:
        pass

print("="*70 + "\n")

# ============= STATUS ENDPOINT =============
@app.route('/api/scan/status', methods=['GET', 'OPTIONS'])
def status():
    """Check if scanner API is ready"""
    if request.method == 'OPTIONS':
        return '', 200
        
    return jsonify({
        'status': 'online' if scanner_initialized else 'offline',
        'scanner_ready': scanner_initialized,
        'pdf_available': REPORTLAB_AVAILABLE,
        'timestamp': datetime.now().isoformat()
    })

# ============= HEALTH CHECK =============
@app.route('/api/scan/health', methods=['GET', 'OPTIONS'])
def health():
    if request.method == 'OPTIONS':
        return '', 200
        
    return jsonify({
        'status': 'healthy',
        'service': 'scan-api',
        'scanner_ready': scanner_initialized,
        'timestamp': datetime.now().isoformat()
    })

# ============= INIT ENDPOINT =============
@app.route('/api/scan/init', methods=['POST', 'OPTIONS'])
def init_scanner():
    """Initialize/reinitialize scanner with API key"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    try:
        data = request.json or {}
        api_key = data.get('api_key', API_KEY)
        
        print("🔄 Reinitializing scanner...")
        scanner = DocumentScannerEngine(api_key)
        scanner_initialized = True
        
        return jsonify({
            'success': True,
            'scanner_ready': True,
            'pdf_available': REPORTLAB_AVAILABLE
        })
    except Exception as e:
        print(f"❌ Scanner init error: {e}")
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= UPLOAD ENDPOINT (MAIN METHOD) =============
@app.route('/api/scan/upload', methods=['POST', 'OPTIONS'])
def upload_image():
    """
    Upload and process document image
    This is the MAIN endpoint that dashboard.php calls
    """
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({
            'success': False, 
            'error': 'Scanner not initialized',
            'message': 'Please initialize scanner first'
        }), 503
    
    try:
        data = request.json
        if not data or 'image' not in data:
            return jsonify({
                'success': False, 
                'error': 'No image data',
                'message': 'Please provide an image'
            }), 400
        
        # Get image data
        image_data = data['image']
        filename = data.get('filename', f'upload_{datetime.now().strftime("%Y%m%d_%H%M%S")}.jpg')
        doc_type = data.get('doc_type', None)
        
        # Remove base64 header if present
        if ',' in image_data:
            image_data = image_data.split(',')[1]
        
        # Decode image
        try:
            image_bytes = base64.b64decode(image_data)
            nparr = np.frombuffer(image_bytes, np.uint8)
            img = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
            
            if img is None:
                return jsonify({
                    'success': False, 
                    'error': 'Invalid image',
                    'message': 'Could not decode image'
                }), 400
        except Exception as e:
            return jsonify({
                'success': False, 
                'error': 'Image decoding failed',
                'message': str(e)
            }), 400
        
        # Save image to temp folder
        temp_path = os.path.join('uploads', filename)
        cv2.imwrite(temp_path, img)
        print(f"📸 Image saved: {temp_path}")
        
        # Set image in scanner
        scanner.set_image(img, temp_path)
        
        # Set document type if provided
        if doc_type:
            scanner.select_document_type(doc_type)
            print(f"📄 Document type set to: {doc_type}")
        
        return jsonify({
            'success': True,
            'path': temp_path,
            'is_captured': True,
            'filename': filename,
            'message': 'Image uploaded successfully'
        })
        
    except Exception as e:
        print(f"❌ Upload error: {e}")
        traceback.print_exc()
        return jsonify({
            'success': False, 
            'error': 'Upload failed',
            'message': str(e)
        }), 500

# ============= SELECT DOCUMENT TYPE =============
@app.route('/api/scan/select_type', methods=['POST', 'OPTIONS'])
def select_type():
    """Select document type (A = Ownership, B = Transfer)"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({
            'success': False, 
            'error': 'Scanner not initialized'
        }), 503
    
    try:
        data = request.json
        doc_type = data.get('doc_type', 'A')
        
        if doc_type not in ['A', 'B']:
            return jsonify({
                'success': False, 
                'error': 'Invalid document type',
                'message': 'Type must be A or B'
            }), 400
        
        success = scanner.select_document_type(doc_type)
        
        if success:
            doc_name = 'Ownership Certificate' if doc_type == 'A' else 'Transfer Certificate'
            print(f"✅ Document type selected: {doc_type} - {doc_name}")
            
            return jsonify({
                'success': True,
                'doc_type': doc_type,
                'doc_name': doc_name
            })
        else:
            return jsonify({
                'success': False,
                'error': 'Failed to set document type'
            }), 400
        
    except Exception as e:
        print(f"❌ Select type error: {e}")
        return jsonify({
            'success': False, 
            'error': str(e)
        }), 500

# ============= SCAN DOCUMENT (OCR EXTRACTION) =============
@app.route('/api/scan/scan', methods=['POST', 'OPTIONS'])
def scan_document():
    """
    Extract data from document using Gemini OCR
    This is called after upload and document type selection
    """
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({
            'success': False, 
            'error': 'Scanner not initialized',
            'status': 'ERROR'
        }), 503
    
    # Check if image is captured
    if not scanner.is_captured:
        return jsonify({
            'success': False,
            'error': 'NO_PICTURE',
            'status': 'ERROR',
            'message': 'No image uploaded. Please upload an image first.'
        }), 400
    
    # Check if document type is selected
    if not scanner.current_doc_type:
        return jsonify({
            'success': False,
            'error': 'NO_DOC_TYPE',
            'status': 'ERROR',
            'message': 'No document type selected. Please select A or B.'
        }), 400
    
    try:
        print("\n" + "="*60)
        print(f"🔍 SCANNING DOCUMENT - TYPE {scanner.current_doc_type}")
        print("="*60)
        
        # Perform OCR scan
        result = scanner.scan_document()
        
        if 'error' in result:
            print(f"❌ Scan failed: {result['error']}")
            return jsonify({
                'success': False,
                'status': 'FAILED',
                'error': result['error'],
                'message': result.get('message', 'OCR extraction failed')
            }), 400
        
        # Success!
        print(f"✅ OCR extraction successful!")
        print(f"⏱️ Processing time: {result.get('processing_time', 0):.2f}s")
        print(f"📊 Extracted {len(result.get('extracted_data', {}))} fields")
        
        return jsonify({
            'success': True,
            'status': 'SUCCESS',
            'extracted_data': result.get('extracted_data', {}),
            'processing_time': result.get('processing_time', 0),
            'document_type': scanner.current_doc_type,
            'picture_file': result.get('picture_file', '')
        })
        
    except Exception as e:
        print(f"❌ Scan error: {e}")
        traceback.print_exc()
        return jsonify({
            'success': False,
            'status': 'ERROR',
            'error': 'SCAN_ERROR',
            'message': str(e)
        }), 500

# ============= RETAKE/CLEAR ENDPOINT =============
@app.route('/api/scan/retake', methods=['POST', 'OPTIONS'])
def retake():
    """Clear current image and reset scanner state"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({'success': False, 'error': 'Scanner not initialized'}), 503
    
    try:
        scanner.clear_image()
        print("🔄 Image cleared, ready for new upload")
        return jsonify({'success': True})
    except Exception as e:
        print(f"❌ Retake error: {e}")
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= GET DATA ENDPOINT =============
@app.route('/api/scan/get_data', methods=['GET', 'OPTIONS'])
def get_data():
    """Get current extracted data"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({'success': False, 'error': 'Scanner not initialized'}), 503
    
    return jsonify({
        'success': True,
        'data': getattr(scanner, 'extracted_data', {}),
        'doc_type': getattr(scanner, 'current_doc_type', None),
        'is_captured': getattr(scanner, 'is_captured', False),
        'image_path': getattr(scanner, 'captured_image_path', None)
    })

# ============= CAPTURE ENDPOINT (FIXED - RETURNS JSON INSTEAD OF 404) =============
@app.route('/api/scan/capture', methods=['POST', 'OPTIONS'])
def capture():
    """
    Camera capture is disabled in API mode.
    This endpoint returns a friendly message instead of 404.
    """
    if request.method == 'OPTIONS':
        return '', 200
        
    return jsonify({
        'success': False,
        'error': 'Camera capture not available',
        'message': 'Please use the UPLOAD button instead',
        'use_upload': True
    }), 200  # Return 200 OK with JSON, not 404

# ============= GENERATE PDF ENDPOINT =============
@app.route('/api/scan/generate_pdf', methods=['POST', 'OPTIONS'])
def generate_pdf():
    """Generate PDF from extracted data"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({'success': False, 'error': 'Scanner not initialized'}), 503
    
    if not scanner.extracted_data:
        return jsonify({
            'success': False, 
            'error': 'No extracted data',
            'message': 'Please scan a document first'
        }), 400
    
    try:
        pdf_path = scanner.generate_pdf()
        
        if pdf_path and os.path.exists(pdf_path):
            return jsonify({
                'success': True,
                'pdf_path': pdf_path,
                'filename': os.path.basename(pdf_path),
                'message': 'PDF generated successfully'
            })
        else:
            return jsonify({
                'success': False,
                'error': 'PDF generation failed'
            }), 500
            
    except Exception as e:
        print(f"❌ PDF generation error: {e}")
        traceback.print_exc()
        return jsonify({
            'success': False, 
            'error': str(e)
        }), 500

# ============= EDIT DATA ENDPOINT =============
@app.route('/api/scan/edit_data', methods=['POST', 'OPTIONS'])
def edit_data():
    """Update extracted data (for manual corrections)"""
    if request.method == 'OPTIONS':
        return '', 200
        
    global scanner, scanner_initialized
    
    if not scanner_initialized or scanner is None:
        return jsonify({'success': False, 'error': 'Scanner not initialized'}), 503
    
    try:
        data = request.json
        edited_data = data.get('data', {})
        scanner.extracted_data = edited_data
        scanner.extracted_data_for_preview = edited_data
        return jsonify({
            'success': True, 
            'data': edited_data
        })
    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ERROR HANDLER =============
@app.errorhandler(404)
def not_found(e):
    return jsonify({
        'success': False,
        'error': 'Endpoint not found',
        'message': 'Check the URL and try again',
        'available_endpoints': [
            '/api/scan/status',
            '/api/scan/health',
            '/api/scan/init',
            '/api/scan/upload',
            '/api/scan/select_type',
            '/api/scan/scan',
            '/api/scan/retake',
            '/api/scan/get_data',
            '/api/scan/capture',
            '/api/scan/generate_pdf',
            '/api/scan/edit_data'
        ]
    }), 404

@app.errorhandler(500)
def internal_error(e):
    return jsonify({
        'success': False,
        'error': 'Internal server error',
        'message': str(e)
    }), 500

if __name__ == '__main__':
    print("\n" + "="*70)
    print("🚀 STARTING SCANNER API SERVER")
    print("="*70)
    print(f"📍 http://localhost:5001")
    print("\n📋 AVAILABLE ENDPOINTS:")
    print("   ✅ GET  /api/scan/status")
    print("   ✅ GET  /api/scan/health")
    print("   ✅ POST /api/scan/init")
    print("   ✅ POST /api/scan/upload     ← MAIN: Upload image")
    print("   ✅ POST /api/scan/select_type ← Select A or B")
    print("   ✅ POST /api/scan/scan       ← Extract text with OCR")
    print("   ✅ POST /api/scan/retake     ← Clear image")
    print("   ✅ GET  /api/scan/get_data   ← Get extracted data")
    print("   ✅ POST /api/scan/capture    ← DISABLED (returns JSON)")
    print("   ✅ POST /api/scan/generate_pdf")
    print("   ✅ POST /api/scan/edit_data")
    print("\n" + "="*70 + "\n")
    
    app.run(host='127.0.0.1', port=5001, debug=False, threaded=True)