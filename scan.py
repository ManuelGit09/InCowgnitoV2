import cv2
import json
import requests
import base64
from datetime import datetime
import numpy as np
import tkinter as tk
from tkinter import ttk, messagebox, filedialog
from PIL import Image, ImageTk, ImageDraw, ImageFont
import threading
import queue
import os
import time
import re
import sys
import pandas as pd
import google.generativeai as genai

# ReportLab imports
try:
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import cm
    from reportlab.pdfgen import canvas
    from reportlab.lib.colors import Color, black, white
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    REPORTLAB_AVAILABLE = True
except ImportError:
    REPORTLAB_AVAILABLE = False
    print("⚠️  ReportLab not installed - PDF generation will be disabled")
    print("   Install with: pip install reportlab")


class SettingsManager:
    """Manage application settings"""
    def __init__(self):
        self.settings_file = 'scanner_settings.json'
        self.default_settings = {
            'default_camera_index': 0,
            'image_quality': 85,
            'auto_scan_delay': 0,
            'output_folder': 'generated_pdfs',  # Changed to local folder
            'auto_open_pdf': True,
            'enable_sounds': False,
            'enable_preview': True,
            'backup_enabled': True,
            'theme': 'light',
            # BORDER CUSTOMIZATION SETTINGS
            'border_thickness': 2,
            'ownership_border_top': 15,
            'ownership_border_bottom': 15,
            'ownership_border_left': 15,
            'ownership_border_right': 15,
            'transfer_border_top': 60,
            'transfer_border_bottom': 60,
            'transfer_border_left': 10,
            'transfer_border_right': 10,
            'border_color': '#800000'
        }
        self.settings = self.load_settings()
    
    def load_settings(self):
        """Load settings from file"""
        if os.path.exists(self.settings_file):
            try:
                with open(self.settings_file, 'r') as f:
                    loaded_settings = json.load(f)
                    # Merge with defaults, prioritizing loaded settings
                    return {**self.default_settings, **loaded_settings}
            except:
                return self.default_settings.copy()
        return self.default_settings.copy()
    
    def save_settings(self):
        """Save settings to file"""
        with open(self.settings_file, 'w') as f:
            json.dump(self.settings, f, indent=2)
    
    def get(self, key, default=None):
        """Get setting value"""
        return self.settings.get(key, default)
    
    def set(self, key, value):
        """Set setting value"""
        self.settings[key] = value
        self.save_settings()


