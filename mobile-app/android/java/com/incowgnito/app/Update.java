package com.incowgnito.app;

import android.app.PendingIntent;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageInfo;
import android.content.pm.PackageInstaller;
import android.content.pm.PackageManager;
import android.os.Build;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * Gets a newer version of this app from the office server and installs it.
 * Automatic: the open app downloads it (prepare), and ReadyCheck installs it a minute after the app is closed. Android 12 and newer can install without asking.
 * Many phones stop closed apps to save battery. Then the next time the app is open, it shows that the new version is ready to install.
 * Not automatic: the person is reminded once a day, and presses Update in the app.
 * Android itself refuses a file that is not signed with the key of this app.
 */
public class Update extends BroadcastReceiver {
    private static final String RESULT = "com.incowgnito.app.INSTALL_RESULT";
    private static final long DAY = 24 * 60 * 60_000L;

    interface Progress { void at(int percent); }

    private static SharedPreferences kept(Context c) { return c.getSharedPreferences("app", Context.MODE_PRIVATE); }

    static int version(Context c) {
        try { return c.getPackageManager().getPackageInfo(c.getPackageName(), 0).versionCode; }
        catch (PackageManager.NameNotFoundException e) { return 0; }
    }
    /** The person allowed this app to install its own updates. Older phones have one setting for all apps and ask during the install. */
    static boolean allowed(Context c) { return Build.VERSION.SDK_INT < 26 || c.getPackageManager().canRequestPackageInstalls(); }
    static boolean automatic(Context c) { return kept(c).getBoolean("auto_update", false) && allowed(c); }
    static void setAutomatic(Context c, boolean on) { kept(c).edit().putBoolean("auto_update", on).remove("update_tap").commit(); }

    /** For the screens. tap: the automatic update of this version still needs the person. */
    static String state(Context c) {
        try {
            return new JSONObject().put("auto", automatic(c)).put("quiet", Build.VERSION.SDK_INT >= 31).put("tap", kept(c).getInt("update_tap", 0)).put("ready", ready(c)).toString();
        } catch (JSONException e) { return "{}"; }
    }

    private static File file(Context c, int newest) { return new File(new File(c.getCacheDir(), "update"), newest + ".apk"); }
    /** The version that is downloaded and waits to be installed, or 0 */
    static int ready(Context c) {
        int version = kept(c).getInt("update_ready", 0);
        return version > version(c) && file(c, version).exists() ? version : 0;
    }

    /** From ReadyCheck, while the app is closed. newest: the version on the office server. */
    static void look(Context c, int newest) {
        if (newest <= version(c)) return;
        SharedPreferences kept = kept(c);
        if (automatic(c) && kept.getInt("update_tap", 0) != newest) {
            if (!ReadyCheck.reallyClosed()) return;
            try {
                File file = download(c, newest, null);
                if (!ReadyCheck.reallyClosed()) return; // opened during the download; the file is kept for next time
                install(c, file, true, newest);
            } catch (IOException e) { /* no connection, tried again next time */ }
            return;
        }
        if (kept.getInt("update_told", 0) == newest && System.currentTimeMillis() - kept.getLong("update_told_at", 0) < DAY) return;
        remind(c, newest);
    }

    private static void remind(Context c, int newest) {
        kept(c).edit().putInt("update_told", newest).putLong("update_told_at", System.currentTimeMillis()).apply();
        ReadyCheck.notice(c, "New version of InCOWgnito", "Tap here, then press Update now.", "update", ReadyCheck.UPDATE);
    }

    /** The checked file of this version. It is downloaded only once. A broken connection continues where it stopped. */
    static synchronized File download(Context c, int newest, Progress progress) throws IOException {
        File file = file(c, newest), folder = file.getParentFile(), part = new File(folder, newest + ".part");
        if (!isNewer(c, file)) {
            File[] old = folder.listFiles();
            if (old != null) for (File f : old) if (!f.equals(part)) f.delete();
            folder.mkdirs();
            for (int left = 4; ; ) {
                try { fetch(c, part, progress); break; }
                catch (IOException e) {
                    if (--left == 0) throw e;
                    try { Thread.sleep(2000); } catch (InterruptedException closed) { throw e; }
                }
            }
            if (!isNewer(c, part) || !part.renameTo(file)) { part.delete(); throw new IOException("Not a newer InCOWgnito"); }
        }
        kept(c).edit().putInt("update_ready", newest).commit();
        return file;
    }

