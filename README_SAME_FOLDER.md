# 🐄 InCOWgnito - Python to PHP Authentication Bridge

## 🎯 What This Does

Connects your **Python desktop application** with your **PHP website** so they share the same user accounts and authentication system.

## 📁 **PERFECT: Everything in ONE Folder!**

Since your Python files and website are in the **SAME folder**, this is super easy!

### Your Folder Structure (All in One Place):
```
YourMainFolder/
├── ai.py                          ✓ Your existing AI system
├── auth_system.py                 ✓ Your existing auth
├── users.db                       ✓ Your existing database
├── models/                        ✓ Your trained models
│   ├── best.pt
│   ├── breed_detector.pt
│   └── view_detector.pt
├── login.php                      ✓ Your existing PHP login
├── dashboard.php                  ✓ Your existing PHP dashboard
├── register.php                   ✓ Your existing PHP register
│
├── api_bridge.py                  ← ADD THIS
├── python_auth_bridge.php         ← ADD THIS
├── login_python.php               ← ADD THIS
├── register_python.php            ← ADD THIS
├── requirements.txt               ← ADD THIS
├── start_api.sh                   ← ADD THIS (Linux/Mac)
├── start_api.bat                  ← ADD THIS (Windows)
└── test_integration.py            ← ADD THIS
```

## 🚀 Super Quick Start (3 Steps!)

### Step 1: Install Dependencies

```bash
pip install flask flask-cors
```

Or use the requirements file:
```bash
pip install -r requirements.txt
```

### Step 2: Start the API Bridge

**Linux/Mac:**
```bash
chmod +x start_api.sh
./start_api.sh
```

**Windows:**
```cmd
start_api.bat
```

**Or manually:**
```bash
python api_bridge.py
```

You'll see:
```
============================================================
🚀 InCOWgnito API Bridge Server
============================================================
Database: users.db
Session Timeout: 30 minutes
============================================================

Endpoints:
  POST   /api/auth/login
  POST   /api/auth/register
  POST   /api/auth/verify
  POST   /api/auth/logout
  GET    /api/user/profile
  PUT    /api/user/update
============================================================
 * Running on http://0.0.0.0:5000
```

### Step 3: Test the Login!

1. Open browser: `http://localhost/login_python.php`
2. Login with: `admin` / `admin123`
3. Success! You're in! 🎉

## ✅ Why This is Perfect for Your Setup

Since everything is in ONE folder:

1. ✅ **users.db** is automatically found - no path configuration needed!
2. ✅ **Same password hashing** - uses your existing auth_system.py logic
3. ✅ **No conflicts** - API runs separately, doesn't interfere with ai.py
4. ✅ **Easy access** - All files together, easy to manage
5. ✅ **Shared resources** - Everything can access the same database

## 🔧 Configuration (Already Done!)

The `api_bridge.py` is pre-configured for your setup:

```python
# Database in same folder
PYTHON_DB_PATH = "users.db"  ✓ Automatically finds it!

# Same password hashing as auth_system.py
salt = "incowgnito_salt_2024"  ✓ Matches your existing system!
```

The PHP bridge is pre-configured too:

```php
// API on same machine
$pythonAuth = new PythonAuthBridge('http://localhost:5000');  ✓ Ready to go!
```

## 🧪 Test Everything Works

Run the test script:

```bash
python test_integration.py
```

You'll see:
```
============================================================
  InCOWgnito - Authentication Bridge Test Suite
  Testing API at: http://localhost:5000
============================================================

✓ PASS - API Health Check
       API is running: API Bridge is running

✓ PASS - Login Test
       Logged in as: admin

✓ PASS - Session Verification
       Session valid for: admin

✓ PASS - Get Profile
       Username: admin
       Full Name: System Administrator
       Email: admin@incowgnito.com

✓ PASS - Registration Test
       Created user: testuser_20250211143022

✓ PASS - Logout Test

============================================================
  Test Summary
============================================================
✓ All core functionality is working!
```

