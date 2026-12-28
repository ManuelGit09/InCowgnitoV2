package com.incowgnito.app;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/** Sends one question to the office server. */
final class Server {
    private Server() { }

    /** The answer, also when the server refuses. null when it cannot be reached. */
    static String ask(String url, String token, String body, int seconds) {
        try {
            HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
            c.setConnectTimeout(8000);
            c.setReadTimeout(seconds * 1000);
            c.setInstanceFollowRedirects(false);
            c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json");
            if (!token.isEmpty()) c.setRequestProperty("X-App-Token", token);
            byte[] bytes = body.getBytes(StandardCharsets.UTF_8);
            c.setFixedLengthStreamingMode(bytes.length);
            try (OutputStream out = c.getOutputStream()) { out.write(bytes); }
            InputStream in = c.getResponseCode() < 400 ? c.getInputStream() : c.getErrorStream();
            String text = in == null ? null : new String(all(in), StandardCharsets.UTF_8);
            c.disconnect();
            return text;
        } catch (Exception e) { return null; }
    }

    private static byte[] all(InputStream in) throws IOException {
        ByteArrayOutputStream out = new ByteArrayOutputStream();
        byte[] part = new byte[16384];
        for (int n; (n = in.read(part)) > 0; ) out.write(part, 0, n);
        in.close();
        return out.toByteArray();
    }
}
