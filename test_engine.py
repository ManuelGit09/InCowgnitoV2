import os
import sys
from pathlib import Path

print("="*60)
print("🔍 YOLO MODEL DIAGNOSTIC TOOL")
print("="*60)

# Check current directory
current_dir = os.path.dirname(os.path.abspath(__file__))
print(f"\n📂 Current directory: {current_dir}")

# List all .pt files in current directory
print("\n📋 .pt files in current directory:")
pt_files = list(Path(current_dir).glob("*.pt"))
if pt_files:
    for f in pt_files:
        size = os.path.getsize(f) / (1024 * 1024)  # Size in MB
        print(f"   ✅ {f.name} - {size:.2f} MB")
else:
    print("   ❌ No .pt files found in current directory")

# Check in api folder
api_dir = os.path.join(current_dir, "api")
if os.path.exists(api_dir):
    print(f"\n📂 Checking api folder: {api_dir}")
    api_pt_files = list(Path(api_dir).glob("*.pt"))
    if api_pt_files:
        for f in api_pt_files:
            size = os.path.getsize(f) / (1024 * 1024)
            print(f"   ✅ api/{f.name} - {size:.2f} MB")
    else:
        print("   ❌ No .pt files found in api folder")

# Try to load YOLO
print("\n🔄 Attempting to load YOLO...")
try:
    from ultralytics import YOLO
    print("   ✅ Ultralytics YOLO imported successfully")
    
    # Try to load each model
    models_to_test = ['detector.pt', 'breed.pt', 'sides.pt']
    
    for model_name in models_to_test:
        print(f"\n📊 Testing {model_name}:")
        
        # Try current directory first
        model_path = os.path.join(current_dir, model_name)
        if os.path.exists(model_path):
            try:
                model = YOLO(model_path)
                print(f"   ✅ Loaded from current directory")
                print(f"   📋 Classes: {model.names}")
            except Exception as e:
                print(f"   ❌ Error loading: {e}")
        else:
            print(f"   ❌ Not found in current directory")
            
        # Try api directory
        api_model_path = os.path.join(current_dir, "api", model_name)
        if os.path.exists(api_model_path):
            try:
                model = YOLO(api_model_path)
                print(f"   ✅ Loaded from api folder")
                print(f"   📋 Classes: {model.names}")
            except Exception as e:
                print(f"   ❌ Error loading: {e}")
                
except ImportError as e:
    print(f"   ❌ Failed to import YOLO: {e}")
    print("   Please install: pip install ultralytics")

print("\n" + "="*60)