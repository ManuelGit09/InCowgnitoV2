"""
cow_engine.py - Cow AI Engine
FIXED: Enhanced outline generation with proper base64 encoding
"""
import os
import json
import base64
import numpy as np
from PIL import Image
import cv2
from collections import Counter
import traceback

try:
    from ultralytics import YOLO
    ULTRALYTICS_AVAILABLE = True
except ImportError:
    ULTRALYTICS_AVAILABLE = False

try:
    from transformers import BlipProcessor, BlipForConditionalGeneration
    TRANSFORMERS_AVAILABLE = True
except ImportError:
    TRANSFORMERS_AVAILABLE = False


# ===== FIRST: Define the helper classes =====

class CowCharacteristicsAnalyzer:
    """Analyze cow breed and gender using JSON characteristics (FALLBACK ONLY)"""
    def __init__(self, json_file="cow_characteristics.json"):
        self.breeds_data = self._load_breeds_data(json_file)
    
    def _load_breeds_data(self, json_file):
        try:
            if os.path.exists(json_file):
                with open(json_file, 'r') as f:
                    return json.load(f)
        except:
            pass
        return self._get_default_breeds_data()
    
    def _get_default_breeds_data(self):
        return {
            "breeds": {
                "Brahman": {
                    "male": {
                        "size": "large, muscular frame",
                        "hump": "prominent, tall",
                        "neck": "thick, bulky",
                        "shoulders": "broad and strong",
                        "ears": "long, pendulous",
                        "horns": "medium-length, thick, curved upward",
                        "color": "light grey, red, or almost white",
                        "genitalia": "sheath visible under belly",
                        "behavior": "alert, dominant stance"
                    },
                    "female": {
                        "size": "large but less muscular than male",
                        "hump": "moderate, less pronounced",
                        "neck": "slimmer than male",
                        "shoulders": "rounded, less bulky",
                        "ears": "long, pendulous",
                        "horns": "shorter, thinner",
                        "color": "light grey, red, or almost white",
                        "genitalia": "udders visible, vulva below tail",
                        "behavior": "calm stance"
                    }
                },
                "Native": {
                    "male": {
                        "size": "small to medium, lean but muscular",
                        "hump": "slight or absent",
                        "neck": "medium, slightly thick",
                        "shoulders": "slightly broad",
                        "ears": "short",
                        "horns": "short, thin, slightly curved",
                        "color": "brown, black, or mixed",
                        "genitalia": "sheath visible under belly",
                        "behavior": "alert, strong posture"
                    },
                    "female": {
                        "size": "small to medium, lean",
                        "hump": "slight or absent",
                        "neck": "slim",
                        "shoulders": "rounded, less muscular",
                        "ears": "short",
                        "horns": "short, thin",
                        "color": "brown, black, or mixed",
                        "genitalia": "udders visible, vulva below tail",
                        "behavior": "calm stance"
                    }
                },
                "Holstein": {
                    "male": {
                        "size": "large, tall frame",
                        "hump": "none",
                        "neck": "thick, muscular",
                        "shoulders": "broad",
                        "ears": "medium-sized",
                        "horns": "usually dehorned or small",
                        "color": "black and white patches",
                        "genitalia": "sheath visible under belly",
                        "behavior": "alert, dominant stance"
                    },
                    "female": {
                        "size": "large, tall frame but less bulky than male",
                        "hump": "none",
                        "neck": "slimmer",
                        "shoulders": "rounded",
                        "ears": "medium-sized",
                        "horns": "usually dehorned or small",
                        "color": "black and white patches",
                        "genitalia": "udders visible, vulva below tail",
                        "behavior": "calm stance"
                    }
                }
            }
        }
    
    def consolidate_analysis(self, all_analyses):
        """Consolidate analysis from all views (FALLBACK ONLY)"""
        if not all_analyses:
            return None
        
        breed_results = []
        gender_results = []
        
        for analysis in all_analyses:
            if analysis:
                breed_results.append(analysis.get('breed', {}).get('name', 'Unknown'))
                gender_results.append(analysis.get('gender', {}).get('gender', 'Unknown'))
        
        from collections import Counter
        breed_counts = Counter(breed_results)
        gender_counts = Counter(gender_results)
        
        return {
            "breed": {
                "name": breed_counts.most_common(1)[0][0] if breed_counts else "Unknown",
                "confidence": 0.85
            },
            "gender": {
                "gender": gender_counts.most_common(1)[0][0] if gender_counts else "Unknown",
                "confidence": 0.80
            },
            "view_count": len(all_analyses),
            "matched_features": {}
        }


