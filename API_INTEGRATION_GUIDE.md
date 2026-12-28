# InCOWgnito - Python to PHP Integration Guide

## 🎯 Architecture Overview

```
┌─────────────────────────────────────────────────────────────┐
│                    PHP Dashboard (Web)                      │
│              dashboard.php (Step 1, 2, 3)                   │
└──────────────────────────────────────────────────────────────┘
         ↓                                    ↓
    HTTP/JSON                           HTTP/JSON
         ↓                                    ↓
┌──────────────────────────┐    ┌──────────────────────────┐
│  Cow Analysis API        │    │  Document Scanner API    │
│  (Port 5000)             │    │  (Port 5001)             │
│                          │    │                          │
│ cow_analyzer_api.py      │    │ scanner_ocr_api.py       │
│ ├─ /api/analyze          │    │ ├─ /api/extract          │
│ ├─ /api/consolidate      │    │ ├─ /api/validate         │
│ └─ /health               │    │ ├─ /api/template/<type>  │
│                          │    │ └─ /health               │
│ Uses: cow.py functions   │    │ Uses: scan.py functions  │
└──────────────────────────┘    └──────────────────────────┘
```

## 📋 Setup Instructions

### 1. Install Dependencies

The required packages are already in `requirements.txt`:
```bash
pip install -r requirements.txt
```

Make sure you have:
- Flask (for REST API)
- flask-cors (for cross-origin requests)
- opencv-python (for image processing)
- PIL (for image handling)
- google-generativeai (for Gemini API - if not installed: `pip install google-generativeai`)

### 2. Start Both APIs

**Option A: Using the batch file (Windows)**
```bash
cd api
start_apis.bat
```

**Option B: Manual start (PowerShell)**
```powershell
# Terminal 1
.\.venv\Scripts\python.exe api\cow_analyzer_api.py

# Terminal 2
.\.venv\Scripts\python.exe api\scanner_ocr_api.py
```

**Option C: Manual start (Command Prompt)**
```cmd
# CMD Window 1
cd C:\xampp\htdocs\Thesis
.venv\Scripts\python.exe api\cow_analyzer_api.py

# CMD Window 2
cd C:\xampp\htdocs\Thesis
.venv\Scripts\python.exe api\scanner_ocr_api.py
```

### 3. Verify APIs are Running

Check in browser or PowerShell:
```bash
# Cow Analysis API
(Invoke-WebRequest -Uri "http://localhost:5000/health").Content

# Document Scanner API  
(Invoke-WebRequest -Uri "http://localhost:5001/health").Content
```

## 🔗 Integration Flow

### Step 1: Cow Analysis (PHP Step 1)

1. **User captures 4 images** (front, back, left, right)
2. **Dashboard.php sends to Cow API**:
```javascript
async function analyzeImage(view, base64) {
    const response = await fetch('http://localhost:5000/api/analyze', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            'image': base64,
            'view': view  // 'front', 'back', 'left', 'right'
        })
    });
    return await response.json();
}
```

3. **API returns**: breed, gender, confidence, description
4. **Consolidate all 4 views**:
```javascript
async function consolidateAnalysis(allResults) {
    const response = await fetch('http://localhost:5000/api/consolidate', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            'results': allResults  // All 4 view results
        })
    });
    return await response.json();
}
```

### Step 2: Document Scanning (PHP Step 2)

1. **User captures certificate image**
2. **Dashboard.php sends to Scanner API**:
```javascript
async function extractCertificateData(base64, docType) {
    const response = await fetch('http://localhost:5001/api/extract', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            'image': base64,
            'doc_type': docType  // 'A' or 'B'
        })
    });
    return await response.json();
}
```

3. **API returns**: All extracted certificate fields
4. **Validate extraction**:
```javascript
async function validateExtraction(data, docType) {
    const response = await fetch('http://localhost:5001/api/validate', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            'data': data,
            'doc_type': docType
        })
    });
    return await response.json();
}
```

### Step 3: Database Registration (PHP Step 3)

- Uses data from Steps 1 & 2
- Stores in MySQL via PHP
- No Python API needed

## 🧪 Testing

### Test Cow Analysis API

```bash
# PowerShell
$image = Get-Content "path\to\image.jpg" -AsByteStream
$base64 = [Convert]::ToBase64String($image)

$response = Invoke-RestMethod -Uri "http://localhost:5000/api/analyze" -Method POST `
    -Headers @{"Content-Type"="application/json"} `
    -Body (@{image=$base64; view="front"} | ConvertTo-Json)

$response | ConvertFrom-Json
```

