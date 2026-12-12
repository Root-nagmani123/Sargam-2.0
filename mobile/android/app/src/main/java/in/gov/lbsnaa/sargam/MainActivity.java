package in.gov.lbsnaa.sargam;

import android.content.res.Configuration;
import android.os.Bundle;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import androidx.webkit.WebSettingsCompat;
import androidx.webkit.WebViewFeature;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(SargamPlugin.class);
        super.onCreate(savedInstanceState);

        // Dark mode follows the phone. The app theme is DayNight, and the server's pages have
        // no dark theme of their own, so the WebView darkens them (WebView 105+).
        if (WebViewFeature.isFeatureSupported(WebViewFeature.ALGORITHMIC_DARKENING)) {
            WebSettingsCompat.setAlgorithmicDarkeningAllowed(bridge.getWebView().getSettings(), true);
        }
        applyTheme(getResources().getConfiguration());
    }

    /** The phone's dark mode switched with the app open (uiMode is in configChanges: no restart). */
    @Override
    public void onConfigurationChanged(Configuration newConfig) {
        super.onConfigurationChanged(newConfig);
        applyTheme(newConfig);
    }

    /** What the WebView does not redraw itself: the background between pages and the bar icons. */
    private void applyTheme(Configuration config) {
        boolean night = (config.uiMode & Configuration.UI_MODE_NIGHT_MASK) == Configuration.UI_MODE_NIGHT_YES;
        bridge.getWebView().setBackgroundColor(getColor(R.color.sargam_bars));
        WindowInsetsControllerCompat bars = WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        bars.setAppearanceLightStatusBars(!night);
        bars.setAppearanceLightNavigationBars(!night);
    }
}