class DocumentScannerOCR:
    def __init__(self, primary_api_key):
        # API Keys - primary and backup
        self.primary_api_key = primary_api_key
        self.backup_api_key = "AIzaSyAVM3Ac9vHtwhnmiZsIXeRXFEPbyN6J9GU"
        
        # Start with primary key
        self.current_api_key = primary_api_key
        self.key_switched = False
        
        # Configure Gemini
        genai.configure(api_key=primary_api_key)
        self.gemini_model = genai.GenerativeModel("gemini-2.5-flash")
        
        self.current_doc_type = None
        self.cap = None
        self.selected_camera_index = 0
        self.captured_image = None
        self.is_captured = False
        self.captured_image_path = None
        
        # For PDF Preview
        self.extracted_data_for_preview = None
        self.pdf_preview_image = None
        
        # Initialize settings
        self.settings = SettingsManager()
        
        # Statistics
        self.scan_count = 0
        self.successful_scans = 0
        
        # Create output folders
        self.create_output_folders()
    
    def create_output_folders(self):
        """Create all necessary output folders"""
        folders = [
            "taken_pictures",
            "scan_results",
            "captured_certificates",
            "generated_pdfs",  # Changed from processed_certificates
            "exports",
            "backups"
        ]
        
        for folder in folders:
            os.makedirs(folder, exist_ok=True)
    
    def _switch_to_backup_key(self):
        """Switch to backup API key"""
        if not self.key_switched:
            print("⚠️ Primary API key quota/rate limit reached. Switching to backup key...")
            self.current_api_key = self.backup_api_key
            
            # Reconfigure Gemini with backup key
            genai.configure(api_key=self.backup_api_key)
            self.gemini_model = genai.GenerativeModel("gemini-2.5-flash")
            
            self.key_switched = True
            print("✅ Switched to backup API key")
        return self.key_switched
    
    def initialize_camera(self, camera_index=None):
        """Initialize webcam with USB webcam priority"""
        if self.cap:
            self.cap.release()
            self.cap = None
        
        # Try indices in this order (USB webcams often start at 1 or 2)
        camera_indices_to_try = [1, 2, 0, 3, 4]
        
        print("🔍 Searching for camera...")
        
        for idx in camera_indices_to_try:
            try:
                print(f"  Trying index {idx}...")
                self.cap = cv2.VideoCapture(idx)
                
                if self.cap.isOpened():
                    # Test if we can actually get a frame
                    ret, frame = self.cap.read()
                    if ret and frame is not None:
                        h, w = frame.shape[:2]
                        print(f"✅ CAMERA FOUND: Index {idx}")
                        print(f"   Resolution: {w}x{h}")
                        
                        self.selected_camera_index = idx
                        
                        # Set optimal settings
                        self.cap.set(cv2.CAP_PROP_FRAME_WIDTH, 1280)
                        self.cap.set(cv2.CAP_PROP_FPS, 30)
                        
                        time.sleep(0.5)
                        return True
                    else:
                        self.cap.release()
                        self.cap = None
            except Exception as e:
                if self.cap:
                    self.cap.release()
                    self.cap = None
        
        print("❌ No cameras found at all")
        return False
    
    def stop_camera(self):
        """Explicitly stop camera feed and release resources - FIXED: Removed cv2.destroyAllWindows()"""
        if self.cap:
            print("🛑 Stopping camera feed...")
            self.cap.release()
            self.cap = None
            # FIXED: Removed cv2.destroyAllWindows() to prevent OpenCV GUI error
            print("✅ Camera stopped and resources released")
            return True
        return False
    
    def take_picture(self):
        """TAKE A PICTURE from camera"""
        if self.cap and self.cap.isOpened():
            ret, frame = self.cap.read()
            if ret:
                # STOP CAMERA IMMEDIATELY AFTER CAPTURE - FIX
                self.stop_camera()
                
                # SAVE THE PICTURE
                self.captured_image = frame.copy()
                self.is_captured = True
                
                # Create pictures folder if not exists
                if not os.path.exists("taken_pictures"):
                    os.makedirs("taken_pictures")
                
                # Save picture with timestamp
                timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
                self.captured_image_path = f"taken_pictures/document_{timestamp}.jpg"
                
                # Save original picture
                cv2.imwrite(self.captured_image_path, frame)
                
                print(f"📸 PICTURE TAKEN AND SAVED: {self.captured_image_path}")
                print("🛑 Camera feed stopped - now displaying captured image only")
                
                return True, frame, self.captured_image_path
        return False, None, None
    
    def upload_picture(self, filepath):
        """Upload existing picture file"""
        try:
            image = cv2.imread(filepath)
            if image is not None:
                # STOP CAMERA IMMEDIATELY ON UPLOAD - FIX
                self.stop_camera()
                
                self.captured_image = image
                self.is_captured = True
                self.captured_image_path = filepath
                print(f"📁 PICTURE UPLOADED: {filepath}")
                print("🛑 Camera feed stopped - now displaying uploaded image only")
                return True, image, filepath
        except:
            pass
        return False, None, None
    
    def reset_captured_state(self):
        """RESET captured state - for Retake/Replace functionality"""
        self.captured_image = None
        self.is_captured = False
        self.captured_image_path = None
        self.extracted_data_for_preview = None
        print("🔄 Captured state reset - ready for new picture")
        return True
    
    def enhance_image(self, image):
        """Enhance image for better viewing"""
        if len(image.shape) == 3:
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        else:
            gray = image
        
        # Apply CLAHE for contrast
        clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
        enhanced = clahe.apply(gray)
        
        # Apply sharpening
        kernel = np.array([[-1, -1, -1],
                          [-1, 9, -1],
                          [-1, -1, -1]])
        sharpened = cv2.filter2D(enhanced, -1, kernel)
        
        return cv2.cvtColor(sharpened, cv2.COLOR_GRAY2BGR)
    
    def extract_certificate_data_targeted(self, image_path):
        """Targeted field extraction based on document type"""
        try:
            img = Image.open(image_path)
            
            if self.current_doc_type == 'A':
                # TYPE A - OWNERSHIP CERTIFICATE SPECIFIC FIELDS
                prompt = """EXTRACT ONLY THESE SPECIFIC FIELDS from this PHILIPPINE CATTLE OWNERSHIP CERTIFICATE:

                IMPORTANT: 
                1. FIRST, LOOK AT THE TOP-RIGHT CORNER OF THE DOCUMENT:
                   - Find the text that says "No." followed by a BTG number (e.g., "No. BTG-1234")
                   - Extract ONLY THE NUMBER part (e.g., "1234") - NOT including "BTG-"
                
                2. THEN extract these other specific fields:

                FOR OWNER INFORMATION:
                1. "Pangalan ng May-ari" or "Name of Owner" or text after "si G." - Look for the owner's full name
                2. "Tirahan" or "Address" or "Nakatira sa" - Look for complete owner address

                FOR CATTLE INFORMATION:
                3. "Uri ng Hayop" or "Type of Cattle" or "Breed" - Look for cattle type/breed
                4. "Kasarian" or "Sex" - Look for male/female or lalaki/babae
                5. "Gulang" or "Age" - Look for age in years (e.g., "2 taon")

                FOR CERTIFICATE DETAILS:
                6. "Petsa" or "Date" - Look for transaction date (e.g., "12/25/2023")

                FOR BRAND INFORMATION:
                7. "Palatandaan ng Bayan" or "Municipality Brand" - Look for brand mark
                8. "Palatandaan ng May-ari" or "Owner Brand" - Look for owner's brand mark

                RETURN JSON FORMAT with EXACTLY these 9 fields:
                {
                    "top_right_btg_number": "extracted BTG NUMBER ONLY (e.g., '1234')",
                    "owner_name": "extracted owner name",
                    "owner_address": "extracted owner address", 
                    "animal_type": "extracted type of cattle/breed",
                    "animal_sex": "extracted sex (Male/Female)",
                    "animal_age": "extracted age with 'taon'",
                    "transaction_date": "extracted transaction date",
                    "municipality_brand": "extracted municipality brand",
                    "owner_brand": "extracted owner brand"
                }

                RULES:
                - For top_right_btg_number: Extract ONLY THE NUMBER after "BTG-" (e.g., "1234")
                - If field not found, use "N/A"
                - Extract EXACT text as written
                - No additional text or explanations
                - Return ONLY the JSON object"""
            
            else:
                # TYPE B - TRANSFER CERTIFICATE SPECIFIC FIELDS  
                prompt = """EXTRACT ONLY THESE SPECIFIC FIELDS from this PHILIPPINE CATTLE TRANSFER CERTIFICATE:

                IMPORTANT: 
                1. FIRST, LOOK AT THE TOP-RIGHT CORNER OF THE DOCUMENT:
                   - Find the text that says "No." followed by a BTG number (e.g., "No. BTG-1234")
                   - Extract ONLY THE NUMBER part (e.g., "1234") - NOT including "BTG-"
                
                2. THEN extract these other specific fields:

                FOR PARTIES INFORMATION:
                1. "Nagbenta" or "Seller" or "Nagbibili" - Look for seller's full name
                2. "Bumili" or "Buyer" or "Bumibili" - Look for buyer's full name
                3. "Tirahan ng Nagbibili" or "Seller Address" - Look for seller's address
                4. "Tirahan ng Bumibili" or "Buyer Address" - Look for buyer's address

                FOR TRANSACTION DETAILS:
                5. "Halaga" or "Price" or "Sa halagang" - Look for purchase amount (numbers)
                6. "Petsa" or "Date" - Look for transfer date

                FOR CATTLE INFORMATION:
                7. "Kasarian" or "Sex" - Look for male/female or lalaki/babae
                8. "Gulang" or "Age" - Look for age in years

                FOR DOCUMENT DETAILS - VERY IMPORTANT RULES FOR ORIGINAL CERTIFICATE NO.:
                9. "Orihinal na Katibayan" or "Original Certificate No." - 
                   - Look for original certificate number
                   - Extract ONLY THE FIRST OCCURRENCE you find
                   - Do NOT extract duplicate values even if same text appears elsewhere
                   - One extraction only for this field
                10. "Petsa ng Orihinal" or "Original Date" - Look for original certificate date
                11. "Lugar ng Pagkakaloob" or "Place of Issuance" - Look for place of issuance

                RETURN JSON FORMAT with EXACTLY these 12 fields:
                {
                    "top_right_btg_number": "extracted BTG NUMBER ONLY (e.g., '1234')",
                    "seller_name": "extracted seller name",
                    "buyer_name": "extracted buyer name",
                    "seller_address": "extracted seller address",
                    "buyer_address": "extracted buyer address",
                    "purchase_price": "extracted price amount",
                    "transfer_date": "extracted transfer date",
                    "animal_sex": "extracted sex (Male/Female)",
                    "animal_age": "extracted age with 'taon'",
                    "original_certificate_no": "extracted original certificate number (FIRST OCCURRENCE ONLY)",
                    "original_certificate_date": "extracted original certificate date",
                    "place_of_issuance": "extracted place of issuance"
                }

                CRITICAL RULES FOR ORIGINAL_CERTIFICATE_NO:
                - Extract ONLY THE FIRST TIME you find this field
                - If the same number appears multiple times, use ONLY THE FIRST ONE
                - One extraction, one autofill - do not duplicate
                - Ignore any subsequent occurrences of the same value

                GENERAL RULES:
                - For top_right_btg_number: Extract ONLY THE NUMBER after "BTG-" (e.g., "1234")
                - If field not found, use "N/A"
                - For price: extract numbers only (e.g., "15000")
                - Extract EXACT text as written
                - No additional text or explanations
                - Return ONLY the JSON object"""
            
            # Try to get response
            start_time = time.time()
            try:
                response = self.gemini_model.generate_content([prompt, img])
            except Exception as e:
                error_msg = str(e).lower()
                quota_errors = ['quota', 'exceeded', 'rate limit', '429', 'insufficient', 'credit']
                if any(error_term in error_msg for error_term in quota_errors):
                    print(f"❌ Gemini API error (quota/rate limit): {error_msg}")
                    
                    # Try switching to backup key
                    if not self.key_switched:
                        if self._switch_to_backup_key():
                            print("🔄 Retrying with backup API key...")
                            response = self.gemini_model.generate_content([prompt, img])
                        else:
                            return {"success": False, "error": "API quota/rate limit exceeded for both keys"}
                    else:
                        return {"success": False, "error": "API quota/rate limit exceeded for both keys"}
                else:
                    return {"success": False, "error": f"Failed to extract data: {str(e)}"}
            
            processing_time = time.time() - start_time
            print(f"🤖 AI Response received in {processing_time:.2f} seconds, processing...")
            
            # Clean and parse JSON response
            data = self._clean_json_response(response.text, self.current_doc_type)
            
            if data and "error" not in data:
                # Store for preview
                self.extracted_data_for_preview = data
                return {"success": True, "data": data, "processing_time": processing_time}
            else:
                return {"success": False, "error": "Failed to parse JSON"}
               
        except Exception as e:
            return {"success": False, "error": f"Failed to extract data: {str(e)}"}
    
    def _clean_json_response(self, text, doc_type):
        """Clean and parse JSON response for specific document type"""
        try:
            # Remove markdown code blocks
            text = re.sub(r'```json\s*|```\s*', '', text)
            text = re.sub(r'^\s*json\s*', '', text, flags=re.IGNORECASE)
            
            # Find JSON object
            json_match = re.search(r'\{[\s\S]*\}', text)
            if json_match:
                data = json.loads(json_match.group())
                
                # Validate and clean data based on document type
                if doc_type == 'A':
                    data = self._clean_type_a_data(data)
                else:
                    data = self._clean_type_b_data(data)
                
                # Ensure top_right_btg_number exists and contains ONLY NUMBERS
                if "top_right_btg_number" not in data or data["top_right_btg_number"] == "N/A":
                    if doc_type == 'A':
                        timestamp = datetime.now().strftime("%Y%m%d%H%M")
                        data["top_right_btg_number"] = timestamp[-6:]  # Last 6 digits
                    else:
                        timestamp = datetime.now().strftime("%Y%m%d%H%M")
                        data["top_right_btg_number"] = timestamp[-6:]  # Last 6 digits
                
                # Print extracted data
                print("\n📋 EXTRACTED DATA:")
                for key, value in data.items():
                    print(f"  {key}: {value}")
                
                return data
        except Exception as e:
            print(f"❌ JSON parsing error: {e}")
        
        # Return default data structure if parsing fails
        if doc_type == 'A':
            return self._get_default_type_a_data()
        else:
            return self._get_default_type_b_data()
    
    def _clean_type_a_data(self, data):
        """Clean Type A (Ownership) data"""
        required_fields = [
            "top_right_btg_number", "owner_name", "owner_address", 
            "animal_type", "animal_sex", "animal_age",
            "transaction_date", "municipality_brand", "owner_brand"
        ]
        
        # Ensure all fields exist
        for field in required_fields:
            if field not in data:
                data[field] = "N/A"
            elif isinstance(data[field], str):
                data[field] = data[field].strip()
                if not data[field] or data[field].lower() in ['', 'none', 'null', 'n/a', 'na', 'not found', 'not available']:
                    data[field] = "N/A"
        
        # **PINAKA IMPORTANTE: Clean top_right_btg_number - NUMBERS LANG**
        if data["top_right_btg_number"] != "N/A":
            # Extract just the NUMBERS after BTG (e.g., "1234" from "BTG-1234")
            btg_match = re.search(r'BTG[-\s]?(\d+[-\s]?\d*)', data["top_right_btg_number"], re.IGNORECASE)
            if btg_match:
                # Get only the number part, remove any dashes or spaces
                numbers_only = re.sub(r'[^\d]', '', btg_match.group(1))
                data["top_right_btg_number"] = numbers_only
            else:
                # If no BTG pattern, try to extract any numbers
                numbers_only = re.sub(r'[^\d]', '', data["top_right_btg_number"])
                if numbers_only:
                    data["top_right_btg_number"] = numbers_only
        
        # Clean specific fields
        if data["animal_type"] != "N/A":
            # Capitalize first letter
            data["animal_type"] = data["animal_type"].strip()
        
        if data["animal_sex"] != "N/A":
            if "lalaki" in data["animal_sex"].lower() or "male" in data["animal_sex"].lower():
                data["animal_sex"] = "Male"
            elif "babae" in data["animal_sex"].lower() or "female" in data["animal_sex"].lower():
                data["animal_sex"] = "Female"
        
        if data["animal_age"] != "N/A" and "taon" not in data["animal_age"].lower():
            data["animal_age"] = f"{data['animal_age']} taon"
        
        # Format date if possible
        if data["transaction_date"] != "N/A":
            date_match = re.search(r'(\d{1,2}[/-]\d{1,2}[/-]\d{2,4})', data["transaction_date"])
            if date_match:
                data["transaction_date"] = date_match.group(0)
        
        return data
    
    def _clean_type_b_data(self, data):
        """Clean Type B (Transfer) data"""
        required_fields = [
            "top_right_btg_number", "seller_name", "buyer_name", "seller_address", "buyer_address",
            "purchase_price", "transfer_date", "animal_sex", "animal_age",
            "original_certificate_no", "original_certificate_date", "place_of_issuance"
        ]
        
        # Ensure all fields exist
        for field in required_fields:
            if field not in data:
                data[field] = "N/A"
            elif isinstance(data[field], str):
                data[field] = data[field].strip()
                if not data[field] or data[field].lower() in ['', 'none', 'null', 'n/a', 'na', 'not found', 'not available']:
                    data[field] = "N/A"
        
        # **PINAKA IMPORTANTE: Clean top_right_btg_number - NUMBERS LANG**
        if data["top_right_btg_number"] != "N/A":
            # Extract just the NUMBERS after BTG (e.g., "1234" from "BTG-1234")
            btg_match = re.search(r'BTG[-\s]?(\d+[-\s]?\d*)', data["top_right_btg_number"], re.IGNORECASE)
            if btg_match:
                # Get only the number part, remove any dashes or spaces
                numbers_only = re.sub(r'[^\d]', '', btg_match.group(1))
                data["top_right_btg_number"] = numbers_only
            else:
                # If no BTG pattern, try to extract any numbers
                numbers_only = re.sub(r'[^\d]', '', data["top_right_btg_number"])
                if numbers_only:
                    data["top_right_btg_number"] = numbers_only
        
        # Clean specific fields
        if data["animal_sex"] != "N/A":
            if "lalaki" in data["animal_sex"].lower() or "male" in data["animal_sex"].lower():
                data["animal_sex"] = "Male"
            elif "babae" in data["animal_sex"].lower() or "female" in data["animal_sex"].lower():
                data["animal_sex"] = "Female"
        
        if data["animal_age"] != "N/A" and "taon" not in data["animal_age"].lower():
            data["animal_age"] = f"{data['animal_age']} taon"
        
        # Clean price field - PESO SIGN
        if data["purchase_price"] != "N/A":
            # Extract numbers only
            price_match = re.search(r'(\d[\d,\.]*)', data["purchase_price"])
            if price_match:
                price_clean = price_match.group(0).replace(',', '')
                # Ensure it has peso sign for display
                data["purchase_price"] = price_clean
        
        # **CRITICAL: Extract certificate number - FIRST OCCURRENCE ONLY**
        if data["original_certificate_no"] != "N/A":
            # Remove any duplicate mentions by taking only the first valid pattern found
            cert_text = data["original_certificate_no"]
            
            # Split by common separators that might indicate duplicates
            separators = [';', '|', '/', '\\', 'at', 'and', ',', 'o']
            for sep in separators:
                if sep in cert_text.lower():
                    # Take only the first part before separator
                    cert_text = cert_text.split(sep)[0].strip()
                    break
            
            # Extract BTG pattern (FIRST ONE ONLY)
            cert_match = re.search(r'(BTG[-\s]?\d+)', cert_text, re.IGNORECASE)
            if cert_match:
                data["original_certificate_no"] = cert_match.group(0).upper()
            else:
                # If no BTG pattern, clean the text
                data["original_certificate_no"] = cert_text.strip()
                
                # Ensure we don't have duplicate values
                # Remove any text that looks like repetition
                if len(data["original_certificate_no"]) > 20:
                    # If too long, might contain duplicates
                    parts = re.split(r'[\s,;|/]+', data["original_certificate_no"])
                    if parts:
                        data["original_certificate_no"] = parts[0]
        
        # Format dates
        for date_field in ["transfer_date", "original_certificate_date"]:
            if data[date_field] != "N/A":
                date_match = re.search(r'(\d{1,2}[/-]\d{1,2}[/-]\d{2,4})', data[date_field])
                if date_match:
                    data[date_field] = date_match.group(0)
        
        # Clean place of issuance
        if data["place_of_issuance"] != "N/A":
            # Capitalize properly
            data["place_of_issuance"] = data["place_of_issuance"].strip()
        
        return data
    
    def _get_default_type_a_data(self):
        """Default data for Type A when extraction fails"""
        timestamp = datetime.now().strftime("%Y%m%d%H%M")
        return {
            "top_right_btg_number": timestamp[-6:],  # Last 6 digits only
            "owner_name": "N/A",
            "owner_address": "N/A",
            "animal_type": "MALAKING BAKA",
            "animal_sex": "N/A",
            "animal_age": "N/A",
            "transaction_date": "N/A",
            "municipality_brand": "N/A",
            "owner_brand": "N/A"
        }
    
    def _get_default_type_b_data(self):
        """Default data for Type B when extraction fails"""
        timestamp = datetime.now().strftime("%Y%m%d%H%M")
        return {
            "top_right_btg_number": timestamp[-6:],  # Last 6 digits only
            "seller_name": "N/A",
            "buyer_name": "N/A",
            "seller_address": "N/A",
            "buyer_address": "N/A",
            "purchase_price": "N/A",
            "transfer_date": "N/A",
            "animal_sex": "N/A",
            "animal_age": "N/A",
            "original_certificate_no": f"BTG-{timestamp[-6:]}",
            "original_certificate_date": "N/A",
            "place_of_issuance": "Municipality of Padre Garcia, Batangas"
        }
    
    def prepare_for_ocr(self, image):
        """Prepare image for better text recognition"""
        if len(image.shape) == 3:
            gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        else:
            gray = image
        
        # Resize if too small
        height, width = gray.shape
        if width < 800:
            scale = 800 / width
            new_width = 800
            new_height = int(height * scale)
            gray = cv2.resize(gray, (new_width, new_height))
        
        # Apply CLAHE for contrast
        clahe = cv2.createCLAHE(clipLimit=3.0, tileGridSize=(8, 8))
        enhanced = clahe.apply(gray)
        
        # Denoise
        denoised = cv2.fastNlMeansDenoising(enhanced, None, 10, 7, 21)
        
        # Binarization for text
        _, binary = cv2.threshold(denoised, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
        
        # Convert back to BGR for display
        return cv2.cvtColor(binary, cv2.COLOR_GRAY2BGR)
    
    def scan_picture(self):
        """SCAN THE TAKEN PICTURE for text"""
        if not self.is_captured or self.captured_image is None:
            return {
                "error": "NO_PICTURE",
                "message": "Take a picture first or upload a picture file!"
            }
        
        if not self.current_doc_type:
            return {
                "error": "NO_DOC_TYPE",
                "message": "Select document type first (A or B)!"
            }
        
        try:
            start_time = time.time()
            print("="*60)
            print("🔍 STARTING PICTURE SCAN...")
            print(f"📁 Picture: {self.captured_image_path}")
            print(f"📄 Document Type: {self.current_doc_type}")
            print("="*60)
            
            # Create scan results folder
            if not os.path.exists("scan_results"):
                os.makedirs("scan_results")
            
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            
            # 1. Prepare image for OCR
            print("1. Preparing image for text reading...")
            ocr_image = self.prepare_for_ocr(self.captured_image)
            
            # Save prepared image
            prepared_path = f"scan_results/prepared_{timestamp}.jpg"
            cv2.imwrite(prepared_path, ocr_image)
            
            # 2. Extract data using TARGETED extraction
            print("2. AI is EXTRACTING SPECIFIC FIELDS from picture...")
            extracted_data = self.extract_certificate_data_targeted(self.captured_image_path)
            
            processing_time = time.time() - start_time
            
            if not extracted_data.get('success'):
                print("❌ AI couldn't extract targeted fields from picture")
                
                return {
                    "error": "CANT_READ_TEXT",
                    "message": "Cannot extract fields from the picture.",
                    "picture_path": self.captured_image_path,
                    "prepared_image": prepared_path,
                    "processing_time": round(processing_time, 2),
                    "suggestions": [
                        "Take a CLEARER picture with better lighting",
                        "Make sure the document fills the frame",
                        "Avoid shadows and glare",
                        "Hold camera steady",
                        "Try taking the picture again"
                    ]
                }
            
            print(f"✅ AI EXTRACTED TARGETED FIELDS FROM PICTURE")
            
            # 3. Save extracted text
            text_path = f"scan_results/extracted_text_{timestamp}.txt"
            self.save_extracted_text(extracted_data['data'], text_path)
            
            # 4. Generate metadata
            metadata = self.generate_metadata()
            
            # 5. Prepare final result (NO PDF GENERATION HERE!)
            result = {
                "status": "SUCCESS",
                "document_type": self.current_doc_type,
                "document_name": "Ownership Certificate" if self.current_doc_type == 'A' else "Transfer Certificate",
                "scan_timestamp": timestamp,
                "picture_file": self.captured_image_path,
                "prepared_image": prepared_path,
                "extracted_text_file": text_path,
                "extracted_data": extracted_data['data'],
                "metadata": metadata,
                "processing_time": round(processing_time, 2),
                "note": "PDF will be generated ONLY when CONFIRM button is clicked"
            }
            
            print("="*60)
            print("✅ PICTURE SCAN COMPLETED SUCCESSFULLY!")
            print(f"📊 Extracted targeted fields (NO PDF generated yet)")
            print(f"⏱️ Processing time: {processing_time:.2f} seconds")
            print(f"💾 Results saved in scan_results folder")
            print("="*60)
            
            return result
            
        except Exception as e:
            print(f"❌ ERROR during picture scan: {str(e)}")
            import traceback
            traceback.print_exc()
            
            return {
                "error": "SCAN_ERROR",
                "message": f"Error during scanning: {str(e)}",
                "picture_path": self.captured_image_path
            }
    
    def save_extracted_text(self, data, filepath):
        """Save extracted text to a file"""
        try:
            with open(filepath, 'w', encoding='utf-8') as txt_file:
                txt_file.write(f"{'='*60}\n")
                txt_file.write(f"CERTIFICATE EXTRACTED TEXT DATA\n")
                txt_file.write(f"{'='*60}\n\n")
                txt_file.write(f"Extraction Time: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n")
                txt_file.write(f"\n{'='*60}\n")
                txt_file.write(f"EXTRACTED DATA:\n")
                txt_file.write(f"{'='*60}\n\n")
                
                for key, value in data.items():
                    display_key = key.replace('_', ' ').title()
                    txt_file.write(f"{display_key}: {value}\n")
                
                txt_file.write(f"\n{'='*60}\n")
                txt_file.write("END OF EXTRACTED DATA\n")
                txt_file.write(f"{'='*60}\n")
            
            print(f"✅ Text saved: {filepath}")
            return filepath
            
        except Exception as e:
            print(f"❌ Error saving text file: {e}")
            return None
    
    def generate_ownership_certificate(self, extracted_data):
        """Generate Ownership Certificate PDF - FIXED: Save to local folder"""
        if not REPORTLAB_AVAILABLE:
            print("❌ ReportLab not installed - PDF generation disabled")
            return None
            
        try:
            # Create PDF filename
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            owner = extracted_data.get('owner_name', 'N/A').replace('N/A', 'Unknown')
            
            # Save to local generated_pdfs folder instead of user-specific path
            pdf_filename = f"KATIBAYAN_PAGMAMAYARI_{owner}_{timestamp}.pdf"
            target_folder = "generated_pdfs"  # Local folder
            
            # Siguraduhin na may folder
            os.makedirs(target_folder, exist_ok=True)
            pdf_path = os.path.join(target_folder, pdf_filename)
            
            # Get data from extracted information
            owner_name = extracted_data.get('owner_name', 'N/A')
            owner_address = extracted_data.get('owner_address', 'N/A')
            transaction_date = extracted_data.get('transaction_date', 'N/A')
            animal_type = extracted_data.get('animal_type', 'N/A')
            animal_sex = extracted_data.get('animal_sex', 'N/A')
            animal_age = extracted_data.get('animal_age', 'N/A')
            top_right_btg_number = extracted_data.get('top_right_btg_number', 'N/A')
            municipality_brand = extracted_data.get('municipality_brand', 'N/A')
            owner_brand = extracted_data.get('owner_brand', 'N/A')
            
            # **IMPORTANTE: BTG NUMBER ONLY - NUMBERS LANG**
            btg_display = top_right_btg_number
            if btg_display == "N/A":
                btg_display = timestamp[-6:]  # Last 6 digits
            
            # Generate PDF
            pdf = canvas.Canvas(pdf_path, pagesize=A4)
            width, height = A4
            
            # Colors - Updated to formal maroon scheme
            maroon_color = Color(0.435, 0.059, 0.059)  # #6F0F0F - Dark maroon
            black_color = Color(0, 0, 0)
            
            # White background
            pdf.setFillColor(white)
            pdf.rect(0, 0, width, height, fill=1, stroke=0)
            
            # ================== HEADER SECTION - NASA PINAKATAAS ==================
            # ========== FIX: MOVE HEADER TEXT INSIDE BORDER ==========
            # Adjust header_y to be INSIDE the border (moved down by 40 pixels)
            header_y_offset = 0.8*cm  # Moved down from 0.5*cm and 0.8*cm to 0.8*cm and 1.1*cm
            
            # Left-aligned text (Accountable Form No. 52 and Revised January 1992) - MOVED DOWN
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 10)
            pdf.drawString(1.2*cm, height-2*cm, "Accountable Form No. 52")
            pdf.drawString(1.2*cm, height-2.5*cm, "Revised January 1992")
            
            # Right-aligned text (ORIGINAL and BTG number only) - MOVED DOWN
            pdf.drawRightString(width-1.2*cm, height-2*cm, "ORIGINAL")
            pdf.drawRightString(width-1.2*cm, height-2.5*cm, f"No. {btg_display}")
            
            # Add spacing after header
            header_bottom = height - 1.5*cm
            
            # ================== BORDER SECTION - THICKER BORDER ==================
            # Adjust border upward so it doesn't overlap header text
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(3.0)  # THICKER BORDER - changed from 0.5 to 3.0
            pdf.rect(1*cm, 1*cm, width-2*cm, header_bottom-1*cm, stroke=1, fill=0)
            
            # ================== GOVERNMENT HEADER ==================
            # Government header - AFTER the main header
            gov_y = header_bottom - 2.3*cm
            
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 12)
            pdf.drawCentredString(width/2, gov_y, "REPUBLIC OF THE PHILIPPINES")
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawCentredString(width/2, gov_y - 0.5*cm, "PROVINCE OF BATANGAS")
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawCentredString(width/2, gov_y - 1.0*cm, "MUNICIPALITY OF PADRE GARCIA")
            
            # Title
            title_y = gov_y - 2.5*cm
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 14)
            pdf.drawCentredString(width/2, title_y, "KATIBAYAN NG PAGMAMAY-ARI")
            pdf.drawCentredString(width/2, title_y - 0.8*cm, "NG MALALAKING BAKA")
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica-Oblique", 9)
            pdf.drawCentredString(width/2, title_y - 1.3*cm, "(Certificate of Ownership of Large Cattle)")
            
            # ================== SECTION 1: CERTIFICATE DETAILS ==================
            section_y = title_y - 3.0*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, section_y, "I. MGA DETALYE NG SERTIPIKADO (Certificate Details)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, section_y - 0.4*cm, width-2*cm, section_y - 0.4*cm)
            
            # **PETSA - NASA ITAAS NA NG KONTI** at ITINAAS ang text
            date_y = section_y - 0.9*cm
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, date_y, "Petsa (Date):")
            
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            # Underline position
            underline_start = 5.5*cm
            underline_end = 12*cm
            underline_y = date_y - 0.15*cm
            pdf.line(underline_start, underline_y, underline_end, underline_y)
            
            # **AUTO-FILL TEXT - ITINAAS NG KONTI (mas malapit sa underline)**
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(underline_start + 0.3*cm, date_y - 0.15*cm, transaction_date)
            
            # ================== SECTION 2: OWNER INFORMATION ==================
            owner_section_y = date_y - 1.5*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, owner_section_y, "II. MGA IMPORMASYON NG MAY-ARI (Owner Information)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, owner_section_y - 0.4*cm, width-2*cm, owner_section_y - 0.4*cm)
            
            # **PANGALAN**
            name_y = owner_section_y - 0.9*cm
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, name_y, "Pangalan (Name):")
            
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            name_underline_start = 6.5*cm
            name_underline_end = 17*cm
            underline_y = name_y - 0.15*cm
            pdf.line(name_underline_start, underline_y, name_underline_end, underline_y)
            
            # **AUTO-FILL TEXT**
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(name_underline_start + 0.2*cm, name_y - 0.15*cm, owner_name)
            
            # **TIRAHAN**
            address_y = name_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, address_y, "Tirahan (Address):")
            
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = address_y - 0.15*cm
            pdf.line(name_underline_start, underline_y, name_underline_end, underline_y)
            
            # **AUTO-FILL TEXT**
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(name_underline_start + 0.2*cm, address_y - 0.15*cm, owner_address)
            
            # ================== SECTION 3: CATTLE DETAILS ==================
            cattle_section_y = address_y - 1.3*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, cattle_section_y, "III. MGA DETALYE NG HAYOP (Cattle Details)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, cattle_section_y - 0.4*cm, width-2*cm, cattle_section_y - 0.4*cm)
            
            # **LAHAT NG DETALYE NG HAYOP**
            start_y = cattle_section_y - 0.9*cm
            line_start = 10.0*cm
            line_end = 18*cm
            
            # **CONSISTENT SPACING BETWEEN FIELDS**
            field_spacing = 0.8*cm
            
            # **URI NG HAYOP**
            type_y = start_y
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, type_y, "Uri ng Hayop (Type of Cattle):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = type_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            cattle_type = animal_type if animal_type != "N/A" else "MALAKING BAKA"
            pdf.drawString(line_start + 0.2*cm, type_y - 0.1*cm, cattle_type)
            
            # **KASARIAN**
            sex_y = type_y - field_spacing
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, sex_y, "Kasarian (Sex):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = sex_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.2*cm, sex_y - 0.1*cm, animal_sex)
            
            # **GULANG**
            age_y = sex_y - field_spacing
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, age_y, "Gulang (Age):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = age_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.2*cm, age_y - 0.1*cm, animal_age)
            
            # **MUNICIPALITY BRAND**
            brand_y = age_y - field_spacing
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, brand_y, "Palatandaan ng Bayan (Municipality Brand):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = brand_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            brand_text = municipality_brand
            pdf.drawString(line_start + 0.2*cm, brand_y - 0.1*cm, brand_text)
            
            # **OWNER BRAND**
            owner_brand_y = brand_y - field_spacing
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, owner_brand_y, "Palatandaan ng May-ari (Owner Brand):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = owner_brand_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            owner_brand_text = owner_brand
            pdf.drawString(line_start + 0.2*cm, owner_brand_y - 0.1*cm, owner_brand_text)
            
            # ================== SECTION 4: NOTICES ==================
            notice_start_y = owner_brand_y - 2.2*cm
            
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.line(1.5*cm, notice_start_y, width-1.5*cm, notice_start_y)
            
            notice_y = notice_start_y - 1.2*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, notice_y, "IV. MGA PABATID (NOTICES)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, notice_y - 0.4*cm, width-2*cm, notice_y - 0.4*cm)
            
            # Notice text
            notice_start_y = notice_y - 1.2*cm
            
            notice_text = [
                "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
                "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
                "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
                "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
                "Pampangasiwaan)"
            ]
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 9)
            for i, line in enumerate(notice_text):
                pdf.drawString(2.5*cm, notice_start_y - (i * 0.4*cm), line)
            
            # Footer
            current_datetime = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica", 8)
            pdf.drawCentredString(width/2, 1.5*cm, "• Official Document • Municipality of Padre Garcia, Batangas •")
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 8)
            pdf.drawRightString(width-1.2*cm, 1.2*cm, f"Digitized: {current_datetime}")
            
            pdf.showPage()
            pdf.save()
            
            print(f"✅ Ownership PDF generated: {pdf_path}")
            print(f"📋 Top-right BTG (NUMBERS ONLY): {btg_display}")
            return pdf_path
            
        except Exception as e:
            print(f"❌ Error generating ownership PDF: {e}")
            import traceback
            traceback.print_exc()
            return None
    
    def generate_transfer_certificate(self, extracted_data):
        """Generate Transfer Certificate PDF - FIXED: Save to local folder"""
        if not REPORTLAB_AVAILABLE:
            print("❌ ReportLab not installed - PDF generation disabled")
            return None
            
        try:
            # Create PDF filename
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            seller = extracted_data.get('seller_name', 'N/A').replace('N/A', 'Unknown')
            buyer = extracted_data.get('buyer_name', 'N/A').replace('N/A', 'Unknown')
            pdf_filename = f"KATIBAYAN_PAGLILIPAT_{seller}_TO_{buyer}_{timestamp}.pdf"
            
            # Save to local generated_pdfs folder instead of user-specific path
            target_folder = "generated_pdfs"  # Local folder
            
            # Siguraduhin na may folder
            os.makedirs(target_folder, exist_ok=True)
            pdf_path = os.path.join(target_folder, pdf_filename)
            
            # Get data from extracted information
            seller_name = extracted_data.get('seller_name', 'N/A')
            seller_address = extracted_data.get('seller_address', 'N/A')
            buyer_name = extracted_data.get('buyer_name', 'N/A')
            buyer_address = extracted_data.get('buyer_address', 'N/A')
            purchase_price = extracted_data.get('purchase_price', 'N/A')
            transfer_date = extracted_data.get('transfer_date', 'N/A')
            animal_sex = extracted_data.get('animal_sex', 'N/A')
            animal_age = extracted_data.get('animal_age', 'N/A')
            top_right_btg_number = extracted_data.get('top_right_btg_number', 'N/A')
            original_certificate_no = extracted_data.get('original_certificate_no', 'N/A')
            original_certificate_date = extracted_data.get('original_certificate_date', 'N/A')
            place_of_issuance = extracted_data.get('place_of_issuance', 'N/A')
            
            # **IMPORTANTE: BTG NUMBER ONLY - NUMBERS LANG**
            btg_display = top_right_btg_number
            if btg_display == "N/A":
                btg_display = timestamp[-6:]  # Last 6 digits
            
            # Generate PDF
            pdf = canvas.Canvas(pdf_path, pagesize=A4)
            width, height = A4
            
            # Colors - Updated to formal maroon scheme
            maroon_color = Color(0.435, 0.059, 0.059)  # #6F0F0F - Dark maroon
            black_color = Color(0, 0, 0)
            
            # White background
            pdf.setFillColor(white)
            pdf.rect(0, 0, width, height, fill=1, stroke=0)
            
            # ================== HEADER SECTION - NASA PINAKATAAS ==================
            # ========== FIX: MOVE HEADER TEXT INSIDE BORDER ==========
            # Adjust header_y to be INSIDE the border (moved down by 40 pixels)
            header_y_offset = 0.8*cm  # Moved down from 0.5*cm and 0.8*cm to 0.8*cm and 1.1*cm
            
            # Left-aligned text (Accountable Form No. 52 and Revised January 1992) - MOVED DOWN
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 10)
            pdf.drawString(1.2*cm, height-2*cm, "Accountable Form No. 52")
            pdf.drawString(1.2*cm, height-2.5*cm, "Revised January 1992")
            
            # Right-aligned text (ORIGINAL and BTG number only) - MOVED DOWN
            pdf.drawRightString(width-1.2*cm, height-2*cm, "ORIGINAL")
            pdf.drawRightString(width-1.2*cm, height-2.5*cm, f"No. {btg_display}")
            
            # Add spacing after header
            header_bottom = height - 1.5*cm
            
            # ================== BORDER SECTION - THICKER BORDER ==================
            # Adjust border upward so it doesn't overlap header text
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(3.0)  # THICKER BORDER - changed from 0.5 to 3.0
            pdf.rect(1*cm, 1*cm, width-2*cm, header_bottom-1*cm, stroke=1, fill=0)

            # ================== VERTICAL SHIFT OFFSET ==================
            vertical_shift = 1.5*cm  # LAHAT ng text elements ibababa ng 1.5cm
            # ===========================================================
            
            # ================== GOVERNMENT HEADER ==================
            # Government header - AFTER the main header
            gov_y = header_bottom - 2.3*cm
            
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 12)
            pdf.drawCentredString(width/2, gov_y, "REPUBLIC OF THE PHILIPPINES")
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawCentredString(width/2, gov_y - 0.5*cm, "PROVINCE OF BATANGAS")
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawCentredString(width/2, gov_y - 1.0*cm, "MUNICIPALITY OF PADRE GARCIA")
            
            # Title
            title_y = gov_y - 2.5*cm
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 14)
            pdf.drawCentredString(width/2, title_y, "KATIBAYAN NG PAGLILIPAT")
            pdf.drawCentredString(width/2, title_y - 0.6*cm, "NG PAGMAMAY-ARI")
            pdf.drawCentredString(width/2, title_y - 1.2*cm, "NG MALALAKING BAKA")
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica-Oblique", 9)
            pdf.drawCentredString(width/2, title_y - 1.8*cm, "(Certificate of Transfer of Ownership of Large Cattle)")
            
            # ================== SECTION 1: PARTIES INFORMATION ==================
            section_y = title_y - 3.0*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, section_y, "I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, section_y - 0.4*cm, width-2*cm, section_y - 0.4*cm)
            
            # Date field
            date_y = section_y - 0.9*cm
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, date_y, "Petsa (Date):")
            
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            # Underline position
            date_underline_start = 5.5*cm
            date_underline_end = 10*cm
            underline_y = date_y - 0.15*cm
            pdf.line(date_underline_start, underline_y, date_underline_end, underline_y)
            
            # Write transfer date
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(date_underline_start + 0.1*cm, date_y - 0.15*cm, transfer_date)
            
            # Parties fields
            parties_y = date_y - 1.0*cm
            line_start = 9.5*cm
            line_end = 17.5*cm
            
            # Seller Name
            seller_y = parties_y
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, seller_y, "Pangalan ng Nagbibili (Seller's Name):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = seller_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.1*cm, seller_y - 0.15*cm, seller_name)
            
            # Seller Address
            seller_addr_y = seller_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, seller_addr_y, "Tirahan ng Nagbibili (Seller's Address):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = seller_addr_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.1*cm, seller_addr_y - 0.15*cm, seller_address)
            
            # Buyer Name
            buyer_y = seller_addr_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, buyer_y, "Pangalan ng Bumibili (Buyer's Name):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = buyer_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.1*cm, buyer_y - 0.15*cm, buyer_name)
            
            # Buyer Address
            buyer_addr_y = buyer_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, buyer_addr_y, "Tirahan ng Bumibili (Buyer's Address):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = buyer_addr_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.1*cm, buyer_addr_y - 0.15*cm, buyer_address)
            
            # Price - WITH PESO SIGN
            price_y = buyer_addr_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, price_y, "Halaga ng Bilihan (Purchase Price):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = price_y - 0.15*cm
            pdf.line(line_start, underline_y, line_end, underline_y)
            
            # PESO SIGN INSTEAD OF BOX
            if purchase_price != "N/A" and purchase_price:
                try:
                    price_num = float(str(purchase_price).replace(',', ''))
                    price_display = f"₱{price_num:,.2f}"
                except:
                    price_display = f"₱{purchase_price}"
            else:
                price_display = "N/A"
                
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(line_start + 0.1*cm, price_y - 0.15*cm, price_display)
            
            # ================== SECTION 2: CATTLE CHARACTERISTICS ==================
            cattle_section_y = price_y - 1.5*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, cattle_section_y, "II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, cattle_section_y - 0.4*cm, width-2*cm, cattle_section_y - 0.4*cm)
            
            # Sex
            sex_y = cattle_section_y - 0.9*cm
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, sex_y, "Kasarian (Sex):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            sex_underline_start = 5.5*cm
            sex_underline_end = 10*cm
            underline_y = sex_y - 0.15*cm
            pdf.line(sex_underline_start, underline_y, sex_underline_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(sex_underline_start + 0.1*cm, sex_y - 0.15*cm, animal_sex)
            
            # Age
            age_y = sex_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, age_y, "Edad (Age):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = age_y - 0.15*cm
            pdf.line(sex_underline_start, underline_y, sex_underline_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(sex_underline_start + 0.1*cm, age_y - 0.15*cm, animal_age)
            
            # ================== SECTION 3: DOCUMENT DETAILS ==================
            doc_section_y = age_y - 1.5*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, doc_section_y, "III. MGA DETALYE NG DOKUMENTO (Document Details)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, doc_section_y - 0.4*cm, width-2*cm, doc_section_y - 0.4*cm)
            
            # Document fields
            doc_line_start = 11.0*cm
            doc_line_end = 18.5*cm
            
            # **ORIGINAL NA KATIBAYAN BLG. - ONE TIME ONLY SA SECTION III**
            cert_y = doc_section_y - 0.9*cm
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, cert_y, "Orihinal na Katibayan Blg. (Original Cert. No.):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = cert_y - 0.15*cm
            pdf.line(doc_line_start, underline_y, doc_line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            
            # **ONE TIME EXTRACTION, ONE TIME AUTOFILL**
            bottom_cert_no = "N/A"
            if original_certificate_no != "N/A":
                # Extract just the FIRST BTG number found
                cert_match = re.search(r'(BTG[-\s]?\d+)', original_certificate_no, re.IGNORECASE)
                if cert_match:
                    bottom_cert_no = cert_match.group(0).upper()
                else:
                    # Clean up the text - take only first valid occurrence
                    cert_parts = re.split(r'[;|/,]', original_certificate_no)
                    if cert_parts:
                        bottom_cert_no = cert_parts[0].strip()
            else:
                # Kung hindi nakuha sa extraction, lagyan ng default
                bottom_cert_no = f"BTG-{timestamp[-6:]}"
        
            pdf.drawString(doc_line_start + 0.2*cm, cert_y - 0.15*cm, bottom_cert_no)
            
            # **Place of Issuance**
            place_y = cert_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, place_y, "Lugar ng Pagkakaloob (Place of Issuance):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = place_y - 0.15*cm
            pdf.line(doc_line_start, underline_y, doc_line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            place_display = place_of_issuance if place_of_issuance != "N/A" else "Municipality of Padre Garcia, Batangas"
            pdf.drawString(doc_line_start + 0.2*cm, place_y - 0.15*cm, place_display)
            
            # Date of Issuance
            orig_date_y = place_y - 0.7*cm
            pdf.setFont("Helvetica", 11)
            pdf.drawString(2.5*cm, orig_date_y, "Petsa ng Pagkakaloob (Date of Issuance):")
            pdf.setStrokeColor(black_color)
            pdf.setLineWidth(0.3)
            underline_y = orig_date_y - 0.15*cm
            pdf.line(doc_line_start, underline_y, doc_line_end, underline_y)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(doc_line_start + 0.2*cm, orig_date_y - 0.15*cm, original_certificate_date)
            
            # ================== SECTION 4: NOTICES ==================
            notice_start_y = orig_date_y - 2.0*cm
            
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.line(1.5*cm, notice_start_y, width-1.5*cm, notice_start_y)
            
            notice_y = notice_start_y - 1.2*cm
            
            # SECTION HEADER
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawString(2*cm, notice_y, "IV. MGA PABATID (NOTICES)")
            
            # BORDER LINE - MAS MALAPIT SA HEADER
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(0.5)
            pdf.setLineCap(1)
            pdf.line(2*cm, notice_y - 0.4*cm, width-2*cm, notice_y - 0.4*cm)
            
            # Notice text
            notice_start_y = notice_y - 1.2*cm
            
            notice_text = [
                "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
                "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
                "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
                "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
                "Pampangasiwaan)"
            ]
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 9)
            for i, line in enumerate(notice_text):
                pdf.drawString(2.5*cm, notice_start_y - (i * 0.4*cm), line)
            
            # Footer
            current_datetime = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica", 8)
            pdf.drawCentredString(width/2, 1.5*cm, "• Official Document • Municipality of Padre Garcia, Batangas •")
            
            pdf.setFillColor(black_color)
            pdf.setFont("Helvetica", 8)
            pdf.drawRightString(width-1.2*cm, 1.2*cm, f"Digitized: {current_datetime}")
            
            pdf.showPage()
            pdf.save()
            
            print(f"✅ Transfer PDF generated: {pdf_path}")
            print(f"📋 Top-right BTG (NUMBERS ONLY): {btg_display}")
            print(f"📋 Section III BTG (Original Certificate No.): {bottom_cert_no} - ONE TIME ONLY")
            print(f"📋 Lugar ng Pagkakaloob: {place_display}")
            return pdf_path
            
        except Exception as e:
            print(f"❌ Error generating transfer PDF: {e}")
            import traceback
            traceback.print_exc()
            return None
    
    def generate_metadata(self):
        """Generate scan metadata"""
        now = datetime.now()
        
        month_names = [
            "Enero", "Pebrero", "Marso", "Abril", "Mayo", "Hunyo",
            "Hulyo", "Agosto", "Setyembre", "Oktubre", "Nobyembre", "Disyembre"
        ]
        month_name = month_names[now.month - 1]
        
        return {
            "petsa_ng_proseso": f"{month_name} {now.day}, {now.year}",
            "oras_ng_proseso": now.strftime("%I:%M:%S %p"),
            "sanggunian_ng_dokumento": f"SCAN-{now.strftime('%Y%m%d-%H%M%S')}",
            "proseso_timestamp": now.isoformat()
        }
    
    def save_extracted_data_json(self, data, filename):
        """Save extracted data to JSON file"""
        try:
            with open(filename, 'w', encoding='utf-8') as f:
                json.dump(data, f, indent=2, ensure_ascii=False)
            print(f"✅ JSON data saved: {filename}")
            return filename
        except Exception as e:
            print(f"❌ Error saving JSON: {e}")
            return None
    
    def load_extracted_data_json(self, filename):
        """Load extracted data from JSON file"""
        try:
            with open(filename, 'r', encoding='utf-8') as f:
                data = json.load(f)
                self.extracted_data_for_preview = data
                print(f"✅ JSON data loaded: {filename}")
                return data
        except Exception as e:
            print(f"❌ Error loading JSON: {e}")
            return None
    
    def export_to_excel(self, data_list, filename):
        """Export multiple records to Excel"""
        try:
            if not data_list:
                print("❌ No data to export")
                return None
            
            df = pd.DataFrame(data_list)
            excel_path = os.path.join("exports", filename)
            df.to_excel(excel_path, index=False)
            print(f"✅ Data exported to Excel: {excel_path}")
            return excel_path
        except Exception as e:
            print(f"❌ Error exporting to Excel: {e}")
            return None
    
    def export_to_csv(self, data_list, filename):
        """Export to CSV format"""
        try:
            if not data_list:
                print("❌ No data to export")
                return None
            
            df = pd.DataFrame(data_list)
            csv_path = os.path.join("exports", filename)
            df.to_csv(csv_path, index=False, encoding='utf-8')
            print(f"✅ Data exported to CSV: {csv_path}")
            return csv_path
        except Exception as e:
            print(f"❌ Error exporting to CSV: {e}")
            return None
    
    def release_camera(self):
        """Release camera resources - FIXED: Removed cv2.destroyAllWindows()"""
        if self.cap:
            self.cap.release()
            self.cap = None
        # FIXED: Removed cv2.destroyAllWindows() to prevent OpenCV GUI error
        print("✅ Camera resources released")


class ScrollableFrame(ttk.Frame):
    """A scrollable frame for PDF preview - FIXED: Set consistent width 620 with propagation disabled"""
    def __init__(self, parent, *args, **kwargs):
        super().__init__(parent, *args, **kwargs)
        
        # === FIX: Lock frame dimensions to prevent resizing ===
        self.configure(width=620)
        self.pack_propagate(False)  # CRITICAL: Prevent frame from shrinking
        # ====================================================
        
        # Create canvas with FIXED WIDTH - 620 to match template size
        self.canvas = tk.Canvas(self, bg='#FBEBE6', width=620, height=900)
        
        # === FIX: Lock canvas dimensions ===
        self.canvas.configure(width=620)
        self.canvas.pack_propagate(False)  # Prevent canvas from resizing
        # ====================================
        
        # Create scrollbar
        self.scrollbar = ttk.Scrollbar(self, orient="vertical", command=self.canvas.yview)
        
        # Create scrollable frame inside canvas
        self.scrollable_frame = ttk.Frame(self.canvas, width=600)  # Fixed width
        
        # === FIX: Lock scrollable frame dimensions ===
        self.scrollable_frame.configure(width=600)
        self.scrollable_frame.pack_propagate(False)
        # ==============================================
        
        # === FIX: Create window with proper anchor and ensure it's visible ===
        self.canvas_window = self.canvas.create_window(
            (0, 0), 
            window=self.scrollable_frame, 
            anchor="nw", 
            width=600,
            height=900  # Add explicit height to ensure window is created
        )
        # =====================================================================
        
        # Configure scrollbar
        self.canvas.configure(yscrollcommand=self.scrollbar.set)
        
        # === FIX: Force immediate update of scrollregion and ensure canvas is drawn ===
        self.scrollable_frame.update_idletasks()
        self.canvas.configure(scrollregion=self.canvas.bbox("all"))
        # =============================================================================
        
        # Update scrollregion when content changes
        def _configure_scrollregion(event):
            self.canvas.configure(scrollregion=self.canvas.bbox("all"))
        
        self.scrollable_frame.bind("<Configure>", _configure_scrollregion)
        
        # Pack canvas and scrollbar
        self.canvas.pack(side="left", fill="both", expand=True)
        self.scrollbar.pack(side="right", fill="y")
        
        # Bind mouse wheel for scrolling
        def _on_mousewheel(event):
            self.canvas.yview_scroll(int(-1*(event.delta/120)), "units")
        
        self.canvas.bind_all("<MouseWheel>", _on_mousewheel)


class DataEditorGUI:
    def __init__(self, parent, extracted_data, doc_type):
        """Create a data editor window for extracted certificate data"""
        self.parent = parent
        self.original_data = extracted_data.copy()  # Keep original data
        self.current_data = extracted_data.copy()   # Working copy
        self.doc_type = doc_type
        self.editor_entries = {}
        
        self.create_editor_window()
        
    def create_editor_window(self):
        """Create the editor window with all extracted fields"""
        # Create a new window
        self.editor_window = tk.Toplevel(self.parent)
        self.editor_window.title("📝 Edit Extracted Data")
        self.editor_window.geometry("700x600")
        self.editor_window.configure(bg='#FDF2EE')
        
        # Make it modal
        self.editor_window.transient(self.parent)
        self.editor_window.grab_set()
        
        # Main container
        main_frame = ttk.Frame(self.editor_window, padding=10)
        main_frame.pack(fill=tk.BOTH, expand=True)
        
        # Title
        title_label = ttk.Label(
            main_frame,
            text=f"EDIT {self.doc_type} CERTIFICATE DATA",
            font=('Arial', 14, 'bold'),
            foreground='#4E0B0B'
        )
        title_label.pack(pady=(0, 10))
        
        # Instructions
        instructions = ttk.Label(
            main_frame,
            text="Review and edit the extracted data below. Click 'Save' when done.",
            font=('Arial', 10),
            foreground='#7A6A6A',
            wraplength=600
        )
        instructions.pack(pady=(0, 15))
        
        # Create a scrollable frame for fields
        scroll_frame = ttk.Frame(main_frame)
        scroll_frame.pack(fill=tk.BOTH, expand=True, pady=(0, 15))
        
        # Add scrollbar
        scrollbar = ttk.Scrollbar(scroll_frame)
        scrollbar.pack(side=tk.RIGHT, fill=tk.Y)
        
        # Create canvas for scrolling
        canvas = tk.Canvas(scroll_frame, bg='white', yscrollcommand=scrollbar.set)
        canvas.pack(side=tk.LEFT, fill=tk.BOTH, expand=True)
        scrollbar.config(command=canvas.yview)
        
        # Frame inside canvas for content
        content_frame = ttk.Frame(canvas)
        
        # Create a window in the canvas to hold the frame
        canvas_window = canvas.create_window((0, 0), window=content_frame, anchor="nw")
        
        # Bind configuration to update scrollregion
        def configure_scrollregion(event):
            canvas.configure(scrollregion=canvas.bbox("all"))
        
        content_frame.bind("<Configure>", configure_scrollregion)
        
        # Bind mouse wheel for scrolling
        def on_mousewheel(event):
            canvas.yview_scroll(int(-1 * (event.delta / 120)), "units")
        
        canvas.bind_all("<MouseWheel>", on_mousewheel)
        
        # Create input fields based on document type
        self.create_input_fields(content_frame)
        
        # Button frame at the bottom
        button_frame = ttk.Frame(main_frame)
        button_frame.pack(fill=tk.X, pady=(10, 0))
        
        # Save button
        save_btn = ttk.Button(
            button_frame,
            text="💾 Save Changes",
            command=self.save_changes,
            style='PrimaryMaroon.TButton'
        )
        save_btn.pack(side=tk.RIGHT, padx=(5, 0))
        
        # Cancel button
        cancel_btn = ttk.Button(
            button_frame,
            text="❌ Cancel",
            command=self.cancel_editing,
            style='Maroon.TButton'
        )
        cancel_btn.pack(side=tk.RIGHT, padx=(5, 0))
        
        # Reset button
        reset_btn = ttk.Button(
            button_frame,
            text="↻ Reset to Original",
            command=self.reset_to_original,
            style='Maroon.TButton'
        )
        reset_btn.pack(side=tk.RIGHT)
        
        # Center the window
        self.center_window()
        
    def create_input_fields(self, parent_frame):
        """Create input fields for all extracted data"""
        row = 0
        
        # Create a label frame for each section
        if self.doc_type == 'A':
            # Type A: Ownership Certificate fields
            sections = {
                "CERTIFICATE DETAILS": ["top_right_btg_number", "transaction_date"],
                "OWNER INFORMATION": ["owner_name", "owner_address"],
                "CATTLE DETAILS": ["animal_type", "animal_sex", "animal_age", 
                                  "municipality_brand", "owner_brand"]
            }
        else:
            # Type B: Transfer Certificate fields
            sections = {
                "CERTIFICATE DETAILS": ["top_right_btg_number", "transfer_date"],
                "SELLER INFORMATION": ["seller_name", "seller_address"],
                "BUYER INFORMATION": ["buyer_name", "buyer_address"],
                "TRANSACTION DETAILS": ["purchase_price"],
                "CATTLE DETAILS": ["animal_sex", "animal_age"],
                "ORIGINAL DOCUMENT": ["original_certificate_no", "original_certificate_date", 
                                     "place_of_issuance"]
            }
        
        for section_title, fields in sections.items():
            # Create section frame
            section_frame = ttk.LabelFrame(
                parent_frame,
                text=f" {section_title} ",
                padding=10,
                style='CameraPanel.TLabelframe'
            )
            section_frame.grid(row=row, column=0, sticky="ew", padx=5, pady=5)
            section_frame.grid_columnconfigure(1, weight=1)
            
            section_row = 0
            for field in fields:
                # Get field display name
                display_name = self.get_display_name(field)
                
                # Label
                label = ttk.Label(
                    section_frame,
                    text=display_name + ":",
                    font=('Arial', 10, 'bold'),
                    foreground='#4E0B0B'
                )
                label.grid(row=section_row, column=0, sticky="w", padx=(0, 10), pady=3)
                
                # Entry field with current value
                current_value = self.current_data.get(field, "N/A")
                
                # Determine field width based on content
                entry_width = 40 if len(str(current_value)) > 30 else 30
                
                entry = ttk.Entry(
                    section_frame,
                    width=entry_width,
                    font=('Arial', 10)
                )
                entry.grid(row=section_row, column=1, sticky="ew", padx=(0, 10), pady=3)
                entry.insert(0, str(current_value))
                
                # Store reference for later retrieval
                self.editor_entries[field] = entry
                
                section_row += 1
            
            row += 1
        
        # Add some padding at the bottom
        ttk.Frame(parent_frame, height=10).grid(row=row, column=0)
        
    def get_display_name(self, field_name):
        """Convert field name to user-friendly display name"""
        display_names = {
            # Type A fields
            "top_right_btg_number": "BTG Number (Top Right)",
            "owner_name": "Owner Name",
            "owner_address": "Owner Address",
            "animal_type": "Type of Cattle",
            "animal_sex": "Sex",
            "animal_age": "Age",
            "transaction_date": "Transaction Date",
            "municipality_brand": "Municipality Brand",
            "owner_brand": "Owner Brand",
            
            # Type B fields
            "seller_name": "Seller Name",
            "buyer_name": "Buyer Name",
            "seller_address": "Seller Address",
            "buyer_address": "Buyer Address",
            "purchase_price": "Purchase Price (₱)",
            "transfer_date": "Transfer Date",
            "original_certificate_no": "Original Certificate No.",
            "original_certificate_date": "Original Certificate Date",
            "place_of_issuance": "Place of Issuance"
        }
        
        return display_names.get(field_name, field_name.replace('_', ' ').title())
    
    def save_changes(self):
        """Save all edits to the current data"""
        try:
            # Collect all edited values
            for field, entry in self.editor_entries.items():
                new_value = entry.get().strip()
                self.current_data[field] = new_value if new_value else "N/A"
            
            # Show success message
            messagebox.showinfo("Changes Saved", 
                              "✅ Data has been updated with your edits.\n\n"
                              "The corrected data will now be used for PDF generation.")
            
            # Close window and return data
            self.editor_window.destroy()
            return self.current_data
            
        except Exception as e:
            messagebox.showerror("Save Error", f"Failed to save changes: {str(e)}")
            return None
    
    def cancel_editing(self):
        """Cancel editing and close window"""
        self.editor_window.destroy()
        return self.original_data  # Return original data
    
    def reset_to_original(self):
        """Reset all fields to original extracted values"""
        for field, entry in self.editor_entries.items():
            original_value = self.original_data.get(field, "N/A")
            entry.delete(0, tk.END)
            entry.insert(0, str(original_value))
        
        messagebox.showinfo("Reset Complete", 
                          "✅ All fields have been reset to original extracted values.")
    
    def center_window(self):
        """Center the editor window on screen"""
        self.editor_window.update_idletasks()
        x = (self.editor_window.winfo_screenwidth() // 2) - (self.editor_window.winfo_width() // 2)
        y = (self.editor_window.winfo_screenheight() // 2) - (self.editor_window.winfo_height() // 2)
        self.editor_window.geometry(f'+{x}+{y}')


class BorderCustomizationPanel:
    """Panel for customizing document borders"""
    def __init__(self, parent, scanner, doc_type, on_apply_callback):
        self.parent = parent
        self.scanner = scanner
        self.doc_type = doc_type
        self.on_apply = on_apply_callback
        
        self.create_panel()
        
    def create_panel(self):
        """Create the border customization panel"""
        self.panel = tk.Toplevel(self.parent)
        self.panel.title("🎨 Border Customization")
        self.panel.geometry("500x600")
        self.panel.transient(self.parent)
        self.panel.grab_set()
        
        main_frame = ttk.Frame(self.panel, padding=10)
        main_frame.pack(fill=tk.BOTH, expand=True)
        
        # Title
        ttk.Label(
            main_frame,
            text="CUSTOMIZE DOCUMENT BORDER",
            font=('Arial', 14, 'bold'),
            foreground='#4E0B0B'
        ).pack(pady=(0, 10))
        
        # Document type indicator
        doc_name = "OWNERSHIP" if self.doc_type == 'A' else "TRANSFER"
        ttk.Label(
            main_frame,
            text=f"Document Type: {doc_name}",
            font=('Arial', 11),
            foreground='#7A6A6A'
        ).pack(pady=(0, 15))
        
        # Create notebook for different sections
        notebook = ttk.Notebook(main_frame)
        notebook.pack(fill=tk.BOTH, expand=True, pady=(0, 10))
        
        # Tab 1: Border Settings
        settings_frame = ttk.Frame(notebook)
        notebook.add(settings_frame, text="Border Settings")
        self.create_settings_tab(settings_frame)
        
        # Tab 2: Preview
        preview_frame = ttk.Frame(notebook)
        notebook.add(preview_frame, text="Preview")
        self.create_preview_tab(preview_frame)
        
        # Buttons at bottom
        button_frame = ttk.Frame(main_frame)
        button_frame.pack(fill=tk.X, pady=(10, 0))
        
        ttk.Button(
            button_frame,
            text="Apply Changes",
            command=self.apply_changes,
            style='PrimaryMaroon.TButton'
        ).pack(side=tk.RIGHT, padx=(5, 0))
        
        ttk.Button(
            button_frame,
            text="Cancel",
            command=self.panel.destroy,
            style='Maroon.TButton'
        ).pack(side=tk.RIGHT, padx=(5, 0))
        
        ttk.Button(
            button_frame,
            text="Reset to Defaults",
            command=self.reset_defaults,
            style='Maroon.TButton'
        ).pack(side=tk.RIGHT)
        
    def create_settings_tab(self, parent):
        """Create border settings controls"""
        # Get current settings
        if self.doc_type == 'A':
            top = self.scanner.settings.get('ownership_border_top', 15)
            bottom = self.scanner.settings.get('ownership_border_bottom', 15)
            left = self.scanner.settings.get('ownership_border_left', 15)
            right = self.scanner.settings.get('ownership_border_right', 15)
        else:
            top = self.scanner.settings.get('transfer_border_top', 60)
            bottom = self.scanner.settings.get('transfer_border_bottom', 60)
            left = self.scanner.settings.get('transfer_border_left', 10)
            right = self.scanner.settings.get('transfer_border_right', 10)
        
        thickness = self.scanner.settings.get('border_thickness', 2)
        color = self.scanner.settings.get('border_color', '#800000')
        
        # Create variables
        self.thickness_var = tk.IntVar(value=thickness)
        self.top_var = tk.IntVar(value=top)
        self.bottom_var = tk.IntVar(value=bottom)
        self.left_var = tk.IntVar(value=left)
        self.right_var = tk.IntVar(value=right)
        self.lock_equal = tk.BooleanVar(value=False)
        self.color_var = tk.StringVar(value=color)
        
        # Thickness
        thick_frame = ttk.LabelFrame(parent, text="Border Thickness", padding=5)
        thick_frame.pack(fill=tk.X, pady=5)
        
        ttk.Label(thick_frame, text=f"{thickness}px").pack()
        ttk.Scale(
            thick_frame,
            from_=1, to=10,
            orient=tk.HORIZONTAL,
            variable=self.thickness_var,
            command=lambda v: ttk.Label(thick_frame, text=f"{int(float(v))}px").pack()
        ).pack(fill=tk.X, padx=5, pady=2)
        
        # Color
        color_frame = ttk.LabelFrame(parent, text="Border Color", padding=5)
        color_frame.pack(fill=tk.X, pady=5)
        
        # Color presets
        presets_frame = ttk.Frame(color_frame)
        presets_frame.pack(fill=tk.X, pady=2)
        
        colors = [
            ('Maroon', '#800000'),
            ('Black', '#000000'),
            ('Indigo', '#4B0082'),
            ('Sea Green', '#2E8B57'),
            ('Dark Red', '#8B0000')
        ]
        
        for name, hex_color in colors:
            btn = tk.Button(
                presets_frame,
                text=name,
                bg=hex_color,
                fg='white',
                width=10,
                command=lambda c=hex_color: self.color_var.set(c)
            )
            btn.pack(side=tk.LEFT, padx=2)
        
        # Custom color entry
        entry_frame = ttk.Frame(color_frame)
        entry_frame.pack(fill=tk.X, pady=2)
        
        ttk.Label(entry_frame, text="Custom Hex:").pack(side=tk.LEFT)
        ttk.Entry(entry_frame, textvariable=self.color_var, width=10).pack(side=tk.LEFT, padx=5)
        
        # Margins
        margin_frame = ttk.LabelFrame(parent, text="Border Margins (pixels)", padding=5)
        margin_frame.pack(fill=tk.X, pady=5)
        
        # Lock equal margins
        ttk.Checkbutton(
            margin_frame,
            text="Lock equal margins",
            variable=self.lock_equal,
            command=self.toggle_lock_margins
        ).pack(anchor=tk.W, pady=2)
        
        # Create sliders for each margin
        self.create_margin_slider(margin_frame, "Top", self.top_var, 0, 200)
        self.create_margin_slider(margin_frame, "Bottom", self.bottom_var, 0, 200)
        self.create_margin_slider(margin_frame, "Left", self.left_var, 0, 200)
        self.create_margin_slider(margin_frame, "Right", self.right_var, 0, 200)
        
        # Preset positions
        preset_frame = ttk.LabelFrame(parent, text="Preset Positions", padding=5)
        preset_frame.pack(fill=tk.X, pady=5)
        
        ttk.Button(
            preset_frame,
            text="Centered (15px all sides)",
            command=lambda: self.apply_preset(15, 15, 15, 15)
        ).pack(fill=tk.X, pady=1)
        
        ttk.Button(
            preset_frame,
            text="Transfer Default (60T/60B/10L/10R)",
            command=lambda: self.apply_preset(60, 60, 10, 10)
        ).pack(fill=tk.X, pady=1)
        
        ttk.Button(
            preset_frame,
            text="Wide Top/Bottom (80/80/10/10)",
            command=lambda: self.apply_preset(80, 80, 10, 10)
        ).pack(fill=tk.X, pady=1)
        
    def create_margin_slider(self, parent, label, variable, min_val, max_val):
        """Create a margin slider with label and value display"""
        frame = ttk.Frame(parent)
        frame.pack(fill=tk.X, pady=2)
        
        ttk.Label(frame, text=label, width=10).pack(side=tk.LEFT)
        
        ttk.Scale(
            frame,
            from_=min_val, to=max_val,
            orient=tk.HORIZONTAL,
            variable=variable,
            command=lambda v, var=variable: self.update_margin_label(var, v)
        ).pack(side=tk.LEFT, fill=tk.X, expand=True, padx=5)
        
        value_label = ttk.Label(frame, text=str(variable.get()))
        value_label.pack(side=tk.LEFT, padx=2)
        variable.trace('w', lambda *args, lbl=value_label, var=variable: lbl.config(text=str(var.get())))
        
    def create_preview_tab(self, parent):
        """Create a simple border preview"""
        preview_frame = ttk.Frame(parent, padding=10)
        preview_frame.pack(fill=tk.BOTH, expand=True)
        
        # Create a canvas for preview
        self.preview_canvas = tk.Canvas(
            preview_frame,
            bg='#FBEBE6',
            width=400,
            height=500
        )
        self.preview_canvas.pack(fill=tk.BOTH, expand=True)
        
        # Draw initial preview
        self.update_preview()
        
        # Update preview when any variable changes
        self.thickness_var.trace('w', lambda *args: self.update_preview())
        self.top_var.trace('w', lambda *args: self.update_preview())
        self.bottom_var.trace('w', lambda *args: self.update_preview())
        self.left_var.trace('w', lambda *args: self.update_preview())
        self.right_var.trace('w', lambda *args: self.update_preview())
        self.color_var.trace('w', lambda *args: self.update_preview())
        
    def update_margin_label(self, var, value):
        """Update margin label when slider moves"""
        var.set(int(float(value)))
        
    def toggle_lock_margins(self):
        """Toggle equal margins lock"""
        if self.lock_equal.get():
            # Sync all margins to the top value
            val = self.top_var.get()
            self.bottom_var.set(val)
            self.left_var.set(val)
            self.right_var.set(val)
            
            # Bind updates
            self.top_var.trace('w', self.sync_margins)
        else:
            # Unbind
            try:
                self.top_var.trace_vdelete('w', self.sync_margins)
            except:
                pass
    
    def sync_margins(self, *args):
        """Sync all margins to top value when locked"""
        if self.lock_equal.get():
            val = self.top_var.get()
            self.bottom_var.set(val)
            self.left_var.set(val)
            self.right_var.set(val)
    
    def apply_preset(self, top, bottom, left, right):
        """Apply preset margin values"""
        self.top_var.set(top)
        self.bottom_var.set(bottom)
        self.left_var.set(left)
        self.right_var.set(right)
    
    def update_preview(self):
        """Update the border preview canvas"""
        self.preview_canvas.delete("all")
        
        # Get current values
        w = 400
        h = 500
        t = self.top_var.get()
        b = self.bottom_var.get()
        l = self.left_var.get()
        r = self.right_var.get()
        thick = self.thickness_var.get()
        color = self.color_var.get()
        
        # Scale factors for preview
        scale_x = w / 400
        scale_y = h / 500
        
        # Draw preview border
        self.preview_canvas.create_rectangle(
            l * scale_x, t * scale_y,
            w - (r * scale_x), h - (b * scale_y),
            outline=color,
            width=max(1, thick // 2)  # Scale down thickness for preview
        )
        
        # Draw sample content
        self.preview_canvas.create_text(
            w//2, 40,
            text="Document Preview",
            fill='#4E0B0B',
            font=('Arial', 12, 'bold')
        )
        
        self.preview_canvas.create_text(
            50, 100,
            text="Sample Text",
            fill='#4E0B0B',
            anchor='nw'
        )
        
        # Show margin values
        self.preview_canvas.create_text(
            10, h-20,
            text=f"Margins: T:{t} B:{b} L:{l} R:{r}",
            fill='#7A6A6A',
            anchor='sw',
            font=('Arial', 8)
        )
    
    def apply_changes(self):
        """Apply border changes and save settings"""
        # Save settings based on document type
        self.scanner.settings.set('border_thickness', self.thickness_var.get())
        self.scanner.settings.set('border_color', self.color_var.get())
        
        if self.doc_type == 'A':
            self.scanner.settings.set('ownership_border_top', self.top_var.get())
            self.scanner.settings.set('ownership_border_bottom', self.bottom_var.get())
            self.scanner.settings.set('ownership_border_left', self.left_var.get())
            self.scanner.settings.set('ownership_border_right', self.right_var.get())
        else:
            self.scanner.settings.set('transfer_border_top', self.top_var.get())
            self.scanner.settings.set('transfer_border_bottom', self.bottom_var.get())
            self.scanner.settings.set('transfer_border_left', self.left_var.get())
            self.scanner.settings.set('transfer_border_right', self.right_var.get())
        
        # Save to file
        self.scanner.settings.save_settings()
        
        # Apply to preview
        if self.on_apply:
            self.on_apply()
        
        messagebox.showinfo("Success", "Border settings applied successfully!")
        self.panel.destroy()
    
    def reset_defaults(self):
        """Reset to default border settings"""
        if self.doc_type == 'A':
            self.top_var.set(15)
            self.bottom_var.set(15)
            self.left_var.set(15)
            self.right_var.set(15)
        else:
            self.top_var.set(60)
            self.bottom_var.set(60)
            self.left_var.set(10)
            self.right_var.set(10)
        
        self.thickness_var.set(2)
        self.color_var.set('#800000')


class PictureScannerGUI:
    def __init__(self, root, api_key):
        self.root = root
        self.root.title("📸 LIVESTOCK CERTIFICATE SCANNER - OFFICIAL GOVERNMENT SYSTEM")
        self.root.geometry("1400x900")
        self.root.state('zoomed')
        
        # Configure window colors
        self.root.configure(bg='#FFFFFF')
        
        self.scanner = DocumentScannerOCR(api_key)
        self.current_frame = None
        self.result_queue = queue.Queue()
        
        # === FIX: Set fixed display dimensions for consistent camera preview ===
        self.display_width = 800
        self.display_height = 600
        # =======================================================================
        
        # PDF Preview variables
        self.pdf_preview_label = None
        self.current_template_image = None
        self.empty_template_shown = False
        self.is_scanning = False
        
        # CAMERA CONTROL - FIX: Add camera active flag
        self.camera_active = False
        self.update_camera_job = None
        
        # Data editing variables
        self.editor_entries = {}
        
        # ========== NEW: Track if capture/upload has been performed ==========
        self.capture_performed = False  # Renamed from upload_performed to track both capture and upload
        # =====================================================================
        
        # Try to initialize camera
        self.camera_available = self.scanner.initialize_camera(0)
        
        self.setup_ui()
        
        # Start camera only if available and NOT already stopped
        if self.camera_available:
            self.start_camera_feed()
        else:
            self.camera_active = False
            self.camera_available = False
            self.update_camera_job = None
        
        # Setup keyboard shortcuts
        self.setup_keyboard_shortcuts()
        
        # Check for results periodically
        self.check_results()
        
        # Load settings
        self.apply_settings()
    
    def _get_font(self, size):
        """Helper method to get font of specified size"""
        try:
            font_paths = [
                "arial.ttf", "arialbd.ttf", "ariali.ttf",
                "/usr/share/fonts/truetype/msttcorefonts/Arial.ttf",
                "/System/Library/Fonts/Arial.ttf"
            ]
            for font_path in font_paths:
                try:
                    return ImageFont.truetype(font_path, size)
                except:
                    continue
            return ImageFont.load_default()
        except:
            return ImageFont.load_default()
    
    def start_camera_feed(self):
        """Start the camera feed update loop"""
        if not self.camera_active:
            self.camera_active = True
            print("▶️ Starting camera feed...")
            self.update_camera()
    
    def stop_camera_feed(self):
        """Stop the camera feed update loop - FIX"""
        self.camera_active = False
        if self.update_camera_job:
            self.root.after_cancel(self.update_camera_job)
            self.update_camera_job = None
        # Also release camera resource
        self.scanner.stop_camera()
        self.camera_available = False
        print("🛑 Camera feed stopped and resource released")
    
    def reset_button_states(self):
        """Reset all button states to normal"""
        self.type_a_btn.config(style='Maroon.TButton')
        self.type_b_btn.config(style='Maroon.TButton')
        
        if self.scan_btn['state'] == 'normal':
            self.scan_btn.config(style='PrimaryMaroon.TButton')
        
        if self.confirm_btn['state'] == 'normal':
            self.confirm_btn.config(style='PrimaryMaroon.TButton')
        
        if self.view_data_btn['state'] == 'normal':
            self.view_data_btn.config(style='Maroon.TButton')
    
    def button_click_effect(self, button, original_style):
        """Magpakita ng visual feedback kapag naclick ang button"""
        if 'PrimaryMaroon' in original_style:
            button.config(style='PrimaryMaroonClicked.TButton')
        else:
            button.config(style='MaroonClicked.TButton')
        
        self.root.after(300, lambda: button.config(style=original_style))
    
    def play_click_sound(self):
        """Magplay ng click sound kung enabled"""
        if self.scanner.settings.get('enable_sounds', False):
            try:
                import winsound
                winsound.Beep(1000, 50)
            except:
                pass
    
    def setup_ui(self):
        # Configure styles
        style = ttk.Style()
        style.theme_use('clam')
        
        # Configure colors for formal government look
        style.configure('Title.TLabel', font=('Arial', 20, 'bold'), background='#FFFFFF', foreground='#4E0B0B')
        style.configure('Subtitle.TLabel', font=('Arial', 10), background='#FFFFFF', foreground='#7A6A6A')
        
        # Main container - FULL SCREEN SPLIT
        main_frame = ttk.Frame(self.root, style='Main.TFrame')
        main_frame.pack(fill=tk.BOTH, expand=True, padx=5, pady=5)
        
        # Configure grid for PERFECT SPLIT
        main_frame.grid_columnconfigure(0, weight=50)  # 50% for left side
        main_frame.grid_columnconfigure(1, weight=50)  # 50% for right side
        main_frame.grid_rowconfigure(0, weight=100)    # 100% height for content
        
        # =========== LEFT SIDE: CAMERA & CONTROLS ===========
        left_frame = ttk.Frame(main_frame, padding=5, style='CameraContainer.TFrame')
        left_frame.grid(row=0, column=0, sticky="nsew", padx=(0, 2))
        
        # Create container with OPTIMIZED HEIGHT FOR PERFECT ALIGNMENT
        left_container = ttk.Frame(left_frame, style='CameraContainer.TFrame')
        left_container.pack(fill=tk.BOTH, expand=True)
        
        # PERFECT ALIGNMENT HEIGHT DISTRIBUTION
        left_container.grid_rowconfigure(0, weight=50)   # Camera section (EXACTLY HALF)
        left_container.grid_rowconfigure(1, weight=50)   # Controls section (EXACTLY HALF)
        left_container.grid_columnconfigure(0, weight=1)
        
        # =========== UPPER PART: CAMERA SECTION ===========
        camera_frame = ttk.LabelFrame(left_container, text="📷 LIVE CAMERA VIEW", padding=5, 
                                     style='CameraPanel.TLabelframe')
        camera_frame.grid(row=0, column=0, sticky="nsew", padx=2, pady=(0, 5))
        
        # === FIX: Use tk.Label instead of ttk.Label for camera display ===
        self.camera_display = tk.Label(camera_frame, background='#FDF2EE', width=800, height=600)
        self.camera_display.pack(expand=True, fill=tk.BOTH, padx=5, pady=5)
        # ==============================================================
        
        # =========== LOWER PART: CONTROLS SECTION - PERFECT ALIGNMENT ===========
        controls_frame = ttk.Frame(left_container, style='CameraContainer.TFrame')
        controls_frame.grid(row=1, column=0, sticky="nsew", padx=2, pady=(0, 0))
        
        # Create a notebook with PERFECT HEIGHT
        notebook = ttk.Notebook(controls_frame)
        notebook.pack(fill=tk.BOTH, expand=True, padx=0, pady=0)
        
        # TAB 1: CAPTURE & SCAN - STEP 1-3 ONLY (STEP 4 NASA SECOND TAB)
        capture_tab = ttk.Frame(notebook, padding=2, style='CameraContainer.TFrame')
        notebook.add(capture_tab, text="📸 Capture")
        
        # Create a frame to hold all content in capture tab
        capture_content = ttk.Frame(capture_tab, style='CameraContainer.TFrame')
        capture_content.pack(fill=tk.BOTH, expand=True, padx=2, pady=2)
        
        # STEP 1: CAPTURE IMAGE - ULTRA COMPACT
        step1_frame = ttk.LabelFrame(capture_content, text="STEP 1: CAPTURE IMAGE", padding=2,
                                    style='CameraPanel.TLabelframe')
        step1_frame.pack(fill=tk.X, pady=(0, 2), padx=2)
        
        btn_frame1 = ttk.Frame(step1_frame, style='CameraContainer.TFrame')
        btn_frame1.pack(fill=tk.X, padx=0, pady=0)
        
        self.take_pic_btn = ttk.Button(
            btn_frame1,
            text="📸 Take Picture",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.take_pic_btn, 'Maroon.TButton'), 
                            self.take_picture()],
            width=13,
            style='Maroon.TButton'
        )
        self.take_pic_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        # ========== BUTTONS SWAPPED HERE ==========
        # Retake/Replace button and Upload Picture button positions swapped
        self.upload_btn = ttk.Button(
            btn_frame1,
            text="📁 Upload Picture",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.upload_btn, 'Maroon.TButton'), 
                            self.upload_picture()],
            width=13,
            style='Maroon.TButton'
        )
        self.upload_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        # ✅ FIXED: Retake/Replace button now correctly reactivates camera
        self.retake_replace_btn = ttk.Button(
            btn_frame1,
            text="🔄 Retake/Replace",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.retake_replace_btn, 'Maroon.TButton'), 
                            self.retake_replace_picture()],
            width=13,
            style='Maroon.TButton'
        )
        self.retake_replace_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        # ===========================================
        
        # STEP 2: SELECT DOCUMENT TYPE - ULTRA COMPACT
        step2_frame = ttk.LabelFrame(capture_content, text="STEP 2: SELECT DOCUMENT TYPE", padding=2,
                                    style='CameraPanel.TLabelframe')
        step2_frame.pack(fill=tk.X, pady=(0, 2), padx=2)
        
        btn_frame2 = ttk.Frame(step2_frame, style='CameraContainer.TFrame')
        btn_frame2.pack(fill=tk.X, padx=0, pady=0)
        
        self.type_a_btn = ttk.Button(
            btn_frame2,
            text="TYPE A - Ownership",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.type_a_btn, 'Maroon.TButton'), 
                            self.select_document_type('A')],
            width=15,
            style='Maroon.TButton'
        )
        self.type_a_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        self.type_b_btn = ttk.Button(
            btn_frame2,
            text="TYPE B - Transfer",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.type_b_btn, 'Maroon.TButton'), 
                            self.select_document_type('B')],
            width=15,
            style='Maroon.TButton'
        )
        self.type_b_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        self.selected_type_label = ttk.Label(
            step2_frame,
            text="No document type selected",
            font=('Arial', 8, 'bold'),
            foreground='#4E0B0B',
            anchor=tk.CENTER,
            background='#FDF2EE'
        )
        self.selected_type_label.pack(pady=(0, 0))
        
        # STEP 3: SCAN DOCUMENT - PERFECTLY ALIGNED TO BOTTOM BORDER
        step3_frame = ttk.LabelFrame(capture_content, text="STEP 3: SCAN DOCUMENT", padding=2,
                                    style='CameraPanel.TLabelframe')
        step3_frame.pack(fill=tk.X, pady=(0, 2), padx=2)
        
        self.scan_btn = ttk.Button(
            step3_frame,
            text="🔍 SCAN & GENERATE PREVIEW",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.scan_btn, 'PrimaryMaroon.TButton'), 
                            self.scan_picture()],
            style='PrimaryMaroon.TButton',
            state=tk.DISABLED
        )
        self.scan_btn.pack(fill=tk.X, padx=1, pady=1)
        
        # Picture info in status area - VERY COMPACT
        self.pic_status_label = ttk.Label(
            capture_content,
            text="No picture taken yet",
            font=('Arial', 8),
            foreground='#7A6A6A',
            background='#FDF2EE',
            anchor=tk.W
        )
        self.pic_status_label.pack(anchor=tk.W, pady=(2, 0), padx=2)
        
        self.pic_path_label = ttk.Label(
            capture_content,
            text="",
            font=('Arial', 7),
            foreground='#7A6A6A',
            wraplength=400,
            background='#FDF2EE',
            anchor=tk.W
        )
        self.pic_path_label.pack(anchor=tk.W, pady=(0, 2), padx=2)
        
        # =====================================================
        # TAB 2: CONFIRM & STATUS - STEP 4 AND SYSTEM INFO
        # =====================================================
        confirm_tab = ttk.Frame(notebook, padding=2, style='CameraContainer.TFrame')
        notebook.add(confirm_tab, text="📊 Confirm")
        
        # Create a frame to hold all content in confirm tab
        confirm_content = ttk.Frame(confirm_tab, style='CameraContainer.TFrame')
        confirm_content.pack(fill=tk.BOTH, expand=True, padx=2, pady=2)
        
        # STEP 4: VIEW & CONFIRM - NASA SEPARATE TAB NA
        step4_frame = ttk.LabelFrame(confirm_content, text="STEP 4: VIEW & CONFIRM", padding=2,
                                    style='CameraPanel.TLabelframe')
        step4_frame.pack(fill=tk.X, pady=(0, 2), padx=2)
        
        btn_frame4 = ttk.Frame(step4_frame, style='CameraContainer.TFrame')
        btn_frame4.pack(fill=tk.X, padx=0, pady=0)
        
        self.view_data_btn = ttk.Button(
            btn_frame4,
            text="📊 View Data",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.view_data_btn, 'Maroon.TButton'), 
                            self.view_extracted_data()],
            state=tk.DISABLED,
            width=15,
            style='Maroon.TButton'
        )
        self.view_data_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        self.confirm_btn = ttk.Button(
            btn_frame4,
            text="✅ Confirm & Generate PDF",
            command=lambda: [self.play_click_sound(),
                            self.button_click_effect(self.confirm_btn, 'PrimaryMaroon.TButton'), 
                            self.confirm_and_generate_pdf()],
            style='PrimaryMaroon.TButton',
            state=tk.DISABLED,
            width=15
        )
        self.confirm_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        # Add Adjust Border button
        self.adjust_border_btn = ttk.Button(
            btn_frame4,
            text="🎨 Adjust Border",
            command=lambda: [self.play_click_sound(),
                            self.open_border_customization()],
            style='Maroon.TButton',
            state=tk.DISABLED,
            width=15
        )
        self.adjust_border_btn.pack(side=tk.LEFT, padx=1, fill=tk.X, expand=True)
        
        # Status info
        status_frame = ttk.LabelFrame(confirm_content, text="SYSTEM STATUS", padding=2,
                                     style='CameraPanel.TLabelframe')
        status_frame.pack(fill=tk.X, pady=(2, 2), padx=2)
        
        status_grid = ttk.Frame(status_frame, style='CameraContainer.TFrame')
        status_grid.pack(fill=tk.X, padx=2, pady=2)
        
        # Camera status
        ttk.Label(status_grid, text="Camera:", font=('Arial', 9, 'bold'), 
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=0, column=0, sticky=tk.W, pady=1)
        camera_status = "✅ Connected" if self.camera_available else "❌ Not Available"
        status_color = '#4E0B0B' if self.camera_available else '#A31515'
        ttk.Label(status_grid, text=camera_status, font=('Arial', 9),
                 foreground=status_color, background='#FDF2EE').grid(row=0, column=1, sticky=tk.W, pady=1)
        
        # PDF status
        ttk.Label(status_grid, text="PDF Gen:", font=('Arial', 9, 'bold'),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=1, column=0, sticky=tk.W, pady=1)
        pdf_status = "✅ Available" if REPORTLAB_AVAILABLE else "❌ Not Installed"
        pdf_color = '#4E0B0B' if REPORTLAB_AVAILABLE else '#A31515'
        ttk.Label(status_grid, text=pdf_status, font=('Arial', 9),
                 foreground=pdf_color, background='#FDF2EE').grid(row=1, column=1, sticky=tk.W, pady=1)
        
        # API status
        ttk.Label(status_grid, text="API Key:", font=('Arial', 9, 'bold'),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=2, column=0, sticky=tk.W, pady=1)
        api_status = "✅ Primary" if not self.scanner.key_switched else "⚠️ Backup"
        ttk.Label(status_grid, text=api_status, font=('Arial', 9),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=2, column=1, sticky=tk.W, pady=1)
        
        # Quick actions - compact
        actions_frame = ttk.LabelFrame(confirm_content, text="QUICK ACTIONS", padding=2,
                                      style='CameraPanel.TLabelframe')
        actions_frame.pack(fill=tk.X, pady=(2, 2), padx=2)
        
        ttk.Button(actions_frame, text="Open Results Folder", 
                  command=lambda: [self.play_click_sound(), self.open_results_folder()],
                  style='Maroon.TButton').pack(fill=tk.X, pady=1, padx=2)
        ttk.Button(actions_frame, text="View PDF Folder", 
                  command=lambda: [self.play_click_sound(), self.open_pdf_folder()],
                  style='Maroon.TButton').pack(fill=tk.X, pady=1, padx=2)
        ttk.Button(actions_frame, text="Open Pictures Folder", 
                  command=lambda: [self.play_click_sound(), self.open_pictures_folder()],
                  style='Maroon.TButton').pack(fill=tk.X, pady=1, padx=2)
        
        # Statistics
        stats_frame = ttk.LabelFrame(confirm_content, text="STATISTICS", padding=2,
                                    style='CameraPanel.TLabelframe')
        stats_frame.pack(fill=tk.X, pady=(2, 2), padx=2)
        
        stats_grid = ttk.Frame(stats_frame, style='CameraContainer.TFrame')
        stats_grid.pack(fill=tk.X, padx=2, pady=2)
        
        ttk.Label(stats_grid, text="Scans Today:", font=('Arial', 9, 'bold'),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=0, column=0, sticky=tk.W, pady=1)
        ttk.Label(stats_grid, text="0", font=('Arial', 9),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=0, column=1, sticky=tk.W, pady=1)
        
        ttk.Label(stats_grid, text="Successful:", font=('Arial', 9, 'bold'),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=1, column=0, sticky=tk.W, pady=1)
        ttk.Label(stats_grid, text="0", font=('Arial', 9),
                 foreground='#4E0B0B', background='#FDF2EE').grid(row=1, column=1, sticky=tk.W, pady=1)
        
        # =========== RIGHT SIDE: PDF PREVIEW ===========
        right_frame = ttk.Frame(main_frame, padding=5, style='PreviewContainer.TFrame')
        right_frame.grid(row=0, column=1, sticky="nsew", padx=(5, 0))
        
        # === FIX: Lock right frame dimensions ===
        right_frame.configure(width=650)
        right_frame.grid_propagate(False)  # Prevent grid from resizing
        # =========================================
        
        # Initial right side - SELECT DOCUMENT TYPE FIRST
        self.right_placeholder = ttk.LabelFrame(right_frame, text="📄 PDF PREVIEW", padding=20,
                                              style='PreviewPanel.TLabelframe')
        self.right_placeholder.pack(fill=tk.BOTH, expand=True)
        
        # === FIX: Lock placeholder dimensions ===
        self.right_placeholder.configure(width=640, height=900)
        self.right_placeholder.pack_propagate(False)
        # =========================================
        
        # Instruction label
        instruction = ttk.Label(
            self.right_placeholder,
            text="📋 PLEASE SELECT DOCUMENT TYPE FIRST\n\n" +
                 "1. Click 'TYPE A' for OWNERSHIP CERTIFICATE\n" +
                 "2. Click 'TYPE B' for TRANSFER CERTIFICATE\n\n" +
                 "The EXACT PDF template will appear here",
            font=('Arial', 14),
            foreground='#7A6A6A',
            justify=tk.CENTER,
            background='#FBEBE6'
        )
        instruction.pack(expand=True)
        
        # PDF Preview section with scrollbar - FIXED: Using ScrollableFrame with consistent width
        self.preview_frame = ScrollableFrame(right_frame)
        
        # Status bar - THINNER
        self.status_var = tk.StringVar()
        self.status_var.set("Ready. Please follow the steps from top to bottom.")
        
        status_bar = ttk.Label(
            main_frame,
            textvariable=self.status_var,
            relief=tk.SUNKEN,
            font=('Arial', 10, 'bold'),
            background='#FFFFFF',
            foreground='#4E0B0B',
            padding=6
        )
        status_bar.grid(row=1, column=0, columnspan=2, sticky="ew", pady=(8, 0))
        
        # Update camera status
        if not self.camera_available:
            self.status_var.set("⚠️ Camera not available. Please use 'UPLOAD PICTURE' button.")
            self.take_pic_btn.config(state=tk.DISABLED)
        
        # ================== CONFIGURE CUSTOM STYLES ==================
        # Camera container style
        style.configure('CameraContainer.TFrame',
                       background='#FDF2EE')
        
        # Preview container style
        style.configure('PreviewContainer.TFrame',
                       background='#FBEBE6')
        
        # Main frame style
        style.configure('Main.TFrame',
                       background='#FFFFFF')
        
        # Panel styles for camera side
        style.configure('CameraPanel.TLabelframe',
                       background='#FDF2EE',
                       foreground='#4E0B0B',
                       relief='solid',
                       borderwidth=2,
                       bordercolor='#6F0F0F')
        
        style.configure('CameraPanel.TLabelframe.Label',
                       background='#FDF2EE',
                       foreground='#4E0B0B',
                       font=('Arial', 10, 'bold'))
        
        # Panel styles for preview side
        style.configure('PreviewPanel.TLabelframe',
                       background='#FBEBE6',
                       foreground='#4E0B0B',
                       relief='solid',
                       borderwidth=2,
                       bordercolor='#6F0F0F')
        
        style.configure('PreviewPanel.TLabelframe.Label',
                       background='#FBEBE6',
                       foreground='#4E0B0B',
                       font=('Arial', 10, 'bold'))
        
        # Button styles
        style.configure('Maroon.TButton', 
                       background='#7C1414',
                       foreground='white',
                       font=('Arial', 9),
                       borderwidth=2,
                       relief='raised',
                       padding=4,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        style.map('Maroon.TButton',
                 background=[('active', '#5A0A0A'),
                           ('disabled', '#D6D6D6')],
                 foreground=[('disabled', '#7A6A6A')],
                 bordercolor=[('disabled', '#D6D6D6')])
        
        style.configure('PrimaryMaroon.TButton', 
                       background='#7C1414',
                       foreground='white',
                       font=('Arial', 10, 'bold'),
                       borderwidth=2,
                       relief='raised',
                       padding=6,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        style.map('PrimaryMaroon.TButton',
                 background=[('active', '#5A0A0A'),
                           ('disabled', '#D6D6D6')],
                 foreground=[('disabled', '#7A6A6A')],
                 bordercolor=[('disabled', '#D6D6D6')])
        
        # Clicked button styles
        style.configure('MaroonClicked.TButton', 
                       background='#4E0B0B',
                       foreground='white',
                       font=('Arial', 9),
                       borderwidth=2,
                       relief='sunken',
                       padding=4,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        
        style.configure('PrimaryMaroonClicked.TButton', 
                       background='#4E0B0B',
                       foreground='white',
                       font=('Arial', 10, 'bold'),
                       borderwidth=2,
                       relief='sunken',
                       padding=6,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        
        # Selected state styles
        style.configure('SelectedMaroon.TButton', 
                       background='#4E0B0B',
                       foreground='white',
                       font=('Arial', 9, 'bold'),
                       borderwidth=2,
                       relief='sunken',
                       padding=4,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        
        style.configure('SelectedPrimaryMaroon.TButton', 
                       background='#4E0B0B',
                       foreground='white',
                       font=('Arial', 10, 'bold'),
                       borderwidth=2,
                       relief='sunken',
                       padding=6,
                       focusthickness=0,
                       focuscolor='none',
                       bordercolor='#6F0F0F')
        
        # Notebook style - smaller tabs
        style.configure('TNotebook',
                       background='#FDF2EE',
                       borderwidth=2)
        style.configure('TNotebook.Tab',
                       background='#FDF2EE',
                       foreground='#4E0B0B',
                       padding=[6, 2],
                       borderwidth=2,
                       focusthickness=0,
                       font=('Arial', 9))
        style.map('TNotebook.Tab',
                 background=[('selected', '#7C1414'),
                           ('active', '#5A0A0A')],
                 foreground=[('selected', 'white'),
                           ('active', 'white')])
        
        # Set initial focus
        self.take_pic_btn.focus_set()
    
    def open_border_customization(self):
        """Open the border customization panel"""
        if self.scanner.current_doc_type:
            BorderCustomizationPanel(
                self.root,
                self.scanner,
                self.scanner.current_doc_type,
                self.refresh_preview
            )
        else:
            messagebox.showwarning("No Document Type", "Please select a document type first.")
    
    def refresh_preview(self):
        """Refresh the PDF preview after border changes"""
        if self.scanner.extracted_data_for_preview:
            self.select_document_type(self.scanner.current_doc_type)
            self.add_data_overlay(self.scanner.extracted_data_for_preview)
    
    # ✅ FIXED: Retake/Replace button - NOW CORRECTLY CAPTURES CAMERA STATUS AND RESETS CAPTURE FLAG
    def retake_replace_picture(self):
        """Reset current picture and allow user to retake or re-upload"""
        # ========== STEP 1: CLEAR CAPTURED STATE ==========
        # Reset scanner state - clear image variables
        self.scanner.reset_captured_state()
        
        # ========== STEP 2: RESET UI STATE ==========
        # Clear camera display
        self.camera_display.config(image='', text='Initializing camera...', background='#FDF2EE')
        
        # === FIX: Restore fixed camera display dimensions ===
        self.camera_display.configure(width=800, height=600)
        # ====================================================
        
        # Reset UI status labels
        self.pic_status_label.config(text="No picture taken yet", foreground='#7A6A6A')
        self.pic_path_label.config(text="")
        
        # ========== STEP 3: DISABLE ACTION BUTTONS ==========
        # Disable scan, confirm, and view buttons until new picture is taken
        self.scan_btn.config(state=tk.DISABLED)
        self.confirm_btn.config(state=tk.DISABLED)
        self.view_data_btn.config(state=tk.DISABLED)
        self.adjust_border_btn.config(state=tk.DISABLED)
        
        # ========== STEP 4: RESET CAPTURE FLAG ==========
        self.capture_performed = False  # Reset the capture performed flag
        # ================================================
        
        # ========== STEP 5: CLEAR PDF PREVIEW ==========
        # Clear PDF preview if template is shown
        if hasattr(self, 'pdf_preview_label') and self.pdf_preview_label:
            # Reset to empty template based on selected document type
            if self.scanner.current_doc_type == 'A':
                self.show_empty_template_ownership()
            elif self.scanner.current_doc_type == 'B':
                self.show_empty_template_transfer()
        
        # ========== STEP 6: REACTIVATE CAMERA FEED ==========
        # Force stop any existing camera feed
        self.stop_camera_feed()
        
        # Re-initialize camera
        print("🔄 Retake/Replace: Re-initializing camera...")
        # === 🔴 FIXED: Capture return value from initialize_camera ===
        self.camera_available = self.scanner.initialize_camera(0)  # ← THIS LINE FIXES THE BUG
        
        if self.camera_available:
            # Start camera feed
            self.start_camera_feed()
            self.status_var.set("🔄 Camera restarted. Please take or upload a new picture.")
            print("✅ Retake/Replace: Camera successfully reactivated")
        else:
            self.status_var.set("⚠️ Camera not available. Please use 'UPLOAD PICTURE' button.")
            print("⚠️ Retake/Replace: Camera not available")
        
        # ✅ FIX: Ensure upload button is enabled regardless of camera state
        self.upload_btn.config(state=tk.NORMAL)
        
        # Show message
        messagebox.showinfo("Retake/Replace", 
                          "✅ Previous picture has been cleared.\n\n"
                          "Please take a new picture or upload a different one.\n"
                          "Camera feed has been restarted.")
    
    def open_results_folder(self):
        """Open results folder in file explorer"""
        try:
            if os.path.exists("scan_results"):
                os.startfile("scan_results")
            else:
                messagebox.showinfo("Folder", "Results folder not found.")
        except:
            messagebox.showinfo("Folder", "Cannot open folder.")
    
    def open_pdf_folder(self):
        """Open PDF folder in file explorer - FIXED: Now points to local folder"""
        try:
            target_folder = "generated_pdfs"  # Local folder
            if os.path.exists(target_folder):
                os.startfile(target_folder)
            else:
                os.makedirs(target_folder, exist_ok=True)
                os.startfile(target_folder)
        except:
            messagebox.showinfo("Folder", "Cannot open folder.")
    
    def open_pictures_folder(self):
        """Open pictures folder in file explorer"""
        try:
            if os.path.exists("taken_pictures"):
                os.startfile("taken_pictures")
            else:
                messagebox.showinfo("Folder", "Pictures folder not found.")
        except:
            messagebox.showinfo("Folder", "Cannot open folder.")
    
    def setup_keyboard_shortcuts(self):
        """Setup keyboard shortcuts"""
        self.root.bind('<Control-t>', lambda e: [self.play_click_sound(), self.button_click_effect(self.take_pic_btn, 'Maroon.TButton'), self.take_picture()])
        self.root.bind('<Control-u>', lambda e: [self.play_click_sound(), self.button_click_effect(self.upload_btn, 'Maroon.TButton'), self.upload_picture()])
        self.root.bind('<Control-r>', lambda e: [self.play_click_sound(), self.button_click_effect(self.retake_replace_btn, 'Maroon.TButton'), self.retake_replace_picture()])
        self.root.bind('<Control-a>', lambda e: [self.play_click_sound(), self.button_click_effect(self.type_a_btn, 'Maroon.TButton'), self.select_document_type('A')])
        self.root.bind('<Control-b>', lambda e: [self.play_click_sound(), self.button_click_effect(self.type_b_btn, 'Maroon.TButton'), self.select_document_type('B')])
        self.root.bind('<Control-s>', lambda e: [self.play_click_sound(), self.button_click_effect(self.scan_btn, 'PrimaryMaroon.TButton'), self.scan_picture()] if self.scan_btn['state'] == 'normal' else None)
        self.root.bind('<Control-v>', lambda e: [self.play_click_sound(), self.button_click_effect(self.view_data_btn, 'Maroon.TButton'), self.view_extracted_data()] if self.view_data_btn['state'] == 'normal' else None)
        self.root.bind('<Control-c>', lambda e: [self.play_click_sound(), self.button_click_effect(self.confirm_btn, 'PrimaryMaroon.TButton'), self.confirm_and_generate_pdf()] if self.confirm_btn['state'] == 'normal' else None)
    
    def apply_settings(self):
        """Apply saved settings"""
        theme = self.scanner.settings.get('theme', 'light')
        if theme == 'dark':
            self.root.configure(bg='#2c3e50')
    
    def select_document_type(self, doc_type):
        """Select document type and show appropriate template - FIXED: Consistent sizes with proper background"""
        # First, reset all button states
        self.reset_button_states()
        
        # Set the current document type
        self.scanner.current_doc_type = doc_type
        
        # Highlight the selected button PERMANENTLY
        if doc_type == 'A':
            self.type_a_btn.config(style='SelectedMaroon.TButton')
            doc_name = "OWNERSHIP CERTIFICATE"
        else:
            self.type_b_btn.config(style='SelectedMaroon.TButton')
            doc_name = "TRANSFER CERTIFICATE"
        
        # Hide placeholder and show preview frame with scrollbar
        self.right_placeholder.pack_forget()
        
        # === FIX: Ensure preview frame is properly configured and refreshed ===
        self.preview_frame.pack(fill=tk.BOTH, expand=True)
        self.preview_frame.configure(width=620)
        self.preview_frame.pack_propagate(False)
        self.preview_frame.update_idletasks()  # Force immediate refresh
        # =====================================================================
        
        # Clear previous content
        for widget in self.preview_frame.scrollable_frame.winfo_children():
            widget.destroy()
        
        # Force scrollable frame to refresh
        self.preview_frame.scrollable_frame.update_idletasks()
        
        # Show appropriate empty template based on selection
        if doc_type == 'A':
            self.show_empty_template_ownership()
        else:
            self.show_empty_template_transfer()
        
        # Update button states
        if doc_type == 'A':
            self.selected_type_label.config(
                text=f"✅ Selected: TYPE A - {doc_name}",
                foreground='#4E0B0B',
                font=('Arial', 9, 'bold')
            )
        else:
            self.selected_type_label.config(
                text=f"✅ Selected: TYPE B - {doc_name}",
                foreground='#4E0B0B',
                font=('Arial', 9, 'bold')
            )
        
        # Enable scan button if picture is available
        if self.scanner.is_captured:
            self.scan_btn.config(state=tk.NORMAL)
        
        self.status_var.set(f"✅ {doc_name} template loaded. Ready to scan.")
    
    # ============== 🎯 PREVIEW TEMPLATES EXTRACTED FROM CODE 2 ==============
    # These template methods are taken EXCLUSIVELY from CODE 2, with the 
    # following critical fixes applied to CODE 1's frame structure:
    # 
    # 1. Background color changed from white (#FFFFFF) to beige (#FBEBE6)
    #    to match PreviewContainer.TFrame background for seamless integration
    # 2. Text color changed from #6F0F0F to darker #4E0B0B for better contrast
    # 3. Border thickness: 2 pixels (from CODE 2)
    # 4. All static labels, headers, underlines, and notice text preserved
    # 5. Template dimensions: 620x900 (Ownership) and 620x1000 (Transfer)
    # 6. BORDER CUSTOMIZATION: Added support for customizable borders via SettingsManager
    # ========================================================================
    
    def show_empty_template_ownership(self):
        """Show OWNERSHIP certificate template - EXTRACTED FROM CODE 2, adapted for CODE 1's background"""
        # FIXED: Use background color matching the preview container for seamless integration
        width, height = 620, 900
        bg_color = '#FBEBE6'  # Match PreviewContainer.TFrame background (from CODE 1)
        text_color = self.scanner.settings.get('border_color', '#4E0B0B')  # Use settings for border color
        border_color = self.scanner.settings.get('border_color', '#4E0B0B')  # Document border color
        
        # Get custom border settings for Ownership template
        border_top = self.scanner.settings.get('ownership_border_top', 15)
        border_bottom = self.scanner.settings.get('ownership_border_bottom', 15)
        border_left = self.scanner.settings.get('ownership_border_left', 15)
        border_right = self.scanner.settings.get('ownership_border_right', 15)
        border_thickness = self.scanner.settings.get('border_thickness', 2)
        
        template = Image.new('RGB', (width, height), color=bg_color)
        draw = ImageDraw.Draw(template)
        
        # Try to load font - PRESERVED from CODE 2
        try:
            font_paths = [
                "arial.ttf", "arialbd.ttf", "ariali.ttf",
                "/usr/share/fonts/truetype/msttcorefonts/Arial.ttf",
                "/System/Library/Fonts/Arial.ttf"
            ]
            title_font = None
            header_font = None
            body_font = None
            
            for font_path in font_paths:
                try:
                    title_font = ImageFont.truetype(font_path, 18)
                    header_font = ImageFont.truetype(font_path, 14)
                    body_font = ImageFont.truetype(font_path, 11)
                    break
                except:
                    continue
            
            if title_font is None:
                title_font = ImageFont.load_default()
                header_font = ImageFont.load_default()
                body_font = ImageFont.load_default()
        except:
            title_font = ImageFont.load_default()
            header_font = ImageFont.load_default()
            body_font = ImageFont.load_default()
        
        # ========== CUSTOMIZABLE BORDER ==========
        # Draw a customizable border around the document content area
        # Border settings can be adjusted via SettingsManager
        margin_top = border_top
        margin_bottom = border_bottom
        margin_left = border_left
        margin_right = border_right
        
        draw.rectangle(
            [margin_left, margin_top, width - margin_right, height - margin_bottom],
            outline=border_color,
            width=border_thickness
        )
        # ==========================================
        
        # Draw template border - THICKER BORDER (2 pixels) - PRESERVED from CODE 2
        draw.rectangle([border_thickness, border_thickness, width-border_thickness, height-border_thickness], 
                      outline=text_color, width=border_thickness)
        
        # Top left - Form number
        draw.text((25, 20), "Accountable Form No. 52", fill=text_color, font=body_font)
        draw.text((25, 40), "Revised January 1992", fill=text_color, font=body_font)
        
        # Top right - ORIGINAL and No. __________ (NUMBERS LANG WALANG BTG)
        draw.text((width-130, 20), "ORIGINAL", fill=text_color, font=body_font)
        draw.text((width-130, 40), "No. __________", fill=text_color, font=body_font)
        
        # Government header
        draw.text((width//2, 70), "REPUBLIC OF THE PHILIPPINES", fill=text_color, anchor='mm', font=header_font)
        draw.text((width//2, 90), "PROVINCE OF BATANGAS", fill=text_color, anchor='mm', font=header_font)
        draw.text((width//2, 110), "MUNICIPALITY OF PADRE GARCIA", fill=text_color, anchor='mm', font=header_font)
        
        # Title
        title_y = 160
        draw.text((width//2, title_y), "KATIBAYAN NG PAGMAMAY-ARI", fill=text_color, anchor='mm', font=title_font)
        draw.text((width//2, title_y + 25), "NG MALALAKING BAKA", fill=text_color, anchor='mm', font=title_font)
        draw.text((width//2, title_y + 50), "(Certificate of Ownership of Large Cattle)", fill=text_color, anchor='mm', font=body_font)
        
        # ================== SECTION 1: CERTIFICATE DETAILS ==================
        section1_y = title_y + 80
        
        # SECTION HEADER
        draw.text((20, section1_y), "I. MGA DETALYE NG SERTIPIKADO (Certificate Details)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section1_y+15, width-20, section1_y+15], fill=text_color, width=1)
        
        # Date field
        date_y = section1_y + 30
        draw.text((30, date_y), "Petsa (Date):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        text_height = 14
        underline_y = date_y + text_height - 2
        draw.line([130, underline_y, 390, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 2: OWNER INFORMATION ==================
        section2_y = date_y + 35
        
        # SECTION HEADER
        draw.text((20, section2_y), "II. MGA IMPORMASYON NG MAY-ARI (Owner Information)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section2_y+15, width-20, section2_y+15], fill=text_color, width=1)
        
        # Name field
        name_y = section2_y + 30
        draw.text((30, name_y), "Pangalan (Name):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        underline_y = name_y + text_height - 2
        draw.line([160, underline_y, width-30, underline_y], fill=text_color, width=1)
        
        # Address field
        address_y = name_y + 25
        draw.text((30, address_y), "Tirahan (Address):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        underline_y = address_y + text_height - 2
        draw.line([160, underline_y, width-30, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 3: CATTLE DETAILS ==================
        section3_y = address_y + 35
        
        # SECTION HEADER
        draw.text((20, section3_y), "III. MGA DETALYE NG HAYOP (Cattle Details)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section3_y+15, width-20, section3_y+15], fill=text_color, width=1)
        
        # Cattle fields
        cattle_y = section3_y + 30
        cattle_fields = [
            "Uri ng Hayop (Type of Cattle):",
            "Kasarian (Sex):",
            "Gulang (Age):",
            "Palatandaan ng Bayan (Municipality Brand):",
            "Palatandaan ng May-ari (Owner Brand):"
        ]
        
        # UNIFORM UNDERLINE POSITIONS
        underline_start = 270
        underline_end = width-40
        
        for i, field in enumerate(cattle_fields):
            y_pos = cattle_y + (i * 25)
            draw.text((30, y_pos), field, fill=text_color, font=body_font)
            
            # UNDERLINE POSITION
            underline_y = y_pos + text_height - 2
            draw.line([underline_start, underline_y, underline_end, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 4: NOTICES ==================
        section4_y = cattle_y + 140
        
        # DIVIDER LINE
        draw.line([15, section4_y, width-15, section4_y], fill=text_color, width=1)
        
        notice_y = section4_y + 25
        
        # SECTION HEADER
        draw.text((20, notice_y), "IV. MGA PABATID (NOTICES)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, notice_y+15, width-20, notice_y+15], fill=text_color, width=1)
        
        # Notice text
        notice_start_y = notice_y + 30
        
        notice_text = [
            "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
            "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
            "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
            "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
            "Pampangasiwaan)"
        ]
        
        for i, line in enumerate(notice_text):
            draw.text((30, notice_start_y + (i * 20)), line, fill=text_color, font=body_font)
        
        # Footer
        footer_y = height - 40
        draw.text((width//2, footer_y), "• Official Document • Municipality of Padre Garcia, Batangas •", 
                 fill=text_color, anchor='mm', font=body_font)
        
        # Store image reference
        self.current_template_image = ImageTk.PhotoImage(template)
        
        # Clear previous content
        for widget in self.preview_frame.scrollable_frame.winfo_children():
            widget.destroy()
        
        # Create label inside scrollable frame
        self.pdf_preview_label = tk.Label(self.preview_frame.scrollable_frame, 
                                         image=self.current_template_image,
                                         bg=bg_color,  # Match background color
                                         width=600,  # Fixed width
                                         height=880)  # Fixed height
        self.pdf_preview_label.pack(pady=0)
        self.pdf_preview_label.pack_propagate(False)  # Prevent resizing
        self.empty_template_shown = True
    
    def show_empty_template_transfer(self):
        """Show TRANSFER certificate template - EXTRACTED FROM CODE 2, adapted for CODE 1's background"""
        # FIXED: Use background color matching the preview container for seamless integration
        width, height = 620, 1000
        bg_color = '#FBEBE6'  # Match PreviewContainer.TFrame background (from CODE 1)
        text_color = self.scanner.settings.get('border_color', '#4E0B0B')  # Use settings for border color
        border_color = self.scanner.settings.get('border_color', '#4E0B0B')  # Document border color
        
        # Get custom border settings for Transfer template
        border_top = self.scanner.settings.get('transfer_border_top', 60)
        border_bottom = self.scanner.settings.get('transfer_border_bottom', 60)
        border_left = self.scanner.settings.get('transfer_border_left', 10)
        border_right = self.scanner.settings.get('transfer_border_right', 10)
        border_thickness = self.scanner.settings.get('border_thickness', 2)
        
        template = Image.new('RGB', (width, height), color=bg_color)
        draw = ImageDraw.Draw(template)
        
        # Try to load font - PRESERVED from CODE 2
        try:
            font_paths = [
                "arial.ttf", "arialbd.ttf", "ariali.ttf",
                "/usr/share/fonts/truetype/msttcorefonts/Arial.ttf",
                "/System/Library/Fonts/Arial.ttf"
            ]
            title_font = None
            header_font = None
            body_font = None
            
            for font_path in font_paths:
                try:
                    title_font = ImageFont.truetype(font_path, 16)
                    header_font = ImageFont.truetype(font_path, 14)
                    body_font = ImageFont.truetype(font_path, 11)
                    break
                except:
                    continue
            
            if title_font is None:
                title_font = ImageFont.load_default()
                header_font = ImageFont.load_default()
                body_font = ImageFont.load_default()
        except:
            title_font = ImageFont.load_default()
            header_font = ImageFont.load_default()
            body_font = ImageFont.load_default()
        
        # ========== CUSTOMIZABLE BORDER ==========
        # Draw a customizable border around the document content area
        # Border settings can be adjusted via SettingsManager
        margin_top = border_top
        margin_bottom = border_bottom
        margin_left = border_left
        margin_right = border_right
        
        draw.rectangle(
            [margin_left, margin_top, width - margin_right, height - margin_bottom],
            outline=border_color,
            width=border_thickness
        )
        # ==========================================
        
        # Draw template border - THICKER BORDER (2 pixels) - PRESERVED from CODE 2
        draw.rectangle([border_thickness, border_thickness, width-border_thickness, height-border_thickness], 
                      outline=text_color, width=border_thickness)
        
        # ========== MINIMAL ADJUSTMENT: ADD TOP PADDING ==========
        # This is the ONLY change - adding 60 pixels of top padding
        top_padding = 60
        # ========================================================
        
        # ========== CRITICAL FIX: RESTORED HEADER SECTION ==========
        # Top left - Form number (EXACT same as Ownership template) - MOVED DOWN by top_padding
        draw.text((25, 10 + top_padding), "Accountable Form No. 52", fill=text_color, font=body_font)
        draw.text((25, 30 + top_padding), "Revised January 1992", fill=text_color, font=body_font)
        
        # Top right - ORIGINAL and No. __________ (EXACT same as Ownership template) - MOVED DOWN by top_padding
        draw.text((width-150, 10 + top_padding), "ORIGINAL", fill=text_color, font=body_font)
        draw.text((width-150, 30 + top_padding), "No. __________", fill=text_color, font=body_font)
        # ===========================================================
        
        # Government header - MOVED DOWN by top_padding
        draw.text((width//2, 70 + top_padding), "REPUBLIC OF THE PHILIPPINES", fill=text_color, anchor='mm', font=header_font)
        draw.text((width//2, 90 + top_padding), "PROVINCE OF BATANGAS", fill=text_color, anchor='mm', font=header_font)
        draw.text((width//2, 110 + top_padding), "MUNICIPALITY OF PADRE GARCIA", fill=text_color, anchor='mm', font=header_font)
        
        # Title - MOVED DOWN by top_padding
        title_y = 160 + top_padding
        draw.text((width//2, title_y), "KATIBAYAN NG PAGLILIPAT", fill=text_color, anchor='mm', font=title_font)
        draw.text((width//2, title_y + 20), "NG PAGMAMAY-ARI", fill=text_color, anchor='mm', font=title_font)
        draw.text((width//2, title_y + 40), "NG MALALAKING BAKA", fill=text_color, anchor='mm', font=title_font)
        draw.text((width//2, title_y + 65), "(Certificate of Transfer of Ownership of Large Cattle)", 
                 fill=text_color, anchor='mm', font=body_font)
        
        # ================== SECTION 1: PARTIES INFORMATION ==================
        section1_y = title_y + 100
        
        # SECTION HEADER
        draw.text((20, section1_y), "I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section1_y+15, width-20, section1_y+15], fill=text_color, width=1)
        
        # Date field
        date_y = section1_y + 30
        draw.text((30, date_y), "Petsa (Date):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        text_height = 14
        underline_y = date_y + text_height - 2
        draw.line([130, underline_y, 390, underline_y], fill=text_color, width=1)
        
        # Parties fields
        parties_y = date_y + 30
        parties_fields = [
            "Pangalan ng Nagbibili (Seller's Name):",
            "Tirahan ng Nagbibili (Seller's Address):",
            "Pangalan ng Bumibili (Buyer's Name):",
            "Tirahan ng Bumibili (Buyer's Address):",
            "Halaga ng Bilihan (Purchase Price):"
        ]
        
        # UNDERLINE POSITIONS
        underline_start = 220
        underline_end = width-100
        
        for i, field in enumerate(parties_fields):
            y_pos = parties_y + (i * 25)
            draw.text((30, y_pos), field, fill=text_color, font=body_font)
            
            # UNDERLINE POSITION
            underline_y = y_pos + text_height - 2
            draw.line([underline_start, underline_y, underline_end, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 2: CATTLE CHARACTERISTICS ==================
        section2_y = parties_y + 140
        
        # SECTION HEADER
        draw.text((20, section2_y), "II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section2_y+15, width-20, section2_y+15], fill=text_color, width=1)
        
        # Sex field
        sex_y = section2_y + 30
        draw.text((30, sex_y), "Kasarian (Sex):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        underline_y = sex_y + text_height - 2
        draw.line([130, underline_y, 390, underline_y], fill=text_color, width=1)
        
        # Age field
        age_y = sex_y + 25
        draw.text((30, age_y), "Edad (Age):", fill=text_color, font=body_font)
        
        # UNDERLINE POSITION
        underline_y = age_y + text_height - 2
        draw.line([130, underline_y, 390, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 3: DOCUMENT DETAILS ==================
        section3_y = age_y + 35
        
        # SECTION HEADER
        draw.text((20, section3_y), "III. MGA DETALYE NG DOKUMENTO (Document Details)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, section3_y+15, width-20, section3_y+15], fill=text_color, width=1)
        
        # Document fields
        doc_y = section3_y + 30
        doc_fields = [
            "Orihinal na Katibayan Blg. (Original Cert. No.):",
            "Lugar ng Pagkakaloob (Place of Issuance):",
            "Petsa ng Pagkakaloob (Date of Issuance):"
        ]
        
        # UNDERLINE POSITIONS
        underline_start = 280
        underline_end = width-100
        
        for i, field in enumerate(doc_fields):
            y_pos = doc_y + (i * 25)
            draw.text((30, y_pos), field, fill=text_color, font=body_font)
            
            # UNDERLINE POSITION
            underline_y = y_pos + text_height - 2
            draw.line([underline_start, underline_y, underline_end, underline_y], fill=text_color, width=1)
        
        # ================== SECTION 4: NOTICES ==================
        section4_y = doc_y + 90
        
        # DIVIDER LINE
        draw.line([15, section4_y, width-15, section4_y], fill=text_color, width=1)
        
        notice_y = section4_y + 25
        
        # SECTION HEADER
        draw.text((20, notice_y), "IV. MGA PABATID (NOTICES)", fill=text_color, font=header_font)
        
        # BORDER LINE - MAS MALAPIT SA HEADER (only 15 pixels down)
        draw.line([20, notice_y+15, width-20, notice_y+15], fill=text_color, width=1)
        
        # Notice text
        notice_start_y = notice_y + 30
        
        notice_text = [
            "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
            "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
            "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
            "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
            "Pampangasiwaan)"
        ]
        
        for i, line in enumerate(notice_text):
            draw.text((30, notice_start_y + (i * 20)), line, fill=text_color, font=body_font)
        
        # Footer
        footer_y = height - 40
        draw.text((width//2, footer_y), "• Official Document • Municipality of Padre Garcia, Batangas •", 
                 fill=text_color, anchor='mm', font=body_font)
        
        # Store image reference
        self.current_template_image = ImageTk.PhotoImage(template)
        
        # Clear previous content
        for widget in self.preview_frame.scrollable_frame.winfo_children():
            widget.destroy()
        
        # Create label inside scrollable frame
        self.pdf_preview_label = tk.Label(self.preview_frame.scrollable_frame, 
                                         image=self.current_template_image,
                                         bg=bg_color,  # Match background color
                                         width=600,  # Fixed width
                                         height=980)  # Fixed height
        self.pdf_preview_label.pack(pady=0)
        self.pdf_preview_label.pack_propagate(False)  # Prevent resizing
        self.empty_template_shown = True
    
    def update_pdf_preview(self, extracted_data):
        """Update PDF preview with extracted data - FIXED: Use same dimensions as empty template"""
        if not extracted_data:
            return
        
        # Generate updated template with data - FIXED: Always use same dimensions
        self.select_document_type(self.scanner.current_doc_type)
        
        # Add data overlay
        self.add_data_overlay(extracted_data)
        
        # Enable confirm and view data buttons
        self.confirm_btn.config(state=tk.NORMAL)
        self.view_data_btn.config(state=tk.NORMAL)
        self.adjust_border_btn.config(state=tk.NORMAL)
    
    def add_data_overlay(self, data):
        """Add extracted data overlay to template - ONE ORIGINAL CERTIFICATE NUMBER ONLY"""
        if not self.current_template_image:
            return
        
        # Create a new image with data
        doc_type = self.scanner.current_doc_type
        
        # === FIX: Use consistent background color ===
        bg_color = '#FBEBE6'
        text_color = '#4E0B0B'
        border_color = self.scanner.settings.get('border_color', '#4E0B0B')
        border_thickness = self.scanner.settings.get('border_thickness', 2)
        # ============================================
        
        # === FIX: Recreate the base template FIRST to ensure all static text is visible ===
        if doc_type == 'A':
            # Recreate ownership template with all static text
            width, height = 620, 900
            pil_image = Image.new('RGB', (width, height), color=bg_color)
            draw = ImageDraw.Draw(pil_image)
            
            # Get custom border settings for Ownership template
            border_top = self.scanner.settings.get('ownership_border_top', 15)
            border_bottom = self.scanner.settings.get('ownership_border_bottom', 15)
            border_left = self.scanner.settings.get('ownership_border_left', 15)
            border_right = self.scanner.settings.get('ownership_border_right', 15)
            
            # ========== CUSTOMIZABLE BORDER ==========
            draw.rectangle(
                [border_left, border_top, width - border_right, height - border_bottom],
                outline=border_color,
                width=border_thickness
            )
            # ==========================================
            
            # Draw ALL static text (copy from show_empty_template_ownership)
            # Top left
            draw.text((25, 20), "Accountable Form No. 52", fill=text_color, font=self._get_font(11))
            draw.text((25, 40), "Revised January 1992", fill=text_color, font=self._get_font(11))
            # Top right
            draw.text((width-150, 20), "ORIGINAL", fill=text_color, font=self._get_font(11))
            draw.text((width-150, 40), "No. __________", fill=text_color, font=self._get_font(11))
            # Government header
            draw.text((width//2, 70), "REPUBLIC OF THE PHILIPPINES", fill=text_color, anchor='mm', font=self._get_font(14))
            draw.text((width//2, 90), "PROVINCE OF BATANGAS", fill=text_color, anchor='mm', font=self._get_font(14))
            draw.text((width//2, 110), "MUNICIPALITY OF PADRE GARCIA", fill=text_color, anchor='mm', font=self._get_font(14))
            # Title
            title_y = 160
            draw.text((width//2, title_y), "KATIBAYAN NG PAGMAMAY-ARI", fill=text_color, anchor='mm', font=self._get_font(18))
            draw.text((width//2, title_y + 25), "NG MALALAKING BAKA", fill=text_color, anchor='mm', font=self._get_font(18))
            draw.text((width//2, title_y + 50), "(Certificate of Ownership of Large Cattle)", fill=text_color, anchor='mm', font=self._get_font(11))
            # SECTION 1
            draw.text((20, title_y + 80), "I. MGA DETALYE NG SERTIPIKADO (Certificate Details)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 95, width-20, title_y + 95], fill=text_color, width=1)
            draw.text((30, title_y + 110), "Petsa (Date):", fill=text_color, font=self._get_font(11))
            draw.line([130, title_y + 122, 390, title_y + 122], fill=text_color, width=1)
            # SECTION 2
            draw.text((20, title_y + 160), "II. MGA IMPORMASYON NG MAY-ARI (Owner Information)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 175, width-20, title_y + 175], fill=text_color, width=1)
            draw.text((30, title_y + 190), "Pangalan (Name):", fill=text_color, font=self._get_font(11))
            draw.line([160, title_y + 202, width-30, title_y + 202], fill=text_color, width=1)
            draw.text((30, title_y + 215), "Tirahan (Address):", fill=text_color, font=self._get_font(11))
            draw.line([160, title_y + 227, width-30, title_y + 227], fill=text_color, width=1)
            # SECTION 3
            draw.text((20, title_y + 260), "III. MGA DETALYE NG HAYOP (Cattle Details)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 275, width-20, title_y + 275], fill=text_color, width=1)
            # Cattle fields
            cattle_fields = [
                "Uri ng Hayop (Type of Cattle):",
                "Kasarian (Sex):",
                "Gulang (Age):",
                "Palatandaan ng Bayan (Municipality Brand):",
                "Palatandaan ng May-ari (Owner Brand):"
            ]
            for i, field in enumerate(cattle_fields):
                y_pos = title_y + 300 + (i * 25)
                draw.text((30, y_pos), field, fill=text_color, font=self._get_font(11))
                draw.line([270, y_pos + 12, width-40, y_pos + 12], fill=text_color, width=1)
            # SECTION 4
            draw.line([15, title_y + 450, width-15, title_y + 450], fill=text_color, width=1)
            draw.text((20, title_y + 475), "IV. MGA PABATID (NOTICES)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 490, width-20, title_y + 490], fill=text_color, width=1)
            # Notice text
            notice_text = [
                "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
                "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
                "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
                "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
                "Pampangasiwaan)"
            ]
            for i, line in enumerate(notice_text):
                draw.text((30, title_y + 515 + (i * 20)), line, fill=text_color, font=self._get_font(9))
            # Footer
            draw.text((width//2, height - 40), "• Official Document • Municipality of Padre Garcia, Batangas •", 
                     fill=text_color, anchor='mm', font=self._get_font(9))
            
        else:
            # Recreate transfer template with all static text INCLUDING HEADER - MOVED DOWN
            width, height = 620, 1000
            pil_image = Image.new('RGB', (width, height), color=bg_color)
            draw = ImageDraw.Draw(pil_image)
            
            # Get custom border settings for Transfer template
            border_top = self.scanner.settings.get('transfer_border_top', 60)
            border_bottom = self.scanner.settings.get('transfer_border_bottom', 60)
            border_left = self.scanner.settings.get('transfer_border_left', 10)
            border_right = self.scanner.settings.get('transfer_border_right', 10)
            
            # ========== CUSTOMIZABLE BORDER ==========
            draw.rectangle(
                [border_left, border_top, width - border_right, height - border_bottom],
                outline=border_color,
                width=border_thickness
            )
            # ==========================================
            
            # ========== ADD TOP PADDING TO MATCH EMPTY TEMPLATE ==========
            top_padding = 60
            # ============================================================
            
            # ========== CRITICAL FIX: HEADER MUST BE INCLUDED HERE TOO ==========
            # Top left - Form number - MOVED DOWN by top_padding
            draw.text((25, 10 + top_padding), "Accountable Form No. 52", fill=text_color, font=self._get_font(11))
            draw.text((25, 30 + top_padding), "Revised January 1992", fill=text_color, font=self._get_font(11))
            
            # Top right - ORIGINAL and No. __________ - MOVED DOWN by top_padding
            draw.text((width-150, 10 + top_padding), "ORIGINAL", fill=text_color, font=self._get_font(11))
            draw.text((width-150, 30 + top_padding), "No. __________", fill=text_color, font=self._get_font(11))
            # ===================================================================
            
            # Government header - MOVED DOWN by top_padding
            draw.text((width//2, 70 + top_padding), "REPUBLIC OF THE PHILIPPINES", fill=text_color, anchor='mm', font=self._get_font(14))
            draw.text((width//2, 90 + top_padding), "PROVINCE OF BATANGAS", fill=text_color, anchor='mm', font=self._get_font(14))
            draw.text((width//2, 110 + top_padding), "MUNICIPALITY OF PADRE GARCIA", fill=text_color, anchor='mm', font=self._get_font(14))
            
            # Title - MOVED DOWN by top_padding
            title_y = 160 + top_padding
            draw.text((width//2, title_y), "KATIBAYAN NG PAGLILIPAT", fill=text_color, anchor='mm', font=self._get_font(16))
            draw.text((width//2, title_y + 20), "NG PAGMAMAY-ARI", fill=text_color, anchor='mm', font=self._get_font(16))
            draw.text((width//2, title_y + 40), "NG MALALAKING BAKA", fill=text_color, anchor='mm', font=self._get_font(16))
            draw.text((width//2, title_y + 65), "(Certificate of Transfer of Ownership of Large Cattle)", 
                     fill=text_color, anchor='mm', font=self._get_font(11))
            # SECTION 1
            draw.text((20, title_y + 100), "I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 115, width-20, title_y + 115], fill=text_color, width=1)
            draw.text((30, title_y + 130), "Petsa (Date):", fill=text_color, font=self._get_font(11))
            draw.line([130, title_y + 142, 390, title_y + 142], fill=text_color, width=1)
            # Parties fields
            parties_fields = [
                "Pangalan ng Nagbibili (Seller's Name):",
                "Tirahan ng Nagbibili (Seller's Address):",
                "Pangalan ng Bumibili (Buyer's Name):",
                "Tirahan ng Bumibili (Buyer's Address):",
                "Halaga ng Bilihan (Purchase Price):"
            ]
            for i, field in enumerate(parties_fields):
                y_pos = title_y + 160 + (i * 25)
                draw.text((30, y_pos), field, fill=text_color, font=self._get_font(11))
                draw.line([220, y_pos + 12, width-100, y_pos + 12], fill=text_color, width=1)
            # SECTION 2
            draw.text((20, title_y + 300), "II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 315, width-20, title_y + 315], fill=text_color, width=1)
            draw.text((30, title_y + 330), "Kasarian (Sex):", fill=text_color, font=self._get_font(11))
            draw.line([130, title_y + 342, 390, title_y + 342], fill=text_color, width=1)
            draw.text((30, title_y + 355), "Edad (Age):", fill=text_color, font=self._get_font(11))
            draw.line([130, title_y + 367, 390, title_y + 367], fill=text_color, width=1)
            # SECTION 3
            draw.text((20, title_y + 390), "III. MGA DETALYE NG DOKUMENTO (Document Details)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 405, width-20, title_y + 405], fill=text_color, width=1)
            doc_fields = [
                "Orihinal na Katibayan Blg. (Original Cert. No.):",
                "Lugar ng Pagkakaloob (Place of Issuance):",
                "Petsa ng Pagkakaloob (Date of Issuance):"
            ]
            for i, field in enumerate(doc_fields):
                y_pos = title_y + 430 + (i * 25)
                draw.text((30, y_pos), field, fill=text_color, font=self._get_font(11))
                draw.line([280, y_pos + 12, width-100, y_pos + 12], fill=text_color, width=1)
            # SECTION 4
            draw.line([15, title_y + 530, width-15, title_y + 530], fill=text_color, width=1)
            draw.text((20, title_y + 555), "IV. MGA PABATID (NOTICES)", fill=text_color, font=self._get_font(14))
            draw.line([20, title_y + 570, width-20, title_y + 570], fill=text_color, width=1)
            # Notice text
            notice_text = [
                "Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517",
                "ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng",
                "paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay",
                "limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning",
                "Pampangasiwaan)"
            ]
            for i, line in enumerate(notice_text):
                draw.text((30, title_y + 595 + (i * 20)), line, fill=text_color, font=self._get_font(9))
            # Footer
            draw.text((width//2, height - 40), "• Official Document • Municipality of Padre Garcia, Batangas •", 
                     fill=text_color, anchor='mm', font=self._get_font(9))
        
        # === THEN add the data overlay on top of the recreated template ===
        
        # Try to load font for data
        try:
            font_paths = ["arialbd.ttf", "arial.ttf"]
            data_font = None
            for font_path in font_paths:
                try:
                    data_font = ImageFont.truetype(font_path, 11)
                    break
                except:
                    continue
            if data_font is None:
                data_font = ImageFont.load_default()
        except:
            data_font = ImageFont.load_default()
        
        # Continue with existing data overlay code...
        data_color = '#000000'  # Black for extracted data
        
        if doc_type == 'A':
            # Ownership certificate - Top-right BTG number
            top_btg_number = data.get('top_right_btg_number', 'N/A')
            if top_btg_number != 'N/A':
                btg_display = str(top_btg_number)
                header_x = 535
                header_y = 40
                draw.text((header_x, header_y), btg_display, 
                         fill=data_color, font=data_font, anchor='ra')
            
            # Other data fields for Type A
            data_positions = {
                'transaction_date': (130, 269),
                'owner_name': (160, 350),
                'owner_address': (160, 376),
                'animal_type': (270, 459),
                'animal_sex': (270, 481),
                'animal_age': (270, 506),
                'municipality_brand': (270, 532),
                'owner_brand': (270, 557),
            }
            
            for field, (x, y) in data_positions.items():
                value = data.get(field, "N/A")
                if value != "N/A":
                    if len(str(value)) > 25:
                        value = str(value)[:22] + "..."
                    draw.text((x, y), str(value), fill=data_color, font=data_font)
        
        else:
            # Transfer certificate - Top-right BTG number - ADJUSTED Y POSITION
            top_btg_number = data.get('top_right_btg_number', 'N/A')
            if top_btg_number != 'N/A':
                btg_display = str(top_btg_number)
                header_x = 535
                header_y = 90  # MOVED FROM 30 to 60 to align with moved header
                draw.text((header_x, header_y), btg_display, 
                         fill=data_color, font=data_font, anchor='ra')
            
            # Original Certificate No. - ONE TIME ONLY
            orig_cert_no = data.get('original_certificate_no', 'N/A')
            if orig_cert_no != 'N/A':
                cert_match = re.search(r'(BTG[-\s]?\d+)', orig_cert_no, re.IGNORECASE)
                if cert_match:
                    display_text = cert_match.group(0).upper()
                else:
                    cert_parts = re.split(r'[;|/,]', orig_cert_no)
                    if cert_parts:
                        display_text = cert_parts[0].strip()
                    else:
                        display_text = orig_cert_no.strip()
                draw.text((280, 648), display_text, fill=data_color, font=data_font)
            
            # Other data fields for Type B
            data_positions = {
                'transfer_date': (130, 350),
                'seller_name': (220, 378),
                'seller_address': (220, 403),
                'buyer_name': (220, 429),
                'buyer_address': (220, 453),
                'purchase_price': (220, 478),
                'animal_sex': (130, 548),
                'animal_age': (130, 573),
                'place_of_issuance': (280, 675),
                'original_certificate_date': (280, 697),
            }
            
            for field, (x, y) in data_positions.items():
                value = data.get(field, "N/A")
                if value != "N/A":
                    if field == 'purchase_price' and str(value).isdigit():
                        value = f"₱{value}"
                    if len(str(value)) > 25:
                        value = str(value)[:22] + "..."
                    draw.text((x, y), str(value), fill=data_color, font=data_font)
        
        # Update display
        updated_image = ImageTk.PhotoImage(pil_image)
        self.pdf_preview_label.configure(image=updated_image, bg=bg_color)
        self.pdf_preview_label.image = updated_image
        
        # Ensure label keeps fixed dimensions
        if doc_type == 'A':
            self.pdf_preview_label.configure(width=600, height=880)
        else:
            self.pdf_preview_label.configure(width=600, height=980)
        self.pdf_preview_label.pack_propagate(False)
        
        # Update status
        self.status_var.set("✅ Data auto-filled in template")
    
    def confirm_and_generate_pdf(self):
        """Confirm the preview and generate final PDF"""
        if not self.scanner.extracted_data_for_preview:
            messagebox.showinfo("No Data", "No data to generate PDF from. Please scan a document first.")
            return
        
        # Create progress window
        progress_window = tk.Toplevel(self.root)
        progress_window.title("Generating PDF")
        progress_window.geometry("400x200")
        progress_window.transient(self.root)
        progress_window.grab_set()
        
        # Make it modal
        progress_window.protocol("WM_DELETE_WINDOW", lambda: None)
        
        # Progress content
        ttk.Label(progress_window, text="📄 GENERATING FINAL PDF", 
                 font=('Arial', 14, 'bold'), foreground='#4E0B0B').pack(pady=20)
        
        ttk.Label(progress_window, text="Creating professional certificate PDF...", 
                 font=('Arial', 11), foreground='#7A6A6A').pack(pady=5)
        
        # Progress bar
        progress_bar = ttk.Progressbar(progress_window, mode='indeterminate', length=300)
        progress_bar.pack(pady=20, padx=20)
        progress_bar.start()
        
        # Status messages
        progress_status = tk.StringVar()
        progress_status.set("Creating PDF document...")
        ttk.Label(progress_window, textvariable=progress_status, 
                 font=('Arial', 9), foreground='#7A6A6A').pack()
        
        # Center the window
        progress_window.update_idletasks()
        x = (self.root.winfo_screenwidth() // 2) - (progress_window.winfo_width() // 2)
        y = (self.root.winfo_screenheight() // 2) - (progress_window.winfo_height() // 2)
        progress_window.geometry(f'+{x}+{y}')
        
        # Generate PDF in background thread
        def generate_pdf():
            try:
                if self.scanner.current_doc_type == 'A':
                    pdf_path = self.scanner.generate_ownership_certificate(self.scanner.extracted_data_for_preview)
                else:
                    pdf_path = self.scanner.generate_transfer_certificate(self.scanner.extracted_data_for_preview)
                
                self.root.after(0, lambda: self.on_pdf_generated(pdf_path, progress_window))
            except Exception as e:
                self.root.after(0, lambda: self.on_pdf_error(str(e), progress_window))
        
        thread = threading.Thread(target=generate_pdf, daemon=True)
        thread.start()
    
    def on_pdf_generated(self, pdf_path, progress_window):
        """Handle PDF generation success"""
        progress_window.destroy()
        
        if pdf_path and os.path.exists(pdf_path):
            messagebox.showinfo("PDF Generated", 
                              f"✅ PDF successfully generated!\n\nLocation: {pdf_path}")
            
            # Auto-open PDF if enabled
            if self.scanner.settings.get('auto_open_pdf', True):
                try:
                    os.startfile(pdf_path)
                except:
                    pass
        else:
            messagebox.showerror("PDF Error", "Failed to generate PDF file.")
    
    def on_pdf_error(self, error_msg, progress_window):
        """Handle PDF generation error"""
        progress_window.destroy()
        messagebox.showerror("PDF Generation Error", 
                           f"Failed to generate PDF:\n{error_msg}")
    
    def view_extracted_data(self):
        """View extracted data (extracted text, actual photo, OCR photo) with editing capability"""
        if not self.scanner.extracted_data_for_preview:
            messagebox.showinfo("No Data", "No extracted data to view. Please scan a document first.")
            return
        
        # Create a new window to display extracted data with editing option
        data_window = tk.Toplevel(self.root)
        data_window.title("📊 Extracted Data")
        data_window.geometry("850x650")
        data_window.transient(self.root)
        data_window.configure(bg='#FDF2EE')
        
        # Title
        ttk.Label(
            data_window,
            text="EXTRACTED CERTIFICATE DATA",
            font=('Arial', 16, 'bold'),
            foreground='#4E0B0B',
            background='#FDF2EE'
        ).pack(pady=(10, 5))
        
        ttk.Label(
            data_window,
            text="Review and edit the extracted data if needed",
            font=('Arial', 10),
            foreground='#7A6A6A',
            background='#FDF2EE'
        ).pack(pady=(0, 15))
        
        # Create notebook for different views
        notebook = ttk.Notebook(data_window)
        notebook.pack(fill=tk.BOTH, expand=True, padx=10, pady=(0, 10))
        
        # Tab 1: Data Editing (New Feature)
        edit_frame = ttk.Frame(notebook)
        notebook.add(edit_frame, text="✏️ Edit Data")
        
        self.setup_data_editing_tab(edit_frame)
        
        # Tab 2: Extracted Text
        text_frame = ttk.Frame(notebook)
        notebook.add(text_frame, text="📝 Text View")
        self.setup_text_view_tab(text_frame)
        
        # Tab 3: Actual Photo
        if self.scanner.captured_image_path and os.path.exists(self.scanner.captured_image_path):
            photo_frame = ttk.Frame(notebook)
            notebook.add(photo_frame, text="📷 Actual Photo")
            self.setup_photo_tab(photo_frame)
        
        # Center the window
        data_window.update_idletasks()
        x = (self.root.winfo_screenwidth() // 2) - (data_window.winfo_width() // 2)
        y = (self.root.winfo_screenheight() // 2) - (data_window.winfo_height() // 2)
        data_window.geometry(f'+{x}+{y}')
    
    def setup_data_editing_tab(self, parent_frame):
        """Setup the data editing tab"""
        # Create scrollable frame for editing
        scroll_frame = ttk.Frame(parent_frame)
        scroll_frame.pack(fill=tk.BOTH, expand=True)
        
        # Add scrollbar
        scrollbar = ttk.Scrollbar(scroll_frame)
        scrollbar.pack(side=tk.RIGHT, fill=tk.Y)
        
        # Create canvas
        canvas = tk.Canvas(scroll_frame, bg='white', yscrollcommand=scrollbar.set)
        canvas.pack(side=tk.LEFT, fill=tk.BOTH, expand=True)
        scrollbar.config(command=canvas.yview)
        
        # Frame inside canvas
        edit_content = ttk.Frame(canvas)
        
        # Create window in canvas
        canvas_window = canvas.create_window((0, 0), window=edit_content, anchor="nw")
        
        # Bind configuration
        def configure_scrollregion(event):
            canvas.configure(scrollregion=canvas.bbox("all"))
        
        edit_content.bind("<Configure>", configure_scrollregion)
        
        # Bind mouse wheel
        def on_mousewheel(event):
            canvas.yview_scroll(int(-1 * (event.delta / 120)), "units")
        
        canvas.bind_all("<MouseWheel>", on_mousewheel)
        
        # Display all extracted data in a table format
        data = self.scanner.extracted_data_for_preview
        
        # Create table headers
        headers_frame = ttk.Frame(edit_content)
        headers_frame.pack(fill=tk.X, padx=10, pady=(10, 5))
        
        ttk.Label(
            headers_frame,
            text="FIELD",
            font=('Arial', 11, 'bold'),
            width=25,
            anchor='w'
        ).pack(side=tk.LEFT, padx=(0, 20))
        
        ttk.Label(
            headers_frame,
            text="EXTRACTED VALUE",
            font=('Arial', 11, 'bold'),
            width=40,
            anchor='w'
        ).pack(side=tk.LEFT, padx=(0, 20))
        
        ttk.Label(
            headers_frame,
            text="ACTION",
            font=('Arial', 11, 'bold'),
            width=15,
            anchor='w'
        ).pack(side=tk.LEFT)
        
        # Separator
        ttk.Separator(edit_content, orient='horizontal').pack(fill=tk.X, padx=10, pady=5)
        
        # Display each field
        for field, value in data.items():
            row_frame = ttk.Frame(edit_content)
            row_frame.pack(fill=tk.X, padx=10, pady=3)
            
            # Field name
            display_name = field.replace('_', ' ').title()
            field_label = ttk.Label(
                row_frame,
                text=display_name,
                font=('Arial', 10),
                width=25,
                anchor='w'
            )
            field_label.pack(side=tk.LEFT, padx=(0, 20))
            
            # Current value
            value_label = ttk.Label(
                row_frame,
                text=str(value),
                font=('Arial', 10),
                width=40,
                anchor='w',
                wraplength=300
            )
            value_label.pack(side=tk.LEFT, padx=(0, 20))
            
            # Edit button
            edit_btn = ttk.Button(
                row_frame,
                text="Edit",
                command=lambda f=field, v=value: self.edit_single_field(f, v),
                width=10
            )
            edit_btn.pack(side=tk.LEFT)
        
        # Add spacing
        ttk.Frame(edit_content, height=20).pack()
        
        # Quick edit buttons at the bottom
        button_frame = ttk.Frame(parent_frame)
        button_frame.pack(fill=tk.X, padx=10, pady=10)
        
        # Open full editor button
        full_edit_btn = ttk.Button(
            button_frame,
            text="🖊️ Open Full Editor",
            command=self.open_full_editor,
            style='PrimaryMaroon.TButton'
        )
        full_edit_btn.pack(side=tk.RIGHT, padx=(5, 0))
        
        # Apply to PDF button
        apply_btn = ttk.Button(
            button_frame,
            text="✅ Apply to PDF Preview",
            command=self.apply_edited_data_to_preview,
            style='Maroon.TButton'
        )
        apply_btn.pack(side=tk.RIGHT, padx=(5, 0))
        
        # Export button
        export_btn = ttk.Button(
            button_frame,
            text="📤 Export Edited Data",
            command=self.export_edited_data,
            style='Maroon.TButton'
        )
        export_btn.pack(side=tk.RIGHT)
    
    def edit_single_field(self, field_name, current_value):
        """Edit a single field in a popup"""
        popup = tk.Toplevel(self.root)
        popup.title(f"Edit {field_name.replace('_', ' ').title()}")
        popup.geometry("500x200")
        popup.transient(self.root)
        
        ttk.Label(
            popup,
            text=f"Edit {field_name.replace('_', ' ').title()}:",
            font=('Arial', 12, 'bold')
        ).pack(pady=(20, 10))
        
        # Large text entry
        entry_frame = ttk.Frame(popup)
        entry_frame.pack(fill=tk.X, padx=20, pady=10)
        
        entry = tk.Text(entry_frame, height=4, width=50, font=('Arial', 10))
        entry.pack(fill=tk.BOTH, expand=True)
        entry.insert('1.0', str(current_value))
        
        # Buttons
        btn_frame = ttk.Frame(popup)
        btn_frame.pack(pady=10)
        
        def save_field():
            new_value = entry.get('1.0', 'end-1c').strip()
            self.scanner.extracted_data_for_preview[field_name] = new_value
            popup.destroy()
            messagebox.showinfo("Field Updated", f"{field_name} has been updated.")
        
        ttk.Button(btn_frame, text="Save", command=save_field).pack(side=tk.LEFT, padx=5)
        ttk.Button(btn_frame, text="Cancel", command=popup.destroy).pack(side=tk.LEFT, padx=5)
    
    def open_full_editor(self):
        """Open the full data editor"""
        if not self.scanner.extracted_data_for_preview:
            messagebox.showinfo("No Data", "No data to edit.")
            return
        
        # Create editor window
        editor = DataEditorGUI(
            self.root,
            self.scanner.extracted_data_for_preview,
            self.scanner.current_doc_type
        )
        
        # Wait for editor to close
        self.root.wait_window(editor.editor_window)
        
        # Update scanner data with edited data
        if hasattr(editor, 'current_data'):
            self.scanner.extracted_data_for_preview = editor.current_data
            self.update_pdf_preview(editor.current_data)
            messagebox.showinfo("Data Updated", "Data has been updated with your edits.")
    
    def apply_edited_data_to_preview(self):
        """Apply current data to PDF preview"""
        self.update_pdf_preview(self.scanner.extracted_data_for_preview)
        messagebox.showinfo("Preview Updated", "PDF preview has been updated with current data.")
    
    def export_edited_data(self):
        """Export edited data to JSON file"""
        try:
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            filename = f"edited_data_{timestamp}.json"
            
            with open(filename, 'w', encoding='utf-8') as f:
                json.dump(self.scanner.extracted_data_for_preview, f, indent=2, ensure_ascii=False)
            
            messagebox.showinfo("Export Complete", f"Data exported to {filename}")
            
        except Exception as e:
            messagebox.showerror("Export Error", f"Failed to export data: {str(e)}")
    
    def setup_text_view_tab(self, parent_frame):
        """Setup text view tab"""
        # Reuse existing text view logic
        text_scroll = tk.Scrollbar(parent_frame)
        text_scroll.pack(side=tk.RIGHT, fill=tk.Y)
        
        text_area = tk.Text(parent_frame, wrap=tk.WORD, yscrollcommand=text_scroll.set,
                          bg='white', fg='#000000')
        text_area.pack(fill=tk.BOTH, expand=True, padx=5, pady=5)
        text_scroll.config(command=text_area.yview)
        
        # Display extracted data
        data = self.scanner.extracted_data_for_preview
        text_area.insert(tk.END, "EXTRACTED CERTIFICATE DATA\n")
        text_area.insert(tk.END, "="*60 + "\n\n")
        
        for key, value in data.items():
            display_key = key.replace('_', ' ').title()
            text_area.insert(tk.END, f"{display_key}: {value}\n")
        
        text_area.config(state=tk.DISABLED)
    
    def setup_photo_tab(self, parent_frame):
        """Setup photo tab"""
        try:
            # Load and display actual photo
            img = Image.open(self.scanner.captured_image_path)
            img.thumbnail((700, 500), Image.Resampling.LANCZOS)
            photo_img = ImageTk.PhotoImage(img)
            
            photo_label = tk.Label(parent_frame, image=photo_img, bg='white')
            photo_label.image = photo_img
            photo_label.pack(pady=10)
            
            file_label = ttk.Label(parent_frame, 
                                  text=f"File: {os.path.basename(self.scanner.captured_image_path)}",
                                  foreground='#7A6A6A')
            file_label.pack()
        except Exception as e:
            ttk.Label(parent_frame, text=f"Cannot load photo: {str(e)}", 
                     foreground='#A31515').pack(pady=20)
    
    def update_camera(self):
        """Update camera display - ONLY if camera_active is True"""
        if not self.camera_active:
            return
            
        if self.camera_available and self.scanner.cap and self.scanner.cap.isOpened():
            ret, frame = self.scanner.cap.read()
            if ret:
                self.current_frame = frame.copy()
                self.update_display(frame)
            else:
                # Camera disconnected
                print("⚠️ Webcam disconnected")
                self.scanner.release_camera()
                self.camera_available = self.scanner.initialize_camera()
        
        # Schedule next update only if camera is still active
        if self.camera_active:
            self.update_camera_job = self.root.after(30, self.update_camera)
    
    def update_display(self, frame):
        """Update image display - FIXED: Force consistent scaling for both capture and upload"""
        h, w = frame.shape[:2]
        
        # === FIX: Force consistent display dimensions ===
        max_width = self.display_width  # 800
        max_height = self.display_height  # 600
        
        scale = min(max_width / w, max_height / h)
        new_width = int(w * scale)
        new_height = int(h * scale)
        # ================================================
        
        resized_frame = cv2.resize(frame, (new_width, new_height))
        
        rgb_image = cv2.cvtColor(resized_frame, cv2.COLOR_BGR2RGB)
        pil_image = Image.fromarray(rgb_image)
        imgtk = ImageTk.PhotoImage(image=pil_image)
        
        self.camera_display.imgtk = imgtk
        self.camera_display.configure(image=imgtk, width=800, height=600)
    
    # ✅ FIXED: Take Picture button - Now respects the capture_performed flag
    def take_picture(self):
        """Take picture from camera - Now with behavioral intercept"""
        # ========== CHECK IF CAPTURE ALREADY PERFORMED ==========
        if self.capture_performed:
            messagebox.showwarning(
                "Capture Already Performed", 
                "❌ You cannot take another picture without pressing 'Retake/Replace' first.\n\n"
                "Please click the 'Retake/Replace' button to start a new capture."
            )
            return
        # =========================================================
        
        if not self.camera_available:
            messagebox.showwarning("Camera Error", "Camera not available!")
            return
        
        self.status_var.set("📸 Taking picture...")
        
        success, frame, filepath = self.scanner.take_picture()
        if success:
            # STOP CAMERA FEED IMMEDIATELY - FIX
            self.stop_camera_feed()
            self.camera_available = False
            
            # Update display with captured picture - NO GREEN TEXT
            self.update_display(frame)
            
            # === FIX: Ensure camera display keeps fixed dimensions ===
            self.camera_display.configure(width=800, height=600)
            # ========================================================
            
            # Update picture info
            self.pic_status_label.config(text="✅ Picture taken successfully", foreground='#4E0B0B')
            self.pic_path_label.config(text=f"File: {os.path.basename(filepath)}")
            
            self.status_var.set("✅ Picture taken! Camera stopped. Now select document type.")
            
            # Enable scan button if type is already selected
            if self.scanner.current_doc_type:
                self.scan_btn.config(state=tk.NORMAL)
            
            # ========== SET CAPTURE PERFORMED FLAG ==========
            self.capture_performed = True
            # ================================================
        else:
            self.status_var.set("❌ Failed to take picture.")
            messagebox.showerror("Camera Error", "Cannot take picture.")
    
    # ✅ FIXED: Upload button - Now respects the capture_performed flag
    def upload_picture(self):
        """Upload picture file - Now with behavioral intercept"""
        
        # ========== CHECK IF CAPTURE ALREADY PERFORMED ==========
        if self.capture_performed:
            messagebox.showwarning(
                "Upload Already Performed", 
                "❌ You cannot upload another file without pressing 'Retake/Replace' first.\n\n"
                "Please click the 'Retake/Replace' button to start a new upload."
            )
            return
        # =========================================================
        
        # ✅ FIX: Camera availability check REMOVED - upload should ALWAYS work!
        
        filetypes = [
            ("Image files", "*.jpg *.jpeg *.png *.bmp *.tiff"),
            ("All files", "*.*")
        ]
        
        filepath = filedialog.askopenfilename(
            title="Select document picture",
            filetypes=filetypes
        )
        
        if filepath:
            self.status_var.set(f"📁 Uploading picture...")
            
            success, image, path = self.scanner.upload_picture(filepath)
            if success:
                # STOP CAMERA FEED IMMEDIATELY
                self.stop_camera_feed()
                self.camera_available = False
                
                # === FIX: Force consistent scaling for uploaded image ===
                # Resize uploaded image to match camera display dimensions
                h, w = image.shape[:2]
                max_width = self.display_width  # 800
                max_height = self.display_height  # 600
                
                scale = min(max_width / w, max_height / h)
                new_width = int(w * scale)
                new_height = int(h * scale)
                
                resized_image = cv2.resize(image, (new_width, new_height))
                # ========================================================
                
                # Display the uploaded picture with fixed dimensions
                self.update_display(resized_image)
                
                # === FIX: Force fixed display dimensions ===
                self.camera_display.configure(width=800, height=600)
                # ============================================
                
                # Update picture info
                self.pic_status_label.config(text="✅ Picture uploaded successfully", foreground='#4E0B0B')
                self.pic_path_label.config(text=f"File: {os.path.basename(filepath)}")
                
                self.status_var.set("✅ Picture uploaded! Camera stopped. Now select document type.")
                
                # ========== SET CAPTURE PERFORMED FLAG ==========
                self.capture_performed = True
                # ================================================
                
                # Enable scan button if type is already selected
                if self.scanner.current_doc_type:
                    self.scan_btn.config(state=tk.NORMAL)
            else:
                self.status_var.set("❌ Failed to upload picture.")
                messagebox.showerror("Upload Error", "Cannot read the picture file.")
    
    def scan_picture(self):
        """Scan the picture for text"""
        if not self.scanner.is_captured:
            messagebox.showwarning("No Picture", "Please take a picture or upload a picture first!")
            return
        
        if not self.scanner.current_doc_type:
            messagebox.showwarning("No Type", "Please select document type (A or B) first!")
            return
        
        # Disable buttons during scan
        self.is_scanning = True
        self.scan_btn.config(state=tk.DISABLED)
        self.take_pic_btn.config(state=tk.DISABLED)
        self.upload_btn.config(state=tk.DISABLED)
        self.confirm_btn.config(state=tk.DISABLED)
        self.view_data_btn.config(state=tk.DISABLED)
        self.adjust_border_btn.config(state=tk.DISABLED)
        
        self.status_var.set("🔍 Scanning picture... AI is extracting text...")
        
        # Create progress window
        self.progress_window = tk.Toplevel(self.root)
        self.progress_window.title("Scanning Picture")
        self.progress_window.geometry("400x250")
        self.progress_window.transient(self.root)
        self.progress_window.grab_set()
        
        # Make it modal
        self.progress_window.protocol("WM_DELETE_WINDOW", lambda: None)
        
        # Progress content
        ttk.Label(self.progress_window, text="🔍 PROCESSING DOCUMENT", 
                 font=('Arial', 14, 'bold'), foreground='#4E0B0B').pack(pady=20)
        
        ttk.Label(self.progress_window, text="AI is analyzing your document...", 
                 font=('Arial', 11), foreground='#7A6A6A').pack(pady=5)
        
        # Progress bar
        self.progress_bar = ttk.Progressbar(self.progress_window, mode='indeterminate', length=300)
        self.progress_bar.pack(pady=20, padx=20)
        self.progress_bar.start()
        
        # Status messages
        self.progress_status = tk.StringVar()
        self.progress_status.set("Extracting targeted fields...")
        ttk.Label(self.progress_window, textvariable=self.progress_status, 
                 font=('Arial', 9), foreground='#7A6A6A').pack()
        
        # Center the window
        self.progress_window.update_idletasks()
        x = (self.root.winfo_screenwidth() // 2) - (self.progress_window.winfo_width() // 2)
        y = (self.root.winfo_screenheight() // 2) - (self.progress_window.winfo_height() // 2)
        self.progress_window.geometry(f'+{x}+{y}')
        
        # Start scan in background thread
        thread = threading.Thread(target=self.perform_scan, daemon=True)
        thread.start()
    
    def perform_scan(self):
        """Perform scanning in background"""
        try:
            result = self.scanner.scan_picture()
            self.result_queue.put(result)
        except Exception as e:
            self.result_queue.put(f"Error: {str(e)}")
        finally:
            # Close progress window
            self.root.after(0, self.close_progress_window)
    
    def close_progress_window(self):
        """Close progress window"""
        if hasattr(self, 'progress_window') and self.progress_window:
            try:
                self.progress_window.destroy()
            except:
                pass
    
    def check_results(self):
        """Check for scan results"""
        try:
            while True:
                result = self.result_queue.get_nowait()
                self.process_scan_result(result)
        except queue.Empty:
            pass
        
        # Check again after 100ms
        self.root.after(100, self.check_results)
    
    def process_scan_result(self, result):
        """Process scan result"""
        # Re-enable buttons
        self.is_scanning = False
        self.scan_btn.config(state=tk.NORMAL)
        self.take_pic_btn.config(state=tk.NORMAL)
        self.upload_btn.config(state=tk.NORMAL)
        
        if isinstance(result, dict):
            if "error" in result:
                error_type = result["error"]
                self.status_var.set(f"❌ Error: {error_type}")
                
                if error_type == "API_QUOTA_EXCEEDED":
                    messagebox.showerror("API Quota", "API quota exceeded. Please try again later.")
                elif error_type == "CANT_READ_TEXT":
                    messagebox.showerror("Text Extraction", "Cannot read text from picture.")
                else:
                    messagebox.showerror("Scan Error", result.get("message", "Unknown error"))
            
            else:
                # SUCCESS!
                self.status_var.set("✅ Picture scanned successfully!")
                
                # Update PDF preview with extracted data
                if "extracted_data" in result:
                    self.update_pdf_preview(result["extracted_data"])
                
                # Enable CONFIRM button para sa PDF generation
                self.confirm_btn.config(state=tk.NORMAL)
                self.view_data_btn.config(state=tk.NORMAL)
                self.adjust_border_btn.config(state=tk.NORMAL)
                
                # Show success message (WALANG PDF GENERATION DITO)
                message = ("✅ Document scanned successfully!\n\n"
                          "✓ Data extracted and auto-filled in PDF preview\n"
                          "✓ PDF preview generated ON SCREEN ONLY\n"
                          "✓ Extracted text saved in scan_results folder\n"
                          "✓ Click 'CONFIRM & GENERATE PDF' to create final PDF")
                
                if "processing_time" in result:
                    message += f"\n✓ Processing time: {result['processing_time']} seconds"
                
                messagebox.showinfo("Success", message)
        
        elif isinstance(result, str) and result.startswith("Error:"):
            self.status_var.set("❌ Scan error.")
            messagebox.showerror("Scan Error", result)
    
    def cleanup(self):
        """Clean up resources"""
        self.stop_camera_feed()  # FIX: Use stop_camera_feed instead of direct release
        self.scanner.release_camera()
        # FIXED: Removed cv2.destroyAllWindows() to prevent OpenCV GUI error
        self.root.destroy()


def main():
    """Main function"""
    print("\n" + "="*70)
    print("OFFICIAL LIVESTOCK CERTIFICATE SCANNER")
    print("Republic of the Philippines - Municipality of Padre Garcia, Batangas")
    print("="*70)
    
    print("\n✨ FIXES APPLIED:")
    print("  ✅ OPENCV GUI ERROR FIXED:")
    print("     • Removed cv2.destroyAllWindows() from stop_camera() and release_camera()")
    print("     • OpenCV GUI functions no longer called in non-GUI environment")
    
    print("\n  ✅ CAMERA STOP BEHAVIOR FIXED:")
    print("     • After 'Take Picture' → Camera feed STOPS immediately")
    print("     • After 'Upload Picture' → Camera feed STOPS immediately")
    print("     • Display shows captured/uploaded image (no live motion)")
    
    print("\n  ✅ RETAKE/REPLACE BUTTON FIXED:")
    print("     • Clears displayed image from camera preview")
    print("     • Resets captured state variables")
    print("     • Reactivates LIVE CAMERA FEED")
    print("     • Camera re-initialization and restart successful")
    print("     • User can now take new picture or upload new file")
    print("     • ✅ UPLOAD BUTTON NOW WORKS AFTER RETAKE")
    
    print("\n  ✅ PDF SAVE PATH FIXED:")
    print("     • Changed from user-specific path to local 'generated_pdfs' folder")
    print("     • Fixed [WinError 5] Access is denied error")
    print("     • PDFs now save in the application directory")
    print("     • Folder automatically created if it doesn't exist")
    
    print("\n  ✅ BORDER CUSTOMIZATION PANEL ADDED:")
    print("     • Created new BorderCustomizationPanel class")
    print("     • Added 'Adjust Border' button in the Confirm tab")
    print("     • Panel includes thickness slider (1-10px)")
    print("     • Panel includes individual margin sliders for top/bottom/left/right")
    print("     • Panel includes 'Lock equal margins' option")
    print("     • Panel includes preset position buttons")
    print("     • Panel includes color presets")
    print("     • Panel includes live border preview")
    
    print("\n✨ FEATURES:")
    print("  1. 📷 SPLIT SCREEN: Camera on LEFT, PDF Preview on RIGHT")
    print("  2. 📄 SELECT DOCUMENT TYPE to see COMPLETE TEMPLATE")
    print("  3. 🏷️ TYPE A: Ownership Certificate with headers")
    print("  4. 🔄 TYPE B: Transfer Certificate with headers")
    print("  5. 📜 SCROLLABLE PDF preview")
    print("  6. 🤖 Targeted field extraction with AI")
    print("  7. 📄 Professional PDF generation (saved to 'generated_pdfs' folder)")
    print("  8. 📊 VIEW & EDIT EXTRACTED DATA button with manual editing capability")
    print("  9. 🎨 BORDER CUSTOMIZATION PANEL - Adjust position, thickness, color")
    print("  10. 🚫 CAPTURE RESTRICTION - Cannot take another picture without Retake/Replace")
    print("  11. 🚫 UPLOAD RESTRICTION - Cannot upload another file without Retake/Replace")
    
    print("\n🎯 USER FLOW:")
    print("  1. 📸 CAPTURE IMAGE (Take or Upload) → CAMERA STOPS")
    print("     • TAKE PICTURE: Can only take ONE picture until Retake/Replace is pressed")
    print("     • UPLOAD: Can only upload ONE file until Retake/Replace is pressed")
    print("  2. 🔄 RETAKE/REPLACE (Optional - RESTARTS camera feed and RESETS capture flag)")
    print("  3. 📄 SELECT DOCUMENT TYPE (A or B) → TEMPLATE WITH BORDER")
    print("  4. 🔍 SCAN DOCUMENT (AI Extraction)")
    print("  5. 📊 VIEW & EDIT DATA (Optional: Correct any errors)")
    print("  6. 🎨 ADJUST BORDER (Customize border position, thickness, color)")
    print("  7. ✅ CONFIRM & GENERATE PDF (Saved to 'generated_pdfs' folder)")
    
    # API Key
    API_KEY = "AIzaSyDokqKoynyiI9wIpch5svOWyXZKOeUbVA8"
    
    if not API_KEY or API_KEY == "YOUR_API_KEY_HERE":
        print("\n⚠️ Please enter your Gemini API Key")
        print("🔗 Get a FREE API key from: https://makersuite.google.com/app/apikey")
        API_KEY = input("Enter your Gemini API Key: ").strip()
        if not API_KEY:
            print("❌ No API key provided. Exiting...")
            return
    
    # Start GUI
    root = tk.Tk()
    
    # Configure styles
    style = ttk.Style()
    style.theme_use('clam')
    
    app = PictureScannerGUI(root, API_KEY)
    root.protocol("WM_DELETE_WINDOW", app.cleanup)
    root.mainloop()


if __name__ == "__main__":
    main()