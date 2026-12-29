"""
Builds the Android app: python mobile-app/android/build.py
Run "npm.cmd run build" first, so the newest screens are inside.
Needs JDK 11 or newer, Pillow, and Google's build-tools and platform in %LOCALAPPDATA%/Android/Sdk.
The signing key is outside the website. Keep a copy: without it, phones cannot update the app they have.
"""
import datetime
import os
import secrets
import shutil
import subprocess
import tempfile
import zipfile
from pathlib import Path

from PIL import Image

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent.parent
SDK = Path(os.environ["LOCALAPPDATA"]) / "Android" / "Sdk"
TOOLS = sorted((SDK / "build-tools").iterdir())[-1]
PLATFORM = sorted((SDK / "platforms").iterdir())[-1] / "android.jar"
JAVA = Path(os.environ.get("JAVA_HOME") or sorted(Path("C:/Program Files/Java").glob("jdk-*"))[-1]) / "bin"
KEYS = ROOT.parent.parent / "incowgnito_app_key"  # C:/xampp/incowgnito_app_key
OUT = ROOT / "download"
LAST = OUT / "version.txt"
# Always higher than the last one, or phones are not offered the update
VERSION = str(max(int(f"{datetime.datetime.now():%y%m%d%H}"), int(LAST.read_text() or 0) + 1 if LAST.exists() else 0))


def run(*command):
    env = {**os.environ, "JAVA_HOME": str(JAVA.parent), "PATH": f"{JAVA};{os.environ['PATH']}"}
    done = subprocess.run([str(c) for c in command], capture_output=True, text=True, env=env)
    if done.returncode:
        raise SystemExit(f"{Path(str(command[0])).name} failed:\n{done.stdout}\n{done.stderr}")
    return done.stdout


def key():
    KEYS.mkdir(exist_ok=True)
    store, password = KEYS / "key.jks", KEYS / "password.txt"
    if not store.exists():
        password.write_text(secrets.token_urlsafe(24))
        run(JAVA / "keytool", "-genkeypair", "-keystore", store, "-storepass:file", password, "-storetype", "PKCS12", "-alias", "app", "-keyalg", "RSA", "-keysize", "3072", "-validity", "10000", "-dname", "CN=InCOWgnito")
    return store, password


def main():
    work = Path(tempfile.mkdtemp(prefix="incowgnito_apk_"))
    try:
        res = work / "res"
        shutil.copytree(HERE / "res", res)
        icon, front = Image.open(HERE.parent / "public/icon-512.png").convert("RGBA"), Image.open(HERE.parent / "public/icon-maskable.png").convert("RGBA")
        for name, size in {"mdpi": 48, "hdpi": 72, "xhdpi": 96, "xxhdpi": 144, "xxxhdpi": 192}.items():
            folder = res / f"mipmap-{name}"
            folder.mkdir()
            icon.resize((size, size), Image.LANCZOS).save(folder / "ic_launcher.png")
            front.resize((size * 9 // 4, size * 9 // 4), Image.LANCZOS).save(folder / "ic_front.png")
        run(TOOLS / "aapt2", "compile", "--dir", res, "-o", work / "res.zip")
        run(TOOLS / "aapt2", "link", "-I", PLATFORM, "--manifest", HERE / "AndroidManifest.xml", "--min-sdk-version", "24", "--target-sdk-version", "33",
            "--version-code", VERSION, "--version-name", f"3.{VERSION}", "--java", work / "gen", "-o", work / "app.apk", work / "res.zip")
        (work / "classes").mkdir()
        run(JAVA / "javac", "-encoding", "UTF-8", "-source", "8", "-target", "8", "-Xlint:-options", "-bootclasspath", PLATFORM, "-classpath", TOOLS / "core-lambda-stubs.jar", "-d", work / "classes", *(HERE / "java").rglob("*.java"), *(work / "gen").rglob("*.java"))
        run(JAVA / "java", "-cp", TOOLS / "lib/d8.jar", "com.android.tools.r8.D8", "--min-api", "24", "--lib", PLATFORM, "--output", work, *(work / "classes").rglob("*.class"))
        with zipfile.ZipFile(work / "app.apk", "a", zipfile.ZIP_DEFLATED) as apk:
            apk.write(work / "classes.dex", "classes.dex")
            # Only the files of the newest build: index.html, what sw.js lists, and all address lists
            listed = (ROOT / "app/sw.js").read_text("utf-8")
            for f in (ROOT / "app").rglob("*"):
                name = f.relative_to(ROOT / "app").as_posix()
                if f.is_file() and (name == "index.html" or name.startswith("places/") or f'"{name}"' in listed):
                    apk.write(f, f"assets/app/{name}")
        run(TOOLS / "zipalign", "-f", "-p", "4", work / "app.apk", work / "aligned.apk")
        store, password = key()
        run(JAVA / "java", "-jar", TOOLS / "lib/apksigner.jar", "sign", "--ks", store, "--ks-key-alias", "app", "--ks-pass", f"file:{password}", "--out", work / "signed.apk", work / "aligned.apk")
        run(JAVA / "java", "-jar", TOOLS / "lib/apksigner.jar", "verify", work / "signed.apk")
        OUT.mkdir(exist_ok=True)
        shutil.copyfile(work / "signed.apk", OUT / "InCOWgnito.apk")
        (OUT / "version.txt").write_text(VERSION)
        print("Ready:", OUT / "InCOWgnito.apk", "version", VERSION)
    finally:
        shutil.rmtree(work, ignore_errors=True)


if __name__ == "__main__":
    main()
