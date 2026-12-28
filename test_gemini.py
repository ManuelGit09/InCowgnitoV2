"""Run from the project folder (venv active):  python test_gemini.py
Tests your Gemini key two ways so we can see exactly what fails. Never prints the key."""
import os, sys, json
from dotenv import load_dotenv
import requests

load_dotenv()
key = (os.getenv("GEMINI_API_KEY") or "").strip().strip('"').strip("'")
print("Key loaded:", bool(key), "| length:", len(key), "| prefix:", key[:3] if key else "-")
if not key:
    sys.exit("No GEMINI_API_KEY found in .env (run this from C:\\xampp\\htdocs\\incowgnito)")

MODEL = os.getenv("GEMINI_MODEL", "gemini-3.5-flash-lite")

print("\n--- Test 1: direct REST call (no SDK) ---")
url = f"https://generativelanguage.googleapis.com/v1beta/models/{MODEL}:generateContent"
try:
    r = requests.post(url, headers={"x-goog-api-key": key, "Content-Type": "application/json"},
                      json={"contents": [{"parts": [{"text": "Reply with the single word: OK"}]}]}, timeout=30)
    print("HTTP", r.status_code)
    print(r.text[:500])
except Exception as e:
    print("REST call failed:", repr(e))

print("\n--- Test 2: google-generativeai SDK (what scan_engine.py uses) ---")
try:
    import warnings; warnings.filterwarnings("ignore")
    import google.generativeai as genai
    genai.configure(api_key=key)
    print(genai.GenerativeModel(MODEL).generate_content("Reply with the single word: OK").text)
except Exception as e:
    print("SDK call failed:", type(e).__name__, str(e)[:500])
