package com.incowgnito.app;

import android.Manifest;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.provider.Settings;
import android.webkit.JavascriptInterface;
import android.webkit.PermissionRequest;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;
import java.io.ByteArrayInputStream;
import java.io.File;
import java.io.IOException;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * Shows the InCOWgnito screens (the same ones as on the website) from inside the app, so they open without internet.
 * The screens ask this program for the server, the camera, printing and saving. See src/phone.js.
 */
public class MainActivity extends Activity {
    /** Reserved by Android for pages inside an app. No real website can use this address. */
    private static final String HOME = "https://appassets.androidplatform.net";
    private static final int CHOOSE = 1, SAVE = 2, ASK_LIVE = 3, ASK_PHOTO = 4, ASK_NOTICES = 5, ASK_INSTALL = 6;

    private static MainActivity shown;
    private WebView web;
    private SharedPreferences kept;
    private final ExecutorService work = Executors.newFixedThreadPool(4);
    private ValueCallback<Uri[]> chosen;
    private PermissionRequest live;
    private String toSave = "";

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        shown = this;
        kept = getSharedPreferences("app", MODE_PRIVATE);
        web = new WebView(this);
        web.setBackgroundColor(Color.rgb(250, 247, 247));
        setContentView(web);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        web.addJavascriptInterface(new Phone(), "InCOWgnitoPhone");
        web.setWebViewClient(new Pages());
        web.setWebChromeClient(new Chrome());
        web.loadUrl(HOME + "/app/index.html" + hashFor(getIntent()));
    }

    @Override protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String hash = hashFor(intent);
        if (!hash.isEmpty()) web.evaluateJavascript("location.hash=" + JSONObject.quote(hash), null);
    }

    /** incowgnito://verify/COW-2026-0000 and incowgnito://connect?server=..., incowgnito://review/COW-2026-0000. The person still presses Connect. */
    private String hashFor(Intent intent) {
        Uri link = intent == null ? null : intent.getData();
        if (link == null || !"incowgnito".equals(link.getScheme()) || link.isOpaque()) return "";
        if ("connect".equals(link.getHost())) {
            String server = link.getQueryParameter("server");
            return server == null ? "" : "#/connect?server=" + Uri.encode(server);
        }
        String cow = link.getLastPathSegment();
        // From a notification of ReadyCheck
        if ("notices".equals(link.getHost())) return "#/notices";
        if ("chats".equals(link.getHost())) return cow != null && cow.matches("u\\d+") ? "#/chats/" + cow : "#/chats";
        if ("update".equals(link.getHost())) return "#/update";
        if ("review".equals(link.getHost())) return cow != null && cow.matches("COW-\\d{4}-\\d{3,}") ? "#/reviews/" + cow : "#/reviews";
        return "verify".equals(link.getHost()) && cow != null && cow.matches("COW-\\d{4}-\\d{3,}") ? "#/verify/result/" + cow : "";
    }

    @Override protected void onStart() { super.onStart(); ReadyCheck.appOpened(this); }
    @Override protected void onResume() { super.onResume(); ReadyCheck.comesBack = false; } // back from the camera or the printer
    @Override protected void onStop() { super.onStop(); ReadyCheck.appClosed(this); }

    @Override public void onBackPressed() {
        if (web.canGoBack()) web.goBack(); else moveTaskToBack(true);
    }

    @Override protected void onDestroy() {
        if (shown == this) shown = null;
        work.shutdownNow();
        web.destroy();
        super.onDestroy();
    }

    @Override public void startActivityForResult(Intent intent, int code, Bundle options) {
        ReadyCheck.comesBack = true; // the camera, choosing a file or a setting: not closed
        super.startActivityForResult(intent, code, options);
    }

    private String server() { return kept.getString("server", ""); }

    private void tell(String text) { runOnUiThread(() -> Toast.makeText(this, text, Toast.LENGTH_LONG).show()); }

    /** Tells the update screen how far the download is, what went wrong, or that the setting changed */
    private void updateEvent(JSONObject detail) {
        runOnUiThread(() -> { if (!isDestroyed()) web.evaluateJavascript("dispatchEvent(new CustomEvent('app-update',{detail:" + detail + "}))", null); });
    }
    private void updateEvent(String key, Object value) {
        try { updateEvent(new JSONObject().put(key, value)); } catch (JSONException e) { /* not possible with these values */ }
    }
    static void updateNews(String problem) { MainActivity open = shown; if (open != null) open.updateEvent("problem", problem); }

    private void openOutside(String address) {
        if (!address.matches("(?i)(https?|tel|mailto|sms):.*")) return;
        try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(address))); }
        catch (ActivityNotFoundException e) { tell("No app on this phone can open this"); }
    }

    /** What the screens may ask. Only the screens inside the app are ever shown in this window. */
    private class Phone {
        @JavascriptInterface public String server() { return MainActivity.this.server(); }
        @JavascriptInterface public int version() { return Update.version(MainActivity.this); }
        @JavascriptInterface public String updateState() { return Update.state(MainActivity.this); }
        /** The first time, Android shows its own setting where the person allows this app to install updates. */
        @JavascriptInterface public void setAutoUpdate(boolean on) {
            Update.setAutomatic(MainActivity.this, on);
            if (!on || Update.allowed(MainActivity.this)) { updateEvent(new JSONObject()); return; }
            runOnUiThread(() -> {
                try { startActivityForResult(new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:" + getPackageName())), ASK_INSTALL); }
                catch (ActivityNotFoundException e) { Update.setAutomatic(MainActivity.this, false); updateEvent("problem", "This phone does not allow automatic updates"); }
            });
        }
        /** Automatic update: downloads while the app is open. It is installed after the app is closed, or when the person presses Install. */
        @JavascriptInterface public void prepare(int newest) {
            if (!Update.automatic(MainActivity.this)) return;
            work.execute(() -> {
                try { Update.download(MainActivity.this, newest, null); updateEvent(new JSONObject()); } catch (IOException e) { /* continued the next time the app opens */ }
            });
        }
        @JavascriptInterface public void update(int newest) {
            work.execute(() -> {
                try {
                    File file = Update.download(MainActivity.this, newest, percent -> updateEvent("percent", percent));
                    updateEvent("percent", 100);
                    Update.install(MainActivity.this, file, false, newest);
                } catch (IOException e) { updateEvent("problem", "The new version could not be downloaded. Check the connection, then try again."); }
            });
        }
        @JavascriptInterface public void setServer(String address) {
            if (address.matches("https?://[^\\s\"'<>]+/")) kept.edit().putString("server", address).commit();
        }
        @JavascriptInterface public void ask(int id, String url, String token, String body, int seconds) {
            work.execute(() -> {
                String text = Server.ask(url, token, body, seconds);
                String answer = "phoneAnswer(" + id + "," + (text == null ? "null" : JSONObject.quote(text)) + ")";
                runOnUiThread(() -> { if (!isDestroyed()) web.evaluateJavascript(answer, null); });
            });
        }
        @JavascriptInterface public void print(String title) {
            ReadyCheck.comesBack = true;
            runOnUiThread(() -> ((PrintManager) getSystemService(PRINT_SERVICE)).print(title, web.createPrintDocumentAdapter(title),
                new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).setMinMargins(PrintAttributes.Margins.NO_MARGINS).build()));
        }
        @JavascriptInterface public void save(String name, String text) {
            runOnUiThread(() -> {
                toSave = text;
                Intent place = new Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("text/csv").putExtra(Intent.EXTRA_TITLE, name);
                try { startActivityForResult(place, SAVE); } catch (ActivityNotFoundException e) { tell("This phone cannot save files"); }
            });
        }
        /** Notify while the app is closed: news in the account, chat messages, and for Market Officials the cows that are ready. See ReadyCheck. */
        @JavascriptInterface public void watch(String token, String ids, boolean checking, int lastNotice, int lastChat) {
            runOnUiThread(() -> {
                ReadyCheck.watch(MainActivity.this, token, ids, checking, lastNotice, lastChat);
                if (token.isEmpty() || Build.VERSION.SDK_INT < 33 || kept.getBoolean("asked_notices", false)) return;
                kept.edit().putBoolean("asked_notices", true).apply();
                requestPermissions(new String[] { Manifest.permission.POST_NOTIFICATIONS }, ASK_NOTICES);
            });
        }
        @JavascriptInterface public void open(String address) { runOnUiThread(() -> openOutside(address)); }
    }

    private class Pages extends WebViewClient {
        @Override public WebResourceResponse shouldInterceptRequest(WebView view, WebResourceRequest request) {
            String url = request.getUrl().toString();
            if (!url.startsWith(HOME + "/")) return null;
            String path = request.getUrl().getPath();
            if (path.startsWith("/app/") && !path.contains("..")) {
                String file = path.substring(1);
                try { return new WebResourceResponse(typeOf(file), "utf-8", getAssets().open(file)); } catch (IOException e) { return missing(); }
            }
            // Photos of the office server
            if (path.startsWith("/site/uploads/") && !path.contains("..")) {
                try {
                    HttpURLConnection c = (HttpURLConnection) new URL(server() + url.substring((HOME + "/site/").length())).openConnection();
                    c.setConnectTimeout(8000);
                    c.setReadTimeout(30000);
                    if (c.getResponseCode() == 200) return new WebResourceResponse(typeOf(path), null, c.getInputStream());
                } catch (Exception e) { return missing(); }
            }
            return missing();
        }
        @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            String url = request.getUrl().toString();
            if (url.startsWith(HOME + "/app/")) return false;
            openOutside(url.startsWith(HOME + "/site/") ? server() + url.substring((HOME + "/site/").length()) : url);
            return true;
        }
    }
    private static WebResourceResponse missing() {
        return new WebResourceResponse("text/plain", "utf-8", 404, "Not found", null, new ByteArrayInputStream(new byte[0]));
    }
    private static String typeOf(String file) {
        String[][] types = { { ".html", "text/html" }, { ".js", "text/javascript" }, { ".wasm", "application/wasm" }, { ".css", "text/css" }, { ".svg", "image/svg+xml" }, { ".png", "image/png" }, { ".jpg", "image/jpeg" },
            { ".webp", "image/webp" }, { ".woff2", "font/woff2" }, { ".json", "application/json" }, { ".pdf", "application/pdf" } };
        for (String[] t : types) if (file.toLowerCase().endsWith(t[0])) return t[1];
        return "application/octet-stream";
    }

    // ---- Camera and files ----

    private boolean mayUseCamera() { return checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED; }

    private class Chrome extends WebChromeClient {
        @Override public void onPermissionRequest(PermissionRequest request) {
            runOnUiThread(() -> {
                if (!request.getOrigin().toString().startsWith(HOME) || !Arrays.equals(request.getResources(), new String[] { PermissionRequest.RESOURCE_VIDEO_CAPTURE })) { request.deny(); return; }
                if (mayUseCamera()) { request.grant(request.getResources()); return; }
                if (live != null) live.deny();
                live = request;
                requestPermissions(new String[] { Manifest.permission.CAMERA }, ASK_LIVE);
            });
        }
        @Override public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> answer, FileChooserParams wanted) {
            if (chosen != null) chosen.onReceiveValue(null);
            chosen = answer;
            if (wanted.isCaptureEnabled()) {
                if (mayUseCamera()) takePhoto(); else requestPermissions(new String[] { Manifest.permission.CAMERA }, ASK_PHOTO);
                return true;
            }
            Intent pick = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*").putExtra(Intent.EXTRA_MIME_TYPES, typesOf(wanted.getAcceptTypes()));
            try { startActivityForResult(pick, CHOOSE); } catch (ActivityNotFoundException e) { answerFile(null); tell("This phone cannot choose files"); }
            return true;
        }
    }
    private static String[] typesOf(String[] accept) {
        String[] types = Arrays.stream(accept).flatMap(a -> Arrays.stream(a.split(","))).map(String::trim)
            .map(a -> a.equalsIgnoreCase(".pdf") ? "application/pdf" : a).filter(a -> a.contains("/")).toArray(String[]::new);
        return types.length > 0 ? types : new String[] { "*/*" };
    }

    private void takePhoto() {
        try {
            PhotoFile.file(this).createNewFile();
            Intent camera = new Intent(MediaStore.ACTION_IMAGE_CAPTURE).putExtra(MediaStore.EXTRA_OUTPUT, PhotoFile.PLACE)
                .addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
            camera.setClipData(android.content.ClipData.newRawUri("", PhotoFile.PLACE));
            startActivityForResult(camera, CHOOSE);
        } catch (IOException | ActivityNotFoundException | SecurityException e) { answerFile(null); tell("The camera could not be opened"); }
    }

    private void answerFile(Uri file) {
        if (chosen != null) chosen.onReceiveValue(file == null ? null : new Uri[] { file });
        chosen = null;
    }

    @Override public void onRequestPermissionsResult(int code, String[] names, int[] results) {
        if (code == ASK_LIVE && live != null) {
            if (mayUseCamera()) live.grant(live.getResources()); else live.deny();
            live = null;
        }
        if (code == ASK_PHOTO) {
            if (mayUseCamera()) takePhoto(); else { answerFile(null); tell("Allow the camera in the phone's settings, or upload a photo"); }
        }
    }

    @Override protected void onActivityResult(int code, int result, Intent data) {
        super.onActivityResult(code, result, data);
        if (code == ASK_INSTALL) {
            if (!Update.allowed(this)) Update.setAutomatic(this, false);
            updateEvent(new JSONObject());
        }
        if (code == CHOOSE) answerFile(result != RESULT_OK ? null : data != null && data.getData() != null ? data.getData() : PhotoFile.PLACE);
        if (code == SAVE && result == RESULT_OK && data != null && data.getData() != null) {
            try (OutputStream out = getContentResolver().openOutputStream(data.getData())) {
                out.write(toSave.getBytes(StandardCharsets.UTF_8));
                tell("File saved");
            } catch (IOException e) { tell("The file could not be saved"); }
        }
    }
}
