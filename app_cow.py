"""
app_cow.py - Pure API for Cow Detection
Uses cow_engine.py - YOUR YOLO MODELS WORK HERE!
ADDED: Segmentation endpoint for outline extraction
"""

from flask import Flask, request, jsonify, send_file
from flask_cors import CORS
import base64
import io
from PIL import Image
from datetime import datetime
import os
import sys
import traceback
import cv2
import numpy as np
import tempfile

# Import YOUR engine with YOLO models
from cow_engine import CowAIEngine
from coat import find_face, find_patches
import same_cow

app = Flask(__name__)
CORS(app, origins=['http://localhost', 'http://127.0.0.1', 'http://localhost/Thesis'])

print("\n" + "="*70)
print("🐄 INCOWGNITO COW API - YOLO MODELS LOADING...")
print("="*70)

# ===== INITIALIZE ENGINE - YOUR YOLO MODELS LOAD HERE! =====
try:
    engine = CowAIEngine()
    
    # Get detailed model status
    model_status = engine.get_model_status()
    models_loaded = model_status['models_loaded']
    
    print(f"\n✅ ENGINE READY!")
    print(f"📊 Loaded models: {models_loaded}")
    
    # Show which models are loaded
    if 'cow_detector' in models_loaded:
        print(f"   ✓ detector.pt - Cow/Not Cow")
    else:
        print(f"   ❌ detector.pt - NOT LOADED")
        
    if 'breed_detector' in models_loaded:
        print(f"   ✓ breed.pt   - Brahman/Holstein/Native")
    else:
        print(f"   ❌ breed.pt   - NOT LOADED")
        
    if 'view_detector' in models_loaded:
        print(f"   ✓ sides.pt   - Front/Back/Left/Right")
    else:
        print(f"   ❌ sides.pt   - NOT LOADED")
        
    if 'gender_detector' in models_loaded:
        print(f"   ✓ Gender.pt  - Male/Female")
    else:
        print(f"   ❌ Gender.pt  - NOT LOADED")
    
    if 'segmentation' in models_loaded:
        print(f"   ✓ yolov8n-seg.pt - Segmentation")
    else:
        print(f"   ❌ yolov8n-seg.pt - NOT LOADED")
    
    # Show BLIP status
    if model_status['blip_loaded']:
        print(f"   ✓ BLIP - Image Captioning")
    else:
        print(f"   ⚠️ BLIP - Not loaded (using templates)")
    
    if len(models_loaded) == 5:
        print(f"\n✅ ALL 5 YOLO MODELS LOADED SUCCESSFULLY!")
    elif len(models_loaded) > 0:
        print(f"\n⚠️  {len(models_loaded)}/5 YOLO models loaded. Check model files.")
    else:
        print(f"\n❌ NO YOLO MODELS LOADED! Check model files in current directory.")
        print(f"   Current directory: {os.getcwd()}")
        print(f"   Files present: {[f for f in os.listdir('.') if f.endswith('.pt')]}")
        
except Exception as e:
    print(f"❌ Engine failed: {e}")
    traceback.print_exc()
    sys.exit(1)

print("="*70 + "\n")

# Create results directory
RESULTS_DIR = "cow_analysis_results"
os.makedirs(RESULTS_DIR, exist_ok=True)

# ============= ENDPOINT: Status Check =============
@app.route('/api/cow/status', methods=['GET'])
def status():
    """Check if API and YOLO models are ready"""
    try:
        model_status = engine.get_model_status() if engine else {'models_loaded': [], 'blip_loaded': False}
        return jsonify({
            'status': 'online',
            'models_loaded': model_status['models_loaded'],
            'model_count': len(model_status['models_loaded']),
            'blip_loaded': model_status['blip_loaded'],
            'timestamp': datetime.now().isoformat()
        })
    except Exception as e:
        return jsonify({
            'status': 'error',
            'error': str(e)
        }), 500

# ============= ENDPOINT: Load Models =============
@app.route('/api/cow/load_models', methods=['POST'])
def load_models():
    """Force reload models"""
    global engine
    try:
        engine = CowAIEngine()
        model_status = engine.get_model_status()
        return jsonify({
            'success': True,
            'models': model_status['models_loaded'],
            'model_count': len(model_status['models_loaded']),
            'blip_loaded': model_status['blip_loaded']
        })
    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Analyze Single Image =============
