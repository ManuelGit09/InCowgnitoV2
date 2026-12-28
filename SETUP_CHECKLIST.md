# ✅ InCOWgnito Integration - Setup Checklist

## 📋 Pre-Installation Check

Before you start, verify you have:

- [ ] Python 3.7 or higher installed
- [ ] pip (Python package manager) installed
- [ ] Your existing files in one folder:
  - [ ] `ai.py`
  - [ ] `auth_system.py`
  - [ ] `users.db`
  - [ ] Your trained models in `models/` folder
  - [ ] Your PHP files (login.php, dashboard.php, etc.)

## 🚀 Installation Steps

### Step 1: Download Files
- [ ] Download all the integration files
- [ ] Place them in your **main folder** (same folder as ai.py)

### Step 2: Install Python Dependencies
- [ ] Open terminal/command prompt
- [ ] Navigate to your main folder
- [ ] Run: `pip install -r requirements.txt`
- [ ] Wait for installation to complete

### Step 3: Verify File Structure
Check that your folder now has:
- [ ] `api_bridge.py` ← New
- [ ] `python_auth_bridge.php` ← New
- [ ] `login_python.php` ← New
- [ ] `register_python.php` ← New
- [ ] `logout_python.php` ← New
- [ ] `requirements.txt` ← New
- [ ] `start_api.sh` or `start_api.bat` ← New
- [ ] `test_integration.py` ← New

### Step 4: Test the API Bridge
- [ ] Open terminal in your main folder
- [ ] Run: `python api_bridge.py`
- [ ] Look for message: "Running on http://0.0.0.0:5000"
- [ ] Keep this terminal open!

### Step 5: Run Test Suite
- [ ] Open another terminal
- [ ] Navigate to your main folder
- [ ] Run: `python test_integration.py`
- [ ] Verify all tests pass with ✓ PASS

### Step 6: Test Website Login
- [ ] Open web browser
- [ ] Go to: `http://localhost/login_python.php`
- [ ] Login with: `admin` / `admin123`
- [ ] Verify you can access dashboard

### Step 7: Update Dashboard (Optional)
If you want dashboard to use Python auth:
- [ ] Open `dashboard.php` in editor
- [ ] Add at the top (after <?php):
```php
require_once 'python_auth_bridge.php';
$pythonAuth = new PythonAuthBridge('http://localhost:5000');
if(!$pythonAuth->isLoggedIn()) {
    header("Location: login_python.php");
    exit();
}
$user = $pythonAuth->getCurrentUser();
```

### Step 8: Update Logout Links (Optional)
- [ ] Find logout links in your PHP files
- [ ] Change `logout.php` to `logout_python.php`
- [ ] Or create new `logout.php` that uses Python auth

## 🎯 Verification Checklist

After installation, verify:

### API is Working:
- [ ] API bridge starts without errors
- [ ] Can access: `http://localhost:5000/api/health`
- [ ] Test suite passes all tests

### Website Login Works:
- [ ] Can open login_python.php
- [ ] Can login with admin/admin123
- [ ] Session persists across pages
- [ ] Can logout successfully

### Desktop App Still Works:
- [ ] Your ai.py still runs normally
- [ ] Can login to desktop app
- [ ] Desktop and website use same accounts

## 🔧 Configuration (If Needed)

### Change API Port
If port 5000 is already in use:

In `api_bridge.py` (bottom of file):
- [ ] Change: `app.run(host='0.0.0.0', port=5000, debug=True)`
- [ ] To: `app.run(host='0.0.0.0', port=5001, debug=True)` (or any free port)

In all PHP files (login_python.php, register_python.php, etc.):
- [ ] Change: `new PythonAuthBridge('http://localhost:5000')`
- [ ] To: `new PythonAuthBridge('http://localhost:5001')`

### Change Session Timeout
In `api_bridge.py`:
- [ ] Find: `SESSION_TIMEOUT_MINUTES = 30`
- [ ] Change to desired minutes

## 🚨 Common Issues & Solutions

### "Connection refused" when accessing website
**Problem:** API bridge is not running
- [ ] Start API: `python api_bridge.py`
- [ ] Keep terminal open while using website

### "Flask not found" error
**Problem:** Dependencies not installed
- [ ] Run: `pip install flask flask-cors`
- [ ] Or: `pip install -r requirements.txt`

### "Database not found" error
**Problem:** users.db not in same folder
- [ ] Check `users.db` is in same folder as `api_bridge.py`
- [ ] Verify path in `api_bridge.py`: `PYTHON_DB_PATH = "users.db"`

### Website login fails but desktop app works
**Problem:** API not connecting to database correctly
- [ ] Check API console for errors
- [ ] Verify password hashing salt matches
- [ ] Run: `python test_integration.py`

### Port 5000 already in use
**Problem:** Another application using port 5000
- [ ] Change port in api_bridge.py
- [ ] Update all PHP files with new port
- [ ] Restart API bridge

## 🎓 First Time Use

### For You (Developer):
1. [ ] Start API bridge: `python api_bridge.py`
2. [ ] Visit: `http://localhost/login_python.php`
3. [ ] Login: `admin` / `admin123`
4. [ ] Change admin password immediately!

### For Your Users:
1. [ ] Tell them to use: `login_python.php`
2. [ ] Provide them credentials
3. [ ] They can now login from:
   - Website (login_python.php)
   - Desktop app (ai.py)
   - Same credentials work everywhere!

## 📝 Daily Usage

### Starting Your System:
1. [ ] Start API bridge: `python api_bridge.py` (keep running)
2. [ ] Website works automatically
3. [ ] Desktop app works as normal

### Shutting Down:
- [ ] Press Ctrl+C in API terminal
- [ ] Desktop app can close normally
- [ ] Website will need API to restart later

## 🎯 Production Deployment (Later)

When ready for production:
- [ ] Read INTEGRATION_GUIDE.md
- [ ] Set up HTTPS
- [ ] Use gunicorn instead of Flask dev server
- [ ] Move sessions to Redis/database
- [ ] Add rate limiting
- [ ] Change all default passwords
- [ ] Set up automatic API restart

## ✨ Success Indicators

You're all set when:
- [x] API starts without errors
- [x] Test suite passes all tests
- [x] Can login from website
- [x] Can login from desktop app
- [x] Sessions work across pages
- [x] New users can register
- [x] Profile updates work

## 🎉 You're Done!

If all checkboxes are ticked, congratulations! 

Your Python desktop app and PHP website now share the same authentication system!

**One database, one login, everywhere!** 🚀

---

Need help? Check README_SAME_FOLDER.md or INTEGRATION_GUIDE.md
