"""
API Wrapper for ocr.py
Allows ocr.py to be called from PHP with JSON input/output
"""

import sys
import json
import os
from pathlib import Path

# Add parent directory to path
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

def extract_document_data(document_path, doc_type, user_id):
    """
    Extract data from document using OCR
    
    Args:
        document_path: Path to document image
        doc_type: Document type ('A' or 'B')
        user_id: User ID for tracking
        
    Returns:
        Dict with extracted data
    """
    try:
        # Import OCR module
        from ocr import DocumentScannerOCR
        
        # Initialize scanner with API key
        # You should store this securely, not hardcode it
        api_key = "AIzaSyB24NxvmtI1HHZrzbibef3j_M-lNcICFWM"  # Replace with your actual API key
        scanner = DocumentScannerOCR(api_key)
        
        # Set document type
        scanner.current_doc_type = doc_type
        
        # Set the captured image path
        scanner.captured_image_path = document_path
        
        # Extract data using targeted extraction
        extracted_data = scanner.extract_certificate_data_targeted(document_path)
        
        if extracted_data:
            return {
                'success': True,
                'data': extracted_data
            }
        else:
            return {
                'success': False,
                'error': 'No data extracted from document'
            }
        
    except Exception as e:
        return {
            'success': False,
            'error': f'OCR extraction error: {str(e)}',
            'traceback': str(e)
        }

def main():
    """Main entry point for API mode"""
    try:
        # Check for --input argument
        if '--input' not in sys.argv:
            print(json.dumps({'success': False, 'error': 'No input file specified'}))
            return
        
        input_idx = sys.argv.index('--input') + 1
        input_file = sys.argv[input_idx]
        
        # Read input JSON
        with open(input_file, 'r') as f:
            input_data = json.load(f)
        
        document_path = input_data.get('document_path', '')
        doc_type = input_data.get('doc_type', 'A')
        user_id = input_data.get('user_id', 'unknown')
        
        if not document_path or not os.path.exists(document_path):
            print(json.dumps({'success': False, 'error': 'Document file not found'}))
            return
        
        # Run OCR extraction
        result = extract_document_data(document_path, doc_type, user_id)
        
        # Output result as JSON
        print(json.dumps(result))
        
    except Exception as e:
        print(json.dumps({
            'success': False,
            'error': f'Wrapper error: {str(e)}'
        }))

if __name__ == '__main__':
    main()