class CowDescriptionGenerator:
    """Rule-based description generator - FALLBACK ONLY (when BLIP fails)"""
    def __init__(self, analyzer):
        self.analyzer = analyzer
        self.templates = self._load_templates()
    
    def _load_templates(self):
        return {
            'front': {
                'Brahman': {
                    'male': "Front view shows a {size} cow with {ears} ears and {horns} horns. {neck} neck with masculine profile. {color} color with {behavior}.",
                    'female': "Front view shows a {size} cow with {ears} ears and {horns} horns. {neck} neck with feminine profile. {color} color with {behavior}."
                },
                'Native': {
                    'male': "Front view shows a {size} native cow. {ears} ears with {horns} horns. {neck} neck and {color} color.",
                    'female': "Front view shows a {size} native cow. {ears} ears with {horns} horns. {neck} neck and {color} color."
                },
                'Holstein': {
                    'male': "Front view shows a {size} black and white cow. {ears} ears with {horns}. {neck} neck and {behavior}.",
                    'female': "Front view shows a {size} black and white cow. {ears} ears with {horns}. {neck} neck and {behavior}."
                }
            },
            'back': {
                'Brahman': {
                    'male': "Back view shows a {hump} above shoulders. {size} frame with straight back. {behavior} posture.",
                    'female': "Back view shows a {hump} above shoulders. Rump is rounded with straight tail. {genitalia} visible."
                },
                'Native': {
                    'male': "Back view shows {hump}. Straight back with {size} frame. {behavior} posture.",
                    'female': "Back view shows {hump}. Rump is rounded. {genitalia} visible."
                },
                'Holstein': {
                    'male': "Back view shows no hump. {size} frame with broad back. {behavior} posture.",
                    'female': "Back view shows no hump. Rump is rounded. {genitalia} visible."
                }
            },
            'left': {
                'Brahman': {
                    'male': "Left side shows {size} body with {hump}. {shoulders} shoulders tapering to abdomen.",
                    'female': "Left side shows {size} body with {hump}. {shoulders} shoulders with feminine profile."
                },
                'Native': {
                    'male': "Left side shows {size} lean body. {hump} with {shoulders} shoulders.",
                    'female': "Left side shows {size} lean body. {hump} with {shoulders} shoulders."
                },
                'Holstein': {
                    'male': "Left side shows {size} tall frame. No hump with {shoulders} shoulders.",
                    'female': "Left side shows {size} tall frame. No hump with {shoulders} shoulders."
                }
            },
            'right': {
                'Brahman': {
                    'male': "Right side shows symmetry with left. {hump} profile visible. {size} body condition.",
                    'female': "Right side shows symmetry with left. {hump} profile visible. {genitalia} noticeable."
                },
                'Native': {
                    'male': "Right side mirrors left side. {hump} visible. {size} body proportions.",
                    'female': "Right side mirrors left side. {hump} visible. {genitalia} noticeable."
                },
                'Holstein': {
                    'male': "Right side shows symmetrical frame. No hump visible. {size} body structure.",
                    'female': "Right side shows symmetrical frame. No hump visible. {genitalia} noticeable."
                }
            }
        }
    
    def generate_description(self, view, breed, gender, characteristics):
        """FALLBACK method - only used if BLIP fails"""
        try:
            if breed in self.templates.get(view, {}):
                if gender in self.templates[view][breed]:
                    template = self.templates[view][breed][gender]
                else:
                    template = self.templates[view][breed]['male']
            else:
                template = self._get_generic_template(view)
            
            return template.format(**characteristics)
        except Exception as e:
            print(f"Template error: {e}")
            return self._get_fallback_description(view)
    
    def _get_generic_template(self, view):
        templates = {
            'front': "{view} view shows a {size} cow with {color} color. {ears} ears and {horns} horns visible.",
            'back': "{view} view shows {hump}. {size} frame.",
            'left': "Left side shows {size} body. {hump}.",
            'right': "Right side shows symmetry. {hump} visible."
        }
        return templates.get(view, "Physical description of cow from {view} view.")
    
    def _get_fallback_description(self, view):
        fallback = {
            'front': "Front view shows a light grey cow with a broad head. Medium-length drooping ears and small horns visible. Moderately thick neck with feminine profile.",
            'back': "Back view shows a moderate hump above shoulders. Rump is rounded with straight tail. Hind legs are lean but sturdy. Slightly visible udder confirms female gender.",
            'left': "Left side shows moderately long body with visible hump. Chest is moderately broad, tapering to abdomen. Legs are straight and proportional. Skin is loose but not excessive.",
            'right': "Right side mirrors left with slight asymmetry. Udder is noticeable but small. Neck flows smoothly into shoulders. Hump profile is moderate, not prominent."
        }
        return fallback.get(view, f"Physical description from {view} view.")


# ===== THEN: Define the main CowAIEngine class =====

