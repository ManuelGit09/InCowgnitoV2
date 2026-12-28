# 🔧 Python-PHP Integration Troubleshooting

## Common Issues & Solutions

### ❌ "Cannot connect to localhost:5000"

**Symptoms:**
- Dashboard shows "API connection error"
- Browser shows "Failed to fetch"
- Test script shows connection refused

**Solutions:**
1. **Check if APIs are running:**
   ```bash
   netstat -ano | findstr :5000
   netstat -ano | findstr :5001
   ```
   
2. **If no process found, start them:**
   ```bash
   api\start_apis.bat
   ```
   
3. **If ports are in use by another process:**
   ```bash
   # Find PID from netstat output, then:
   taskkill /F /PID <process_id>
   ```

4. **Check API startup messages:**
   - Look at the terminal windows opened by start_apis.bat
   - Should show "Listening on: http://127.0.0.1:5000"
   - Look for error messages

---

### ❌ "ModuleNotFoundError: No module named 'flask'"

**Symptoms:**
- APIs fail to start
- Error: `ModuleNotFoundError: No module named 'flask'`

**Solution:**
```bash
# Install Flask
pip install Flask==3.0.0 flask-cors==4.0.0

# Or reinstall all dependencies
pip install -r requirements.txt
```

---

### ❌ "ModuleNotFoundError: No module named 'cow' / 'scan'"

**Symptoms:**
- APIs start but show "Analyzer not ready" or "Scanner not ready"
- Error in API terminal about missing modules

**Solution:**
1. **Verify you're in correct directory:**
   ```bash
   cd C:\xampp\htdocs\Thesis
   # NOT cd api
   ```

2. **Check if cow.py and scan.py exist:**
   ```bash
   dir cow.py
   dir scan.py
   ```

3. **Try importing manually to debug:**
   ```bash
   python -c "import cow; print('✅ cow.py loads')"
   python -c "import scan; print('✅ scan.py loads')"
   ```

4. **If imports fail, check for syntax errors:**
   ```bash
   python -m py_compile cow.py
   python -m py_compile scan.py
   ```

---

### ❌ "CORS Error: Access to XMLHttpRequest blocked"

**Symptoms:**
- Browser console shows CORS error
- Dashboard loads but API calls fail
- Error mentions "No 'Access-Control-Allow-Origin'"

**Solution:**
- Flask-CORS is already configured in both APIs
- If still failing, try:
  1. Clear browser cache (Ctrl+Shift+Delete)
  2. Hard refresh dashboard (Ctrl+Shift+R)
  3. Check browser console for actual error message

---

### ❌ "Image Analysis Returns Empty/No Results"

**Symptoms:**
- API returns success but no breed/gender detected
- Dashboard shows "Unable to determine breed"

**Possible Causes & Solutions:**

1. **ML Models Not Loaded:**
   ```
   → Check API terminal for model loading messages
   → May take 30-60 seconds on first load
   → Wait for "✅ Models loaded" message
   ```

2. **Invalid Image Format:**
   ```
   → Must be JPEG or PNG
   → Must be valid, uncorrupted image
   → Size should be < 5MB
   → Try uploading sample image
   ```

3. **Base64 Encoding Issue:**
   ```
   → JavaScript must properly encode image to base64
   → Check browser console for errors
   → Look for: "Cannot read property of null"
   ```

---

### ❌ "OCR Extraction Returns 'HINDI NAKITA' (Not Found)"

**Symptoms:**
- Certificate fields all show "HINDI NAKITA"
- No data extracted from document

**Possible Causes & Solutions:**

1. **Gemini API Key Invalid:**
   ```
   Check in scanner_ocr_api.py:
   api_key = os.getenv('GEMINI_API_KEY', 'YOUR_KEY_HERE')
   
   Solution:
   • Set environment variable:
     $env:GEMINI_API_KEY = "AIzaSyDokqKoynyiI9wIpch5svOWyXZKOeUbVA8"
   • Or edit scanner_ocr_api.py with your key
   ```

2. **Poor Image Quality:**
   ```
   Solution:
   • Ensure certificate is well-lit
   • No shadows or glare
   • Full document visible
   • Good focus and contrast
   ```

3. **Certificate Format Not Recognized:**
   ```
   Solution:
   • Verify it's Type A or Type B certificate
   • Check certificate orientation (must be upright)
   • Try re-scanning with better angle
   ```

4. **API Rate Limited:**
   ```
   → Gemini API has free tier limits
   → Wait a few minutes before retrying
   → Check Google API console for quota
   ```

---

### ❌ "Port Already in Use"

**Symptoms:**
- Error: "Address already in use"
- Port 5000/5001 is occupied

**Solution:**
```bash
# Find what's using the port
netstat -ano | findstr :5000

# Output example:
# TCP    127.0.0.1:5000  LISTENING  12345

# Kill the process
taskkill /F /PID 12345

# Or restart the terminal
```

