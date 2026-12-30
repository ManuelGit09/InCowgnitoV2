package com.incowgnito.app;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.Uri;
import android.os.Build;
import android.os.PersistableBundle;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashSet;
import java.util.List;
import java.util.Set;
import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Asks the office server, while the app is closed, for news in the account (such as a decision about a cow),
 * and which cows the server PC has finished checking for a Market Official. Android runs this every 15 minutes, its shortest interval.
 * When a cow is being checked as the app closes, it also asks about every 30 seconds for a few minutes.
 */
public class ReadyCheck extends JobService {
    private static final int ALWAYS = 1, SOON = 2, INSTALL = 3, NOTICE = 1, NEWS = 2, CHAT = 4, TRIES = 8;
    static final int UPDATE = 3;
    private static final String CHANNEL = "ready";
    /** The open app shows its own notice. */
    static volatile boolean appOpen;
    private static volatile long closedAt;
    /** The camera, a file window or the printer is open on top: the person comes back to the app. */
    static volatile boolean comesBack;
    /** Closed for a minute, so the app can be replaced without disturbing the person */
    static boolean reallyClosed() { return !appOpen && !comesBack && android.os.SystemClock.elapsedRealtime() - closedAt >= 60_000L; }

    private static SharedPreferences kept(Context c) { return c.getSharedPreferences("app", MODE_PRIVATE); }
    private static JobInfo.Builder job(Context c, int id) {
        return new JobInfo.Builder(id, new ComponentName(c, ReadyCheck.class)).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY);
    }

    /** The screens call this after each change. ids: the ready cows the official already sees. lastNotice, lastChat: the newest news and chat message the app has. No token: nobody is logged in, then it only looks for a new version of the app. */
    static void watch(Context c, String token, String ids, boolean checking, int lastNotice, int lastChat) {
        JobScheduler jobs = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        kept(c).edit().putString("token", token).putString("told", ids).putBoolean("checking", checking).putInt("news", lastNotice).putInt("chat", lastChat).apply();
        if (token.isEmpty()) {
            jobs.cancel(SOON);
            ((NotificationManager) c.getSystemService(NOTIFICATION_SERVICE)).cancelAll();
        }
        always(c);
    }
    static void always(Context c) {
        JobScheduler jobs = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        for (JobInfo j : jobs.getAllPendingJobs()) if (j.getId() == ALWAYS) return;
        jobs.schedule(job(c, ALWAYS).setPeriodic(15 * 60_000L).setPersisted(true).build());
    }

    static void appOpened(Context c) {
        appOpen = true;
        comesBack = false;
        JobScheduler jobs = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        jobs.cancel(SOON);
        jobs.cancel(INSTALL);
        always(c);
        ((NotificationManager) c.getSystemService(NOTIFICATION_SERVICE)).cancelAll();
    }
    static void appClosed(Context c) {
        appOpen = false;
        closedAt = android.os.SystemClock.elapsedRealtime();
        if (!kept(c).getString("token", "").isEmpty() && kept(c).getBoolean("checking", false)) soon(c, TRIES);
        if (!comesBack && Update.automatic(c) && Update.ready(c) > 0)
            ((JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE)).schedule(new JobInfo.Builder(INSTALL, new ComponentName(c, ReadyCheck.class)).setMinimumLatency(65_000).setOverrideDeadline(180_000).build());
    }
    private static void soon(Context c, int left) {
        PersistableBundle more = new PersistableBundle();
        more.putInt("left", left);
        ((JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE)).schedule(job(c, SOON).setMinimumLatency(30_000).setOverrideDeadline(60_000).setExtras(more).build());
    }

    @Override public boolean onStartJob(JobParameters job) {
        new Thread(() -> {
            boolean again = false;
            try { if (job.getJobId() == INSTALL) Update.look(this, Update.ready(this)); else again = look(); } catch (Exception e) { /* asked again next time */ }
            int left = job.getExtras().getInt("left", 0);
            jobFinished(job, false);
            if (again && left > 1 && !appOpen) soon(this, left - 1);
        }).start();
        return true;
    }
    @Override public boolean onStopJob(JobParameters job) { return false; }

    /** true: a cow is still being checked, or the server gave no answer */
    private boolean look() throws Exception {
        SharedPreferences kept = kept(this);
        String token = kept.getString("token", ""), server = kept.getString("server", "");
        if (appOpen || server.isEmpty()) return false;
        if (token.isEmpty()) {
            String text = Server.ask(server + "api/", "", "{\"action\":\"version\"}", 20);
            if (text != null) Update.look(this, new JSONObject(text).optInt("apk"));
            return false;
        }
        String text = Server.ask(server + "api/", token, "{\"action\":\"ready\"}", 20);
        if (text == null) return true;
        JSONObject answer = new JSONObject(text);
        if (answer.optBoolean("login")) { watch(this, "", "", false, 0, 0); return false; } // logged out on the server
        // The person may have opened the app or logged out while the server was answering.
        if (!answer.optBoolean("ok") || appOpen || !token.equals(kept.getString("token", ""))) return false;
        Set<String> told = new HashSet<>(Arrays.asList(kept.getString("told", "").split(",")));
        JSONArray cows = answer.getJSONArray("ready");
        List<String> all = new ArrayList<>();
        List<JSONObject> news = new ArrayList<>();
        for (int i = 0; i < cows.length(); i++) {
            JSONObject cow = cows.getJSONObject(i);
            all.add(cow.getString("id"));
            if (!told.contains(cow.getString("id"))) news.add(cow);
        }
        kept.edit().putString("told", android.text.TextUtils.join(",", all)).apply();
        look(kept, answer.optJSONArray("notices"));
        JSONObject chat = answer.optJSONObject("chat");
        if (chat != null && chat.getInt("id") > kept.getInt("chat", 0)) {
            kept.edit().putInt("chat", chat.getInt("id")).apply();
            notice(chat.getString("name"), chat.getString("text"), "chats/" + chat.getString("chat"), CHAT);
        }
        if (news.size() == 1) notice(news.get(0).getString("id") + " is ready to approve", news.get(0).getString("text"), "review/" + news.get(0).getString("id"), NOTICE);
        if (news.size() > 1) notice(news.size() + " cows are ready to approve", "The server PC has checked them.", "review", NOTICE);
        Update.look(this, answer.optInt("apk")); // last, because the update can close this program
        return answer.optInt("checking") > 0;
    }

    /** News of the account that the app has not shown yet. The newest comes first. */
    private void look(SharedPreferences kept, JSONArray list) throws Exception {
        int last = kept.getInt("news", 0), count = 0;
        if (list == null || list.length() == 0) return; // also an older server
        while (count < list.length() && list.getJSONObject(count).getInt("id") > last) count++;
        if (count == 0) return;
        JSONObject n = list.getJSONObject(0);
        kept.edit().putInt("news", n.getInt("id")).apply();
        if (count == 1) notice(n.getString("title"), n.getString("text"), "notices", NEWS);
        else notice(count + " new notifications", n.getString("title"), "notices", NEWS);
    }

    private void notice(String title, String text, String page, int id) { notice(this, title, text, page, id); }
    static void notice(Context c, String title, String text, String page, int id) {
        NotificationManager notices = (NotificationManager) c.getSystemService(NOTIFICATION_SERVICE);
        Notification.Builder n;
        if (Build.VERSION.SDK_INT >= 26) {
            notices.createNotificationChannel(new NotificationChannel(CHANNEL, "Decisions, messages and cows to approve", NotificationManager.IMPORTANCE_HIGH));
            n = new Notification.Builder(c, CHANNEL);
        } else n = new Notification.Builder(c).setPriority(Notification.PRIORITY_HIGH).setDefaults(Notification.DEFAULT_ALL);
        Intent open = new Intent(Intent.ACTION_VIEW, Uri.parse("incowgnito://" + page), c, MainActivity.class);
        notices.notify(id, n.setSmallIcon(R.drawable.ic_ready).setColor(0xFF651C32).setContentTitle(title).setContentText(text).setStyle(new Notification.BigTextStyle().bigText(text))
            .setAutoCancel(true).setContentIntent(PendingIntent.getActivity(c, id, open, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE)).build());
    }
}