@app.route('/api/cow/analyze', methods=['POST'])
def analyze():
    """
    Analyze cow image using YOLO models
    Expects: { "image": "base64...", "view": "front", "extract_outline": false }
    """
    try:
        data = request.json
        if not data or 'image' not in data:
            return jsonify({'success': False, 'error': 'No image'}), 400
        
        # Get image data
        image_data = data['image']
        if ',' in image_data:
            image_data = image_data.split(',')[1]
        
        # Decode image
        image_bytes = base64.b64decode(image_data)
        nparr = np.frombuffer(image_bytes, np.uint8)
        image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
        
        if image is None:
            return jsonify({'success': False, 'error': 'Invalid image'}), 400
        
        # Get view (default: front)
        view = data.get('view', 'front')
        extract_outline = data.get('extract_outline', False)
        
        # ===== YOUR YOLO MODELS DO THE MAGIC HERE! =====
        result = engine.analyze_single_image(image, view, extract_outline=extract_outline)
        
        response = {
            'success': True,
            'is_cow': result.get('is_cow', False),
            'breed': result.get('breed', 'Unknown'),
            'gender': result.get('gender', 'unknown'),
            'gender_confidence': result.get('gender_confidence', 0.5),
            'detected_view': result.get('detected_view'),
            'description': result.get('description', ''),
            'confidence': result.get('cow_confidence', 0.85)
        }
        
        # Add outline data if requested and available
        if extract_outline and result.get('outlined_image') is not None:
            # Convert outlined image to base64
            outlined_img = result['outlined_image']
            _, buffer = cv2.imencode('.jpg', outlined_img)
            outlined_base64 = base64.b64encode(buffer).decode('utf-8')
            response['outlined_image'] = f"data:image/jpeg;base64,{outlined_base64}"
            
            # Add bbox info
            if result.get('bbox'):
                response['bbox'] = result['bbox']
            
            # Add contour count
            if result.get('contour_count'):
                response['contour_count'] = result['contour_count']
            
            # Add cropped image if available
            if result.get('cropped_image') is not None:
                _, crop_buffer = cv2.imencode('.jpg', result['cropped_image'])
                crop_base64 = base64.b64encode(crop_buffer).decode('utf-8')
                response['cropped_image'] = f"data:image/jpeg;base64,{crop_base64}"
        
        return jsonify(response)
            
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Coat patches for the certificate =============
@app.route('/api/cow/patches', methods=['POST'])
def patches():
    """
    Coat patches and brands of one side, or the white forehead mark of the front photo, placed on the Form 53 drawing
    Expects: { "image": "base64...", "side": "Right", "Left" or "Front" }
    """
    try:
        data = request.json or {}
        side = data.get('side') if data.get('side') in ('Left', 'Front') else 'Right'
        raw = base64.b64decode(data.get('image', '').split(',')[-1])
        image = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_COLOR) if raw else None
        if image is None:
            return jsonify({'success': False, 'error': 'Invalid image'}), 400
        if not engine.models.get('segmentation'):
            return jsonify({'success': False, 'error': 'yolov8n-seg.pt is not loaded'}), 503
        coat = find_face(engine.models['segmentation'], image) if side == 'Front' else find_patches(engine.models['segmentation'], image, side)
        return jsonify({'success': True, 'coat': coat})
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Was this cow registered before? =============
@app.route('/api/cow/same', methods=['POST'])
def same():
    """
    Expects: { "photos": {"left": "base64..." or a file name in uploads/cows}, "cows": {"COW-2026-0001": {"left": "file.jpg"}}, "deep": true }
    Returns: { "found": {"COW-2026-0001": {"same": ["left"], "alike": []}} }
    """
    try:
        data = request.json or {}
        photos = {}
        for view, photo in (data.get('photos') or {}).items():
            if photo.startswith('data:'):
                photo = cv2.imdecode(np.frombuffer(base64.b64decode(photo.split(',')[-1]), np.uint8), cv2.IMREAD_COLOR)
            else:
                photo = same_cow._open(photo)
            if photo is not None:
                photos[view] = photo
        deep = bool(data.get('deep')) and bool(engine.models.get('segmentation'))
        return jsonify({'success': True, 'found': same_cow.compare(engine.models.get('segmentation'), photos, data.get('cows') or {}, deep)})
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Extract Outline Only =============
@app.route('/api/cow/extract_outline', methods=['POST'])
def extract_outline():
    """
    Extract cow outline using segmentation model
    Expects: { "image": "base64..." }
    Returns: outlined image and cropped cow
    """
    try:
        data = request.json
        if not data or 'image' not in data:
            return jsonify({'success': False, 'error': 'No image'}), 400
        
        # Get image data
        image_data = data['image']
        if ',' in image_data:
            image_data = image_data.split(',')[1]
        
        # Decode image
        image_bytes = base64.b64decode(image_data)
        nparr = np.frombuffer(image_bytes, np.uint8)
        image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
        
        if image is None:
            return jsonify({'success': False, 'error': 'Invalid image'}), 400
        
        # First check if it's a cow
        is_cow, cow_confidence = engine.is_cow(image)
        
        if not is_cow:
            return jsonify({
                'success': False,
                'error': 'Not a cow',
                'confidence': cow_confidence
            }), 400
        
        # Get segmentation
        contours, bbox, mask = engine.get_cow_mask_and_bbox(image)
        
        if contours is None or bbox is None:
            return jsonify({
                'success': False,
                'error': 'Could not extract cow outline'
            }), 400
        
        # Draw outline
        outlined_image = engine.draw_outline_with_bbox(image, contours, bbox)
        
        # Crop and resize
        cropped = engine.crop_and_resize_cow(image, bbox)
        
        # Convert to base64
        _, outlined_buffer = cv2.imencode('.jpg', outlined_image)
        outlined_base64 = base64.b64encode(outlined_buffer).decode('utf-8')
        
        response = {
            'success': True,
            'outlined_image': f"data:image/jpeg;base64,{outlined_base64}",
            'bbox': bbox,
            'contour_count': len(contours) if contours else 0,
            'confidence': cow_confidence
        }
        
        # Add cropped image if available
        if cropped is not None:
            _, cropped_buffer = cv2.imencode('.jpg', cropped)
            cropped_base64 = base64.b64encode(cropped_buffer).decode('utf-8')
            response['cropped_image'] = f"data:image/jpeg;base64,{cropped_base64}"
        
        return jsonify(response)
        
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Save Processed Image =============
@app.route('/api/cow/save_processed', methods=['POST'])
def save_processed():
    """
    Save processed image to server
    Expects: { "image": "base64...", "filename": "optional_name" }
    """
    try:
        data = request.json
        if not data or 'image' not in data:
            return jsonify({'success': False, 'error': 'No image'}), 400
        
        # Get image data
        image_data = data['image']
        if ',' in image_data:
            image_data = image_data.split(',')[1]
        
        # Decode image
        image_bytes = base64.b64decode(image_data)
        nparr = np.frombuffer(image_bytes, np.uint8)
        image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
        
        # Create filename
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        filename = data.get('filename', f"cow_outline_{timestamp}.jpg")
        
        # Save to results directory
        save_path = os.path.join(RESULTS_DIR, filename)
        cv2.imwrite(save_path, image)
        
        # Also save a copy with timestamp
        base_name = os.path.splitext(filename)[0]
        timestamped_name = f"{base_name}_{timestamp}.jpg"
        timestamped_path = os.path.join(RESULTS_DIR, timestamped_name)
        cv2.imwrite(timestamped_path, image)
        
        return jsonify({
            'success': True,
            'saved_path': save_path,
            'timestamped_path': timestamped_path,
            'filename': filename,
            'timestamp': timestamp
        })
        
    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Batch Process Images =============
