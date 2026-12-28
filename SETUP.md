# InCOWgnito – Setup Guide

## 0. Do this first: revoke the exposed Gemini keys
Real Google API keys are hardcoded in your source files and were inside the zips you shared.
Treat them as leaked.

1. Go to https://aistudio.google.com/apikey and **delete** every old key.
2. Create one new key.
3. Put it in `.env` (step 4 below). Never hardcode it again.

Files that still contain a hardcoded key (the two patched files in this folder already fixed the first two):

| File | Status |
|---|---|
| `scan_engine.py` | Fixed (patched copy provided) |
| `app_scan.py` | Fixed (patched copy provided) |
| `scan.py` (lines ~93, ~4633) | Old desktop app: edit by hand or delete |
| `ai.py` (line ~1176) | Old desktop app: edit by hand or delete |
| `ocr_api.py`, `list_models.py` | Old helper scripts: delete them |
| `api/scan_api.py`, `api/scanner_ocr_api.py` (in part1.2) | Old APIs: delete the `api/` Python files |

## 1. Install the tools
- **XAMPP** (Apache + MySQL + PHP 8)
- **Python 3.10**

## 2. Build the project folder
Create `C:\xampp\htdocs\incowgnito\` and merge both zips into it:

```
incowgnito/
├── (all PHP files from Part1.zip: dashboard.php, login.php, register.php ...)
├── cow_engine.py, app_cow.py, scan_engine.py, app_scan.py   <- from Part1.zip
│   (use the patched scan_engine.py and app_scan.py from this folder)
├── detector.pt, breed.pt, sides.pt, Gender.pt, yolov8n-seg.pt   <- from Part1.zip
├── start_apis.bat
├── requirements.txt, .env                                   <- from this folder
├── includes/, ajax/, css/, js/, assets/, images/, vendor/   <- from part1.2.zip
└── uploads/   (create empty subfolders: cows, cow_images, documents, pdfs,
               profile_pictures, cow_analysis, ocr_extractions)
```

Do NOT copy from part1.2: `scan_results/`, `taken_pictures/`, `cow_analysis_results/`,
`cow_folder/`, `generated_pdfs/`, `cow_records/`, `__pycache__/`, the sample files inside
`uploads/`, or the old `api/` and `ai/` folders. They are test data and old code.

The folder name must be `incowgnito` because `includes/config.php` builds its paths from it.
`start_apis.bat` mentions `/Thesis/` in a message only; that is cosmetic. If you prefer
`Thesis`, change `/incowgnito/` in `config.php` and the CORS list in `app_cow.py`.

## 3. Create the database
1. Start Apache and MySQL in the XAMPP control panel.
2. Open http://localhost/phpmyadmin → **Import** → choose `schema.sql` → Go.

`cow_analysis` and `ocr_extractions` are inferred from `view_certificate.php`, which only
reads them. If you have your original database, export its real schema instead.

## 4. Python environment and key
Open a terminal in the project folder:

```bat
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
copy .env.example .env
notepad .env
```
Paste your new key after `GEMINI_API_KEY=`.

`start_apis.bat` runs plain `python`, so run it from a terminal where the venv is activated
(or edit the two `python` calls in it to `venv\Scripts\python`).

## 5. Run
1. XAMPP: Apache + MySQL running.
2. `start_apis.bat`: opens the Cow API (port 5000) and Scanner API (port 5001).
   The first start is slow while the models and BLIP load.
3. Browse to http://localhost/incowgnito/register.php, create an account, then log in.

## Quick checks
- http://localhost:5000/api/cow/status should return JSON with the loaded models.
- http://localhost:5001/api/scan/status should return JSON.
- Blank page or SQL error in PHP: re-check step 3 and the DB name in `includes/config.php`.
- "Failed to fetch" in the dashboard: one of the two APIs is not running.

## Before putting this on a real server
- In `config.php`, set `display_errors` to 0, create a MySQL user that is not `root`, and give it a password.
- `login.php`, `dashboard.php` and several other PHP files build SQL by pasting user input into the query string. Convert them to prepared statements (`register_cow_complete.php` already does this).
