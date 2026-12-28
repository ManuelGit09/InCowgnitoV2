# 🚀 Quick Start - Python to PHP Integration

## What I've Created

Your two Python files (`cow.py` and `scan.py`) are now connected to the PHP dashboard through **two Flask REST APIs**:

| Component | File | Port | Purpose |
|-----------|------|------|---------|
| **Cow Analyzer API** | `api/cow_analyzer_api.py` | 5000 | Analyzes cow images (Step 1) |
| **Scanner API** | `api/scanner_ocr_api.py` | 5001 | Extracts certificate data (Step 2) |
| **Test Script** | `test_api_integration.py` | - | Verifies everything works |
| **Startup Script** | `api/start_apis.bat` | - | Launches both APIs |

## 5-Minute Setup

### 1️⃣ Install Dependencies (1 minute)
```bash
pip install -r requirements.txt
```
All required packages are already listed (Flask, flask-cors, etc.)

### 2️⃣ Start Both APIs (30 seconds)
**Windows - Run this batch file:**
```bash
api\start_apis.bat
```

**Or manually start (PowerShell/CMD):**
```bash
# Terminal 1
.venv\Scripts\python.exe api\cow_analyzer_api.py

# Terminal 2  
.venv\Scripts\python.exe api\scanner_ocr_api.py
```

You should see:
```
========== COW ANALYSIS API (Step 1) ==========
Analyzer Status: ✅ Ready
Listening on: http://127.0.0.1:5000

========== DOCUMENT SCANNER API (Step 2) ==========
Scanner Status: ✅ Ready  
Listening on: http://127.0.0.1:5001
```

### 3️⃣ Verify Setup (1 minute)
**In PowerShell:**
```powershell
python test_api_integration.py
```

You should see ✅ SUCCESS for all tests.

**Or in browser:**
- http://localhost:5000/health
- http://localhost:5001/health

### 4️⃣ Test in Dashboard (2 minutes)
```
1. Start XAMPP (Apache + MySQL)
2. Open: http://localhost/Thesis/dashboard.php?section=registry&step=1
3. Upload a cow image
4. Click "Analyze" - it will call the Cow API
5. Proceed to Step 2 and test certificate scanning
```

## 📁 File Structure

```
Thesis/
├── cow.py                          ← Your Desktop App (Step 1)
├── scan.py                         ← Your Desktop App (Step 2)
├── dashboard.php                   ← Web Interface
├── test_api_integration.py         ← ✨ NEW: Test Script
├── API_INTEGRATION_GUIDE.md        ← ✨ NEW: Full Documentation
├── api/
│   ├── cow_analyzer_api.py         ← ✨ NEW: Step 1 API
│   ├── scanner_ocr_api.py          ← ✨ NEW: Step 2 API
│   ├── start_apis.bat              ← ✨ UPDATED: Startup Script
│   └── __pycache__/
├── requirements.txt                ← Already has Flask, etc.
└── .venv/                          ← Your Python environment

```

## 🔄 How It Works

### Step 1: Cow Analysis
```
User → Dashboard.php → Cow API (5000) → Returns: Breed, Gender, Confidence
```

### Step 2: Document Scanning  
```
User → Dashboard.php → Scanner API (5001) → Returns: Extracted Certificate Data
```

### Step 3: Database Registration
```
User → Dashboard.php → MySQL Database (No API needed)
```

## 📊 API Endpoints

### Cow Analyzer API (Port 5000)
- `GET /health` - Health check
- `POST /api/analyze` - Analyze single image
- `POST /api/consolidate` - Consolidate 4 views
- `GET /api/status` - API status

### Scanner API (Port 5001)
- `GET /health` - Health check  
- `POST /api/extract` - Extract certificate data
- `POST /api/validate` - Validate extraction
- `GET /api/template/<A|B>` - Get field template
- `GET /api/status` - API status

## ✅ Troubleshooting

### "Cannot connect to port 5000/5001"
```
→ Make sure APIs are running
→ Check: netstat -ano | findstr :5000
→ Kill conflicting process: taskkill /F /PID <PID>
```

### "Flask not found"
```
→ pip install Flask flask-cors
```

### "Module not found: cow / scan"
```
→ Make sure you're running from correct directory
→ Run from: C:\xampp\htdocs\Thesis
→ Not from: C:\xampp\htdocs\Thesis\api
```

### "API returns error on analyze"
```
→ Check image format (must be valid JPEG/PNG)
→ Check image size (< 5MB)
→ Check base64 encoding
```

## 🧪 Quick Test

**PowerShell:**
```powershell
# Test Cow API
$response = Invoke-WebRequest http://localhost:5000/health
$response.Content

# Test Scanner API
$response = Invoke-WebRequest http://localhost:5001/health  
$response.Content
```

## 📞 Commands Reference

| Task | Command |
|------|---------|
| Start APIs | `api\start_apis.bat` |
| Test Integration | `python test_api_integration.py` |
| Check Cow API | `curl http://localhost:5000/health` |
| Check Scanner API | `curl http://localhost:5001/health` |
| Kill port 5000 | `netstat -ano` → find PID → `taskkill /F /PID <PID>` |

## 🎯 Timeline

- **Setup**: 5 minutes
- **Testing**: 5 minutes  
- **Dashboard Integration**: Already done ✅
- **Total**: **10 minutes**

## 📝 Next Steps

1. ✅ Both APIs created
2. ✅ Dashboard.php already configured to call them
3. ✅ Startup script ready
4. ✅ Test script ready

**You're ready to go!**

Just run:
```bash
api\start_apis.bat
```

Then open dashboard in browser and start registering cows! 🐄

---

For detailed information, see: [API_INTEGRATION_GUIDE.md](API_INTEGRATION_GUIDE.md)
