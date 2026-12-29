"""
desktop/panel.pyw - the InCOWgnito window on the server PC. Double-click "InCOWgnito" on the desktop to open it.
It starts everything by itself. Closing it stops everything it started.
"""
import ctypes
import os
import re
import sys
import threading
import tkinter as tk
import webbrowser
from tkinter import filedialog, messagebox

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import services as sv

TITLE = "InCOWgnito server"
MAROON, INK, MUTED, LINE, PAGE, CARD = "#651c32", "#252333", "#6e5c64", "#eadfdf", "#faf7f7", "#ffffff"
COLORS = {sv.RUNNING: "#1f7a4d", sv.STARTING: "#8a5a00", sv.STOPPED: MUTED, sv.FAILED: "#b3261e"}
FONT = "Segoe UI"


class Panel:
    def __init__(self):
        self.root = root = tk.Tk()
        root.title(TITLE)
        root.configure(bg=PAGE)
        root.resizable(False, False)
        root.iconbitmap(default=str(sv.ROOT / "desktop" / "incowgnito.ico"))
        root.protocol("WM_DELETE_WINDOW", self.close)
        self.services = sv.Services()
        self.opened = False
        self.busy = False
        self.draw()
        self.services.start()
        self.refresh()
        threading.Thread(target=self.first_time, daemon=True).start()

    # ---- Drawing ----

    def button(self, parent, text, action, main=False):
        b = tk.Button(parent, text=text, command=action, font=(FONT, 11, "bold" if main else "normal"), relief="flat", bd=0, cursor="hand2", pady=9, padx=14,
                      bg=MAROON if main else CARD, fg="#ffffff" if main else INK, activebackground="#481326" if main else "#f1e9ea", activeforeground="#ffffff" if main else INK,
                      disabledforeground="#cdbfc3" if main else "#a79ea1", highlightthickness=0 if main else 1, highlightbackground=LINE, highlightcolor=MAROON)
        b.bind("<Return>", lambda e: b.invoke())
        return b

    def label(self, parent, text="", size=10, color=INK, bold=False, **more):
        return tk.Label(parent, text=text, font=(FONT, size, "bold" if bold else "normal"), fg=color, bg=parent["bg"], anchor="w", justify="left", **more)

    def draw(self):
        head = tk.Frame(self.root, bg=MAROON, padx=24, pady=18)
        head.pack(fill="x")
        self.title = self.label(head, "Starting", 17, "#ffffff", True)
        self.title.pack(fill="x")
        self.sub = self.label(head, "", 10, "#f1dfe3", wraplength=440)
        self.sub.pack(fill="x", pady=(2, 0))

        body = tk.Frame(self.root, bg=PAGE, padx=24, pady=18)
        body.pack(fill="both")
        card = tk.Frame(body, bg=CARD, highlightthickness=1, highlightbackground=LINE)
        card.pack(fill="x")
        self.rows = {}
        for i, s in enumerate(self.services.all):
            if i:
                tk.Frame(card, bg=LINE, height=1).pack(fill="x", padx=16)
            row = tk.Frame(card, bg=CARD, padx=16, pady=8)
            row.pack(fill="x")
            state = self.label(row, "", 10, MUTED, True, width=9)
            state.configure(anchor="e")
            state.pack(side="right")
            self.label(row, s.name, 11, INK, True).pack(fill="x")
            note = self.label(row, s.about, 9, MUTED)
            note.pack(fill="x")
            self.rows[s] = (state, note)

        self.website = self.button(body, "Open the website", lambda: webbrowser.open(sv.WEBSITE), True)
        self.website.pack(fill="x", pady=(16, 8))
        pair = tk.Frame(body, bg=PAGE)
        pair.pack(fill="x")
        pair.columnconfigure((0, 1, 2, 3), weight=1, uniform="b")
        self.power = self.button(pair, "Stop", self.stop_or_start)
        self.key = self.button(pair, "Gemini key", self.key_window)
        self.gmail = self.button(pair, "Gmail", self.gmail_window)
        self.backup = self.button(pair, "Back up", self.back_up)
        for i, b in enumerate((self.power, self.key, self.gmail, self.backup)):
            b.grid(row=0, column=i, sticky="ew", padx=(0 if i == 0 else 4, 0 if i == 3 else 4))

        self.phone = self.label(body, "", 9, MUTED, wraplength=440)
        self.phone.pack(fill="x", pady=(14, 0))
        self.auto = tk.BooleanVar()
        self.auto_box = tk.Checkbutton(body, text="Open by itself when this PC starts", variable=self.auto, command=self.set_auto, font=(FONT, 10), bg=PAGE, fg=INK,
                                       activebackground=PAGE, selectcolor=CARD, anchor="w", bd=0, highlightthickness=0, padx=0, state="disabled")
        self.auto_box.pack(fill="x", pady=(8, 0))
        self.message = self.label(body, "", 10, INK, wraplength=440)

    def say(self, text, bad=False):
        self.message.configure(text=text, fg=COLORS[sv.FAILED] if bad else COLORS[sv.RUNNING])
        self.message.pack(fill="x", pady=(10, 0))

    def refresh(self):
        s = self.services
        for x, (state, note) in self.rows.items():
            state.configure(text=x.state, fg=COLORS[x.state])
            text = x.note or x.about
            if x is s.reader and not x.note and not self.has_key:
                text = "Needs a Gemini key. Press the button below."
            note.configure(text=text, fg=COLORS[sv.FAILED] if x.state == sv.FAILED else MUTED)
        bad = [x.name for x in s.all if x.state == sv.FAILED]
        web = s.website.state == s.database.state == sv.RUNNING
        if not self.busy:
            if not s.wanted:
                self.top("Stopped", "Press Start to open the website and the automatic check.")
            elif bad:
                self.top("Something needs attention", f"{', '.join(bad)}: press Stop, then Start. If it stays, restart this PC or call your technician.")
            elif all(x.state == sv.RUNNING for x in s.all):
                self.top("Everything is running", "You can make this window small, but do not close it.")
            else:
                self.top("Starting", "The website can be used already. The AI needs about one minute." if web else "Please wait.")
            self.power.configure(text="Stop" if s.wanted else "Start", state="normal")
            self.backup.configure(state="normal" if s.database.state == sv.RUNNING else "disabled")
        self.website.configure(state="normal" if web else "disabled")
        if web and not self.opened:
            self.opened = True
            if "--quiet" not in sys.argv:
                webbrowser.open(sv.WEBSITE)
        self.ticks = getattr(self, "ticks", -1) + 1
        if self.ticks % 20 == 0:
            address = sv.phone_address()
            self.phone.configure(text=f"Other phones and PCs on this Wi-Fi: {address}" if address else "This PC is not connected to a network.")
        self.next = self.root.after(700, self.refresh)

    def top(self, title, sub):
        self.title.configure(text=title)
        self.sub.configure(text=sub)

    @property
    def has_key(self):
        if getattr(self, "_key", None) is None:
            self._key = bool(sv.env_value("GEMINI_API_KEY"))
        return self._key

    def work(self, title, job, done):
        """Runs a slow job without freezing the window"""
        self.busy = True
        self.top(title, "Please wait.")
        for b in (self.power, self.backup):
            b.configure(state="disabled")
        result = []

        def run():
            try:
                result.append((job(), None))
            except Exception as e:
                result.append((None, str(e)))

        def wait():
            if not result:
                return self.root.after(150, wait)
            self.busy = False
            done(*result[0])

        threading.Thread(target=run, daemon=True).start()
        wait()

    # ---- Buttons ----

    def stop_or_start(self):
        if not self.services.wanted:
            return self.services.start()
        if messagebox.askokcancel(TITLE, "Stop InCOWgnito?\n\nThe automatic check stops, and phones cannot send cows until you press Start.", parent=self.root):
            self.work("Stopping", self.services.stop, lambda r, e: None)

    def close(self):
        if self.busy:
            return
        if self.services.wanted and not messagebox.askokcancel(
                TITLE, "Close and stop InCOWgnito?\n\nTo keep it running, press Cancel and make the window small.", icon="warning", default="cancel", parent=self.root):
            return
        self.work("Stopping", self.services.stop, lambda r, e: self.end())

    def end(self):
        self.services.closing = True
        self.root.after_cancel(self.next)
        self.root.destroy()

    def back_up(self):
        folder = filedialog.askdirectory(parent=self.root, title="Where should the backup go? A USB drive is best.")
        if folder:
            self.work("Making a backup", lambda: sv.back_up(folder),
                      lambda path, e: self.say(e or f"Backup saved: {path.name}. It has private records, so keep it in a safe place.", bool(e)))

    def key_window(self):
        def check(key):
            if len(key) < 20 or not key.isascii() or any(c.isspace() for c in key):
                return "This is not a whole key. Copy it again."

        def save(key):
            why = sv.try_key(key)
            if why is None:
                sv.save_settings(GEMINI_API_KEY=key)
                self._key = None
                if self.services.wanted:
                    self.services.restart(self.services.reader)
            return why

        self.ask("Gemini key", ("A key is saved. Put a new one here only to change it." if self.has_key else "The system needs this key to read certificates.")
                 + "\n\n1. Press Get a key and sign in with a Google account.\n2. Press Create API key, then copy it.\n3. Paste it here and press Save.",
                 [("", "", True)], ("Get a key", "https://aistudio.google.com/apikey"), check, save, "Asking Google if the key works.", "The Gemini key works and is saved.")

    def gmail_window(self):
        now = sv.env_value("MAIL_USER")

        def check(address, password):
            if not re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", address):
                return "Write the whole Gmail address."
            if not re.fullmatch(r"[A-Za-z]{16}", re.sub(r"\s", "", password)):
                return "An App Password has 16 letters. It is not the normal password of the account."

        def save(address, password):
            password = re.sub(r"\s", "", password)
            why = sv.try_gmail(address, password)
            if why is None:
                sv.save_settings(MAIL_USER=address, MAIL_PASSWORD=password)
            return why

        self.ask("Gmail", ("Emails are sent from " + now + ". Fill this in only to change it." if now else "The system sends each decision to the owner with this Gmail account.")
                 + "\n\n1. Turn on 2-Step Verification in the Google account.\n2. Press Get a password. Write InCOWgnito as the name and press Create.\n3. Copy the 16 letters here and press Save.",
                 [("Gmail address", now, False), ("App Password", "", True)], ("Get a password", "https://myaccount.google.com/apppasswords"), check, save,
                 "Logging in to Gmail.", "Gmail works. Waiting emails are sent now.")

    def ask(self, title, text, fields, link, check, save, busy, done):
        """A small window that asks for a key or password, tests it, then saves it. fields: (label, text, hidden)"""
        w = tk.Toplevel(self.root, bg=PAGE, padx=24, pady=20)
        w.title(title)
        w.resizable(False, False)
        w.transient(self.root)
        self.label(w, title, 15, INK, True).pack(fill="x")
        self.label(w, text, 10, MUTED, wraplength=400).pack(fill="x", pady=(4, 12))
        entries = []
        for name, now, hidden in fields:
            if name:
                self.label(w, name, 10, INK, True).pack(fill="x", pady=(0, 3))
            e = tk.Entry(w, show="•" if hidden else "", font=(FONT, 12), relief="flat", highlightthickness=1, highlightbackground=LINE, highlightcolor=MAROON)
            e.insert(0, now)
            e.pack(fill="x", ipady=8, pady=(0, 8))
            entries.append(e)
        note = self.label(w, "", 10, MUTED, wraplength=400)
        note.pack(fill="x", pady=(0, 8))
        row = tk.Frame(w, bg=PAGE)
        row.pack(fill="x")

        def go(event=None):
            if str(ok["state"]) == "disabled":
                return
            typed = [e.get().strip() for e in entries]
            wrong = check(*typed)
            if wrong:
                return note.configure(text=wrong, fg=COLORS[sv.FAILED])
            ok.configure(state="disabled")
            note.configure(text=busy, fg=MUTED)
            answer = []

            def run():
                try:
                    answer.append(save(*typed))
                except Exception:
                    answer.append("This could not be saved on this PC.")

            def wait():
                if not answer:
                    return self.root.after(150, wait)
                if answer[0] is None:
                    self.say(done)
                if not w.winfo_exists():
                    return
                if answer[0] is None:
                    return w.destroy()
                ok.configure(state="normal")
                note.configure(text=answer[0], fg=COLORS[sv.FAILED])

            threading.Thread(target=run, daemon=True).start()
            wait()

        ok = self.button(row, "Save", go, True)
        ok.pack(side="right")
        self.button(row, "Cancel", w.destroy).pack(side="right", padx=8)
        self.button(row, link[0], lambda: webbrowser.open(link[1])).pack(side="left")
        for e in entries:
            e.bind("<Return>", go)
        (entries[-1] if entries[0].get() else entries[0]).focus_set()
        w.grab_set()

    # ---- Shortcuts ----

    def first_time(self):
        """Puts InCOWgnito on the desktop the first time, and looks if it opens with Windows"""
        try:
            self.startup = sv.folder_of("Startup") / "InCOWgnito.lnk"
            mark = sv.LOGS / "shortcut-made"
            if not mark.exists() and sv.make_shortcut("Desktop"):
                mark.touch()
            on = self.startup.is_file()
            self.root.after(0, lambda: (self.auto.set(on), self.auto_box.configure(state="normal")))
        except Exception:
            pass  # the program works without shortcuts

    def set_auto(self):
        on = self.auto.get()
        try:
            if on:
                done = sv.make_shortcut("Startup")
            else:
                self.startup.unlink(missing_ok=True)
                done = True
        except OSError:
            done = False
        if not done:
            self.auto.set(not on)
            self.say("Windows did not allow this change.", True)


def main():
    windows = ctypes.WinDLL("user32")
    kernel = ctypes.WinDLL("kernel32", use_last_error=True)
    kernel.CreateMutexW(None, False, "InCOWgnitoServerPanel")
    if ctypes.get_last_error() == 183:  # already open: show that window
        w = windows.FindWindowW(None, TITLE)
        if w:
            windows.ShowWindow(w, 9)
            windows.SetForegroundWindow(w)
        return
    try:
        ctypes.WinDLL("shcore").SetProcessDpiAwareness(1)
        ctypes.WinDLL("shell32").SetCurrentProcessExplicitAppUserModelID("InCOWgnito.Server")
    except OSError:
        pass
    Panel().root.mainloop()


if __name__ == "__main__":
    try:
        main()
    except Exception as problem:
        ctypes.WinDLL("user32").MessageBoxW(None, f"InCOWgnito could not open.\n\n{problem}\n\nRestart this PC. If it stays, call your technician.", "InCOWgnito", 0x10)