### Test Document Scanner API

```bash
# PowerShell - same process
$response = Invoke-RestMethod -Uri "http://localhost:5001/api/extract" -Method POST `
    -Headers @{"Content-Type"="application/json"} `
    -Body (@{image=$base64; doc_type="A"} | ConvertTo-Json)

$response | ConvertFrom-Json
```

## 📊 API Response Examples

### Cow Analysis Response
```json
{
    "success": true,
    "view": "front",
    "breed": "Brahman",
    "gender": "Female",
    "confidence": 0.85,
    "description": "Front view shows...",
    "timestamp": "2026-02-13T10:30:00"
}
```

### Consolidated Analysis Response
```json
{
    "success": true,
    "final_breed": "Brahman",
    "final_gender": "Female",
    "confidence": 0.87,
    "consolidated_at": "2026-02-13T10:35:00"
}
```

### Document Extraction Response
```json
{
    "success": true,
    "doc_type": "A",
    "extracted_data": {
        "top_right_btg_number": "123456",
        "owner_name": "John Doe",
        "owner_address": "Padre Garcia, Batangas",
        "animal_type": "MALAKING BAKA",
        "animal_sex": "Female",
        "animal_age": "5 taon",
        "transaction_date": "2026-02-13",
        "municipality_brand": "PG",
        "owner_brand": "JD"
    },
    "timestamp": "2026-02-13T10:40:00"
}
```

## ⚠️ Troubleshooting

### APIs Won't Start
```bash
# Check Python path
.\.venv\Scripts\python.exe --version

# Check if ports are in use
netstat -ano | findstr ":5000"
netstat -ano | findstr ":5001"

# Kill process using port
taskkill /F /PID <PID>
```

### Flask Not Found
```bash
# Reinstall Flask
pip install Flask==3.0.0 flask-cors==4.0.0

# Or upgrade
pip install --upgrade Flask flask-cors
```

### CORS Issues
- Flask-CORS is already configured in both APIs
- If issues persist, check browser console for error details

### Image Processing Errors
- Ensure image is valid base64
- Check image format (JPEG/PNG supported)
- Verify image file size < 5MB

### Gemini API Errors
- Check API key in `scanner_ocr_api.py`
- Verify internet connection
- Check Gemini API quota

## 📝 File Structure

```
Thesis/
├── cow.py                         # Step 1: Cow detection (desktop)
├── scan.py                        # Step 2: Document scanning (desktop)
├── dashboard.php                  # Web interface (3-step registry)
├── api/
│   ├── cow_analyzer_api.py        # ✨ Step 1 REST API
│   ├── scanner_ocr_api.py         # ✨ Step 2 REST API
│   ├── start_apis.bat             # ✨ Startup script
│   └── __pycache__/
├── requirements.txt               # Dependencies
└── .venv/                         # Virtual environment
```

## 🚀 Production Deployment

For production (beyond this week):
1. Use `gunicorn` instead of Flask dev server
2. Add authentication tokens to API calls
3. Implement rate limiting (already in requirements)
4. Add request/response validation
5. Use HTTPS instead of HTTP
6. Deploy APIs on separate servers

## 📞 Quick Reference

| Step | Component | Port | Method | Endpoint |
|------|-----------|------|--------|----------|
| 1 | Cow Analysis | 5000 | POST | /api/analyze |
| 1 | Consolidate | 5000 | POST | /api/consolidate |
| 2 | Extract OCR | 5001 | POST | /api/extract |
| 2 | Validate | 5001 | POST | /api/validate |
| Any | Health Check | 5000/5001 | GET | /health |

## ✅ Integration Checklist

- [ ] Install dependencies from requirements.txt
- [ ] Create `api/cow_analyzer_api.py`
- [ ] Create `api/scanner_ocr_api.py`
- [ ] Update `api/start_apis.bat`
- [ ] Test both APIs are accessible
- [ ] Run `start_apis.bat`
- [ ] Verify in browser: http://localhost:5000/health
- [ ] Verify in browser: http://localhost:5001/health
- [ ] Open dashboard.php in browser
- [ ] Test Step 1 (upload image, analyze)
- [ ] Test Step 2 (upload certificate, extract)
- [ ] Test Step 3 (complete registration)
- [ ] Check database for saved cow records

---

**Timeline: Everything above should take 1-2 hours to set up and test.**
