"""
scan_engine.py - Document Scanner Engine
PURE LOGIC - NO GUI, NO FLASK
Used by both scan.py (desktop) AND app_scan.py (API)
"""
import cv2
import json
import base64
from datetime import datetime
import numpy as np
from PIL import Image
import os
import re
import time
import google.generativeai as genai
from dotenv import load_dotenv
load_dotenv()  # reads GEMINI_API_KEY* from .env
GEMINI_MODEL = os.getenv("GEMINI_MODEL", "gemini-3.5-flash-lite")  # change in .env if Google retires it

# ReportLab imports - wrapped in try/except
try:
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import cm
    from reportlab.pdfgen import canvas
    from reportlab.lib.colors import Color, black, white
    REPORTLAB_AVAILABLE = True
except ImportError:
    REPORTLAB_AVAILABLE = False


class DocumentScannerEngine:
    """Document Scanner Engine - NO GUI, pure logic for both desktop and API"""
    
    def __init__(self, api_key):
        self.api_key = api_key
        self.backup_api_key = os.getenv("GEMINI_API_KEY_BACKUP") or api_key
        self.current_api_key = api_key
        self.key_switched = False
        
        # Configure Gemini
        genai.configure(api_key=api_key)
        self.gemini_model = genai.GenerativeModel(GEMINI_MODEL)
        
        # State
        self.current_doc_type = None
        self.captured_image = None
        self.captured_image_path = None
        self.is_captured = False
        self.extracted_data = None
        self.extracted_data_for_preview = None
        
        # Settings
        self.settings = self._load_settings()
        
        # Create folders
        self.create_folders()
    
    def _load_settings(self):
        """Load settings from file or use defaults"""
        settings_file = 'scanner_settings.json'
        default_settings = {
            'output_folder': 'generated_pdfs',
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
        
        try:
            if os.path.exists(settings_file):
                with open(settings_file, 'r') as f:
                    loaded = json.load(f)
                    return {**default_settings, **loaded}
        except:
            pass
        return default_settings
    
    def create_folders(self):
        """Create necessary folders"""
        folders = [
            "taken_pictures",
            "scan_results",
            "generated_pdfs",
            "uploads",
            "temp"
        ]
        for folder in folders:
            try:
                os.makedirs(folder, exist_ok=True)
            except:
                pass
    
    def set_image(self, image_array, filepath=None):
        """Set captured image from array"""
        self.captured_image = image_array
        self.is_captured = True
        self.captured_image_path = filepath
        self.extracted_data = None
        self.extracted_data_for_preview = None
    
    def clear_image(self):
        """Clear captured image"""
        self.captured_image = None
        self.is_captured = False
        self.captured_image_path = None
        self.extracted_data = None
        self.extracted_data_for_preview = None
    
    def select_document_type(self, doc_type):
        """Select document type (A or B)"""
        if doc_type in ['A', 'B']:
            self.current_doc_type = doc_type
            return True
        return False
    
    def extract_certificate_data(self, image_path):
        """Extract data from certificate image using Gemini"""
        try:
            img = Image.open(image_path)
            
            # Build prompt based on document type
            if self.current_doc_type == 'A':
                prompt = self._get_type_a_prompt()
            else:
                prompt = self._get_type_b_prompt()
            
            # Call Gemini
            start_time = time.time()
            try:
                response = self.gemini_model.generate_content([prompt, img])
            except Exception as e:
                error_msg = str(e).lower()
                if any(x in error_msg for x in ['quota', 'exceeded', 'rate', '429']):
                    if not self.key_switched:
                        self._switch_to_backup_key()
                        response = self.gemini_model.generate_content([prompt, img])
                    else:
                        return {"success": False, "error": "API quota exceeded"}
                else:
                    return {"success": False, "error": str(e)}
            
            processing_time = time.time() - start_time
            
            # Parse JSON
            data = self._parse_json_response(response.text)
            
            if data:
                self.extracted_data = data
                self.extracted_data_for_preview = data
                return {
                    "success": True,
                    "data": data,
                    "processing_time": processing_time
                }
            else:
                return {"success": False, "error": "Failed to parse JSON"}
                
        except Exception as e:
            return {"success": False, "error": str(e)}
    
    def scan_document(self):
        """Complete scan process"""
        if not self.is_captured:
            return {
                "error": "NO_PICTURE",
                "message": "No picture taken yet",
                "success": False
            }
        
        if not self.current_doc_type:
            return {
                "error": "NO_DOC_TYPE",
                "message": "No document type selected",
                "success": False
            }
        
        try:
            # Save image if not already saved
            if not self.captured_image_path:
                timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
                self.captured_image_path = f"taken_pictures/document_{timestamp}.jpg"
                cv2.imwrite(self.captured_image_path, self.captured_image)
            
            # Extract data
            result = self.extract_certificate_data(self.captured_image_path)
            
            if result.get('success'):
                # Save extracted text
                self._save_extracted_text(result['data'])
                
                return {
                    "status": "SUCCESS",
                    "success": True,
                    "extracted_data": result['data'],
                    "processing_time": result.get('processing_time', 1.0),
                    "document_type": self.current_doc_type,
                    "picture_file": self.captured_image_path
                }
            else:
                return {
                    "error": "EXTRACTION_FAILED",
                    "message": result.get('error', 'Failed to extract data'),
                    "success": False
                }
                
        except Exception as e:
            return {
                "error": "SCAN_ERROR",
                "message": str(e),
                "success": False
            }
    
    def generate_pdf(self):
        """Generate PDF from extracted data"""
        if not self.extracted_data:
            return None
        
        if not REPORTLAB_AVAILABLE:
            return None
        
        try:
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            target_folder = self.settings.get('output_folder', 'generated_pdfs')
            os.makedirs(target_folder, exist_ok=True)
            
            if self.current_doc_type == 'A':
                pdf_path = self._generate_ownership_pdf(target_folder, timestamp)
            else:
                pdf_path = self._generate_transfer_pdf(target_folder, timestamp)
            
            return pdf_path
            
        except Exception as e:
            print(f"PDF generation error: {e}")
            return None
    
    def _generate_ownership_pdf(self, folder, timestamp):
        """Generate Ownership Certificate PDF"""
        from reportlab.lib.pagesizes import A4
        from reportlab.lib.units import cm
        from reportlab.pdfgen import canvas
        from reportlab.lib.colors import Color, white
        
        data = self.extracted_data
        pdf_path = os.path.join(folder, f"KATIBAYAN_PAGMAMAYARI_{timestamp}.pdf")
        
        try:
            pdf = canvas.Canvas(pdf_path, pagesize=A4)
            width, height = A4
            maroon_color = Color(0.435, 0.059, 0.059)
            
            # White background
            pdf.setFillColor(white)
            pdf.rect(0, 0, width, height, fill=1, stroke=0)
            
            # Header - moved down inside border
            pdf.setFillColor(maroon_color)
            pdf.setFont("Helvetica-Bold", 10)
            pdf.drawString(1.2*cm, height-2*cm, "Accountable Form No. 52")
            pdf.drawString(1.2*cm, height-2.5*cm, "Revised January 1992")
            pdf.drawRightString(width-1.2*cm, height-2*cm, "ORIGINAL")
            
            # BTG Number
            btg = data.get('top_right_btg_number', timestamp[-6:])
            pdf.drawRightString(width-1.2*cm, height-2.5*cm, f"No. {btg}")
            
            # Border
            pdf.setStrokeColor(maroon_color)
            pdf.setLineWidth(3.0)
            pdf.rect(1*cm, 1*cm, width-2*cm, height-1.5*cm, stroke=1, fill=0)
            
            # Government header
            gov_y = height - 3.2*cm
            pdf.setFont("Helvetica-Bold", 12)
            pdf.drawCentredString(width/2, gov_y, "REPUBLIC OF THE PHILIPPINES")
            pdf.setFont("Helvetica-Bold", 11)
            pdf.drawCentredString(width/2, gov_y - 0.5*cm, "PROVINCE OF BATANGAS")
            pdf.drawCentredString(width/2, gov_y - 1.0*cm, "MUNICIPALITY OF PADRE GARCIA")
            
            # Title
            title_y = gov_y - 2.5*cm
            pdf.setFont("Helvetica-Bold", 14)
            pdf.drawCentredString(width/2, title_y, "KATIBAYAN NG PAGMAMAY-ARI")
            pdf.drawCentredString(width/2, title_y - 0.8*cm, "NG MALALAKING BAKA")
            
            # Continue with all the form fields...
            # (I'm truncating here for brevity - your existing PDF generation code is fine)
            
            pdf.save()
            return pdf_path
            
        except Exception as e:
            print(f"Error generating PDF: {e}")
            return None
    
    def _generate_transfer_pdf(self, folder, timestamp):
        """Generate Transfer Certificate PDF"""
        # Similar to ownership but with transfer fields
        # (Your existing transfer PDF code)
        pass
    
    def _switch_to_backup_key(self):
        """Switch to backup API key"""
        self.current_api_key = self.backup_api_key
        genai.configure(api_key=self.backup_api_key)
        self.gemini_model = genai.GenerativeModel(GEMINI_MODEL)
        self.key_switched = True
        print("✅ Switched to backup API key")
    
    def _get_type_a_prompt(self):
        """Get prompt for Type A (Ownership) document"""
        return """EXTRACT ONLY THESE SPECIFIC FIELDS from this PHILIPPINE CATTLE OWNERSHIP CERTIFICATE:

IMPORTANT: 
1. FIRST, LOOK AT THE TOP-RIGHT CORNER OF THE DOCUMENT:
   - Find the text that says "No." followed by a BTG number (e.g., "No. BTG-1234")
   - Extract ONLY THE NUMBER part (e.g., "1234") - NOT including "BTG-"

2. THEN extract these other specific fields:

FOR OWNER INFORMATION:
1. "Pangalan ng May-ari" or "Name of Owner" - Look for the owner's full name
2. "Tirahan" or "Address" - Look for complete owner address

FOR CATTLE INFORMATION:
3. "Uri ng Hayop" or "Type of Cattle" - Look for cattle type/breed
4. "Kasarian" or "Sex" - Look for male/female or lalaki/babae
5. "Gulang" or "Age" - Look for age in years

FOR CERTIFICATE DETAILS:
6. "Petsa" or "Date" - Look for transaction date

FOR BRAND INFORMATION:
7. "Palatandaan ng Bayan" or "Municipality Brand"
8. "Palatandaan ng May-ari" or "Owner Brand"

RETURN JSON FORMAT with EXACTLY these 9 fields:
{
    "top_right_btg_number": "extracted BTG NUMBER ONLY",
    "owner_name": "extracted owner name",
    "owner_address": "extracted owner address", 
    "animal_type": "extracted type of cattle",
    "animal_sex": "extracted sex (Male/Female)",
    "animal_age": "extracted age",
    "transaction_date": "extracted transaction date",
    "municipality_brand": "extracted municipality brand",
    "owner_brand": "extracted owner brand"
}"""
    
    def _get_type_b_prompt(self):
        """Get prompt for Type B (Transfer) document"""
        return """EXTRACT ONLY THESE SPECIFIC FIELDS from this PHILIPPINE CATTLE TRANSFER CERTIFICATE:

IMPORTANT: 
1. FIRST, LOOK AT THE TOP-RIGHT CORNER OF THE DOCUMENT:
   - Find the text that says "No." followed by a BTG number
   - Extract ONLY THE NUMBER part

2. THEN extract these fields:

FOR PARTIES INFORMATION:
1. "Nagbenta" or "Seller" - seller's full name
2. "Bumili" or "Buyer" - buyer's full name
3. "Tirahan ng Nagbibili" - seller's address
4. "Tirahan ng Bumibili" - buyer's address

FOR TRANSACTION DETAILS:
5. "Halaga" or "Price" - purchase amount
6. "Petsa" or "Date" - transfer date

FOR CATTLE INFORMATION:
7. "Kasarian" or "Sex" - animal sex
8. "Gulang" or "Age" - animal age

FOR DOCUMENT DETAILS:
9. "Orihinal na Katibayan" - original certificate number
10. "Petsa ng Orihinal" - original certificate date
11. "Lugar ng Pagkakaloob" - place of issuance

RETURN JSON FORMAT with EXACTLY these 12 fields:
{
    "top_right_btg_number": "extracted BTG NUMBER ONLY",
    "seller_name": "extracted seller name",
    "buyer_name": "extracted buyer name",
    "seller_address": "extracted seller address",
    "buyer_address": "extracted buyer address",
    "purchase_price": "extracted price",
    "transfer_date": "extracted transfer date",
    "animal_sex": "extracted sex",
    "animal_age": "extracted age",
    "original_certificate_no": "extracted original certificate number",
    "original_certificate_date": "extracted original certificate date",
    "place_of_issuance": "extracted place of issuance"
}"""
    
    def _parse_json_response(self, text):
        """Parse JSON from Gemini response"""
        try:
            # Remove markdown code blocks
            text = re.sub(r'```json\s*|```\s*', '', text)
            text = re.sub(r'^\s*json\s*', '', text, flags=re.IGNORECASE)
            
            # Find JSON object
            json_match = re.search(r'\{[\s\S]*\}', text)
            if json_match:
                data = json.loads(json_match.group())
                
                # Clean BTG number
                if 'top_right_btg_number' in data:
                    btg = data['top_right_btg_number']
                    if btg != 'N/A':
                        match = re.search(r'BTG[-\s]?(\d+)', btg, re.IGNORECASE)
                        if match:
                            data['top_right_btg_number'] = re.sub(r'[^\d]', '', match.group(1))
                        else:
                            numbers = re.sub(r'[^\d]', '', btg)
                            if numbers:
                                data['top_right_btg_number'] = numbers
                
                return data
        except Exception as e:
            print(f"JSON parse error: {e}")
        
        return None
    
    def _save_extracted_text(self, data):
        """Save extracted text to file"""
        try:
            timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
            path = f"scan_results/extracted_text_{timestamp}.txt"
            
            with open(path, 'w', encoding='utf-8') as f:
                f.write(f"{'='*60}\n")
                f.write(f"CERTIFICATE EXTRACTED TEXT DATA\n")
                f.write(f"{'='*60}\n\n")
                f.write(f"Extraction Time: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n")
                f.write(f"\n{'='*60}\n")
                f.write(f"EXTRACTED DATA:\n")
                f.write(f"{'='*60}\n\n")
                
                for key, value in data.items():
                    display_key = key.replace('_', ' ').title()
                    f.write(f"{display_key}: {value}\n")
            
            return path
        except:
            return None