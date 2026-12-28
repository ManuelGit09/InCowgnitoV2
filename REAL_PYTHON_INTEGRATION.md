# AI & OCR Integration - Real Python Execution

## Overview
The dashboard now executes your **actual** `ai.py` and `ocr.py` Python scripts when users interact with the form.

## How It Works

### Architecture
```
User uploads image → dashboard.php → api/analyze_cow.php → ai_api.py → ai.py (REAL CODE)
User uploads document → dashboard.php → api/extract_ocr.php → ocr_api.py → ocr.py (REAL CODE)
```

### Wrapper Scripts

#### ai_api.py
- Imports `CowDescriptionGenerator` and `CowCharacteristicsAnalyzer` from `ai.py`
- Receives image paths via JSON
- Calls real AI analysis functions
- Returns results as JSON

#### ocr_api.py  
- Imports `DocumentScannerOCR` from `ocr.py`
- Receives document path and type via JSON
- Calls `extract_certificate_data_targeted()` method
- Returns extracted data as JSON

## Testing

### 1. Test AI Wrapper Directly
```bash
cd c:\xampp\htdocs\Thesis

# Create test input
echo {"images": {"front": "path/to/front.jpg"}, "user_id": "test"} > test_ai_input.json

# Run wrapper
python ai_api.py --input test_ai_input.json --mode api
```

### 2. Test OCR Wrapper Directly
```bash
# Create test input
echo {"document_path": "path/to/document.jpg", "doc_type": "A", "user_id": "test"} > test_ocr_input.json

# Run wrapper
python ocr_api.py --input test_ocr_input.json --mode api
```

### 3. Test via Dashboard
1. Open `http://localhost/Thesis/dashboard.php?section=registry`
2. Upload cow images and click "Analyze with AI"
3. Upload document and click "Extract Text with OCR"
4. Check browser console (F12) for API responses

## Important Notes

### API Key for OCR
The `ocr_api.py` currently has a hardcoded API key:
```python
api_key = "AIzaSyDQMEhpZHOvHZxRKVqJvOlqPJnOKNSLTHI"
```

**Security Recommendation:**
- Store this in an environment variable or config file
- Don't commit API keys to version control

### Dependencies
Make sure all Python packages are installed:
```bash
pip install opencv-python pillow numpy torch transformers ultralytics google-generativeai reportlab
```

### Error Handling
If you see errors:
1. Check Python console output
2. Verify all dependencies are installed
3. Check file paths are correct
4. Ensure API keys are valid

## Troubleshooting

### "Module not found" errors
```bash
# Make sure you're in the right directory
cd c:\xampp\htdocs\Thesis

# Install missing packages
pip install <package-name>
```

### "API key invalid" errors
- Check your Gemini API key is active
- Verify quota hasn't been exceeded
- Try the backup key if primary fails

### "File not found" errors
- Check upload directories exist
- Verify file permissions
- Ensure paths use forward slashes or escaped backslashes

## Next Steps
1. Test with real cow images
2. Test with real certificate documents
3. Verify extracted data is accurate
4. Add database storage for results
5. Implement error recovery