## 📝 Usage Guide

### For Users Logging In:

**Option 1: Use New Python Auth Login**
- Go to: `login_python.php`
- Uses Python authentication system
- Same credentials as desktop app

**Option 2: Keep Old PHP Login (if you want both)**
- Go to: `login.php`
- Uses your original PHP MySQL auth
- Can run side-by-side during transition

### For You (Developer):

**Running the System:**

1. **Start API Bridge** (keep it running):
   ```bash
   python api_bridge.py
   ```

2. **Run Desktop App** (in another terminal):
   ```bash
   python ai.py
   ```

3. **Website automatically works** - just visit in browser!

**Stopping:**
- Press `Ctrl+C` in the API terminal to stop the bridge
- Desktop app and website can run independently

## 🔐 Default Login

```
Username: admin
Password: admin123
```

**⚠️ Change this password after first login!**

## 📊 How It Works

```
Desktop App (ai.py)
       ↓
   auth_system.py
       ↓
   users.db ←→ api_bridge.py ←→ PHP Website
                                     ↓
                              login_python.php
```

1. Desktop app uses `auth_system.py` directly with `users.db`
2. API bridge reads same `users.db` with same password hashing
3. PHP website calls API bridge via HTTP
4. **Same database = Same users = Same login!**

## ✨ Features

✅ **Unified Authentication** - Login works everywhere  
✅ **Same Database** - One `users.db` for all systems  
✅ **Secure Sessions** - 30-minute timeout  
✅ **Same Passwords** - Identical hashing algorithm  
✅ **No Conflicts** - Desktop app and website work independently  
✅ **Easy Management** - Everything in one folder  

## 🎯 Next Steps

### Immediate:
1. ✅ Start API: `python api_bridge.py`
2. ✅ Test login: Visit `login_python.php`
3. ✅ Change admin password!

### Optional Improvements:
- Update `dashboard.php` to use Python auth (see INTEGRATION_GUIDE.md)
- Redirect old `login.php` to new `login_python.php`
- Add logout link to `logout_python.php`

## 🐛 Troubleshooting

**"Connection refused"**
- Make sure API is running: `python api_bridge.py`
- Check if port 5000 is free: `netstat -an | grep 5000`

**"Can't find users.db"**
- Verify `users.db` is in the same folder as `api_bridge.py`
- Check file permissions: `ls -la users.db`

**"Invalid password"**
- Make sure you're using the correct default: `admin` / `admin123`
- Check API console for error messages

**API won't start**
- Install Flask: `pip install flask flask-cors`
- Check Python version: `python --version` (need 3.7+)

## 📚 Files Explained

| File | Purpose |
|------|---------|
| `api_bridge.py` | HTTP server that lets PHP talk to your Python database |
| `python_auth_bridge.php` | PHP class that makes HTTP calls to the API |
| `login_python.php` | New login page that uses Python auth |
| `register_python.php` | New registration page |
| `test_integration.py` | Verify everything works correctly |
| `requirements.txt` | Python packages needed |
| `start_api.sh` / `.bat` | Easy startup scripts |

## 🎉 Benefits of This Setup

✅ **No Database Migration** - Uses your existing `users.db`  
✅ **No Code Changes** - Your `ai.py` and `auth_system.py` stay the same  
✅ **Instant Sync** - Register on website → can login on desktop immediately  
✅ **Same Folder** - Everything together, easy to backup/manage  
✅ **Production Ready** - Can scale to multiple web servers later  

## 📞 Need Help?

1. Run: `python test_integration.py` to diagnose issues
2. Check API console for error messages
3. Read: `INTEGRATION_GUIDE.md` for detailed documentation
4. Verify all files are in the same folder

## 🚀 You're All Set!

Your authentication bridge is ready. Just run:

```bash
python api_bridge.py
```

Then visit `http://localhost/login_python.php` and login! 

**Your desktop app and website now share the same user accounts!** 🎉

---

**Made with ❤️ for InCOWgnito - One System, One Login, Everywhere!**
