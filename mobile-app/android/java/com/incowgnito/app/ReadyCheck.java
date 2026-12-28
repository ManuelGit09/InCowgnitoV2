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
 * Asks the office server, while the app is closed, which cows the server PC has finished checking,
 * and notifies the Market Official. Android runs this every 15 minutes, its shortest interval.
 * When a cow is being checked as the app closes, it also asks about every 30 seconds for a few minutes.
 */
public class ReadyCheck extends JobService {
    private static final int ALWAYS = 1, SOON = 2, NOTICE = 1, TRIES = 8;
    private static final String CHANNEL = "ready";
    /** The open app shows its own notice. */
    static volatile boolean appOpen;

    private static SharedPreferences kept(Context c) { return c.getSharedPreferences("app", MODE_PRIVATE); }
    private static JobInfo.Builder job(Context c, int id) {
        return new JobInfo.Builder(id, new ComponentName(c, ReadyCheck.class)).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY);
    }

    /** The screens call this after each change. ids: the ready cows the official already sees. No token: stop. */
    static void watch(Context c, String token, String ids, boolean checking) {
        JobScheduler jobs = (JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE);
        kept(c).edit().putString("token", token).putString("told", ids).putBoolean("checking", checking).apply();
        if (token.isEmpty()) {
            jobs.cancelAll();
            ((NotificationManager) c.getSystemService(NOTIFICATION_SERVICE)).cancel(NOTICE);
            return;
        }
        for (JobInfo j : jobs.getAllPendingJobs()) if (j.getId() == ALWAYS) return;
        jobs.schedule(job(c, ALWAYS).setPeriodic(15 * 60_000L).setPersisted(true).build());
    }

    static void appOpened(Context c) {
        appOpen = true;
        ((JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE)).cancel(SOON);
        ((NotificationManager) c.getSystemService(NOTIFICATION_SERVICE)).cancel(NOTICE);
    }
    static void appClosed(Context c) {
        appOpen = false;
        if (!kept(c).getString("token", "").isEmpty() && kept(c).getBoolean("checking", false)) soon(c, TRIES);
    }
    private static void soon(Context c, int left) {
        PersistableBundle more = new PersistableBundle();
        more.putInt("left", left);
        ((JobScheduler) c.getSystemService(JOB_SCHEDULER_SERVICE)).schedule(job(c, SOON).setMinimumLatency(30_000).setOverrideDeadline(60_000).setExtras(more).build());
    }

    @Override public boolean onStartJob(JobParameters job) {
        new Thread(() -> {
            boolean again = false;
            try { again = look(); } catch (Exception e) { /* asked again next time */ }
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
        if (appOpen || token.isEmpty() || server.isEmpty()) return false;
        String text = Server.ask(server + "api/", token, "{\"action\":\"ready\"}", 20);
        if (text == null) return true;
        JSONObject answer = new JSONObject(text);
        if (answer.optBoolean("login")) { watch(this, "", "", false); return false; } // logged out on the server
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
        if (news.size() == 1) notice(news.get(0).getString("id") + " is ready to approve", news.get(0).getString("text"), "review/" + news.get(0).getString("id"));
        if (news.size() > 1) notice(news.size() + " cows are ready to approve", "The server PC has checked them.", "review");
        return answer.optInt("checking") > 0;
    }

    private void notice(String title, String text, String page) {
        NotificationManager notices = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        Notification.Builder n;
        if (Build.VERSION.SDK_INT >= 26) {
            notices.createNotificationChannel(new NotificationChannel(CHANNEL, "Cows ready to approve", NotificationManager.IMPORTANCE_HIGH));
            n = new Notification.Builder(this, CHANNEL);
        } else n = new Notification.Builder(this).setPriority(Notification.PRIORITY_HIGH).setDefaults(Notification.DEFAULT_ALL);
        Intent open = new Intent(Intent.ACTION_VIEW, Uri.parse("incowgnito://" + page), this, MainActivity.class);
        notices.notify(NOTICE, n.setSmallIcon(R.drawable.ic_ready).setColor(0xFF651C32).setContentTitle(title).setContentText(text).setStyle(new Notification.BigTextStyle().bigText(text))
            .setAutoCancel(true).setContentIntent(PendingIntent.getActivity(this, 0, open, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE)).build());
    }
}