@app.route('/api/cow/batch_process', methods=['POST'])
def batch_process():
    """
    Process multiple images and extract outlines
    Expects: { "images": [{"image": "base64...", "view": "front"}, ...] }
    """
    try:
        data = request.json
        images = data.get('images', [])
        
        if not images:
            return jsonify({'success': False, 'error': 'No images'}), 400
        
        results = []
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        
        for idx, item in enumerate(images):
            img_data = item.get('image')
            view = item.get('view', f'image_{idx}')
            
            if ',' in img_data:
                img_data = img_data.split(',')[1]
            
            img_bytes = base64.b64decode(img_data)
            nparr = np.frombuffer(img_bytes, np.uint8)
            image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
            
            # Check if cow
            is_cow, confidence = engine.is_cow(image)
            
            result = {
                'view': view,
                'is_cow': is_cow,
                'confidence': confidence
            }
            
            if is_cow:
                # Get outline
                contours, bbox, mask = engine.get_cow_mask_and_bbox(image)
                
                if contours and bbox:
                    # Draw outline
                    outlined = engine.draw_outline_with_bbox(image, contours, bbox)
                    
                    # Crop
                    cropped = engine.crop_and_resize_cow(image, bbox)
                    
                    # Save images
                    outline_filename = f"batch_{timestamp}_{view}_outline.jpg"
                    crop_filename = f"batch_{timestamp}_{view}_crop.jpg"
                    
                    outline_path = os.path.join(RESULTS_DIR, outline_filename)
                    crop_path = os.path.join(RESULTS_DIR, crop_filename)
                    
                    cv2.imwrite(outline_path, outlined)
                    if cropped is not None:
                        cv2.imwrite(crop_path, cropped)
                    
                    result['outline_saved'] = outline_path
                    result['crop_saved'] = crop_path if cropped else None
                    result['bbox'] = bbox
                    result['contour_count'] = len(contours)
            
            results.append(result)
        
        return jsonify({
            'success': True,
            'results': results,
            'batch_id': timestamp
        })
        
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Analyze Multiple Images =============
@app.route('/api/cow/analyze_multiple', methods=['POST'])
def analyze_multiple():
    """Analyze multiple cow views and consolidate results"""
    try:
        data = request.json
        images = data.get('images', [])
        
        if not images:
            return jsonify({'success': False, 'error': 'No images'}), 400
        
        analyses = {}
        descriptions = {}
        
        for item in images:
            view = item.get('view')
            img_data = item.get('image')
            
            if ',' in img_data:
                img_data = img_data.split(',')[1]
            
            img_bytes = base64.b64decode(img_data)
            nparr = np.frombuffer(img_bytes, np.uint8)
            image = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
            
            # Analyze each view
            result = engine.analyze_single_image(image, view)
            analyses[view] = result
            descriptions[view] = result.get('description', '')
        
        # Consolidate results
        consolidated = engine.consolidate_multi_view_analysis(analyses)
        
        return jsonify({
            'success': True,
            'analyses': analyses,
            'descriptions': descriptions,
            'consolidated': consolidated
        })
        
    except Exception as e:
        traceback.print_exc()
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Get Results List =============
@app.route('/api/cow/results', methods=['GET'])
def get_results():
    """List all processed images in results directory"""
    try:
        files = []
        for filename in os.listdir(RESULTS_DIR):
            if filename.endswith(('.jpg', '.jpeg', '.png')):
                filepath = os.path.join(RESULTS_DIR, filename)
                stat = os.stat(filepath)
                files.append({
                    'filename': filename,
                    'path': filepath,
                    'size': stat.st_size,
                    'modified': datetime.fromtimestamp(stat.st_mtime).isoformat()
                })
        
        # Sort by modified date (newest first)
        files.sort(key=lambda x: x['modified'], reverse=True)
        
        return jsonify({
            'success': True,
            'results_dir': RESULTS_DIR,
            'files': files,
            'count': len(files)
        })
        
    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Download File =============