---

### ❌ "Dashboard.php Shows Blank or Errors"

**Symptoms:**
- PHP page shows white screen
- PHP errors appear

**Solutions:**

1. **Check PHP errors:**
   ```bash
   # Check XAMPP logs
   C:\xampp\apache\logs\error.log
   ```

2. **Verify PHP is running:**
   ```bash
   # XAMPP Control Panel
   • Start Apache
   • Start MySQL
   ```

3. **Check browser console:**
   ```bash
   • Open: F12 or Ctrl+Shift+I
   • Go to Console tab
   • Look for JavaScript errors
   ```

---

### ❌ "Test Script Shows Failures"

**Running:**
```bash
python test_api_integration.py
```

**If any test fails:**

1. **Health Check Failed:**
   ```
   → API not running
   → Start with: api\start_apis.bat
   ```

2. **Analyze Endpoint Failed:**
   ```
   → Check API terminal for errors
   → May need ML model loading time
   → Verify image format
   ```

3. **Template Endpoint Failed:**
   ```
   → Scanner API issue
   → Check scanner_ocr_api.py in API terminal
   → Verify Gemini API configuration
   ```

---

## 🔍 Debug Checklist

Before reporting issues, check:

- [ ] Both APIs started successfully
- [ ] Port 5000 shows "Listening on 127.0.0.1:5000"
- [ ] Port 5001 shows "Listening on 127.0.0.1:5001"
- [ ] Run test script: `python test_api_integration.py`
- [ ] All test script results show ✅
- [ ] Browser console (F12) shows no errors
- [ ] Image format is JPEG or PNG
- [ ] Image file size < 5MB
- [ ] XAMPP Apache is running
- [ ] MySQL database is running (for Step 3)

---

## 📋 Verify Each Component

### 1. Cow.py Import Test
```bash
python -c "
from cow import CowCharacteristicsAnalyzer
print('✅ cow.py imports successfully')
"
```

### 2. Scan.py Import Test
```bash
python -c "
from scan import DocumentScannerOCR
print('✅ scan.py imports successfully')
"
```

### 3. Flask Test
```bash
python -c "
from flask import Flask
from flask_cors import CORS
print('✅ Flask and CORS available')
"
```

### 4. API Endpoint Test
```bash
# In PowerShell
Invoke-WebRequest http://localhost:5000/health
Invoke-WebRequest http://localhost:5001/health
```

---

## 📞 When All Else Fails

1. **Restart everything:**
   ```bash
   # Kill all Python processes
   taskkill /F /IM python.exe
   
   # Kill all Node processes (if using Node APIs)
   taskkill /F /IM node.exe
   
   # Restart XAMPP
   # Restart APIs
   api\start_apis.bat
   ```

2. **Clear cache and temp files:**
   ```bash
   # Python cache
   rm -r __pycache__
   rm -r .pytest_cache
   
   # Browser cache
   # Ctrl+Shift+Delete in browser
   ```

3. **Reset database:**
   ```bash
   # If database is corrupted, reinitialize:
   # 1. Open phpMyAdmin (http://localhost/phpmyadmin)
   # 2. Drop database "thesis"
   # 3. Run setup_db.php
   ```

4. **Check logs:**
   ```bash
   # API logs appear in the terminal window
   # PHP logs: C:\xampp\apache\logs\error.log
   # MySQL logs: C:\xampp\mysql\data\mysql.log
   ```

---

## 📊 Expected Behavior

### Successful Step 1 (Cow Analysis)
```
1. Upload 4 images ✓
2. Each shows "Analyzing..." ✓
3. Results appear: Breed, Gender, Confidence ✓
4. Can proceed to Step 2 ✓
```

### Successful Step 2 (Document Scanning)
```
1. Take/Upload certificate ✓
2. Select document type A or B ✓
3. Click Scan ✓
4. Shows "Extracting..." ✓
5. Fields populate with data ✓
6. Can edit if needed ✓
7. Can proceed to Step 3 ✓
```

### Successful Step 3 (Registration)
```
1. All data from Steps 1 & 2 appear ✓
2. Select cow status ✓
3. Click "Complete Registration" ✓
4. Shows success message ✓
5. Data saved to database ✓
```

---

## 📞 Creating an Issue Report

If you need to ask for help, include:

1. **What you did:**
   - Step-by-step reproduction
   
2. **What you expected:**
   - Expected result
   
3. **What happened:**
   - Actual error/behavior
   
4. **Terminal output:**
   ```bash
   # Copy-paste the error message
   ```

5. **Browser console (F12):**
   ```bash
   # Any JavaScript errors
   ```

6. **Environment info:**
   - Windows 10/11
   - Python version: `python --version`
   - Flask version: `pip show Flask`

---

**Still stuck?** Re-read [PYTHON_PHP_QUICK_START.md](PYTHON_PHP_QUICK_START.md) for setup verification!