    /** Gets the file, or the rest of it. The mark of the server (ETag) shows that it is still the same file. */
    private static void fetch(Context c, File part, Progress progress) throws IOException {
        String mark = kept(c).getString("update_mark", "");
        long have = mark.isEmpty() ? 0 : part.length();
        HttpURLConnection connection = (HttpURLConnection) new URL(kept(c).getString("server", "") + "download/InCOWgnito.apk").openConnection();
        try {
            connection.setConnectTimeout(8000);
            connection.setReadTimeout(30000);
            connection.setUseCaches(false);
            connection.setRequestProperty("Accept-Encoding", "identity");
            if (have > 0) {
                connection.setRequestProperty("Range", "bytes=" + have + "-");
                connection.setRequestProperty("If-Range", mark);
            }
            int code = connection.getResponseCode();
            if (code == 416) { part.delete(); throw new IOException("Start again"); }
            if (code != 200 && code != 206) throw new IOException("No file");
            if (code == 200) have = 0;
            String now = connection.getHeaderField("ETag");
            kept(c).edit().putString("update_mark", now == null ? "" : now).commit();
            long rest = connection.getContentLength(), size = rest > 0 ? have + rest : 0, done = have;
            int shown = -1;
            try (InputStream in = connection.getInputStream(); OutputStream out = new FileOutputStream(part, have > 0)) {
                byte[] bytes = new byte[65536];
                for (int n; (n = in.read(bytes)) > 0; ) {
                    out.write(bytes, 0, n);
                    done += n;
                    int percent = size > 0 ? (int) (done * 100 / size) : 0;
                    if (progress != null && percent != shown) progress.at(shown = percent);
                }
            }
            if (size > 0 && done != size) throw new IOException("Not complete");
        } finally { connection.disconnect(); }
    }

    private static boolean isNewer(Context c, File file) {
        PackageInfo info = file.exists() ? c.getPackageManager().getPackageArchiveInfo(file.getPath(), 0) : null;
        return info != null && c.getPackageName().equals(info.packageName) && info.versionCode > version(c);
    }

    /** quiet: install without asking, when Android allows it. The answer comes to onReceive. */
    static void install(Context c, File file, boolean quiet, int newest) throws IOException {
        PackageInstaller installer = c.getPackageManager().getPackageInstaller();
        for (PackageInstaller.SessionInfo s : installer.getMySessions()) try { installer.abandonSession(s.getSessionId()); } catch (RuntimeException e) { /* already ended */ }
        PackageInstaller.SessionParams wanted = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
        wanted.setAppPackageName(c.getPackageName());
        wanted.setSize(file.length());
        if (quiet && Build.VERSION.SDK_INT >= 31) wanted.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED);
        int id = installer.createSession(wanted);
        try (PackageInstaller.Session session = installer.openSession(id)) {
            try (InputStream in = new FileInputStream(file); OutputStream out = session.openWrite("app", 0, file.length())) {
                byte[] bytes = new byte[65536];
                for (int n; (n = in.read(bytes)) > 0; ) out.write(bytes, 0, n);
                session.fsync(out);
            }
            Intent answer = new Intent(RESULT, null, c, Update.class).putExtra("newest", newest).putExtra("quiet", quiet);
            // Android writes the result into this message, so it must be changeable.
            int flags = PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? PendingIntent.FLAG_MUTABLE : 0);
            session.commit(PendingIntent.getBroadcast(c, id, answer, flags).getIntentSender());
        } catch (IOException | RuntimeException e) {
            try { installer.abandonSession(id); } catch (RuntimeException ended) { /* already ended */ }
            throw e instanceof IOException ? (IOException) e : new IOException(e);
        }
    }

    @Override public void onReceive(Context c, Intent message) {
        if (Intent.ACTION_MY_PACKAGE_REPLACED.equals(message.getAction())) {
            File[] old = new File(c.getCacheDir(), "update").listFiles();
            if (old != null) for (File f : old) f.delete();
            kept(c).edit().remove("update_tap").remove("update_told").remove("update_told_at").remove("update_ready").remove("update_mark").apply();
            ReadyCheck.always(c);
            ReadyCheck.notice(c, "InCOWgnito was updated", "Tap to open the new version.", "open", ReadyCheck.UPDATE);
            return;
        }
        if (!RESULT.equals(message.getAction())) return;
        int status = message.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE), newest = message.getIntExtra("newest", 0);
        if (status == PackageInstaller.STATUS_SUCCESS) return;
        if (message.getBooleanExtra("quiet", false)) {
            // This phone wants the person to press Install. The automatic way is not tried again for this version.
            kept(c).edit().putInt("update_tap", newest).apply();
            remind(c, newest);
            return;
        }
        if (status == PackageInstaller.STATUS_PENDING_USER_ACTION) {
            Intent ask = message.getParcelableExtra(Intent.EXTRA_INTENT);
            if (ask != null) c.startActivity(ask.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK));
            return;
        }
        MainActivity.updateNews(status == PackageInstaller.STATUS_FAILURE_ABORTED ? "The update was cancelled" : status == PackageInstaller.STATUS_FAILURE_STORAGE
            ? "Not enough space on this phone. Free some space, then try again." : "The update could not be installed. Download the app again from the website.");
    }
}
