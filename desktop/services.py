"""
desktop/services.py - starts, watches and stops everything InCOWgnito needs on the server PC.
The window is in panel.pyw. No console window is ever shown.
"""
import ctypes
import datetime
import os
import re
import smtplib
import socket
import subprocess
import threading
import time
import urllib.error
import urllib.request
import zipfile
from ctypes import wintypes
from pathlib import Path

import psutil

ROOT = Path(__file__).resolve().parent.parent
XAMPP = ROOT.parent.parent
LOGS = Path(os.environ["LOCALAPPDATA"]) / "InCOWgnito"  # outside the website, so nobody can open them in a browser
PYTHON = ROOT / "venv" / "Scripts" / "python.exe"
WEBSITE = "http://localhost/incowgnito/"
HIDDEN = subprocess.CREATE_NO_WINDOW
RUNNING, STARTING, STOPPED, FAILED = "Running", "Starting", "Stopped", "Problem"


def port_open(port):
    with socket.socket() as s:
        s.settimeout(0.5)
        return s.connect_ex(("127.0.0.1", port)) == 0


def end_tree(process):
    """Ends a program and the programs it opened"""
    try:
        family = psutil.Process(process.pid).children(recursive=True) + [psutil.Process(process.pid)]
    except psutil.Error:
        return
    for p in family:
        try:
            p.kill()
        except psutil.Error:
            pass
    psutil.wait_procs(family, timeout=5)


class Job:
    """Windows ends everything in a job when this program ends, also after a crash. So nothing is left behind."""

    def __init__(self):
        class Basic(ctypes.Structure):
            _fields_ = [("a", ctypes.c_int64), ("b", ctypes.c_int64), ("LimitFlags", wintypes.DWORD), ("c", ctypes.c_size_t), ("d", ctypes.c_size_t),
                        ("e", wintypes.DWORD), ("f", ctypes.c_size_t), ("g", wintypes.DWORD), ("h", wintypes.DWORD)]

        class Extended(ctypes.Structure):
            _fields_ = [("Basic", Basic), ("io", ctypes.c_uint64 * 6), ("m", ctypes.c_size_t * 4)]

        self.api = ctypes.WinDLL("kernel32", use_last_error=True)
        self.api.CreateJobObjectW.restype = wintypes.HANDLE
        self.api.SetInformationJobObject.argtypes = [wintypes.HANDLE, ctypes.c_int, ctypes.c_void_p, wintypes.DWORD]
        self.api.AssignProcessToJobObject.argtypes = [wintypes.HANDLE, wintypes.HANDLE]
        self.handle = self.api.CreateJobObjectW(None, None)
        limits = Extended()
        limits.Basic.LimitFlags = 0x2000  # end the programs when the job closes
        self.api.SetInformationJobObject(self.handle, 9, ctypes.byref(limits), ctypes.sizeof(limits))

    def add(self, process):
        self.api.AssignProcessToJobObject(self.handle, int(process._handle))


class Service:
    def __init__(self, name, about, command, folder, port=None, script=None, patience=60):
        self.name, self.about, self.command, self.folder = name, about, [str(c) for c in command], str(folder)
        self.port, self.script, self.patience = port, script, patience
        self.process, self.state, self.note = None, STOPPED, ""
        self.starts = []

    @property
    def log(self):
        return LOGS / (self.name.lower().replace(" ", "-") + ".txt")

    def alive(self):
        return self.process is not None and self.process.poll() is None

    def elsewhere(self):
        """Already opened by somebody else, for example with the XAMPP Control Panel"""
        if self.port:
            return port_open(self.port)
        for p in psutil.process_iter(["cmdline"]):
            if self.script in [os.path.basename(c) for c in (p.info["cmdline"] or [])[1:]]:
                return True
        return False

    def ready(self):
        return port_open(self.port) if self.port else True


