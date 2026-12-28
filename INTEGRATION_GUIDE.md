# Quick Start Guide

## Testing the Integration

### 1. Start XAMPP
- Start Apache server
- Ensure PHP is running

### 2. Test Python Availability
Open command prompt and run:
```bash
python --version
```
If this doesn't work, try:
```bash
python3 --version
```

Update the `$python_exe` variable in both API files to match your Python command.

### 3. Access the Dashboard
Navigate to:
```
http://localhost/Thesis/dashboard.php?section=registry
```

### 4. Test the Single Unified Form

**Section 1: AI Analysis**
1. Upload at least one cow image
2. Click "Analyze with AI"
3. Check browser console (F12) for any errors
4. Verify analysis results appear

**Section 2: OCR Extraction**
1. Scroll down to OCR section (no need to click Next)
2. Select document type (A or B)
3. Upload a certificate document
4. Click "Extract Text with OCR"
5. Verify form fields are auto-filled

**Section 3: Submit**
1. Scroll to bottom
2. Review all fields
3. Click "Submit Registration"

## File Structure
```
Thesis/
├── dashboard.php (UPDATED - single unified form)
├── ai.py (original AI script)
├── ocr.py (original OCR script)
├── ai_api.py (NEW - wrapper for API mode)
├── ocr_api.py (NEW - wrapper for API mode)
├── api/
│   ├── analyze_cow.php (NEW - AI endpoint)
│   └── extract_ocr.php (NEW - OCR endpoint)
└── uploads/
    ├── cow_images/ (auto-created)
    └── documents/ (auto-created)
```

## Current Status
✅ Single unified form created
✅ Backend API endpoints created
✅ Python wrapper scripts created
✅ All sections visible on one page
✅ No step navigation required
✅ Data flow implemented

⚠️ **Note:** The Python wrappers currently return mock data. You need to integrate your actual `ai.py` and `ocr.py` logic into the wrapper scripts.

## Next Steps for Production
1. Update `ai_api.py` to call your actual AI analysis functions
2. Update `ocr_api.py` to call your actual OCR extraction functions
3. Test with real cow images and documents
4. Add database storage for registration data
5. Implement error handling and validation