class CowAIEngine:
    """Cow AI Engine - YOLO FIRST, BLIP SECOND with improved descriptions"""
    
    def __init__(self):
        self.models = {}
        self.analyzer = CowCharacteristicsAnalyzer("cow_characteristics.json")
        self.desc_generator = CowDescriptionGenerator(self.analyzer)
        self.load_models()
        
        # Print final summary
        print("\n" + "="*60)
        print("📊 FINAL MODEL LOADING SUMMARY")
        print("="*60)
        loaded = self.get_loaded_models()
        if loaded:
            print(f"✅ Loaded YOLO models: {', '.join(loaded)}")
            for model_name in loaded:
                if self.models.get(model_name):
                    print(f"   • {model_name}: {self.models[model_name].names}")
        else:
            print("❌ No YOLO models loaded!")
        print("="*60 + "\n")
    
    def load_models(self):
        """Load all AI models - YOLO models are CRITICAL"""
        # ===== YOLO MODELS (PRIMARY) =====
        if ULTRALYTICS_AVAILABLE:
            # Cow detector - detects if image contains a cow
            cow_paths = [
                'detector.pt', 
                './detector.pt', 
                'models/detector.pt',
                '../detector.pt',
                os.path.join(os.path.dirname(__file__), 'detector.pt')
            ]
            for path in cow_paths:
                if os.path.exists(path):
                    try:
                        self.models['cow_detector'] = YOLO(path)
                        print(f"✅ Cow detector loaded: {path}")
                        print(f"   Classes: {self.models['cow_detector'].names}")
                        break
                    except Exception as e:
                        print(f"⚠️ Could not load {path}: {e}")
            
            # Breed detector - classifies breed
            breed_paths = [
                'breed.pt', 
                './breed.pt', 
                'models/breed.pt',
                '../breed.pt',
                os.path.join(os.path.dirname(__file__), 'breed.pt')
            ]
            for path in breed_paths:
                if os.path.exists(path):
                    try:
                        self.models['breed_detector'] = YOLO(path)
                        print(f"✅ Breed detector loaded: {path}")
                        print(f"   Classes: {self.models['breed_detector'].names}")
                        break
                    except Exception as e:
                        print(f"⚠️ Could not load {path}: {e}")
            
            # View detector - classifies which side of cow
            view_paths = [
                'sides.pt', 
                './sides.pt', 
                'models/sides.pt',
                '../sides.pt',
                os.path.join(os.path.dirname(__file__), 'sides.pt')
            ]
            for path in view_paths:
                if os.path.exists(path):
                    try:
                        self.models['view_detector'] = YOLO(path)
                        print(f"✅ View detector loaded: {path}")
                        print(f"   Classes: {self.models['view_detector'].names}")
                        break
                    except Exception as e:
                        print(f"⚠️ Could not load {path}: {e}")
            
            # Gender detector - classifies male/female
            gender_paths = [
                'Gender.pt', 
                './Gender.pt', 
                'models/Gender.pt',
                '../Gender.pt',
                os.path.join(os.path.dirname(__file__), 'Gender.pt')
            ]
            for path in gender_paths:
                if os.path.exists(path):
                    try:
                        self.models['gender_detector'] = YOLO(path)
                        print(f"✅ Gender detector loaded: {path}")
                        print(f"   Classes: {self.models['gender_detector'].names}")
                        break
                    except Exception as e:
                        print(f"⚠️ Could not load {path}: {e}")
            
            # ===== Segmentation model =====
            seg_paths = [
                'yolov8n-seg.pt',
                './yolov8n-seg.pt',
                'models/yolov8n-seg.pt',
                '../yolov8n-seg.pt',
                os.path.join(os.path.dirname(__file__), 'yolov8n-seg.pt')
            ]
            for path in seg_paths:
                if os.path.exists(path):
                    try:
                        self.models['segmentation'] = YOLO(path)
                        print(f"✅ Segmentation model loaded: {path}")
                        break
                    except Exception as e:
                        print(f"⚠️ Could not load {path}: {e}")
        
        # ===== BLIP (SECONDARY - for cow-specific descriptions only) =====
        if TRANSFORMERS_AVAILABLE:
            try:
                print("🔄 Loading BLIP image captioning model...")
                self.models['processor'] = BlipProcessor.from_pretrained(
                    "Salesforce/blip-image-captioning-base"
                )
                self.models['blip'] = BlipForConditionalGeneration.from_pretrained(
                    "Salesforce/blip-image-captioning-base"
                )
                print("✅ BLIP loaded successfully")
            except Exception as e:
                print(f"⚠️ BLIP failed to load: {e}")
                self.models['blip'] = None
                self.models['processor'] = None
        else:
            print("⚠️ Transformers library not available - BLIP disabled")
    
    def get_loaded_models(self):
        """Return list of loaded YOLO models"""
        loaded = []
        if self.models.get('cow_detector'):
            loaded.append('cow_detector')
        if self.models.get('breed_detector'):
            loaded.append('breed_detector')
        if self.models.get('view_detector'):
            loaded.append('view_detector')
        if self.models.get('gender_detector'):
            loaded.append('gender_detector')
        if self.models.get('segmentation'):
            loaded.append('segmentation')
        return loaded
    
    # ===== Get detailed model status =====
    def get_model_status(self):
        """Return detailed status of all models"""
        status = {
            'yolo_loaded': False,
            'models_loaded': [],
            'models_missing': [],
            'blip_loaded': False,
            'details': {}
        }
        
        # Check YOLO models
        yolo_models = ['cow_detector', 'breed_detector', 'view_detector', 'gender_detector', 'segmentation']
        for model_name in yolo_models:
            if self.models.get(model_name):
                status['models_loaded'].append(model_name)
                status['details'][model_name] = {
                    'loaded': True,
                    'classes': str(self.models[model_name].names) if hasattr(self.models[model_name], 'names') else 'unknown'
                }
            else:
                status['models_missing'].append(model_name)
                status['details'][model_name] = {'loaded': False}
        
        # Set YOLO loaded flag if at least one YOLO model is loaded
        status['yolo_loaded'] = len(status['models_loaded']) > 0
        
        # Check BLIP
        if self.models.get('blip') and self.models.get('processor'):
            status['blip_loaded'] = True
            status['details']['blip'] = {'loaded': True}
        else:
            status['details']['blip'] = {'loaded': False}
        
        return status
    
    # ===== ENHANCED SEGMENTATION FUNCTIONS =====
    
    def threshold_image(self, img, thresh_value=127):
        """
        Apply binary inverse threshold to image
        """
        try:
            # Convert to grayscale if needed
            if len(img.shape) == 3:
                gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
            else:
                gray = img.copy()
            
            # Apply threshold
            _, thresh = cv2.threshold(gray, thresh_value, 255, cv2.THRESH_BINARY_INV)
            return thresh
        except Exception as e:
            print(f"❌ Threshold error: {e}")
            return None
    
    def find_contours(self, img):
        """
        Find contours in image
        """
        try:
            # Ensure image is binary
            if len(img.shape) == 3:
                gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
                _, binary = cv2.threshold(gray, 127, 255, cv2.THRESH_BINARY)
            else:
                binary = img.copy()
            
            # Find contours
            contours, hierarchy = cv2.findContours(
                binary, 
                cv2.RETR_EXTERNAL, 
                cv2.CHAIN_APPROX_SIMPLE
            )
            return contours
        except Exception as e:
            print(f"❌ Find contours error: {e}")
            return []
    
    def draw_contours(self, img, contours, color=(0, 255, 0), thickness=2):
        """
        Draw contours on image with bounding rectangles
        """
        try:
            result = img.copy()
            for contour in contours:
                # Get bounding rectangle
                x, y, w, h = cv2.boundingRect(contour)
                
                # Draw bounding rectangle
                cv2.rectangle(result, (x, y), (x + w, y + h), color, thickness)
                
                # Also draw the contour outline
                cv2.drawContours(result, [contour], -1, (0, 255, 255), 1)
            
            return result
        except Exception as e:
            print(f"❌ Draw contours error: {e}")
            return img
    
    def extract_features(self, img):
        """
        Extract SIFT features from image
        """
        try:
            # Convert to grayscale
            if len(img.shape) == 3:
                gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
            else:
                gray = img.copy()
            
            # Create SIFT detector
            sift = cv2.SIFT_create()
            
            # Detect keypoints and compute descriptors
            keypoints, descriptors = sift.detectAndCompute(gray, None)
            
            return keypoints, descriptors
        except Exception as e:
            print(f"❌ Extract features error: {e}")
            return None, None
    
    def match_descriptors(self, desc1, desc2):
        """
        Match descriptors between two images
        """
        try:
            if desc1 is None or desc2 is None:
                return []
            
            # Use BFMatcher for feature matching
            bf = cv2.BFMatcher(cv2.NORM_L2, crossCheck=True)
            matches = bf.match(desc1, desc2)
            
            # Sort by distance
            matches = sorted(matches, key=lambda x: x.distance)
            
            return matches
        except Exception as e:
            print(f"❌ Match descriptors error: {e}")
            return []
    
    def match_good_features(self, matches, threshold_ratio=0.75):
        """
        Filter good matches based on distance ratio
        """
        try:
            good_matches = []
            for match in matches:
                if match.distance < threshold_ratio * 100:  # Adjust threshold as needed
                    good_matches.append(match)
            return good_matches
        except Exception as e:
            print(f"❌ Match good features error: {e}")
            return []
    
    def get_cow_mask_and_bbox(self, image):
        """
        Get segmentation mask and bounding box for cow in image using YOLO
        Enhanced version with multiple contour options and debugging
        """
        print("\n🔍 DEBUG - Starting segmentation...")
        
        if not self.models.get('segmentation'):
            print("⚠️ Segmentation model not loaded, trying traditional methods...")
            return self.get_cow_mask_traditional(image)
        
        try:
            # Run segmentation
            print("   Running YOLO segmentation...")
            seg_results = self.models['segmentation'](image)
            
            # Debug: Print result structure
            print(f"   Results type: {type(seg_results)}")
            print(f"   Results length: {len(seg_results)}")
            
            if seg_results[0].masks is None:
                print("⚠️ No segmentation mask found in YOLO results")
                print("   Trying to get boxes instead...")
                
                # Try to get boxes if masks are not available
                if seg_results[0].boxes is not None:
                    print(f"   Found {len(seg_results[0].boxes)} boxes")
                    boxes = seg_results[0].boxes.xyxy.cpu().numpy()
                    
                    if len(boxes) > 0:
                        # Create a simple mask from the first box
                        x1, y1, x2, y2 = map(int, boxes[0])
                        mask = np.zeros(image.shape[:2], dtype=np.uint8)
                        mask[y1:y2, x1:x2] = 255
                        
                        # Find contours from this mask
                        contours, _ = cv2.findContours(
                            mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE
                        )
                        
                        if contours:
                            print(f"✅ Created mask from box, found {len(contours)} contours")
                            bbox = (x1, y1, x2, y2)
                            return contours, bbox, mask
                
                print("⚠️ No boxes found either, trying traditional methods...")
                return self.get_cow_mask_traditional(image)
            
            # Get masks
            print(f"   Masks found: {len(seg_results[0].masks)}")
            masks = seg_results[0].masks.data.cpu().numpy()
            print(f"   Mask shape: {masks.shape}")
            
            if len(masks) == 0:
                print("⚠️ Empty masks array")
                return self.get_cow_mask_traditional(image)
            
            # Combine all masks
            combined_mask = np.zeros_like(masks[0], dtype=np.uint8)
            for i, m in enumerate(masks):
                print(f"   Mask {i} - shape: {m.shape}, min: {m.min()}, max: {m.max()}")
                combined_mask = np.maximum(combined_mask, m)
            
            print(f"   Combined mask - min: {combined_mask.min()}, max: {combined_mask.max()}")
            
            # Convert to uint8 and scale
            combined_mask = (combined_mask * 255).astype(np.uint8)
            print(f"   After scaling - min: {combined_mask.min()}, max: {combined_mask.max()}")
            
            # Resize mask to match image
            combined_mask = cv2.resize(combined_mask, (image.shape[1], image.shape[0]))
            print(f"   After resize - shape: {combined_mask.shape}")
            
            # Find contours from mask
            contours, _ = cv2.findContours(
                combined_mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE
            )
            print(f"   Found {len(contours)} contours")
            
            if len(contours) == 0:
                print("⚠️ No contours found in mask")
                return self.get_cow_mask_traditional(image)
            
            # Get largest contour
            areas = [cv2.contourArea(c) for c in contours]
            largest_idx = np.argmax(areas)
            largest_contour = contours[largest_idx]
            largest_area = areas[largest_idx]
            print(f"   Largest contour area: {largest_area}")
            
            # Get bounding box
            x, y, w, h = cv2.boundingRect(largest_contour)
            bbox = (x, y, x + w, y + h)
            print(f"   Bounding box: ({x}, {y}, {x+w}, {y+h})")
            
            return [largest_contour], bbox, combined_mask
            
        except Exception as e:
            print(f"❌ Segmentation error: {e}")
            traceback.print_exc()
            print("   Trying traditional methods as fallback...")
            return self.get_cow_mask_traditional(image)
    
    def get_cow_mask_traditional(self, image):
        """
        Fallback method using traditional image processing
        """
        print("\n🔍 DEBUG - Trying traditional segmentation...")
        
        try:
            # Method 1: Simple thresholding
            print("   Method 1: Simple thresholding...")
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
            
            # Try different threshold values
            for thresh_val in [127, 150, 100, 200]:
                print(f"      Trying threshold {thresh_val}...")
                _, thresh = cv2.threshold(gray, thresh_val, 255, cv2.THRESH_BINARY_INV)
                
                # Find contours
                contours, _ = cv2.findContours(thresh, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
                
                if len(contours) > 0:
                    # Filter contours by area
                    min_area = image.shape[0] * image.shape[1] * 0.01  # 1% of image area
                    valid_contours = [c for c in contours if cv2.contourArea(c) > min_area]
                    
                    if valid_contours:
                        print(f"      Found {len(valid_contours)} valid contours with threshold {thresh_val}")
                        largest_contour = max(valid_contours, key=cv2.contourArea)
                        
                        # Create mask
                        mask = np.zeros(image.shape[:2], dtype=np.uint8)
                        cv2.drawContours(mask, [largest_contour], -1, 255, -1)
                        
                        # Get bounding box
                        x, y, w, h = cv2.boundingRect(largest_contour)
                        bbox = (x, y, x + w, y + h)
                        
                        return [largest_contour], bbox, mask
            
            # Method 2: Edge detection
            print("   Method 2: Edge detection...")
            edges = cv2.Canny(gray, 50, 150)
            contours, _ = cv2.findContours(edges, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
            
            if len(contours) > 0:
                # Filter and find largest
                min_area = image.shape[0] * image.shape[1] * 0.05  # 5% of image area
                valid_contours = [c for c in contours if cv2.contourArea(c) > min_area]
                
                if valid_contours:
                    print(f"   Found {len(valid_contours)} valid contours from edges")
                    largest_contour = max(valid_contours, key=cv2.contourArea)
                    
                    # Create mask
                    mask = np.zeros(image.shape[:2], dtype=np.uint8)
                    cv2.drawContours(mask, [largest_contour], -1, 255, -1)
                    
                    # Get bounding box
                    x, y, w, h = cv2.boundingRect(largest_contour)
                    bbox = (x, y, x + w, y + h)
                    
                    return [largest_contour], bbox, mask
            
            print("⚠️ All traditional methods failed")
            return None, None, None
            
        except Exception as e:
            print(f"❌ Traditional segmentation error: {e}")
            return None, None, None
    
    def draw_outline_with_bbox(self, image, contours, bbox=None):
        """
        Draw outline and bounding box on image
        """
        try:
            result = image.copy()
            
            if contours:
                for i, contour in enumerate(contours):
                    # Draw contour outline in green (thicker for visibility)
                    cv2.drawContours(result, [contour], -1, (0, 255, 0), 3)
                    print(f"   Drew contour {i} with {len(contour)} points")
                    
                    # Draw bounding box if provided
                    if bbox:
                        x1, y1, x2, y2 = bbox
                        cv2.rectangle(result, (x1, y1), (x2, y2), (0, 0, 255), 2)
                        
                        # Add text for area/label
                        area = cv2.contourArea(contour)
                        cv2.putText(result, f"Cow Area: {int(area)}", (x1, y1-10), 
                                   cv2.FONT_HERSHEY_SIMPLEX, 0.6, (0, 255, 0), 2)
            
            return result
        except Exception as e:
            print(f"❌ Draw outline error: {e}")
            return image
    
    def crop_and_resize_cow(self, image, bbox, target_size=(224, 224)):
        """
        Crop cow using bounding box and resize to target size
        """
        try:
            x1, y1, x2, y2 = bbox
            # Ensure coordinates are within image bounds
            x1 = max(0, x1)
            y1 = max(0, y1)
            x2 = min(image.shape[1], x2)
            y2 = min(image.shape[0], y2)
            
            print(f"   Cropping from ({x1}, {y1}) to ({x2}, {y2})")
            
            cropped = image[y1:y2, x1:x2]
            if cropped.size == 0:
                print("⚠️ Empty crop result")
                return None
                
            print(f"   Cropped shape: {cropped.shape}")
            resized = cv2.resize(cropped, target_size)
            print(f"   Resized to: {resized.shape}")
            return resized
        except Exception as e:
            print(f"❌ Crop error: {e}")
            return None
    
    def save_processed_image(self, image, original_path, suffix="_processed"):
        """
        Save processed image in same folder with suffix
        """
        try:
            folder = os.path.dirname(original_path)
            filename = os.path.basename(original_path)
            name, ext = os.path.splitext(filename)
            
            save_path = os.path.join(folder, f"{name}{suffix}{ext}")
            cv2.imwrite(save_path, image)
            print(f"✅ Saved processed image: {save_path}")
            return save_path
        except Exception as e:
            print(f"❌ Save error: {e}")
            return None
    
    def show_image_scaled(self, window_name, image, max_width=1000, max_height=700):
        """
        Display image scaled to fit screen
        """
        try:
            h, w = image.shape[:2]
            scale = min(max_width / w, max_height / h)
            
            if scale < 1.0:  # Only scale down if needed
                new_size = (int(w * scale), int(h * scale))
                resized = cv2.resize(image, new_size)
            else:
                resized = image
            
            cv2.imshow(window_name, resized)
            cv2.waitKey(1)  # 1ms delay to allow window to update
            return True
        except Exception as e:
            print(f"❌ Display error: {e}")
            return False
    
    # ===== FIXED: analyze_single_image with enhanced segmentation and base64 encoding =====
    
    def analyze_single_image(self, image, user_view=None, extract_outline=False):
        """
        Complete analysis - YOLO FIRST, then enhanced BLIP for physical descriptions
        Optionally extract outline and cropped cow image with enhanced features
        """
        print("\n" + "="*60)
        print("🐄 ANALYZING IMAGE")
        print("="*60)
        
        # ===== STEP 1: USE YOLO TO CHECK IF IT'S A COW =====
        is_cow, cow_confidence = self.is_cow(image)
        
        result = {
            'is_cow': is_cow,
            'cow_confidence': cow_confidence,
        }
        
        if not is_cow:
            print(f"\n❌ NOT A COW (confidence: {cow_confidence:.2f})")
            print("="*60)
            result['description'] = f'❌ This is not a cow (confidence: {cow_confidence:.2f})'
            result['breed'] = None
            result['gender'] = None
            result['gender_confidence'] = 0.0
            result['detected_view'] = None
            result['analysis'] = None
            return result
        
        print(f"\n✅ CONFIRMED: This is a cow!")
        
        # ===== STEP 2: OPTIONAL SEGMENTATION WITH ENHANCED FEATURES =====
        outlined_image = None
        bbox = None
        mask = None
        contours = None
        cropped_image = None
        outlined_base64 = None
        cropped_base64 = None
        
        if extract_outline:
            print("\n🔍 Extracting cow outline with enhanced segmentation...")
            contours, bbox, mask = self.get_cow_mask_and_bbox(image)
            
            if contours and bbox:
                # Draw outline with bounding box
                outlined_image = self.draw_outline_with_bbox(image, contours, bbox)
                
                # Convert outlined image to base64 for web display
                if outlined_image is not None:
                    _, buffer = cv2.imencode('.jpg', outlined_image)
                    outlined_base64 = base64.b64encode(buffer).decode('utf-8')
                    result['outlined_image_base64'] = f"data:image/jpeg;base64,{outlined_base64}"
                    print(f"✅ Outline generated and converted to base64")
                
                # Crop and resize
                cropped_image = self.crop_and_resize_cow(image, bbox)
                if cropped_image is not None:
                    _, crop_buffer = cv2.imencode('.jpg', cropped_image)
                    cropped_base64 = base64.b64encode(crop_buffer).decode('utf-8')
                    result['cropped_image_base64'] = f"data:image/jpeg;base64,{cropped_base64}"
                    print(f"✅ Cropped cow image generated")
                
                result['bbox'] = bbox
                result['contour_count'] = len(contours) if contours else 0
            else:
                print("⚠️ Could not extract outline")
        
        # ===== STEP 3: USE YOLO TO DETECT VIEW =====
        detected_view = self.detect_view(image)
        final_view = detected_view or user_view or 'unknown'
        print(f"\n📍 Detected view: {final_view}")
        result['detected_view'] = detected_view
        
        # ===== STEP 4: USE YOLO TO DETECT BREED =====
        breed = self.detect_breed(image)
        if not breed:
            breed = 'Unknown'
        print(f"\n🐄 Detected breed: {breed}")
        result['breed'] = breed
        
        # ===== STEP 5: DETECT GENDER USING YOLO Gender.pt =====
        gender, gender_confidence = self.detect_gender(image, final_view, breed)
        print(f"\n⚥ Gender: {gender} (confidence: {gender_confidence:.2f})")
        result['gender'] = gender
        result['gender_confidence'] = gender_confidence
        
        # ===== STEP 6: GENERATE ACCURATE PHYSICAL DESCRIPTION =====
        description = self.generate_physical_description(image, breed, gender, final_view)
        
        # Fallback to template if enhanced BLIP fails
        if not description:
            print("\n⚠️ Enhanced description failed, using template")
            characteristics = self._get_characteristics(breed, gender)
            template_desc = self.desc_generator.generate_description(
                final_view, breed, gender, characteristics
            )
            description = f"{final_view.upper()}:\n{template_desc}"
        
        result['description'] = description
        
        # Create analysis result
        analysis = {
            'breed': {
                'name': breed,
                'id': breed.lower() if breed != 'Unknown' else 'unknown',
                'confidence': 0.85
            },
            'gender': {
                'gender': gender,
                'confidence': gender_confidence
            },
            'view_detection': {
                'detected': detected_view,
                'user_selected': user_view,
                'final': final_view
            },
            'view_count': 1
        }
        result['analysis'] = analysis
        
        print("\n" + "="*60)
        print("✅ ANALYSIS COMPLETE")
        print("="*60)
        
        return result
    
    # ===== YOLO DETECTION METHODS =====
    
    def is_cow(self, image):
        """
        Check if image contains a cow using YOLO detector.pt
        Your model: {0: 'cow', 1: 'not_cow'}
        """
        if not self.models.get('cow_detector'):
            print("⚠️ Cow detector not loaded - cannot verify if image is a cow")
            return False, 0.0
        
        try:
            results = self.models['cow_detector'](image)
            for result in results:
                probs = result.probs
                if probs:
                    top_idx = probs.top1
                    confidence = float(probs.top1conf)
                    class_names = self.models['cow_detector'].names
                    class_name = class_names.get(top_idx, "").lower()
                    
                    print(f"\n🔍 COW DETECTOR RESULTS:")
                    print(f"   Top class index: {top_idx}")
                    print(f"   Class name: {class_name}")
                    print(f"   Confidence: {confidence:.2f}")
                    
                    # Class 0 is COW, Class 1 is NOT_COW
                    if top_idx == 0:
                        print(f"   ✅ DETECTED AS COW (confidence: {confidence:.2f})")
                        return True, confidence
                    else:
                        print(f"   ❌ DETECTED AS NOT COW (confidence: {confidence:.2f})")
                        return False, confidence
            
            print("   ❌ No detection results")
            return False, 0.0
        except Exception as e:
            print(f"❌ Cow detection error: {e}")
            traceback.print_exc()
            return False, 0.0
    
    def detect_view(self, image):
        """Detect which side of the cow using YOLO sides.pt"""
        if not self.models.get('view_detector'):
            print("⚠️ View detector not loaded")
            return None
        
        try:
            results = self.models['view_detector'](image)
            for result in results:
                probs = result.probs
                if probs:
                    top_idx = probs.top1
                    confidence = float(probs.top1conf)
                    class_names = self.models['view_detector'].names
                    class_name = class_names.get(top_idx, "").lower()
                    
                    print(f"\n🔍 VIEW DETECTOR RESULTS:")
                    print(f"   Detected: {class_name} (index: {top_idx})")
                    print(f"   Confidence: {confidence:.2f}")
                    
                    # Map class name/index to view
                    if 'front' in class_name:
                        return 'front'
                    elif 'back' in class_name or 'rear' in class_name:
                        return 'back'
                    elif 'left' in class_name:
                        return 'left'
                    elif 'right' in class_name:
                        return 'right'
                    else:
                        # Fallback by index - adjust based on your model
                        if top_idx == 0:
                            return 'back'
                        elif top_idx == 1:
                            return 'front'
                        elif top_idx == 2:
                            return 'left'
                        elif top_idx == 3:
                            return 'right'
            return None
        except Exception as e:
            print(f"❌ View detection error: {e}")
            traceback.print_exc()
            return None
    
    def detect_breed(self, image):
        """Detect breed using YOLO breed.pt"""
        if not self.models.get('breed_detector'):
            print("⚠️ Breed detector not loaded")
            return None
        
        try:
            results = self.models['breed_detector'](image)
            for result in results:
                probs = result.probs
                if probs:
                    top_idx = probs.top1
                    confidence = float(probs.top1conf)
                    class_names = self.models['breed_detector'].names
                    class_name = class_names.get(top_idx, "").lower()
                    
                    print(f"\n🔍 BREED DETECTOR RESULTS:")
                    print(f"   Detected: {class_name} (index: {top_idx})")
                    print(f"   Confidence: {confidence:.2f}")
                    
                    # Map class name/index to breed
                    if 'brahman' in class_name:
                        return 'Brahman'
                    elif 'holstein' in class_name:
                        return 'Holstein'
                    elif 'native' in class_name:
                        return 'Native'
                    else:
                        # Fallback by index - adjust based on your model
                        if top_idx == 0:
                            return 'Brahman'
                        elif top_idx == 1:
                            return 'Holstein'
                        elif top_idx == 2:
                            return 'Native'
            return None
        except Exception as e:
            print(f"❌ Breed detection error: {e}")
            traceback.print_exc()
            return None
    
    # ===== Gender detection using Gender.pt =====
    def detect_gender_yolo(self, image):
        """
        Detect gender using YOLO Gender.pt
        Assumes model classes: {0: 'male', 1: 'female'} or similar
        """
        if not self.models.get('gender_detector'):
            print("⚠️ Gender detector not loaded")
            return None, 0.0
        
        try:
            results = self.models['gender_detector'](image)
            for result in results:
                probs = result.probs
                if probs:
                    top_idx = probs.top1
                    confidence = float(probs.top1conf)
                    class_names = self.models['gender_detector'].names
                    class_name = class_names.get(top_idx, "").lower()
                    
                    print(f"\n🔍 GENDER DETECTOR RESULTS:")
                    print(f"   Detected: {class_name} (index: {top_idx})")
                    print(f"   Confidence: {confidence:.2f}")
                    
                    # Map class name/index to gender
                    if 'male' in class_name:
                        return 'male', confidence
                    elif 'female' in class_name:
                        return 'female', confidence
                    else:
                        # Fallback by index
                        print(f"   ⚠️ Unknown class name: '{class_name}', using index mapping")
                        if top_idx == 0:
                            return 'male', confidence
                        elif top_idx == 1:
                            return 'female', confidence
            
            return None, 0.0
        except Exception as e:
            print(f"❌ Gender detection error: {e}")
            traceback.print_exc()
            return None, 0.0
    
    # ===== Gender detection with fallback =====
    def detect_gender(self, image, view, breed):
        """
        Enhanced gender detection using multiple methods:
        1. YOLO Gender.pt (primary)
        2. View-based heuristics (secondary)
        3. Breed-based heuristics (tertiary)
        """
        # Try YOLO gender detector first (if available)
        yolo_gender, yolo_confidence = self.detect_gender_yolo(image)
        
        if yolo_gender:
            print(f"\n⚥ YOLO Gender detection: {yolo_gender} (confidence: {yolo_confidence:.2f})")
            return yolo_gender, yolo_confidence
        
        # Fallback to heuristics if YOLO fails
        print("\n⚥ YOLO gender detection failed, using heuristics...")
        
        # Heuristic 1: Based on view (back/side views can show udders/sheath)
        if view in ['back', 'left', 'right']:
            # In farming context, most cows in these views are female
            return 'female', 0.65
        
        # Heuristic 2: Based on breed (dairy breeds are often female)
        if breed == 'Holstein':
            return 'female', 0.60
        elif breed == 'Brahman':
            # Brahman can be both, default to unknown
            return 'unknown', 0.50
            
        return 'unknown', 0.50
    
    def generate_physical_description(self, image, breed, gender, view):
        """
        Generate accurate physical description using BLIP with cow-focused prompts
        and post-processing to ensure it describes the cow's physique
        """
        try:
            if self.models.get('blip') and self.models.get('processor'):
                # Create specific prompts for physical characteristics
                prompts = [
                    f"a {breed} cow, {view} view, {gender}, detailed physical description, coat color, body structure",
                    f"physical characteristics of a {breed} cow showing {view} view, {gender}",
                    f"close up of a {breed} cow's body, {view} angle, {gender}, focusing on physique"
                ]
                
                best_description = None
                highest_quality = 0
                
                for prompt in prompts:
                    # Process image with prompt
                    inputs = self.models['processor'](image, prompt, return_tensors="pt")
                    
                    # Generate caption with specific parameters for physical details
                    out = self.models['blip'].generate(
                        **inputs,
                        max_length=60,
                        min_length=20,
                        num_beams=5,
                        temperature=0.6,
                        repetition_penalty=1.2,
                        length_penalty=1.0
                    )
                    
                    # Decode the caption
                    caption = self.models['processor'].decode(out[0], skip_special_tokens=True)
                    
                    # Clean up caption
                    caption = caption.replace(prompt, "").strip()
                    caption = caption.strip().capitalize()
                    if not caption.endswith('.'):
                        caption += '.'
                    
                    # Quality check - prefer descriptions that mention physical features
                    quality_score = 0
                    physical_keywords = ['coat', 'color', 'body', 'size', 'large', 'small', 
                                       'muscular', 'lean', 'hump', 'ears', 'horns', 'neck',
                                       'shoulders', 'legs', 'frame', 'build', 'stature',
                                       'hide', 'skin', 'black', 'white', 'brown', 'grey',
                                       'spotted', 'pattern', 'markings']
                    
                    for keyword in physical_keywords:
                        if keyword in caption.lower():
                            quality_score += 1
                    
                    # Avoid generic descriptions
                    generic_keywords = ['person', 'man', 'woman', 'standing', 'field', 'grass']
                    for keyword in generic_keywords:
                        if keyword in caption.lower():
                            quality_score -= 2
                    
                    if quality_score > highest_quality:
                        highest_quality = quality_score
                        best_description = caption
                
                if best_description and highest_quality > 0:
                    # Enhance description with breed-specific details if missing
                    if breed.lower() not in best_description.lower():
                        best_description = f"{breed} cow: {best_description}"
                    
                    # Ensure it mentions gender if missing
                    if gender not in best_description.lower() and gender != 'unknown':
                        gender_word = 'female' if gender == 'female' else 'male'
                        if gender_word not in best_description.lower():
                            best_description = best_description.replace('cow', f'{gender_word} cow')
                    
                    print(f"\n✅ Enhanced physical description: '{best_description}'")
                    print(f"   Quality score: {highest_quality}")
                    
                    return f"{view.upper()}:\n{best_description}"
                else:
                    print("⚠️ Generated description too generic, using template")
                    return None
            else:
                return None
                
        except Exception as e:
            print(f"⚠️ BLIP generation error: {e}")
            traceback.print_exc()
            return None
    
    def consolidate_multi_view_analysis(self, analyses_dict):
        """Consolidate multiple view analyses"""
        if not analyses_dict:
            return None
        
        breed_results = []
        gender_results = []
        
        for view, analysis in analyses_dict.items():
            if analysis:
                breed_results.append(analysis.get('breed', {}))
                gender_results.append(analysis.get('gender', {}))
        
        # Get most common
        breed_votes = {}
        gender_votes = {}
        
        for b in breed_results:
            name = b.get('name', 'Unknown')
            breed_votes[name] = breed_votes.get(name, 0) + 1
        
        for g in gender_results:
            gender = g.get('gender', 'Unknown')
            gender_votes[gender] = gender_votes.get(gender, 0) + 1
        
        final_breed = max(breed_votes.items(), key=lambda x: x[1])[0] if breed_votes else 'Unknown'
        final_gender = max(gender_votes.items(), key=lambda x: x[1])[0] if gender_votes else 'Unknown'
        
        return {
            'breed': {
                'name': final_breed,
                'confidence': 0.85,
                'votes': breed_votes.get(final_breed, 0)
            },
            'gender': {
                'gender': final_gender,
                'confidence': 0.80,
                'votes': gender_votes.get(final_gender, 0)
            },
            'view_count': len(analyses_dict)
        }
    
    def _get_characteristics(self, breed, gender):
        """Get breed characteristics (fallback only)"""
        try:
            data = self.analyzer.breeds_data.get("breeds", {})
            if breed in data:
                if gender in data[breed]:
                    return data[breed][gender]
                elif 'female' in data[breed]:
                    return data[breed]['female']
            return {
                'size': 'large',
                'hump': 'moderate',
                'neck': 'moderately thick',
                'shoulders': 'rounded',
                'ears': 'medium-length',
                'horns': 'small',
                'color': 'light grey',
                'genitalia': 'udders visible',
                'behavior': 'calm'
            }
        except:
            return self._default_characteristics()
    
    def _default_characteristics(self):
        return {
            'size': 'large',
            'hump': 'moderate',
            'neck': 'moderately thick',
            'shoulders': 'rounded',
            'ears': 'medium-length',
            'horns': 'small',
            'color': 'light grey',
            'genitalia': 'udders visible',
            'behavior': 'calm'
        }


# ===== EXAMPLE USAGE =====
if __name__ == "__main__":
    # Example of how to use the new segmentation features
    import tkinter as tk
    from tkinter import filedialog
    
    def select_image():
        root = tk.Tk()
        root.withdraw()
        file_path = filedialog.askopenfilename(
            title="Select Cow Image",
            filetypes=[("Image Files", "*.jpg *.jpeg *.png")]
        )
        return file_path
    
    # Initialize engine
    engine = CowAIEngine()
    
    # Select image
    image_path = select_image()
    if not image_path:
        print("No image selected.")
        exit()
    
    # Load image
    image = cv2.imread(image_path)
    if image is None:
        print("Failed to load image")
        exit()
    
    # Analyze with outline extraction
    print("\n🔍 Analyzing with outline extraction...")
    result = engine.analyze_single_image(image, extract_outline=True)
    
    if result['is_cow']:
        print(f"\n✅ Analysis complete!")
        print(f"   Breed: {result['breed']}")
        print(f"   Gender: {result['gender']}")
        print(f"\n📝 Description:\n{result['description']}")
        
        # Show outlined image if available
        if result.get('outlined_image_base64'):
            print(f"\n📊 Found {result.get('contour_count', 0)} contours")
            print(f"✅ Outline generated as base64 (ready for web display)")
            
            # Show image using OpenCV
            if result.get('outlined_image_base64'):
                # Extract base64 data and display
                import base64
                img_data = result['outlined_image_base64'].split(',')[1]
                img_bytes = base64.b64decode(img_data)
                nparr = np.frombuffer(img_bytes, np.uint8)
                img = cv2.imdecode(nparr, cv2.IMREAD_COLOR)
                engine.show_image_scaled("Cow Outline with Bounding Box", img)
            
            # Ask user if outline is correct
            while True:
                answer = input("\nIs the outline correct? (yes/no): ").strip().lower()
                if answer == "yes":
                    if result.get('cropped_image_base64'):
                        print(f"✅ Cropped cow image also available in base64 format")
                        saved_path = engine.save_processed_image(
                            result['cropped_image_base64'], 
                            image_path
                        )
                        print(f"✅ Cropped cow saved to: {saved_path}")
                        
                        # Also save the outlined image
                        if result.get('outlined_image_base64'):
                            outline_path = engine.save_processed_image(
                                result['outlined_image_base64'],
                                image_path,
                                suffix="_outlined"
                            )
                            print(f"✅ Outlined image saved to: {outline_path}")
                    break
                elif answer == "no":
                    print("❌ Outline rejected")
                    break
                else:
                    print("Please type yes or no.")
            
            cv2.waitKey(0)
            cv2.destroyAllWindows()
    else:
        print(f"\n❌ Not a cow: {result['description']}")