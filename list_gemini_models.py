"""Run:  python list_gemini_models.py   (venv active, from the project folder)
Lists the Gemini models your key can call for generateContent. Never prints the key."""
import os, sys, requests
from dotenv import load_dotenv
load_dotenv()
key = (os.getenv("GEMINI_API_KEY") or "").strip().strip('"').strip("'")
if not key: sys.exit("No GEMINI_API_KEY in .env")
r = requests.get("https://generativelanguage.googleapis.com/v1beta/models?pageSize=200",
                 headers={"x-goog-api-key": key}, timeout=30)
print("HTTP", r.status_code)
if r.status_code != 200:
    print(r.text[:500]); sys.exit()
for m in r.json().get("models", []):
    if "generateContent" in m.get("supportedGenerationMethods", []):
        print(m["name"].replace("models/", ""))
