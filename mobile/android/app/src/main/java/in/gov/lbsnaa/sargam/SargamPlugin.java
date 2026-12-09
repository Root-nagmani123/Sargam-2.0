package in.gov.lbsnaa.sargam;

import android.content.ActivityNotFoundException;
import android.content.ContentResolver;
import android.content.ContentValues;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.provider.MediaStore;
import android.provider.Settings;
import androidx.core.app.NotificationManagerCompat;
import android.webkit.CookieManager;
import android.webkit.URLUtil;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLDecoder;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * The app's own native calls, read by public/js/app-native.js as Capacitor.Plugins.Sargam.
 *
 * download: saves a Sargam file into the phone's Downloads, requested with the WebView's
 * session cookie and User-Agent (the session is bound to it, BindSessionToUserAgent).
 */
@CapacitorPlugin(name = "Sargam")
public class SargamPlugin extends Plugin {

    private static final Pattern FILENAME_STAR = Pattern.compile("filename\\*\\s*=\\s*[^']*'[^']*'([^;]+)", Pattern.CASE_INSENSITIVE);
    private static final Pattern FILENAME = Pattern.compile("filename\\s*=\\s*\"?([^\";]+)\"?", Pattern.CASE_INSENSITIVE);

    private final ExecutorService io = Executors.newSingleThreadExecutor();

    /** True when this build carries a Firebase config (google-services.json), so push can register. */
    @PluginMethod
    public void pushAvailable(PluginCall call) {
        int id = getContext().getResources().getIdentifier("google_app_id", "string", getContext().getPackageName());
        JSObject result = new JSObject();
        result.put("available", id != 0);
        call.resolve(result);
    }

    /** Whether Android will show this app's notifications (permission and the app's switch in Settings). */
    @PluginMethod
    public void notificationsEnabled(PluginCall call) {
        JSObject result = new JSObject();
        result.put("enabled", NotificationManagerCompat.from(getContext()).areNotificationsEnabled());
        call.resolve(result);
    }

    /** The app's notification settings, where a user who refused the prompt can turn them on. */
    @PluginMethod
    public void openNotificationSettings(PluginCall call) {
        Intent intent = Build.VERSION.SDK_INT >= Build.VERSION_CODES.O
            ? new Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, getContext().getPackageName())
            : new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getContext().getPackageName()));
        try {
            getActivity().startActivity(intent);
            call.resolve();
        } catch (ActivityNotFoundException e) {
            call.reject("Settings are not available.");
        }
    }

    @PluginMethod
    public void download(PluginCall call) {
        String url = call.getString("url");
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.Q) {
            call.unavailable("Saving to Downloads needs Android 10 or later.");
            return;
        }
        if (url == null || !isServerUrl(url)) {
            call.reject("Not a Sargam address.");
            return;
        }
        // WebView methods run on the main thread; the transfer does not.
        getActivity().runOnUiThread(() -> {
            String userAgent = getBridge().getWebView().getSettings().getUserAgentString();
            io.execute(() -> save(call, url, userAgent));
        });
    }

    /** Open a file download() saved, in the phone's app for its type. */
    @PluginMethod
    public void open(PluginCall call) {
        String uri = call.getString("uri", "");
        if (!uri.startsWith("content://media/")) {
            call.reject("Not a saved download.");
            return;
        }
        Intent intent = new Intent(Intent.ACTION_VIEW)
            .setDataAndType(Uri.parse(uri), call.getString("mimeType", "*/*"))
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
        try {
            getActivity().startActivity(intent);
            call.resolve();
        } catch (ActivityNotFoundException e) {
            call.reject("No app opens this file.");
        }
    }

    private void save(PluginCall call, String url, String userAgent) {
        ContentResolver resolver = getContext().getContentResolver();
        HttpURLConnection conn = null;
        Uri item = null;
        try {
            CookieManager cookies = CookieManager.getInstance();
            conn = (HttpURLConnection) new URL(url).openConnection();
            conn.setConnectTimeout(15000);
            conn.setReadTimeout(60000);
            // A redirect here means signed out or refused: never save a login page as the file.
            conn.setInstanceFollowRedirects(false);
            conn.setRequestProperty("User-Agent", userAgent);
            String cookie = cookies.getCookie(url);
            if (cookie != null) conn.setRequestProperty("Cookie", cookie);

            int status = conn.getResponseCode();
            // The server may renew the session or remember cookie: keep the WebView's in step.
            List<String> setCookies = conn.getHeaderFields().get("Set-Cookie");
            if (setCookies != null) {
                for (String c : setCookies) cookies.setCookie(url, c);
                cookies.flush();
            }
            if (status != HttpURLConnection.HTTP_OK) {
                call.reject("The server answered " + status + ".", "HTTP_" + status);
                return;
            }

            String contentType = conn.getContentType();
            String mimeType = contentType == null ? null : contentType.split(";")[0].trim();
            String name = fileName(url, conn.getHeaderField("Content-Disposition"), mimeType);

            ContentValues values = new ContentValues();
            values.put(MediaStore.Downloads.DISPLAY_NAME, name);
            if (mimeType != null) values.put(MediaStore.Downloads.MIME_TYPE, mimeType);
            values.put(MediaStore.Downloads.IS_PENDING, 1);
            item = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values);
            if (item == null) throw new IOException("Downloads is not available.");

            try (InputStream in = conn.getInputStream(); OutputStream out = resolver.openOutputStream(item)) {
                if (out == null) throw new IOException("Downloads is not writable.");
                byte[] buffer = new byte[64 * 1024];
                for (int n; (n = in.read(buffer)) != -1; ) out.write(buffer, 0, n);
            }
            values.clear();
            values.put(MediaStore.Downloads.IS_PENDING, 0);
            resolver.update(item, values, null, null);

            JSObject result = new JSObject();
            result.put("uri", item.toString());
            result.put("name", name);
            result.put("mimeType", mimeType);
            call.resolve(result);
        } catch (Exception e) {
            if (item != null) resolver.delete(item, null, null);
            call.reject("The file could not be saved.", e);
        } finally {
            if (conn != null) conn.disconnect();
        }
    }

    /** The server's name for the file (Content-Disposition, either form), else one from the URL and type. */
    static String fileName(String url, String disposition, String mimeType) {
        String name = null;
        if (disposition != null) {
            Matcher star = FILENAME_STAR.matcher(disposition);
            Matcher plain = FILENAME.matcher(disposition);
            try {
                if (star.find()) name = URLDecoder.decode(star.group(1).trim(), "UTF-8");
            } catch (Exception ignored) {
                // a malformed filename* falls back to filename=
            }
            if (name == null && plain.find()) name = plain.group(1).trim();
        }
        if (name == null || name.isEmpty()) name = URLUtil.guessFileName(url, null, mimeType);
        return name.replaceAll("[\\\\/:*?\"<>|\\p{Cntrl}]", "_");
    }

    private boolean isServerUrl(String url) {
        Uri target = Uri.parse(url);
        Uri server = Uri.parse(getBridge().getServerUrl());
        return target.getScheme() != null
            && target.getScheme().equals(server.getScheme())
            && target.getHost() != null
            && target.getHost().equalsIgnoreCase(server.getHost())
            && target.getPort() == server.getPort();
    }
}