class Services:
    def __init__(self):
        LOGS.mkdir(parents=True, exist_ok=True)
        ai = [PYTHON, "-X", "utf8", "-u"]
        self.database = Service("Database", "Keeps the records", [XAMPP / "mysql/bin/mysqld.exe", "--defaults-file=mysql\\bin\\my.ini", "--standalone"], XAMPP, 3306)
        self.website = Service("Website", "The pages and the phone app", [XAMPP / "apache/bin/httpd.exe"], XAMPP, 80)
        self.cow_ai = Service("Cow AI", "Identifies and describes cows", ai + ["app_cow.py"], ROOT, 5000, patience=240)
        self.reader = Service("Certificate reader", "Reads the certificate photo", ai + ["app_scan.py"], ROOT, 5001, patience=120)
        self.checker = Service("Automatic check", "Checks new cows, finds doubles and sends emails", [XAMPP / "php/php.exe", "worker.php"], ROOT, script="worker.php")
        self.all = [self.database, self.website, self.cow_ai, self.reader, self.checker]
        self.job = Job()
        self.lock = threading.RLock()
        self.wanted = False
        self.closing = False
        threading.Thread(target=self._watch, daemon=True).start()

    # ---- Start and stop ----

    def start(self):
        with self.lock:
            for s in self.all:
                s.starts, s.note, s.state = [], "", STARTING
            self.wanted = True

    def stop(self):
        """Ends only what this program opened"""
        self.wanted = False
        with self.lock:
            for s in reversed(self.all):
                if s.alive():
                    if s is self.database:
                        self._close_database()
                    else:
                        end_tree(s.process)
                s.process = None
                s.state, s.note = STOPPED, ""

    def restart(self, s):
        with self.lock:
            if s.alive():
                end_tree(s.process)
            elif s.port:  # opened by an older copy of this program
                for p in psutil.process_iter(["cmdline"]):
                    if s.command[-1] in (p.info["cmdline"] or []):
                        end_tree(p)
            s.process, s.starts, s.state, s.note = None, [], STARTING, ""

    def _close_database(self):
        """The database must save its files first. Ending it by force can damage the records."""
        subprocess.run([str(XAMPP / "mysql/bin/mysqladmin.exe"), "-uroot", "-h127.0.0.1", f"-P{self.database.port}", "shutdown"], creationflags=HIDDEN, capture_output=True)
        try:
            self.database.process.wait(30)
        except subprocess.TimeoutExpired:
            pass

    # ---- Watching ----

    def _watch(self):
        while not self.closing:
            if self.wanted:
                for s in self.all:
                    with self.lock:
                        if self.wanted:
                            try:
                                self._look_after(s)
                            except Exception as e:
                                s.state, s.note = FAILED, str(e)[:120]
            time.sleep(1.5)

    def _look_after(self, s):
        if s.alive():
            if s.ready():
                s.state, s.note = RUNNING, ""
            elif s.state == RUNNING:
                s.state = STARTING
            elif s.starts and time.time() - s.starts[-1] > s.patience:
                s.state, s.note = FAILED, "It takes too long to start"
        elif s.elsewhere():
            s.process, s.state, s.note = None, RUNNING, ""
        elif s is self.checker and self.database.state != RUNNING:
            s.state, s.note = STARTING, "Waiting for the database"
        else:
            recent = [t for t in s.starts if time.time() - t < 600]
            if len(recent) >= 3:
                s.state, s.note = FAILED, "It closed three times"
                return
            if not os.path.isfile(s.command[0]):
                s.state, s.note = FAILED, "This part is not installed on this PC"
                return
            with open(s.log, "ab" if recent else "wb") as log:
                s.process = subprocess.Popen(s.command, cwd=s.folder, stdin=subprocess.DEVNULL, stdout=log, stderr=log, creationflags=HIDDEN)
            if s is not self.database:
                self.job.add(s.process)
            s.starts = recent + [time.time()]
            s.state, s.note = STARTING, ""
        if s is self.website and s.state == RUNNING and not s.alive() and not self._website_answers():
            s.state, s.note = FAILED, "Another program is using the website address"

    def _website_answers(self):
        if getattr(self, "_answered", False):
            return True
        try:
            urllib.request.urlopen(WEBSITE + "css/app-theme.css", timeout=3).close()
            self._answered = True
        except OSError:
            return False
        return True


# ---- The address for phones ----

def phone_address():
    """The address of this PC on the Wi-Fi. Nothing is sent; Windows only picks the network."""
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
        try:
            s.connect(("192.0.2.1", 9))
            ip = s.getsockname()[0]
        except OSError:
            return ""
    return "" if ip.startswith("127.") else f"http://{ip}/incowgnito/"


# ---- Gemini key ----

ENV = ROOT / ".env"


def env_value(name):
    if not ENV.is_file():
        return ""
    found = re.search(rf"^{name}[ \t]*=[ \t]*(.*?)[ \t]*$", ENV.read_text("utf-8-sig"), re.M)
    return found.group(1).strip("\"'") if found else ""


