import sys
import traceback

print(f"Current Sys Path: {sys.path}")
print(f"Attempting to import ocr...")

try:
    import ocr
    print("SUCCESS: Full ocr module imported")
    from ocr import DocumentScannerOCR
    print("SUCCESS: DocumentScannerOCR found in ocr")
except ImportError as e:
    print(f"ImportError caught: {e}")
    traceback.print_exc()
except Exception as e:
    print(f"General Exception caught: {e}")
    traceback.print_exc()