@app.route('/api/cow/download/<filename>', methods=['GET'])
def download_file(filename):
    """Download a processed image file"""
    try:
        # Security: prevent directory traversal
        if '..' in filename or filename.startswith('/'):
            return jsonify({'success': False, 'error': 'Invalid filename'}), 400
        
        filepath = os.path.join(RESULTS_DIR, filename)
        if not os.path.exists(filepath):
            return jsonify({'success': False, 'error': 'File not found'}), 404
        
        return send_file(filepath, as_attachment=True)
        
    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

# ============= ENDPOINT: Health Check =============
@app.route('/api/cow/health', methods=['GET'])
def health():
    """Simple health check endpoint"""
    model_status = engine.get_model_status() if engine else {'models_loaded': [], 'blip_loaded': False}
    return jsonify({
        'status': 'healthy',
        'service': 'cow-api',
        'yolo_loaded': len(model_status['models_loaded']) > 0,
        'loaded_models': model_status['models_loaded'],
        'blip_loaded': model_status['blip_loaded'],
        'results_directory': RESULTS_DIR,
        'timestamp': datetime.now().isoformat()
    })

if __name__ == '__main__':
    print("\n🚀 STARTING COW API SERVER")
    print(f"📍 http://localhost:5000")
    print(f"📁 Results will be saved to: {RESULTS_DIR}")
    print("\n📋 Available endpoints:")
    print("   GET  /api/cow/status")
    print("   GET  /api/cow/health")
    print("   GET  /api/cow/results")
    print("   GET  /api/cow/download/<filename>")
    print("   POST /api/cow/load_models")
    print("   POST /api/cow/analyze")
    print("   POST /api/cow/analyze_multiple")
    print("   POST /api/cow/extract_outline")
    print("   POST /api/cow/save_processed")
    print("   POST /api/cow/batch_process")
    print("\n" + "="*70 + "\n")
    
    app.run(host='127.0.0.1', port=5000, debug=False, threaded=True)