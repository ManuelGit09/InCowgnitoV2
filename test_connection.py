"""
test_connection.py - Test your APIs and YOLO models
Run this AFTER starting the APIs with start_apis.bat
"""

import requests
import json
import base64
from PIL import Image
import io
import sys
import os

print("\n" + "="*70)
print("🔬 INCOWGNITO API & YOLO MODEL TESTER")
print("="*70)

# ===== TEST 1: Cow API Status =====
print("\n[1/5] Testing Cow API connection...")
try:
    response = requests.get("http://localhost:5000/api/cow/status", timeout=5)
    if response.status_code == 200:
        data = response.json()
        print(f"   ✅ Cow API: ONLINE")
        print(f"   📊 YOLO Models loaded: {data.get('models_loaded', [])}")
        
        models = data.get('models_loaded', [])
        if len(models) == 3:
            print("      ✓ detector.pt - READY")
            print("      ✓ breed.pt - READY")
            print("      ✓ sides.pt - READY")
        else:
            print("   ⚠️  Some YOLO models not loaded!")
    else:
        print(f"   ❌ Cow API returned status {response.status_code}")
except Exception as e:
    print(f"   ❌ Cow API not reachable: {e}")
    print("   💡 Make sure you ran start_apis.bat first!")

# ===== TEST 2: Scanner API Status =====
print("\n[2/5] Testing Scanner API connection...")
try:
    response = requests.get("http://localhost:5001/api/scan/status", timeout=5)
    if response.status_code == 200:
        data = response.json()
        print(f"   ✅ Scanner API: ONLINE")
        print(f"   📄 PDF Generation: {'✅ Available' if data.get('pdf_available') else '❌ Not installed'}")
    else:
        print(f"   ❌ Scanner API returned status {response.status_code}")
except Exception as e:
    print(f"   ❌ Scanner API not reachable: {e}")

# ===== TEST 3: Create a test image =====
print("\n[3/5] Creating test image...")
try:
    # Create a simple test image
    test_img = Image.new('RGB', (100, 100), color='gray')
    img_buffer = io.BytesIO()
    test_img.save(img_buffer, format='JPEG')
    img_base64 = base64.b64encode(img_buffer.getvalue()).decode('utf-8')
    img_data = f"data:image/jpeg;base64,{img_base64}"
    print("   ✅ Test image created")
except Exception as e:
    print(f"   ❌ Failed to create test image: {e}")

# ===== TEST 4: Test Cow Analysis =====
print("\n[4/5] Testing Cow API analysis endpoint...")
try:
    payload = {
        "image": img_data,
        "view": "front"
    }
    response = requests.post("http://localhost:5000/api/cow/analyze", 
                            json=payload, 
                            timeout=10)
    if response.status_code == 200:
        data = response.json()
        print(f"   ✅ Cow analysis endpoint: WORKING")
        print(f"   📊 Response: {data.get('is_cow', False)}")
    else:
        print(f"   ❌ Cow analysis failed: {response.status_code}")
except Exception as e:
    print(f"   ❌ Cow analysis test failed: {e}")

# ===== TEST 5: Test Scanner Upload =====
print("\n[5/5] Testing Scanner API upload endpoint...")
try:
    payload = {
        "image": img_data,
        "doc_type": "A"
    }
    response = requests.post("http://localhost:5001/api/scan/upload", 
                            json=payload, 
                            timeout=10)
    if response.status_code == 200:
        data = response.json()
        print(f"   ✅ Scanner upload endpoint: WORKING")
        print(f"   📁 Image saved to: {data.get('path', 'unknown')}")
    else:
        print(f"   ❌ Scanner upload failed: {response.status_code}")
except Exception as e:
    print(f"   ❌ Scanner upload test failed: {e}")

print("\n" + "="*70)
print("✅ TESTING COMPLETE")
print("="*70)
print("\n📋 SUMMARY:")
print("   ✓ If all tests passed: Your APIs are READY!")
print("   ✓ If Cow API failed: Check YOLO models in cow_engine.py")
print("   ✓ If Scanner API failed: Check Gemini API key in app_scan.py")
print("   ✓ If both failed: Run start_apis.bat first!")
print("\n" + "="*70)

input("\nPress Enter to exit...")