def try_key(key):
    """Asks Google if the key works. Answers None when it does, or the reason in plain words."""
    model = env_value("GEMINI_MODEL") or "gemini-3.5-flash-lite"
    ask = urllib.request.Request(f"https://generativelanguage.googleapis.com/v1beta/models/{model}", headers={"x-goog-api-key": key})
    try:
        urllib.request.urlopen(ask, timeout=15).close()
    except urllib.error.HTTPError as e:
        if e.code in (400, 401, 403):
            return "Google did not accept this key. Copy the whole key again."
        if e.code == 404:
            return "The key works, but Google closed the reading model. Ask your technician to change GEMINI_MODEL."
        return "Google could not check the key now. Try again later."
    except OSError:
        return "Google could not be reached. Check the internet connection."
    return None


def try_gmail(address, password):
    """Logs in to Gmail without sending anything. Answers None when it works, or the reason in plain words."""
    try:
        with smtplib.SMTP_SSL("smtp.gmail.com", 465, timeout=15) as mail:
            mail.login(address, password)
    except smtplib.SMTPAuthenticationError:
        return "Gmail did not accept it. Use a 16-letter App Password, not the normal password of the account."
    except (OSError, smtplib.SMTPException):
        return "Gmail could not be reached. Check the internet connection."
    return None


def save_settings(**values):
    """Writes these lines in the .env file and keeps all others"""
    text = ENV.read_text("utf-8-sig") if ENV.is_file() else "GEMINI_API_KEY=\nGEMINI_API_KEY_BACKUP=\nGEMINI_MODEL=gemini-3.5-flash-lite\n"
    for name, value in values.items():
        text, changed = re.subn(rf"^{name}[ \t]*=.*$", lambda _: f"{name}={value}", text, count=1, flags=re.M)
        if not changed:
            text = text.rstrip("\n") + f"\n{name}={value}\n"
    new = ENV.with_name(".env.new")
    new.write_text(text, "utf-8")
    os.replace(new, ENV)


# ---- Backup ----

def back_up(folder):
    """One zip file with all records, photos and certificates. Answers the path."""
    target = Path(folder) / f"InCOWgnito backup {datetime.datetime.now():%Y-%m-%d %H%M%S}.zip"
    half = target.with_suffix(".part")
    name = os.environ.get("INCOW_DB") or "new_thesis_db"
    dump = subprocess.run([str(XAMPP / "mysql/bin/mysqldump.exe"), "-uroot", "--single-transaction", "--default-character-set=utf8mb4", name],
                          capture_output=True, creationflags=HIDDEN)
    if dump.returncode or b"Dump completed" not in dump.stdout[-300:]:
        raise RuntimeError("The records could not be copied. Is the database running?")
    try:
        with zipfile.ZipFile(half, "w", zipfile.ZIP_DEFLATED) as z:
            z.writestr("records.sql", dump.stdout)
            for f in (ROOT / "uploads").rglob("*"):
                if f.is_file():
                    z.write(f, Path("uploads") / f.relative_to(ROOT / "uploads"), zipfile.ZIP_STORED)
        os.replace(half, target)
    finally:
        half.unlink(missing_ok=True)
    return target


# ---- Shortcuts ----

def folder_of(kind):
    """'Desktop' or 'Startup' of this Windows user, also when OneDrive moved it"""
    out = subprocess.run(["powershell", "-NoProfile", "-Command", f"[Environment]::GetFolderPath('{kind}')"], capture_output=True, text=True, creationflags=HIDDEN)
    return Path(out.stdout.strip())


def make_shortcut(kind):
    path = folder_of(kind) / "InCOWgnito.lnk"
    q = lambda p: "'" + str(p).replace("'", "''") + "'"
    subprocess.run(["powershell", "-NoProfile", "-Command",
                    f"$s=(New-Object -ComObject WScript.Shell).CreateShortcut({q(path)});$s.TargetPath={q(ROOT / 'venv/Scripts/pythonw.exe')};"
                    f"$s.Arguments={q(chr(34) + str(ROOT / 'desktop/panel.pyw') + chr(34))};$s.WorkingDirectory={q(ROOT)};$s.IconLocation={q(ROOT / 'desktop/incowgnito.ico')};"
                    "$s.Description='Starts the InCOWgnito server';$s.Save()"], creationflags=HIDDEN, capture_output=True)
    return path.is_file()
