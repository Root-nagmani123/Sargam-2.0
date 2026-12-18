/* Vendored from https://cdn.ux4g.gov.in/accessibility-v3.0/accessibility-widget.js
 * (Last-Modified: Wed, 09 Dec 2026 10:53:58 GMT; original sha384-96J3ySLqOOcWTaDhE9356cHl/7p+AnPOEpirlTv+xP/nwaEubwg4pRj7L9zk1kbS).
 * Local changes (re-apply when updating this file): ANALYTICS_CONFIG.enabled = false, and
 * the script element is captured at load (currentScript is null inside the ready callback),
 * so the CSS loads from this folder instead of the CDN.
 * Keyboard/speech fixes (also re-apply), each marked "Sargam:": the closed panel is inert
 * (its tabindex=1 buttons were invisible tab stops) and inert is the one open/closed state, so
 * the two Ctrl+F2 handlers no longer undo each other (one removed); the trigger moves focus into
 * the panel; the second skip-link Tab lands on the trigger; Text-to-Speech also reads keyboard
 * focus and keyboard selections, and prefers installed (local) voices. CSS: trigger label on focus.
 * resetSettings() no longer re-parses page text (innerHTML) on load, which stripped page handlers.
 * Panel Tab order: the template's tabindex 1-16 are set to 0 (screen order), Tab/Shift+Tab wrap
 * inside the open panel (aria-modal), and the skip-link Tab handler leaves an open panel alone.
 * The two decorative <img alt="icon"> are alt="" (the skip link was named "icon Open the ...").
 * The skip-link prompt only takes the first Tab before anything has been clicked or typed; it used
 * to take the first Tab of every page load, even right after a click into a field.
 * The route-change check starts once, on the first scroll; upstream started another never-cleared
 * 1 s interval on every scroll event. */
// Runs `fn` on DOM ready, or immediately if the DOM already parsed (needed for async/defer scripts).
const ux4gScriptElement = document.currentScript;
function ux4gOnReady(fn) {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", fn);
  } else {
    setTimeout(fn, 0);
  }
}

ux4gOnReady(function () {
  if (window.__ux4g_accessibility_loaded) return;
  window.__ux4g_accessibility_loaded = true;

  const SETTINGS_KEY = "accessibilitySettings";
  const prefix = "ux4g-accessibility-";

  const scriptElement = ux4gScriptElement;
  const scriptSrc = scriptElement ? scriptElement.src : "https://cdn.ux4g.gov.in/accessibility-v3.0/accessibility-widget.js";
  const baseUrl = scriptSrc.substring(0, scriptSrc.lastIndexOf("/") + 1);
  const cssUrl = baseUrl + "accessibility-widget.css";

  const ANALYTICS_CONFIG = {
    endpoint: 'https://www.ux4g.gov.in/docsapi/track',
    widgetVersion: '3.0',
    enabled: false, // off: the payload carries window.location.href, which can hold a login token
    debug: false
  };
  const LOG = (...args) => { if (ANALYTICS_CONFIG.debug) console.log(...args); };
  const WARN = (...args) => { if (ANALYTICS_CONFIG.debug) console.warn(...args); };
  LOG('Analytics config:', ANALYTICS_CONFIG);

  function getCookieDomain() {
    const hostname = location.hostname;
    if (hostname === "localhost" || /^\d+\.\d+\.\d+\.\d+$/.test(hostname)) {
      return "";
    }

    // .in second-level public suffixes (widget is India-only) - https://publicsuffix.org
    const secondLevelPublicSuffixes = new Set([
      "5g.in", "6g.in", "ac.in", "aero.in", "ai.in", "alumni.in", "am.in",
      "bank.in", "bihar.in", "biz.in", "business.in", "ca.in", "cn.in",
      "co.in", "com.in", "coop.in", "cs.in", "delhi.in", "dr.in", "edu.in",
      "er.in", "fin.in", "firm.in", "gen.in", "gov.in", "gujarat.in",
      "ind.in", "info.in", "int.in", "internet.in", "io.in", "me.in",
      "mil.in", "net.in", "nic.in", "org.in", "pg.in", "post.in", "pro.in",
      "res.in", "school.in", "travel.in", "tv.in", "ub.in", "uk.in",
      "up.in", "us.in",
    ]);

    const parts = hostname.split(".");
    if (parts.length < 2) {
      return "";
    }

    const lastTwo = parts.slice(-2).join(".");
    const isSecondLevelSuffix = secondLevelPublicSuffixes.has(lastTwo);

    // Labels in the registrable (apex) domain, e.g. "example.com" -> 2, "gujarathighcourt.nic.in" -> 3.
    const registrableLabelCount = isSecondLevelSuffix && parts.length >= 3 ? 3 : 2;

    if (parts.length <= registrableLabelCount) {
      // Already at the apex domain -- no subdomain to share with, so use a host-only cookie.
      return "";
    }

    return "." + parts.slice(-registrableLabelCount).join("."); // ".example.co.in"
  }

  const widgetHTML = `
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UX4G Accessibility Tool</title>
    <link rel="stylesheet" href="${cssUrl}">
  </head>
  
<body class="ux4g-accessibility-accessibility-loading">
    <div class="ux4g-accessibility-uwaw uw-light-theme gradient-head uwaw-initial paid_widget" id="uw-main" role="dialog" aria-modal="true"
        aria-labelledby="uw-heading">
        <div class="ux4g-accessibility-relative ux4g-accessibility-second-panel">
            <h2 id="uw-heading">Accessibility Options by UX4G </h2>
            <button type="button" aria-label="Close main navigation panel" class="ux4g-accessibility-uwaw-close" tabindex="1"></button>
        </div>

        <div class="ux4g-accessibility-view-header">
            <span class="ux4g-accessibility-ux4g-title" id="viewTitle" aria-live="polite">Grid View</span>
            <div class="ux4g-accessibility-view-toggle">
                <button class="ux4g-accessibility-icon-btn ux4g-accessibility-active" id="gridBtn" aria-label="Grid view">
                    <!-- Grid Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" height="20" viewBox="0 -960 960 960" width="20">
                        <path
                            d="M100.78-520v-339.22H440V-520H100.78Zm0 419.22V-440H440v339.22H100.78ZM520-520v-339.22h339.22V-520H520Zm0 419.22V-440h339.22v339.22H520Z" />
                    </svg>
                </button>

                <button class="ux4g-accessibility-icon-btn" id="listBtn" aria-label="List view">
                    <!-- List Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" height="20" viewBox="0 -960 960 960" width="20">
                        <path
                            d="M100.78-100.78v-100.35h758.44v100.35H100.78Zm0-329.05v-100.34h758.44v100.34H100.78Zm0-329.04v-100.35h758.44v100.35H100.78Z" />
                    </svg>
                </button>
            </div>
        </div>
        <div id="reportIssueHeader" class="ux4g-accessibility-need-help-header">
            <span class="ux4g-accessibility-title-1">Report Issues</span>
            <div class="ux4g-accessibility-copyrights-accessibility">
                <a href="https://www.ux4g.gov.in/contact" class="copyright-text" target="_blank">
                    <span class="ux4g-accessibility-uwaw-features__item__name ux4g-copy ux4g-accessibility-ux4g-copyright">
                        Contact UX4G
                    </span>
                </a>
            </div>
        </div>


        <div class="ux4g-accessibility-uwaw-body">
            <div class="ux4g-accessibility-h-scroll">
                <!-----------Language----------------------------------------------------------------------------------------->
                <div class="ux4g-accessibility-uw-section ux4g-accessibility-uw-section-grid-col-two d-none" style="display: none;">
                    <header class="ux4g-accessibility-uw-section__head" id="languageCollapse">
                        <div class="ux4g-accessibility-uw-section__title ux4g-accessibility-lang-icon">

                            Language
                        </div>
                        <button id="languageDropdown" class="ux4g-accessibility-uw-dropdown-toggle" aria-haspopup="true">
                            <span id="currentLanguage" class="notranslate"><i>Coming Soon</i></span>
                        </button>
                    </header>
                </div>

                <!----------- Accessibility Profile------------------------------------------------------------------------->
                <div id="accessibilityProfileSection" class="ux4g-accessibility-uw-section ux4g-accessibility-uw-section-grid-col-two">
                    <header class="ux4g-accessibility-uw-section__head" id="profileCollapse">
                        <div class="ux4g-accessibility-uw-section__title ux4g-accessibility-accessibility-profile-icon">
                            Accessibility Profile
                        </div>
                        <button id="profileDropdown" class="ux4g-accessibility-uw-dropdown-toggle">
                            <span class="ux4g-accessibility-icon-chevron"></span>
                        </button>
                    </header>

                    <div id="profileList" class="ux4g-accessibility-uw-grid"></div>
                </div>


                <!----------- Color Adjustment--------------------------------------------------------------------------------->
                <div class="ux4g-accessibility-uw-section">
                    <header class="ux4g-accessibility-uw-section__head" id="colorCollapse">
                        <div class="ux4g-accessibility-uw-section__title">Color Adjustment</div>
                        <button id="colorAdjustmentDropdown" class="ux4g-accessibility-uw-dropdown-toggle" aria-expanded="true"
                            aria-haspopup="true">
                            <span class="ux4g-accessibility-icon-chevron"></span>
                        </button>
                    </header>

                    <div id="colorAdjustmentList" class="ux4g-accessibility-uw-grid1 ux4g-accessibility-dropdown-closed">
                        <div id="gridView" class="ux4g-accessibility-view ux4g-accessibility-grid-view ux4g-accessibility-active">

                            <!-- MONOCHROME (DESATURATE) -->
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-saturate-mono">
                                <button aria-label="Monochrome Colors" id="btn-saturate-mono"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon__monochrome" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Monochrome</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-saturate-mono"></span>
                                </button>
                            </div>

                            <!-- HIGH SATURATE -->
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-saturate-high">
                                <button aria-label="High Saturate Colors" id="btn-saturate-high"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon__highSaturate" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">High Saturate</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-saturate-high"></span>
                                </button>
                            </div>

                            <!-- LOW SATURATE -->
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-saturate-low">
                                <button aria-label="Low Saturate Colors" id="btn-saturate-low"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon__lowSaturate" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Low Saturate</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-saturate-low"></span>
                                </button>
                            </div>

                            <!-- Dark light Widget -->
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-ht-dark">
                                <button aria-label="Light Dark Theme" aria-pressed="false" tabindex="9" id="dark-btn"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <div class="ux4g-accessibility-uwaw-features__item__name">
                                        <div class="ux4g-accessibility-light_dark_icon ux4g-accessibility-uwaw-features__item__icon">
                                            <input type="checkbox" class="ux4g-accessibility-light_mode uwaw-featugres__item__i"
                                                id="checkbox" aria-label="Toggle light and dark mode" role="switch" />
                                            <label for="checkbox" class="ux4g-accessibility-checkbox-label">
                                                <i class="fas fa-moon-stars">
                                                    <span class="ux4g-accessibility-icon ux4g-accessibility-icon-moon" role="img"
                                                        aria-label="Dark mode icon" aria-hidden="true"></span>
                                                </i>
                                                <i class="fas fa-sun">
                                                    <span class="ux4g-accessibility-icon ux4g-accessibility-icon-sun" role="img"
                                                        aria-label="Light mode icon" aria-hidden="true"></span>
                                                </i>
                                                <span class="ball"></span>
                                            </label>
                                        </div>
                                        <span class="ux4g-accessibility-uwaw-features__item__name">Dark Mode</span>
                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-ht-dark" aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <!-- Invert Colors Widget -->
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-ic">
                                <button aria-label="Invert Colors" aria-pressed="false" tabindex="10" id="btn-invert"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-invert" role="img" aria-label="Invert colors icon"
                                            aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Invert Colors</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-ic"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                        </div>

                        <div id="listView" class="ux4g-accessibility-view ux4g-accessibility-list-view">
                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon__monochrome"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Monochrome</span>
                                        <p class="ux4g-accessibility-description">Converts interface colors into grayscale for visual
                                            comfort. </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-monochrome" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon__highSaturate"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">High Saturate</span>
                                        <p class="ux4g-accessibility-description">Increase color intensity and contrast for visual comfort.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-high-saturate" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon__lowSaturate"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Low Saturate</span>
                                        <p class="ux4g-accessibility-description">Decrease color intensity and contrast for visual comfort.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-low-saturate" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-sun"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Dark Mode</span>
                                        <p class="ux4g-accessibility-description">Switches between light and dark themes for flexibility.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-dark-mode" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-invert"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Invert Colors</span>
                                        <p class="ux4g-accessibility-description">Reverses on-screen colors for higher visual contrast.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-invert-colors" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                        </div>
                    </div>
                </div>

                <!----------- Content Adjustment--------------------------------------------------------------------------------->
                <div class="ux4g-accessibility-uw-section">
                    <header class="ux4g-accessibility-uw-section__head" id="contentCollapse">
                        <div class="ux4g-accessibility-uw-section__title">Content Adjustment</div>
                        <button id="contentDropdown" class="ux4g-accessibility-uw-dropdown-toggle" aria-expanded="false"
                            aria-haspopup="true">
                            <span class="ux4g-accessibility-icon-chevron"></span>
                        </button>
                    </header>
                    <div id="contentList" class="ux4g-accessibility-uw-grid1 ux4g-accessibility-dropdown-closed">
                        <div id="gridView" class="ux4g-accessibility-view ux4g-accessibility-grid-view ux4g-accessibility-active">
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem">
                                <button aria-label="Bigger Text" tabindex="2" id="btn-s9"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-bigger-text" role="img"
                                            aria-label="Bigger text icon" aria-hidden="true"
                                            aria-pressed="false"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Bigger Text</span>
                                    <div class="ux4g-accessibility-uwaw-features__item__steps reset-steps" id="featureSteps">
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-lh">
                                <button aria-label="Line Height" tabindex="5" id="btn-s12"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-line-hight" role="img" aria-label="Line height icon"
                                            aria-hidden="true" aria-pressed="false"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Line Height</span>
                                    <div class="ux4g-accessibility-uwaw-features__item__steps reset-steps" id="featureSteps-lh">
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-lh"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-ts">
                                <button aria-label="Text Spacing" tabindex="4" id="btn-s13"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-text-spacing" role="img"
                                            aria-label="Text spacing icon" aria-hidden="true"
                                            aria-pressed="false"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Text Spacing</span>
                                    <div class="ux4g-accessibility-uwaw-features__item__steps reset-steps" id="featureSteps-ts">
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-ts"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-ht">
                                <button aria-pressed="false" aria-label="Highlight Links" tabindex="11" id="btn-s10"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-highlight-links" role="img"
                                            aria-label="Highlight links icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Highlight Links</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-ht"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-df">
                                <button aria-label="Dyslexia Friendly Font" aria-pressed="false" tabindex="6"
                                    id="btn-df" class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-dyslexia-font" role="img"
                                            aria-label="Dyslexia friendly font icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Dyslexia Friendly</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-df"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-magnify">
                                <button aria-label="Text Magnify" aria-pressed="false" tabindex="15" id="btn-magnify"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-magnify" role="img" aria-label="Text Magnify icon"
                                            aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Text Magnify</span>
                                    <div class="ux4g-accessibility-outer-circle">

                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-magnify" aria-live="polite" role="status"></span>
                                </button>
                            </div>
                        </div>

                        <div id="listView" class="ux4g-accessibility-view ux4g-accessibility-list-view ">
                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left position-relative">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-bigger-text"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Bigger Text</span>
                                        <p class="ux4g-accessibility-description">Enlarges text for better readability and visibility. </p>
                                        <!-- LIST VIEW STEPS -->
                                        <div class="ux4g-accessibility-uwaw-features__item__steps ux4g-accessibility-steper-list" id="featureSteps">
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="ux4g-accessibility-btn-wrapper">
                                    <button class="ux4g-accessibility-icon-btn ux4g-accessibility-active" id="ui-bigger">+</button>
                                </div>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-line-hight"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Line Height</span>
                                        <p class="ux4g-accessibility-description">Increases space between lines of text for easier reading.
                                        </p>
                                        <div class="ux4g-accessibility-uwaw-features__item__steps ux4g-accessibility-steper-list-lh" id="featureSteps-lh">
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="ux4g-accessibility-btn-wrapper">
                                    <button class="ux4g-accessibility-icon-btn ux4g-accessibility-active" id="toggle-line-hight">+</button>
                                </div>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-text-spacing"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Text Spacing</span>
                                        <p class="ux4g-accessibility-description">Adds extra space between letters and words for clarity.
                                        </p>
                                        <div class="ux4g-accessibility-uwaw-features__item__steps ux4g-accessibility-steper-list-ts" id="featureSteps-ts">
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                            <span class="step ux4g-accessibility-uwaw-features__step"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="ux4g-accessibility-btn-wrapper">
                                    <button class="ux4g-accessibility-icon-btn ux4g-accessibility-active" id="toggle-text-spacing">+</button>
                                </div>
                            </div>
                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-highlight-links"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Highlight Links</span>
                                        <p class="ux4g-accessibility-description">Clearly emphasizes all clickable links for easy access.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-highlight-links" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-dyslexia-font"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Dyslexia Friendly</span>
                                        <p class="ux4g-accessibility-description">Uses readable fonts and spacing for dyslexic users.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-dyslexia-friendly" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-magnify"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Text Magnify</span>
                                        <p class="ux4g-accessibility-description">Displays enlarged text on hover for improved readability.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-text-magnify" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!----------- Orientation Adjustment--------------------------------------------------------------------------------->
                <div class="ux4g-accessibility-uw-section">
                    <header class="ux4g-accessibility-uw-section__head" id="orientationCollapse">
                        <div class="ux4g-accessibility-uw-section__title">Orientation Adjustment</div>
                        <button id="orientationDropdown" class="ux4g-accessibility-uw-dropdown-toggle" aria-expanded="false"
                            aria-haspopup="true">
                            <span class="ux4g-accessibility-icon-chevron"></span>
                        </button>
                    </header>
                    <div id="orientationList" class="ux4g-accessibility-uw-grid1 ux4g-accessibility-dropdown-closed">

                        <div id="gridView" class="ux4g-accessibility-view ux4g-accessibility-grid-view ux4g-accessibility-active">
                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem_sp">
                                <button aria-label="Text To Speech" tabindex="12" id="speak"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-speaker" role="img" aria-label="Text to speech icon"
                                            aria-hidden="true" aria-pressed="false"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Screen Reader</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon_sp"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-voice-support">
                                <button aria-label="Voice Support" aria-pressed="false" tabindex="16"
                                    id="btn-voice-support" class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-voice-support" role="img"
                                            aria-label="Voice Support icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Voice Support</span>
                                    <div class="ux4g-accessibility-outer-circle">

                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-voice" aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-hi">
                                <button aria-label="Hide Images" aria-pressed="false" tabindex="15" id="btn-s11"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-hide-images" role="img"
                                            aria-label="Hide images icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Hide Images</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-hi"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-reading-guides">
                                <button aria-label="Reading Guides" aria-pressed="false" tabindex="16"
                                    id="btn-reading-guides" class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-reading-guide" role="img"
                                            aria-label="Reading Guides icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Reading Guides</span>
                                    <div class="ux4g-accessibility-outer-circle">

                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick" id="tickIcon-read"
                                        aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-foucs">
                                <button aria-label="ADHD Mode" aria-pressed="false" tabindex="7" id="btn-focus"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-adhd-friendly" role="img"
                                            aria-label="Icon ADHD Friendly icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Focus Mode</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-focus" aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-Cursor">
                                <button aria-label="Cursor Bigger" aria-pressed="false" tabindex="13" id="btn-cursor"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-cursor" role="img" aria-label="Cursor bigger icon"
                                            aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Cursor Size</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-cursor" aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-animate">
                                <button aria-label="Pause Animation" aria-pressed="false" tabindex="14"
                                    id="btn-animation" class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-animation-pause" role="img"
                                            aria-label="Pause Animation icon" aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Pause Animation</span>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-animate" aria-live="polite" role="status"></span>
                                </button>
                            </div>

                            <div style="display: none;" class="ux4g-accessibility-uwaw-features__item reset-feature" id="featureItem-dictionary">
                                <button aria-label="Dictionary" aria-pressed="false" tabindex="16" id="btn-dictionary"
                                    class="ux4g-accessibility-uwaw-features__item__i">
                                    <span class="ux4g-accessibility-uwaw-features__item__icon">
                                        <span class="ux4g-accessibility-icon ux4g-accessibility-icon-dictionary" role="img" aria-label="Dictionary icon"
                                            aria-hidden="true"></span>
                                    </span>
                                    <span class="ux4g-accessibility-uwaw-features__item__name">Dictionary</span>
                                    <div class="ux4g-accessibility-outer-circle">
                                    </div>
                                    <span class="ux4g-accessibility-tick-active ux4g-accessibility-uwaw-features__item__enabled reset-tick"
                                        id="tickIcon-dictionary" aria-live="polite" role="status"></span>
                                </button>
                            </div>
                        </div>

                        <div id="listView" class="ux4g-accessibility-view ux4g-accessibility-list-view">
                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-speaker"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Screen Reader</span>
                                        <p class="ux4g-accessibility-description">Reads digital content aloud for accessibility support.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-screen-reader" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row" id="voice-support-setting">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-voice-support"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Voice Support</span>
                                        <p class="ux4g-accessibility-description">Enables simple voice-based website navigation controls.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-voice-support" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-hide-images"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Hide Images</span>
                                        <p class="ux4g-accessibility-description">Removes distracting visuals for focused content reading.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-hide-images" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-reading-guide"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Reading Guides</span>
                                        <p class="ux4g-accessibility-description">Guiding lines that help you follow text easily.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-reading-guides" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-cursor"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Cursor Size</span>
                                        <p class="ux4g-accessibility-description">Enlarges cursor size for better visibility and tracking.
                                        </p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-cursor-size" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-adhd-friendly"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Focus Mode</span>
                                        <p class="ux4g-accessibility-description">Light Up selected section on page while hovering.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-focus-mode" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class=" ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-animation-pause"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Pause Animation</span>
                                        <p class="ux4g-accessibility-description">Stops moving or blinking elements for better
                                            concentration.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-pause-animation" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>

                            <div class="ux4g-accessibility-setting-row" style="display: none;">
                                <div class="ux4g-accessibility-setting-left">
                                    <div class="ux4g-accessibility-main__wrapper">
                                        <div class="ux4g-accessibility-ux4g-icon ux4g-accessibility-icon-dictionary"></div>
                                    </div>
                                    <div class="ux4g-accessibility-setting-text">
                                        <span class="ux4g-accessibility-ux4g-label">Dictionary</span>
                                        <p class="ux4g-accessibility-description">Get instant meanings and pronunciation for selected
                                            words.</p>
                                    </div>
                                </div>
                                <label class="ux4g-accessibility-switch">
                                    <input type="checkbox" id="toggle-dictionary" />
                                    <span class="ux4g-accessibility-toggle__slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!----------- Reset-------------------------------------------------------------------------------------->
        <div class="ux4g-accessibility-reset-panel">
            <!-- copyright accessibility bar -->
            <div class="ux4g-accessibility-copyrights-accessibility">
                <button aria-label="Reset" tabindex="16" class="ux4g-accessibility-btn-reset-all" id="reset-all">
                    <div class="ux4g-accessibility-reset-icon"></div>
                    <div class="ux4g-accessibility-reset-btn-text">Reset</div>
                </button>
                <a href="javascript:void(0)" id="helpToggleBtn" class="copyright-text">
                    <span id="helpBtnText" class="ux4g-accessibility-uwaw-features__item__name ux4g-copy ux4g-accessibility-ux4g-copyright">
                        Need Help?
                    </span>
                </a>

            </div>
        </div>

        <div id="helpForm" class="ux4g-accessibility-help-form-container" style="display:none;">
            <div class="ux4g-accessibility-ux4g-form-group">
                <label>Email Address <span class="ux4g-accessibility-ux4g-required">*</span> </label>
                <input type="email" id="emailInput" placeholder="Enter your email address" required>
            </div>

            <div class="ux4g-accessibility-ux4g-form-group">
                <label>Select your query topic <span class="ux4g-accessibility-ux4g-required">*</span> </label>

                <div class="ux4g-accessibility-ux4g-checkbox-grid">
                    <label><input type="checkbox" class="query-checkbox"> Buttons/Links Not Working</label>
                    <label><input type="checkbox" class="query-checkbox"> Text Readability or Contrast Issues</label>
                    <label><input type="checkbox" class="query-checkbox"> Keyboard Navigation Issues</label>
                    <label><input type="checkbox" class="query-checkbox"> Screen reader is not working</label>
                    <label><input type="checkbox" class="query-checkbox"> Can't Find a Suitable Accessibility
                        Profile</label>
                    <label><input type="checkbox" class="query-checkbox" id="otherCheckbox"> Other</label>
                </div>
            </div>

            <div class="ux4g-accessibility-ux4g-form-group">
                <label>Briefly describe the issue you're experiencing</label>
                <textarea id="issueText" rows="4" maxlength="200" placeholder="Type here">
  </textarea>
                <div id="issueError" class="ux4g-accessibility-ux4g-error-msg"></div>
                <div class="ux4g-accessibility-char-count">
                    <span id="charCount">0</span>/200
                </div>
                <button class="ux4g-accessibility-btn-submit" disabled>Submit</button>
            </div>

        </div>
    </div>

    <button tabindex="1" aria-label="Accessibility Options" data-uw-trigger="true" aria-haspopup="dialog"
        aria-controls="uw-main" aria-expanded="false" id="uw-widget-custom-trigger" class="ux4g-accessibility-uw-widget-custom-trigger">
        <label class="ux4g-accessibility-short-key">Ctrl+F2</label>
        <img alt="" loading="lazy"
            src="data:image/svg+xml,%0A%3Csvg width='32' height='32' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cg clip-path='url(%23clip0_1_1506)' fill='%23fff'%3E%3Cpath d='M16 7a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z'/%3E%3Cpath d='M27 7.05l-.028.008-.026.008a7.112 7.112 0 0 0-.188.055c-1.163.341-6.808 1.933-10.785 1.933-3.696 0-8.83-1.375-10.472-1.842A4.61 4.61 0 0 0 5 7.05c-1.188-.313-2 .893-2 1.996 0 1.092.98 1.612 1.972 1.985v.017l5.95 1.86c.609.232.771.47.85.677.259.662.053 1.972-.02 2.43l-.363 2.812L9.378 29.84l-.017.092-.014.08c-.145 1.009.596 1.988 2 1.988 1.225 0 1.766-.846 2-1.996.234-1.15 1.75-9.848 2.625-9.848s2.677 9.848 2.677 9.848c.235 1.15.775 1.996 2 1.996 1.408 0 2.15-.984 2-1.996a3.591 3.591 0 0 0-.047-.254l-2.04-10.92-.361-2.813c-.262-1.638-.052-2.18.02-2.306a.07.07 0 0 0 .005-.01c.067-.125.375-.405 1.092-.674l5.58-1.95c.034-.01.068-.02.101-.033 1-.375 2-.894 2-1.996 0-1.102-.811-2.31-1.999-1.998z'/%3E%3C/g%3E%3Cdefs%3E%3CclipPath id='clip0_1_1506'%3E%3Cpath fill='%23fff' d='M0 0h32v32H0z'/%3E%3C/clipPath%3E%3C/defs%3E%3C/svg%3E" />
        <span>Accessibility Options</span>
    </button>

    <div id="accessibility-overlay">
        <button id="open-the-accessibility-menu" class="ux4g-accessibility-skip-link">
            <span class="ux4g-accessibility-icon-open-accessibile">
                <img alt="" loading="lazy"
                    src="data:image/svg+xml,%0A%3Csvg width='32' height='32' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cg clip-path='url(%23clip0_1_1506)' fill='%23fff'%3E%3Cpath d='M16 7a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z'/%3E%3Cpath d='M27 7.05l-.028.008-.026.008a7.112 7.112 0 0 0-.188.055c-1.163.341-6.808 1.933-10.785 1.933-3.696 0-8.83-1.375-10.472-1.842A4.61 4.61 0 0 0 5 7.05c-1.188-.313-2 .893-2 1.996 0 1.092.98 1.612 1.972 1.985v.017l5.95 1.86c.609.232.771.47.85.677.259.662.053 1.972-.02 2.43l-.363 2.812L9.378 29.84l-.017.092-.014.08c-.145 1.009.596 1.988 2 1.988 1.225 0 1.766-.846 2-1.996.234-1.15 1.75-9.848 2.625-9.848s2.677 9.848 2.677 9.848c.235 1.15.775 1.996 2 1.996 1.408 0 2.15-.984 2-1.996a3.591 3.591 0 0 0-.047-.254l-2.04-10.92-.361-2.813c-.262-1.638-.052-2.18.02-2.306a.07.07 0 0 0 .005-.01c.067-.125.375-.405 1.092-.674l5.58-1.95c.034-.01.068-.02.101-.033 1-.375 2-.894 2-1.996 0-1.102-.811-2.31-1.999-1.998z'/%3E%3C/g%3E%3Cdefs%3E%3CclipPath id='clip0_1_1506'%3E%3Cpath fill='%23fff' d='M0 0h32v32H0z'/%3E%3C/clipPath%3E%3C/defs%3E%3C/svg%3E" />
            </span>
            <strong>Open the accessibility option</strong>
            <span class="ux4g-accessibility-icon-enter"></span>
        </button>
    </div>
</body>
</html>`;
  document.body.insertAdjacentHTML("beforeend", widgetHTML);
  document.getElementById("uw-main").inert = true; // Sargam: starts closed, see closePanel()
  // Sargam: the template's tabindex 1-16 made Tab visit the panel in number order, not screen order
  document.querySelectorAll("#uw-main [tabindex]").forEach(el => { if (el.tabIndex > 0) el.setAttribute("tabindex", "0"); });
  ux4gOnReady(loadSettings);
  // Sargam: once - detectRouteChange() starts a 1 s interval, and upstream started a new one on every scroll event
  document.addEventListener("scroll", detectRouteChange, { once: true });

  // Event delegation avoids issues with React's synthetic event system.
  document.addEventListener("click", function (event) {
    const trigger = event.target.closest('#uw-widget-custom-trigger, [data-uw-trigger="true"]');
    if (trigger && !trigger._wasDragged) {
      openAccessibilityWidget(); // Sargam: also moves focus into the panel
    }
  });

  (function initDraggableTrigger() {
    const trigger = document.getElementById("uw-widget-custom-trigger");
    if (!trigger) return;

    const POSITION_KEY = "ux4g_trigger_position";
    let isDragging = false;
    let startX, startY, initialLeft, initialTop;
    let dragThreshold = 5;
    const EDGE_MARGIN = 20;

    function applyPosition(side, top) {
      trigger.style.bottom = "auto";
      trigger.style.top = Math.max(0, Math.min(top, window.innerHeight - trigger.offsetHeight)) + "px";
      if (side === "left") {
        trigger.style.left = EDGE_MARGIN + "px";
        trigger.style.right = "auto";
      } else {
        trigger.style.right = EDGE_MARGIN + "px";
        trigger.style.left = "auto";
      }
    }

    try {
      const saved = JSON.parse(localStorage.getItem(POSITION_KEY));
      if (saved && saved.side && saved.top !== undefined) {
        applyPosition(saved.side, saved.top);
      }
    } catch (e) { /* ignore */ }

    function snapToSide(dropX, dropY) {
      const viewportCenter = window.innerWidth / 2;
      const side = dropX < viewportCenter ? "left" : "right";
      const top = Math.max(0, Math.min(dropY, window.innerHeight - trigger.offsetHeight));

      trigger.style.transition = "left 300ms ease, right 300ms ease";
      applyPosition(side, top);

      try {
        localStorage.setItem(POSITION_KEY, JSON.stringify({ side: side, top: top }));
      } catch (e) { /* ignore */ }

      setTimeout(function () { trigger.style.transition = "all 400ms"; }, 350);
    }

    function onPointerDown(e) {
      if (e.button && e.button !== 0) return;

      isDragging = false;
      trigger._wasDragged = false;

      const rect = trigger.getBoundingClientRect();
      startX = e.clientX || (e.touches && e.touches[0].clientX);
      startY = e.clientY || (e.touches && e.touches[0].clientY);
      initialLeft = rect.left;
      initialTop = rect.top;

      document.addEventListener("mousemove", onPointerMove);
      document.addEventListener("mouseup", onPointerUp);
      document.addEventListener("touchmove", onPointerMove, { passive: false });
      document.addEventListener("touchend", onPointerUp);
    }

    function onPointerMove(e) {
      const clientX = e.clientX || (e.touches && e.touches[0].clientX);
      const clientY = e.clientY || (e.touches && e.touches[0].clientY);

      const dx = clientX - startX;
      const dy = clientY - startY;

      if (!isDragging && (Math.abs(dx) > dragThreshold || Math.abs(dy) > dragThreshold)) {
        isDragging = true;
        trigger.style.transition = "none";
        trigger.style.right = "auto";
        trigger.style.bottom = "auto";
      }

      if (isDragging) {
        if (e.preventDefault) e.preventDefault();
        let newLeft = initialLeft + dx;
        let newTop = initialTop + dy;

        newLeft = Math.max(0, Math.min(newLeft, window.innerWidth - trigger.offsetWidth));
        newTop = Math.max(0, Math.min(newTop, window.innerHeight - trigger.offsetHeight));

        trigger.style.left = newLeft + "px";
        trigger.style.top = newTop + "px";
      }
    }

    function onPointerUp(e) {
      document.removeEventListener("mousemove", onPointerMove);
      document.removeEventListener("mouseup", onPointerUp);
      document.removeEventListener("touchmove", onPointerMove);
      document.removeEventListener("touchend", onPointerUp);

      if (isDragging) {
        trigger._wasDragged = true;

        // Snap to nearest side (left or right) based on drop position
        const rect = trigger.getBoundingClientRect();
        const dropCenterX = rect.left + rect.width / 2;
        snapToSide(dropCenterX, rect.top);

        // Reset drag flag after short delay so click doesn't fire
        setTimeout(function () { trigger._wasDragged = false; }, 100);
      }

      isDragging = false;
    }

    trigger.addEventListener("mousedown", onPointerDown);
    trigger.addEventListener("touchstart", onPointerDown, { passive: true });

    window.addEventListener("resize", function () {
      try {
        const saved = JSON.parse(localStorage.getItem(POSITION_KEY));
        if (saved && saved.side && saved.top !== undefined) {
          applyPosition(saved.side, Math.min(saved.top, window.innerHeight - trigger.offsetHeight));
        }
      } catch (e) { /* ignore */ }
    });
  })();

  function getTriggerSide() {
    try {
      const saved = JSON.parse(localStorage.getItem("ux4g_trigger_position"));
      if (saved && saved.side) return saved.side;
    } catch (e) { /* ignore */ }
    return "right"; // default
  }

  // Sargam: inert is the panel's only open/closed state; position is a style, not a state.
  function isPanelOpen() {
    const panel = document.getElementById("uw-main");
    return !!panel && !panel.inert;
  }

  // Sargam: the panel is an aria-modal dialog, so Tab and Shift+Tab wrap inside it while it is open.
  // Registered before the skip-link Tab handler, which must not see a Tab taken here.
  document.addEventListener("keydown", function (e) {
    const panel = document.getElementById("uw-main");
    if (e.key !== "Tab" || !isPanelOpen() || !panel.contains(document.activeElement)) return;
    const items = [...panel.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')]
      .filter(el => !el.disabled && (el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : el.getClientRects().length > 0));
    if (!items.length) return;
    const edge = e.shiftKey ? items[0] : items[items.length - 1];
    if (document.activeElement !== edge) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    (e.shiftKey ? items[items.length - 1] : items[0]).focus();
  });

  function openPanel() {
    const panel = document.getElementById("uw-main");
    if (!panel) return;
    panel.inert = false;
    document.getElementById("uw-widget-custom-trigger")?.setAttribute("aria-expanded", "true");

    // Always open at default position based on trigger button side
    const side = getTriggerSide();
    if (side === "left") {
      panel.style.right = "auto";
      panel.style.left = "0";
      panel.style.borderTopLeftRadius = "0";
      panel.style.borderTopRightRadius = "20px";
    } else {
      panel.style.left = "auto";
      panel.style.right = "0";
      panel.style.borderTopLeftRadius = "20px";
      panel.style.borderTopRightRadius = "0";
    }
  }

  function closePanel() {
    const panel = document.getElementById("uw-main");
    if (!panel) return;
    // Sargam: hand focus back before the panel goes inert, or it drops to <body>
    if (panel.contains(document.activeElement)) {
      document.getElementById("uw-widget-custom-trigger")?.focus();
    }
    panel.inert = true;
    document.getElementById("uw-widget-custom-trigger")?.setAttribute("aria-expanded", "false");
    const side = getTriggerSide();
    if (side === "left") {
      panel.style.right = "auto";
      panel.style.left = "-530px";
    } else {
      panel.style.left = "auto";
      panel.style.right = "-530px";
    }
  }

  (function initDraggablePanel() {
    const panel = document.getElementById("uw-main");
    const header = panel ? panel.querySelector(".ux4g-accessibility-second-panel") : null;
    if (!panel || !header) return;

    let isDragging = false;
    let startX, panelStartLeft;
    const dragThreshold = 5;

    header.style.cursor = "ew-resize";
    header.style.userSelect = "none";
    header.style.webkitUserSelect = "none";

    function onPointerDown(e) {
      if (e.target.closest(".ux4g-accessibility-uwaw-close")) return;
      if (e.button && e.button !== 0) return;

      isDragging = false;
      startX = e.clientX || (e.touches && e.touches[0].clientX);
      panelStartLeft = panel.getBoundingClientRect().left;

      document.addEventListener("mousemove", onPointerMove);
      document.addEventListener("mouseup", onPointerUp);
      document.addEventListener("touchmove", onPointerMove, { passive: false });
      document.addEventListener("touchend", onPointerUp);
    }

    function onPointerMove(e) {
      const clientX = e.clientX || (e.touches && e.touches[0].clientX);
      const dx = clientX - startX;

      if (!isDragging && Math.abs(dx) > dragThreshold) {
        isDragging = true;
        panel.style.transition = "none";
        panel.style.right = "auto";
        panel.style.left = panelStartLeft + "px";
      }

      if (isDragging) {
        if (e.preventDefault) e.preventDefault();
        let newLeft = panelStartLeft + dx;
        newLeft = Math.max(0, Math.min(newLeft, window.innerWidth - panel.offsetWidth));
        panel.style.left = newLeft + "px";
      }
    }

    function onPointerUp() {
      document.removeEventListener("mousemove", onPointerMove);
      document.removeEventListener("mouseup", onPointerUp);
      document.removeEventListener("touchmove", onPointerMove);
      document.removeEventListener("touchend", onPointerUp);

      if (isDragging) {
        panel.style.transition = "all 0.3s";

        const panelRect = panel.getBoundingClientRect();
        const panelCenterX = panelRect.left + panelRect.width / 2;
        if (panelCenterX < window.innerWidth / 2) {
          panel.style.borderTopLeftRadius = "0";
          panel.style.borderTopRightRadius = "20px";
        } else {
          panel.style.borderTopLeftRadius = "20px";
          panel.style.borderTopRightRadius = "0";
        }
      }

      isDragging = false;
    }

    header.addEventListener("mousedown", onPointerDown);
    header.addEventListener("touchstart", onPointerDown, { passive: true });
  })();

  document.getElementById("open-the-accessibility-menu").addEventListener("click", function () {
    const btn = document.getElementById("open-the-accessibility-menu");
    openPanel();
    if (btn) {
      btn.style.display = "none";
    }
  });

  function closeMain() {
    closePanel();
  }
  ux4gOnReady(function () {
    const closeButtons = document.querySelectorAll(".ux4g-accessibility-uwaw-close");
    closeButtons.forEach(function (button) {
      button.addEventListener("click", closeMain);
    });
  });

  ["click", "touchstart"].forEach(function (eventType) {
    document.addEventListener(eventType, function (event) {
      const panel = document.getElementById("uw-main");
      const triggerBtn = document.getElementById("uw-widget-custom-trigger");
      const skipBtn = document.getElementById("open-the-accessibility-menu");

      if (!panel) return;

      const clickedInsidePanel = panel.contains(event.target);
      const clickedTrigger = triggerBtn?.contains(event.target);
      const clickedSkip = skipBtn?.contains(event.target);

      if (!clickedInsidePanel && !clickedTrigger && !clickedSkip) {
        closePanel();
        if (skipBtn) skipBtn.style.display = "block";
      }
    });
  });

  let fontSizeCount = 0;
  let lineHeightCount = 0;
  let textSpacingCount = 0;
  let saturateCount = 0;
  let isIncreasing = true;
  let lastPath = window.location.pathname;
  let screenReader = !1;
  const fontSizeSpans = document.querySelectorAll("#featureSteps span");
  const lineHeightSpans = document.querySelectorAll("#featureSteps-lh span");
  const textSpacingSpans = document.querySelectorAll("#featureSteps-ts span");
  let speechSynthesisInstance = window.speechSynthesis;
  let adhdActive = false;
  let isApplyingProfile = false;

  const preferredSpeechLang = "en-IN";
  let selectedSpeechVoice = null;
  function loadSpeechVoices() {
    if (!speechSynthesisInstance) return;
    const allVoices = speechSynthesisInstance.getVoices() || [];
    // Sargam: Edge lists its "Online (Natural)" voices (names contain "India") ahead of the
    // installed ones; they need a cloud service and go silent when it is unreachable.
    const localVoices = allVoices.filter(voice => voice.localService);
    const voices = localVoices.length ? localVoices : allVoices;
    if (!voices.length) return;
    const preferredIndianVoices = [
      "Veena",      // Apple Female
      "Heera",      // Microsoft Female
      "Lekha",
      "Rishi",      // Apple Male
      "Ravi",       // Microsoft Male
      "India"
    ];

    selectedSpeechVoice =
      voices.find(voice =>
        preferredIndianVoices.some(name =>
          voice.name.toLowerCase().includes(name.toLowerCase())
        )
      ) ||
      voices.find(voice => voice.lang.toLowerCase() === "en-in") ||
      voices.find(voice => voice.lang.toLowerCase().startsWith("en-in")) ||
      voices.find(voice => voice.lang.toLowerCase().startsWith("hi-in")) ||
      voices.find(voice => voice.default) ||
      voices.find(voice => voice.lang.toLowerCase().startsWith("en")) ||
      voices[0] ||
      null;
  }

  loadSpeechVoices();
  if (speechSynthesisInstance?.addEventListener) {
    speechSynthesisInstance.addEventListener(
      "voiceschanged",
      loadSpeechVoices
    );
  }


  const readingMask = document.createElement("div");
  readingMask.className = "ux4g-accessibility-reading-mask-horizontal";
  document.body.appendChild(readingMask);

  document.addEventListener("mousemove", (e) => {
    cursorPositionY = e.clientY;
    updateHighlightBarPosition();
    readingMask.style.setProperty("--y", `${e.clientY}px`);
  });

  window.addEventListener("wheel", () => {
    updateHighlightBarPosition();
  });

  function updateHighlightBarPosition() {
    if (adhdActive) {
      readingMask.style.top = "0";
    }
  }

  function speakText(text) {
    if (!text || !text.trim() || !speechSynthesisInstance) return;
    const utterance = new SpeechSynthesisUtterance(text.trim());
    if (selectedSpeechVoice) {
      utterance.voice = selectedSpeechVoice;
      utterance.lang = selectedSpeechVoice.lang || preferredSpeechLang;
    } else {
      utterance.lang = preferredSpeechLang.startsWith("hi") ? "hi-IN" : "en-IN";
    }
    const isMacFirefox =
      navigator.userAgent.includes("Mac") &&
      navigator.userAgent.includes("Firefox");
    utterance.rate = isMacFirefox ? 0.8 : 1; // Firefox on macOS speaks faster
    utterance.pitch = 1;
    utterance.volume = 1;
    speechSynthesisInstance.cancel();
    speechSynthesisInstance.speak(utterance);
  }


  ux4gOnReady(() => {
    const accessibilityBtn = document.getElementById(
      "open-the-accessibility-menu",
    );
    const accessibilityMenu = document.getElementById("uw-main");
    const overlay = document.getElementById("accessibility-overlay");
    const closeBtn = document.getElementById("close-uw-main");

    if (!accessibilityBtn || !accessibilityMenu || !overlay) {
      if (typeof ANALYTICS_CONFIG !== 'undefined' && ANALYTICS_CONFIG.debug) console.warn("Missing required elements.");
      return;
    }

    let hasSpoken = false;
    let menuOpened = false;
    let lastFocusedElement = null;
    let tabPressCount = 0;
    let menuClosedByEscape = false;

    // Sargam: the prompt is for keyboard and screen-reader users, so it only takes the first Tab
    // before the user has clicked or typed anything; after that, Tab moves on from there. Focus alone
    // does not count: NVDA moves focus to the first link as soon as the window is active.
    let pageTouched = false;
    document.addEventListener("pointerdown", () => { pageTouched = true; }, true);
    document.addEventListener("input", () => { pageTouched = true; }, true);

    document.addEventListener("keydown", function (e) {
      if (e.key !== "Tab" || isPanelOpen()) return; // Sargam: menuOpened missed panels opened by click

      if (menuClosedByEscape) return;

      if (tabPressCount === 0 && pageTouched) {
        tabPressCount = 2; // the prompt is not offered later in the visit either
        return;
      }

      tabPressCount++;

      if (tabPressCount === 1) {
        e.preventDefault();
        overlay.style.display = "flex";
        accessibilityBtn.style.visibility = "visible";
        accessibilityBtn.focus();

        if (!hasSpoken) {
          speakText(
            "Press Enter to open accessibility option, or press Tab again to continue",
          );
          hasSpoken = true;
        }
      } else if (tabPressCount === 2) {
        e.preventDefault();
        overlay.style.display = "none";
        accessibilityBtn.style.display = "none";
        // Sargam: land on the floating button; focus used to die on the hidden skip link,
        // so the next Tab skipped past the tabindex=1 trigger and it was never reachable
        document.getElementById("uw-widget-custom-trigger")?.focus();
      }
    });

    function openMenu() {
      lastFocusedElement = document.activeElement;

      openPanel();
      overlay.style.visibility = "ux4g-accessibility-hidden";
      accessibilityBtn.style.visibility = "ux4g-accessibility-hidden";
      menuOpened = true;
      menuClosedByEscape = false;

      const focusableElements = accessibilityMenu.querySelectorAll(
        'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
      );
      const firstFocusable =
        focusableElements.length > 0 ? focusableElements[0] : accessibilityMenu;

      if (firstFocusable === accessibilityMenu) {
        accessibilityMenu.setAttribute("tabindex", "-1");
      }
      firstFocusable.focus();
      tabPressCount = 0;
    }

    function closeMenu() {
      closePanel();
      overlay.style.display = "none";
      accessibilityBtn.style.display = "none";
      tabPressCount = 0;
      menuOpened = false;
      menuClosedByEscape = true;

      if (lastFocusedElement) {
        lastFocusedElement.focus();
      }
    }

    accessibilityBtn.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        openMenu();
      }
    });

    accessibilityBtn.addEventListener("click", openMenu);

    if (closeBtn) {
      closeBtn.addEventListener("click", closeMenu);
    }

    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") {
        closeMenu();
      }
    });

    overlay.addEventListener("click", (e) => {
      if (e.target === overlay) {
        closeMenu();
      }
    });

    document.addEventListener("keydown", (e) => {
      if (e.ctrlKey && e.key === "F2") {
        e.preventDefault();
        // Sargam: menuOpened misses closes by outside click / X / trigger, so ask the panel
        if (isPanelOpen()) {
          closeMenu();
        } else {
          openMenu();
        }
      }
    });
  });

  document.addEventListener("click", (event) => {
    tabPressCount = 0;
    let element = event.target;
    let clickedText = "";

    if (element.tagName === "IMG") {
      clickedText = element.getAttribute("alt") || element.getAttribute("aria-label") || element.getAttribute("title") || "Clickable image";
    } else {
      clickedText = (element.innerText || element.textContent || "").trim();
    }

    if (clickedText && screenReader) {
      speakText(clickedText);
    }
  });

  document.addEventListener("mouseup", () => {
    let selectedText = window.getSelection().toString();
    if (selectedText && screenReader) {
      speakText(selectedText);
    }
  });

  document.addEventListener("mouseover", (event) => {
    let element = event.target;
    let textToSpeak = "";
    if (element.tagName === "IMG" && element.closest("A, BUTTON")) {
      textToSpeak = element.getAttribute("alt") || element.getAttribute("aria-label") || element.getAttribute("title") || "Clickable image";
    } else if (element.tagName === "A" || element.tagName === "BUTTON" || element.tagName === "INPUT" || element.tagName === "TEXTAREA" || element.hasAttribute("role")) {
      textToSpeak = element.innerText || element.getAttribute("aria-label") || element.getAttribute("alt") || element.value || "Interactive element";
    }
    if (textToSpeak && screenReader) {
      speechSynthesisInstance.cancel();
      speakText(textToSpeak);
    }
  });

  // Sargam: keyboard users get what mouse users get from hover (focus) and mouseup (selection).
  function spokenName(el) {
    const labelledBy = (el.getAttribute("aria-labelledby") || "").split(/\s+/)
      .map(id => (id && document.getElementById(id)?.innerText) || "").join(" ");
    return [el.getAttribute("aria-label"), labelledBy, el.labels?.[0]?.innerText, el.innerText,
      el.getAttribute("alt"), el.getAttribute("title"), el.getAttribute("placeholder"), el.value]
      .map(text => (text || "").trim()).find(Boolean) || "";
  }

  document.addEventListener("focusin", (event) => {
    if (!screenReader || event.target === document.body) return;
    const text = spokenName(event.target);
    if (text) speakText(text);
  });

  document.addEventListener("keyup", (event) => {
    if (!screenReader || ["Tab", "Shift", "Control", "Alt", "Meta"].includes(event.key)) return;
    if (!event.shiftKey && !(event.ctrlKey && event.key.toLowerCase() === "a")) return;
    const selectedText = window.getSelection().toString();
    if (selectedText.trim()) speakText(selectedText);
  });

  ux4gOnReady(() => {
    const gridBtn = document.getElementById("gridBtn");
    const listBtn = document.getElementById("listBtn");
    const viewTitle = document.getElementById("viewTitle");
    const MOBILE_BREAKPOINT = 768;
    let userSelectedView = false;
    function showGrid() {
      if (!gridBtn || !listBtn || !viewTitle) return;
      gridBtn.classList.add("ux4g-accessibility-active");
      listBtn.classList.remove("ux4g-accessibility-active");
      document.querySelectorAll(".ux4g-accessibility-grid-view").forEach((el) => el.classList.add("ux4g-accessibility-active"));
      document.querySelectorAll(".ux4g-accessibility-list-view").forEach((el) => el.classList.remove("ux4g-accessibility-active"));
      viewTitle.textContent = "Grid View";
    }

    function showList() {
      if (!gridBtn || !listBtn || !viewTitle) return;
      listBtn.classList.add("ux4g-accessibility-active");
      gridBtn.classList.remove("ux4g-accessibility-active");
      document.querySelectorAll(".ux4g-accessibility-list-view").forEach((el) => el.classList.add("ux4g-accessibility-active"));
      document.querySelectorAll(".ux4g-accessibility-grid-view").forEach((el) => el.classList.remove("ux4g-accessibility-active"));
      viewTitle.textContent = "List View";
    }

    function setDefaultViewByScreen() {
      if (userSelectedView) return;
      if (window.innerWidth <= MOBILE_BREAKPOINT) {
        showList();
      } else {
        showGrid();
      }
    }
    setDefaultViewByScreen();
    window.addEventListener("resize", setDefaultViewByScreen);

    if (gridBtn)
      gridBtn.addEventListener("click", () => {
        userSelectedView = true;
        showGrid();
      });

    if (listBtn)
      listBtn.addEventListener("click", () => {
        userSelectedView = true;
        showList();
      });
  });


  function setFeatureUI(buttonId, tickId, on, className, target = document.body) {
    const button = document.getElementById(buttonId);
    const tick = document.getElementById(tickId);
    if (button) button.classList.toggle("ux4g-accessibility-feature-active", on);
    if (tick) tick.style.display = on ? "inline-flex" : "none";
    if (className) target.classList.toggle(className, on);

    if (className === "ux4g-accessibility-focus-mode") {
      if (on) {
        readingMask.classList.remove("ux4g-accessibility-mask-hidden");
        readingMask.classList.add("ux4g-accessibility-mask-visible");
        adhdActive = true;
      } else {
        readingMask.classList.add("ux4g-accessibility-mask-hidden");
        readingMask.classList.remove("ux4g-accessibility-mask-visible");
        adhdActive = false;
      }
    }
    if (className === "ux4g-accessibility-bigger-text") {
      if (on) {
        if (fontSizeCount === 0) adjustFontSize("+1");
      } else {
        resetBiggerTextFeature();
      }
    }

    if (className === "ux4g-accessibility-voice-support") {
      toggleVoiceUI(on);
    }
  }

  function handleLineHeightProfile(on) {
    setFeatureUI("featureItem-lh", "tickIcon-lh", on, "ux4g-accessibility-line-height", document.documentElement);
    if (on && lineHeightCount === 0) {
      adjustLineHeight();
    }
    if (!on) {
      syncLineHeightUIState(false);
      resetLineHeightFeature();
    }
  }

  function handleTextSpacingProfile(on) {
    setFeatureUI("featureItem-ts", "tickIcon-ts", on, "ux4g-accessibility-text-spacing", document.documentElement);
    if (on && textSpacingCount === 0) {
      adjustTextSpacing();
    }
    if (!on) {
      syncTextSpacingUIState(false);
      resetTextSpacingFeature();
    }
  }

  const PROFILE_FEATURES = {
    seizure: (on) => {
      on ? enableLowSaturate() : disableSaturation();
      on ? enablePauseAnimation() : disablePauseAnimation();
    },

    "low-vision": (on) => {
      PROFILE_FEATURES.seizure(false);
      handleLineHeightProfile(on);
      handleTextSpacingProfile(on);
      on ? enableHighSaturate() : disableSaturation();
      on ? enableHighlightLinks() : disableHighlightLinks();
      on ? enableTextMagnify() : disableTextMagnify();
    },

    blind: (on) => {
      PROFILE_FEATURES.seizure(false);
      on ? enableScreenReader() : disableScreenReader();
      on ? enableVoiceSupport() : disableVoiceSupport();
      on ? enableHighlightLinks() : disableHighlightLinks();
    },

    "color-blind": (on) => {
      PROFILE_FEATURES.seizure(false);
      on ? enableMonochrome() : disableSaturation();
      on ? enableHighlightLinks() : disableHighlightLinks();
    },

    dyslexia: (on) => {
      PROFILE_FEATURES.seizure(false);
      on ? enableDyslexiaMode() : disableDyslexiaMode();
      handleLineHeightProfile(on);
      handleTextSpacingProfile(on);
      on ? enableReadingGuides() : disableReadingGuides();
    },

    adhd: (on) => {
      PROFILE_FEATURES.seizure(false);
      applyFocusMode(on);
      on ? enableHideImages() : disableHideImages();
      on ? enableReadingGuides() : disableReadingGuides();
    },

    motor: (on) => {
      PROFILE_FEATURES.seizure(false);
      on ? enableCursorSize() : disableCursorSize();
      on ? enableHighlightLinks() : disableHighlightLinks();
      on ? enableVoiceSupport() : disableVoiceSupport();
    },

    senior: (on) => {
      PROFILE_FEATURES.seizure(false);
      setFeatureUI("featureItem", "tickIcon", on, "ux4g-accessibility-bigger-text", document.documentElement);
      handleLineHeightProfile(on);
      handleTextSpacingProfile(on);
      on ? enableReadingGuides() : disableReadingGuides();
    },
  };

  // Maps profiles to feature names for analytics
  const PROFILE_FEATURE_MAP = {
    seizure: ['low_saturate', 'pause_animation'],
    'low-vision': ['line_height', 'text_spacing', 'high_saturate', 'highlight_links', 'text_magnify'],
    blind: ['screen_reader', 'voice_support', 'highlight_links'],
    'color-blind': ['monochrome', 'highlight_links'],
    dyslexia: ['dyslexia_friendly', 'line_height', 'text_spacing', 'reading_guides'],
    adhd: ['focus_mode', 'hide_images', 'reading_guides'],
    motor: ['cursor_size', 'highlight_links', 'voice_support'],
    senior: ['bigger_text', 'line_height', 'text_spacing', 'reading_guides']
  };

  function resetAllFeatures() {
    Object.values(PROFILE_FEATURES).forEach((fn) => fn(false));
  }

  const profileList = document.getElementById("profileList");
  const profiles = [
    { id: "seizure", label: "Seizure Safe Profile" },
    { id: "color-blind", label: "Color Blindness Profile" },
    { id: "low-vision", label: "Low Vision Profile" },
    { id: "blind", label: "Visually Impaired Profile" },
    { id: "senior", label: "Senior Citizens" },
    { id: "dyslexia", label: "Dyslexia Profile" },
    { id: "motor", label: "Motor Impairment Profile" },
    { id: "adhd", label: "Cognitive Disability / ADHD Profile" },
  ];

  profileList.innerHTML = profiles.map((p) => `<button class="ux4g-accessibility-uw-card ux4g-accessibility-profile-item" data-profile="${p.id}"><span class="ux4g-accessibility-profile-icon"></span>${p.label}</button>`).join("");

  const profileButtons = document.querySelectorAll(".ux4g-accessibility-profile-item");
  profileButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      const profileId = btn.dataset.profile;
      const isActive = btn.classList.contains("ux4g-accessibility-active");

      isApplyingProfile = true;
      try {
        profileButtons.forEach((b) => b.classList.remove("ux4g-accessibility-active"));
        resetSettings(true);

        if (!isActive) {
          btn.classList.add("ux4g-accessibility-active");
          PROFILE_FEATURES[profileId](true);

          if (window.UX4G_Analytics && PROFILE_FEATURE_MAP[profileId]) {
            window.UX4G_Analytics.trackProfile(profileId, PROFILE_FEATURE_MAP[profileId]);
          }
        }
      } finally {
        isApplyingProfile = false;
      }

      saveSettings();
    });
  });

  function resetBiggerTextFeature() {
    fontSizeCount = 0;
    document.querySelectorAll("body > *:not(.ux4g-accessibility-uwaw)").forEach((el) => (el.style.zoom = 1));

    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";

    const button = document.getElementById("featureItem");
    const tickIcon = document.getElementById("tickIcon");
    const steps = document.getElementById("featureSteps");

    button?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    steps?.classList.remove(visibleClass);

    fontSizeSpans.forEach((span) => span.classList.remove(activeClass));

    const listSteps = document.querySelector(".ux4g-accessibility-steper-list");
    if (listSteps) {
      listSteps.classList.remove(visibleClass);
      listSteps.querySelectorAll(".step").forEach(step => step.classList.remove(activeClass));
    }
    const uiBigger = document.getElementById("ui-bigger");
    uiBigger?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-bigger-text-active");
  }

  function resetLineHeightFeature() {
    lineHeightCount = 0;
    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";

    document.querySelectorAll(".ux4g-line-height").forEach((el) => el.classList.remove("ux4g-line-height"));

    document.getElementById("ux4g-line-height-styles")?.remove();

    const button = document.getElementById("featureItem-lh");
    const tickIcon = document.getElementById("tickIcon-lh");
    const steps = document.getElementById("featureSteps-lh");

    button?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    steps?.classList.remove(visibleClass);

    lineHeightSpans.forEach(span => span.classList.remove(activeClass));

    const listSteps = document.querySelector(".ux4g-accessibility-steper-list-lh");
    if (listSteps) {
      listSteps.classList.remove(visibleClass);
      listSteps.querySelectorAll(".step").forEach(step => step.classList.remove(activeClass));
    }

    const toggle = document.getElementById("toggle-line-hight");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-line-height-active");
  }

  function resetTextSpacingFeature() {
    textSpacingCount = 0;
    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";

    document.querySelectorAll(".ux4g-accessibility-ux4g-text-spacing").forEach((el) => el.classList.remove("ux4g-accessibility-ux4g-text-spacing"));

    document.getElementById("ux4g-text-spacing-styles")?.remove();

    const button = document.getElementById("featureItem-ts");
    const tickIcon = document.getElementById("tickIcon-ts");
    const steps = document.getElementById("featureSteps-ts");

    button?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    steps?.classList.remove(visibleClass);

    textSpacingSpans.forEach(span => span.classList.remove(activeClass));

    const listSteps = document.querySelector(".ux4g-accessibility-steper-list-ts");
    if (listSteps) {
      listSteps.classList.remove(visibleClass);
      listSteps.querySelectorAll(".step").forEach(step => step.classList.remove(activeClass));
    }

    const toggle = document.getElementById("toggle-text-spacing");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-text-spacing-active");
  }

  function disableDictionary() {
    document.body.classList.remove("ux4g-accessibility-dictionary");
    const popup = document.getElementById("ux4g-dictionary-popup");
    const overlay = document.getElementById("ux4g-dictionary-overlay");
    popup?.classList.add("ux4g-accessibility-hidden");
    overlay?.classList.add("ux4g-accessibility-hidden");
    window.getSelection()?.removeAllRanges();
  }

  function setupCollapse({ collapseEl, toggleBtn, listEl, openByDefault = false }) {

    function open() {
      const scrollPos = window.pageYOffset;
      toggleBtn.classList.add("ux4g-accessibility-open");
      listEl.classList.remove("ux4g-accessibility-dropdown-closed");
      toggleBtn.setAttribute("aria-expanded", "true");
      requestAnimationFrame(() => {
        window.scrollTo(0, scrollPos);
      });
    }

    function close() {
      toggleBtn.classList.remove("ux4g-accessibility-open");
      listEl.classList.add("ux4g-accessibility-dropdown-closed");
      toggleBtn.setAttribute("aria-expanded", "false");
    }

    function toggle() {
      toggleBtn.classList.contains("ux4g-accessibility-open") ? close() : open();
    }

    if (openByDefault) {
      open();
    } else {
      close();
    }
    collapseEl.addEventListener("click", (e) => {
      // Avoid double toggle when the click originated from the chevron button
      if (e.target.closest(`#${toggleBtn.id}`)) return;
      toggle();
    });

    toggleBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      toggle();
    });
  }

  setupCollapse({
    collapseEl: document.getElementById("profileCollapse"),
    toggleBtn: document.getElementById("profileDropdown"),
    listEl: document.getElementById("profileList"),
    openByDefault: false,
  });

  setupCollapse({
    collapseEl: document.getElementById("colorCollapse"),
    toggleBtn: document.getElementById("colorAdjustmentDropdown"),
    listEl: document.getElementById("colorAdjustmentList"),
    openByDefault: true,
  });

  setupCollapse({
    collapseEl: document.getElementById("contentCollapse"),
    toggleBtn: document.getElementById("contentDropdown"),
    listEl: document.getElementById("contentList"),
    openByDefault: true,
  });

  setupCollapse({
    collapseEl: document.getElementById("orientationCollapse"),
    toggleBtn: document.getElementById("orientationDropdown"),
    listEl: document.getElementById("orientationList"),
    openByDefault: true,
  });

  ux4gOnReady(function () {
    const FEATURE_DESCRIPTIONS = {
      "Bigger Text":
        "Enlarges text for better readability and visibility. ",
      "Text Spacing": "Adds extra space between letters and words for clarity.",
      "Line Height":
        "Increases space between lines of text for easier reading.",
      "Dyslexia Friendly":
        "Uses readable fonts and spacing for dyslexic users.",
      "Focus Mode":
        "Light Up selected section on page while hovering.",
      "Low Saturate": "Decrease color intensity and contrast for visual comfort.",
      "High Saturate": "Increase color intensity and contrast for visual comfort.",
      "Monochrome": "Converts interface colors into grayscale for visual comfort.",
      "Dark Mode": "Switches between light and dark themes for flexibility.",
      "Invert Colors": "Reverses on-screen colors for higher visual contrast.",
      "Highlight Links":
        "Clearly emphasizes all clickable links for easy access.",
      "Screen Reader":
        "Reads digital content aloud for accessibility support.",
      "Cursor Size": "Enlarges cursor size for better visibility and tracking.",
      "Hide Images": "Removes distracting visuals for focused content reading.",
      "Pause Animation":
        "Stops moving or blinking elements for better concentration.",
      "Text Magnify":
        "Displays enlarged text on hover for improved readability.",
      "Reading Guides": "Guiding lines that help you follow text easily.",
      "Voice Support":
        "Enables simple voice-based website navigation controls.",
      Dictionary: "Get instant meanings and pronunciation for selected words.",
    };

    document.querySelectorAll(".ux4g-accessibility-uwaw-features__item__i").forEach((button) => {
      if (button.querySelector(".ux4g-accessibility-uwaw-feature-desc")) return;

      const nameEl = button.querySelector(".ux4g-accessibility-uwaw-features__item__name");
      if (!nameEl) return;

      const label = nameEl.textContent.trim();
      const desc = FEATURE_DESCRIPTIONS[label];
      if (!desc) return;

      const descEl = document.createElement("span");
      descEl.className = "ux4g-accessibility-uwaw-feature-desc";
      descEl.innerHTML = `<span class="ux4g-accessibility-uwaw-feature-desc-title">${label}</span><span class="uwaw-feature-desc-text">${desc}</span>`;

      button.insertBefore(descEl, button.firstChild);
    });
  });

  function enableDarkMode() {
    clearSaturationStates();
    document.body.classList.add("ux4g-accessibility-dark-mode");
    document.getElementById("featureItem-ht-dark")?.classList.add("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-ht-dark");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-dark-mode");
    if (toggle) toggle.checked = true;
    document.getElementById("toggle-dark-mode")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-dark-mode-active");
    saveSettings();
  }

  function disableDarkMode() {
    document.body.classList.remove("ux4g-accessibility-dark-mode");
    document.getElementById("featureItem-ht-dark")?.classList.remove("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-ht-dark");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-dark-mode");
    if (toggle) toggle.checked = false;
    document.getElementById("toggle-dark-mode")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-dark-mode-active");
    saveSettings();
  }

  function toggleDarkMode() {
    const isActive = document.body.classList.contains("ux4g-accessibility-dark-mode");
    if (isActive) {
      disableDarkMode();
    } else {
      enableDarkMode();
    }
  }

  ux4gOnReady(function () {
    const darkBtn = document.getElementById("dark-btn");
    const toggle = document.getElementById("toggle-dark-mode");
    if (document.body.classList.contains("ux4g-accessibility-dark-mode")) {
      enableDarkMode();
    } else {
      disableDarkMode();
    }
    if (darkBtn) {
      darkBtn.addEventListener("click", toggleDarkMode);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableDarkMode();
        } else {
          disableDarkMode();
        }
      });
    }
  });

  function enableInvertColors() {
    clearSaturationStates();
    document.documentElement.classList.add("ux4g-accessibility-invert-colors");
    document.getElementById("featureItem-ic")?.classList.add("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-ic");
    if (tickIcon) tickIcon.style.display = "inline-flex";

    const toggle = document.getElementById("toggle-invert-colors");
    if (toggle) toggle.checked = true;

    document.getElementById("toggle-invert-colors")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-invert-color-active");

    saveSettings();
  }

  function disableInvertColors() {
    document.documentElement.classList.remove("ux4g-accessibility-invert-colors");
    document.getElementById("featureItem-ic")?.classList.remove("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-ic");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-invert-colors");
    if (toggle) toggle.checked = false;
    document.getElementById("toggle-invert-colors")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-invert-color-active");

    saveSettings();
  }

  function toggleInvertColors() {
    const isActive = document.documentElement.classList.contains(
      "ux4g-accessibility-invert-colors",
    );
    if (isActive) {
      disableInvertColors();
    } else {
      enableInvertColors();
    }
  }

  ux4gOnReady(function () {
    const invertBtn = document.getElementById("btn-invert");
    const toggle = document.getElementById("toggle-invert-colors");
    if (document.documentElement.classList.contains("ux4g-accessibility-invert-colors")) {
      enableInvertColors();
    } else {
      disableInvertColors();
    }
    if (invertBtn) {
      invertBtn.addEventListener("click", toggleInvertColors);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableInvertColors();
        } else {
          disableInvertColors();
        }
      });
    }
  });

  function toggleMonochrome() {
    const isActive = document.documentElement.classList.contains("ux4g-accessibility-saturate-desaturate");
    isActive ? disableSaturation() : enableMonochrome();
  }

  function enableMonochrome() {
    clearSaturationStates();
    document.documentElement.classList.add("ux4g-accessibility-saturate-desaturate");
    document.getElementById("featureItem-saturate-mono")?.classList.add("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-saturate-mono");
    if (tick) tick.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-monochrome");
    if (toggle) toggle.checked = true;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-monochrome-active");
    saturateCount = 3;
    saveSettings();
  }

  function toggleHighSaturate() {
    const isActive = document.documentElement.classList.contains("ux4g-accessibility-saturate-high");
    isActive ? disableSaturation() : enableHighSaturate();
  }

  function enableHighSaturate() {
    clearSaturationStates();
    document.documentElement.classList.add("ux4g-accessibility-saturate-high");
    document.getElementById("featureItem-saturate-high")?.classList.add("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-saturate-high");
    if (tick) tick.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-high-saturate");
    if (toggle) toggle.checked = true;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-high-saturate-active");
    saturateCount = 2;
    saveSettings();
  }

  function toggleLowSaturate() {
    const isActive = document.documentElement.classList.contains("ux4g-accessibility-saturate-low");
    isActive ? disableSaturation() : enableLowSaturate();
  }

  function enableLowSaturate() {
    clearSaturationStates();
    document.documentElement.classList.add("ux4g-accessibility-saturate-low");
    document.getElementById("featureItem-saturate-low")?.classList.add("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-saturate-low");
    if (tick) tick.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-low-saturate");
    if (toggle) toggle.checked = true;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-low-saturate-active");
    saturateCount = 1;
    saveSettings();
  }

  function clearSaturationStates() {
    document.body.classList.remove("ux4g-accessibility-dark-mode");
    document.getElementById("featureItem-ht-dark")?.classList.remove("ux4g-accessibility-feature-active");
    const darkTick = document.getElementById("tickIcon-ht-dark");
    if (darkTick) darkTick.style.display = "none";
    const darkToggle = document.getElementById("toggle-dark-mode");
    if (darkToggle) darkToggle.checked = false;
    darkToggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-dark-mode-active");

    document.documentElement.classList.remove("ux4g-accessibility-invert-colors");
    document.getElementById("featureItem-ic")?.classList.remove("ux4g-accessibility-feature-active");
    const invertTick = document.getElementById("tickIcon-ic");
    if (invertTick) invertTick.style.display = "none";
    const invertToggle = document.getElementById("toggle-invert-colors");
    if (invertToggle) invertToggle.checked = false;
    invertToggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-invert-color-active");

    document.documentElement.classList.remove("ux4g-accessibility-saturate-desaturate", "ux4g-accessibility-saturate-high", "ux4g-accessibility-saturate-low");

    [
      { feature: "featureItem-saturate-mono", tick: "tickIcon-saturate-mono" },
      { feature: "featureItem-saturate-high", tick: "tickIcon-saturate-high" },
      { feature: "featureItem-saturate-low", tick: "tickIcon-saturate-low" },
    ].forEach(({ feature, tick }) => {
      document.getElementById(feature)?.classList.remove("ux4g-accessibility-feature-active");
      const t = document.getElementById(tick);
      if (t) t.style.display = "none";
    });

    document
      .querySelectorAll(".ux4g-accessibility-main__wrapper.ux4g-accessibility-monochrome-active, .ux4g-accessibility-main__wrapper.ux4g-accessibility-high-saturate-active, .ux4g-accessibility-main__wrapper.ux4g-accessibility-low-saturate-active")
      .forEach((el) =>
        el.classList.remove("ux4g-accessibility-monochrome-active", "ux4g-accessibility-high-saturate-active", "ux4g-accessibility-low-saturate-active"));

    ["toggle-monochrome", "toggle-high-saturate", "toggle-low-saturate"].forEach((id) => {
      const toggle = document.getElementById(id);
      if (toggle) toggle.checked = false;
    });
    saturateCount = 0;
  }

  function disableSaturation() {
    clearSaturationStates();
    saveSettings();
  }

  ux4gOnReady(function () {
    document.getElementById("btn-saturate-mono")?.addEventListener("click", toggleMonochrome);
    document.getElementById("btn-saturate-high")?.addEventListener("click", toggleHighSaturate);
    document.getElementById("btn-saturate-low")?.addEventListener("click", toggleLowSaturate);
    document.getElementById("toggle-monochrome")?.addEventListener("change", function () {
      this.checked ? enableMonochrome() : disableSaturation();
    });
    document.getElementById("toggle-high-saturate")?.addEventListener("change", function () {
      this.checked ? enableHighSaturate() : disableSaturation();
    });
    document.getElementById("toggle-low-saturate")?.addEventListener("change", function () {
      this.checked ? enableLowSaturate() : disableSaturation();
    });
  });

  function enableTextMagnify() {
    document.body.classList.add("ux4g-accessibility-text-magnify");
    document.getElementById("featureItem-magnify")?.classList.add("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-magnify");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-text-magnify");
    if (toggle) toggle.checked = true;
    const button = document.getElementById("btn-magnify");
    if (button) button.setAttribute("aria-pressed", "true");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-magnify-active");
    saveSettings();
  }

  function disableTextMagnify() {
    document.body.classList.remove("ux4g-accessibility-text-magnify");

    document.getElementById("featureItem-magnify")?.classList.remove("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-magnify");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-text-magnify");
    if (toggle) toggle.checked = false;
    const button = document.getElementById("btn-magnify");
    if (button) button.setAttribute("aria-pressed", "false");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-magnify-active");
    saveSettings();
  }

  function textZoomMagnify() {
    const isActive = document.body.classList.contains("ux4g-accessibility-text-magnify");
    if (isActive) {
      disableTextMagnify();
    } else {
      enableTextMagnify();
    }
  }

  ux4gOnReady(function () {
    const magnifyBtn = document.getElementById("btn-magnify");
    const toggle = document.getElementById("toggle-text-magnify");
    if (document.body.classList.contains("ux4g-accessibility-text-magnify")) {
      enableTextMagnify();
    } else {
      disableTextMagnify();
    }
    if (magnifyBtn) {
      magnifyBtn.addEventListener("click", textZoomMagnify);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableTextMagnify();
        } else {
          disableTextMagnify();
        }
      });
    }
  });

  (function () {
    const magnifier = document.createElement("div");
    magnifier.className = "ux4g-accessibility-uwaw-text-magnifier";
    magnifier.setAttribute("data-uwaw-ui", "true");
    document.body.appendChild(magnifier);

    function isMagnifyEnabled() {
      return document.body.classList.contains("ux4g-accessibility-text-magnify");
    }
    function hideMagnifier() {
      magnifier.style.display = "none";
    }
    function handleMove(clientX, clientY) {
      if (!isMagnifyEnabled()) {
        hideMagnifier();
        return;
      }
      const elUnderCursor = document.elementFromPoint(clientX, clientY);
      if (!elUnderCursor) {
        hideMagnifier();
        return;
      }
      if (
        elUnderCursor.closest("#uw-main") ||
        elUnderCursor.closest("[data-uwaw-ui]")
      ) {
        hideMagnifier();
        return;
      }
      let range = null;
      if ("caretPositionFromPoint" in document) {
        const pos = document.caretPositionFromPoint(clientX, clientY);
        if (pos && pos.offsetNode) {
          range = document.createRange();
          range.setStart(pos.offsetNode, pos.offset);
        }
      } else if ("caretRangeFromPoint" in document) {
        range = document.caretRangeFromPoint(clientX, clientY);
      }

      if (!range) return hideMagnifier();

      let magnifyText = "";

      if (range.startContainer?.nodeType === Node.TEXT_NODE) {
        magnifyText = range.startContainer.textContent.trim();
      }

      if (!magnifyText) {
        const hoveredEl = document.elementFromPoint(clientX, clientY);
        if (hoveredEl?.tagName === "IMG") {
          magnifyText =
            hoveredEl.alt ||
            hoveredEl.getAttribute("aria-label") ||
            hoveredEl.title ||
            "";
        }
      }

      if (!magnifyText) return hideMagnifier();

      magnifier.textContent = magnifyText;
      magnifier.style.display = "block";

      requestAnimationFrame(() => {
        const rect = magnifier.getBoundingClientRect();

        const vv = window.visualViewport;
        const vw = vv ? vv.width : window.innerWidth;
        const vh = vv ? vv.height : window.innerHeight;
        const offsetLeft = vv ? vv.offsetLeft : 0;
        const offsetTop = vv ? vv.offsetTop : 0;

        const margin = 12;

        let x = clientX + 24;
        let y = clientY + 28;

        if (x + rect.width > vw + offsetLeft - margin) {
          x = vw + offsetLeft - rect.width - margin;
        }

        if (x < offsetLeft + margin) {
          x = offsetLeft + margin;
        }

        if (y + rect.height > vh + offsetTop - margin) {
          y = clientY - rect.height - 28;
        }

        if (y < offsetTop + margin) {
          y = offsetTop + margin;
        }

        magnifier.style.left = `${x}px`;
        magnifier.style.top = `${y}px`;
      });
    }

    document.addEventListener("mousemove", (e) => {
      handleMove(e.clientX, e.clientY);
    });

    document.addEventListener("touchmove", (e) => {
      const touch = e.touches[0];
      if (touch) handleMove(touch.clientX, touch.clientY);
    }, { passive: true });

    document.addEventListener("touchstart", (e) => {
      const touch = e.touches[0];
      if (touch) handleMove(touch.clientX, touch.clientY);
    }, { passive: true });

    document.addEventListener("mouseleave", hideMagnifier);
    document.addEventListener("touchend", hideMagnifier);
  })();

  function applyTextSettings(direction = "+") {
    let elements = document.querySelectorAll("body > *:not(.ux4g-accessibility-uwaw):not([data-uwaw-ui])");
    elements.forEach((el) => {
      let currentZoom = parseFloat(el.style.zoom) || 1;
      let newZoom =
        direction === "+"
          ? (currentZoom + 0.1).toFixed(2)
          : Math.max(0.1, currentZoom - 0.1).toFixed(2);

      el.setAttribute("style", `zoom: ${newZoom} !important;`);
    });
  }

  function toggleWrapperClassFromButton(button, className, add = true) {
    const wrapper = button
      ?.closest(".ux4g-accessibility-setting-row")
      ?.querySelector(".ux4g-accessibility-main__wrapper");

    if (!wrapper) return;

    wrapper.classList.toggle(className, add);
  }

  function adjustFontSize(data) {
    if (data === "+1") {
      fontSizeCount = (fontSizeCount + 1) % 5;
      applyTextSettings("+");
    } else {
      fontSizeCount = 0
      applyTextSettings("-");
    }

    const button = document.getElementById("featureItem");
    const tickIcon = document.getElementById("tickIcon");
    const fontCheck = document.getElementById("featureSteps");

    button.classList.add("ux4g-accessibility-feature-active");
    saveSettings();
    if (fontSizeCount === 0) {
      button.classList.remove("ux4g-accessibility-feature-active");
      tickIcon.style.display = "none";
      fontCheck.classList.remove("ux4g-accessibility-featureSteps-visible");

      document
        .querySelectorAll("body > *:not(.ux4g-accessibility-uwaw)")
        .forEach((el) => (el.style.zoom = 1));

      fontSizeSpans.forEach((s) => s.classList.remove("ux4g-accessibility-active"));
    } else {
      tickIcon.style.display = "inline-flex";
      fontCheck.classList.add("ux4g-accessibility-featureSteps-visible");

      fontSizeSpans.forEach((s, i) =>
        s.classList.toggle("ux4g-accessibility-active", i < fontSizeCount),
      );
    }
    syncNewUIState();
    syncListBiggerTextSteps()
  }

  function syncNewUIState() {
    const uiBigger = document.getElementById("ui-bigger");
    if (fontSizeCount === 0) {
      toggleWrapperClassFromButton(uiBigger, "ux4g-accessibility-bigger-text-active", false);
      isIncreasing = true;
      return;
    }

    uiBigger?.classList.add("ux4g-accessibility-active");
    toggleWrapperClassFromButton(uiBigger, "ux4g-accessibility-bigger-text-active", true);
  }

  function handleNewBiggerClick() {
    if (fontSizeCount === 0) {
      isIncreasing = true;
    }

    if (isIncreasing) {
      if (fontSizeCount < 4) {
        adjustFontSize("+1");
      }
      if (fontSizeCount === 4) {
        isIncreasing = false;
      }
    } else {
      if (fontSizeCount > 0) {
        adjustFontSize("-1");
      }
      if (fontSizeCount === 0) {
        isIncreasing = true;
      }
    }
  }

  function syncListBiggerTextSteps() {
    const listSteps = document.querySelector(".ux4g-accessibility-steper-list");
    if (!listSteps) return;
    const steps = listSteps.querySelectorAll(".step");
    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";
    if (fontSizeCount === 0) {
      listSteps.classList.remove(visibleClass);
      steps.forEach(step => step.classList.remove(activeClass));
      return;
    }
    listSteps.classList.add(visibleClass);
    steps.forEach((step, i) => {
      step.classList.toggle(activeClass, i < fontSizeCount);
    });
  }

  ux4gOnReady(function () {
    document
      .getElementById("btn-s9")
      ?.addEventListener("click", () => adjustFontSize("+1"));
    document
      .getElementById("ui-bigger")
      ?.addEventListener("click", handleNewBiggerClick);
    syncNewUIState();
  });

  function adjustLineHeight() {
    const button = document.getElementById("featureItem-lh");
    button.classList.add("ux4g-accessibility-feature-active");
    lineHeightCount = (lineHeightCount + 1) % 5;

    if (lineHeightCount !== 0) {
      updateLineHeight();
    }
    saveSettings();
    const tickIcon = document.getElementById("tickIcon-lh");
    const lineHeightCheck = document.getElementById("featureSteps-lh");

    if (lineHeightCount === 0) {
      button.classList.remove("ux4g-accessibility-feature-active");
      tickIcon.style.display = "none";
      lineHeightCheck.classList.remove("ux4g-accessibility-featureSteps-visible");

      document.querySelectorAll(".ux4g-line-height").forEach((el) => {
        el.classList.remove("ux4g-line-height");
      });

      const existingStyle = document.getElementById("ux4g-line-height-styles");
      if (existingStyle) {
        existingStyle.remove();
      }

      lineHeightSpans.forEach((span) =>
        span.classList.remove("ux4g-accessibility-active"),
      );
    } else {
      tickIcon.style.display = "inline-flex";
      lineHeightSpans.forEach((span) => span.classList.remove("ux4g-accessibility-active"));
      lineHeightSpans.forEach((span, index) => {
        if (index <= lineHeightCount - 1) {
          span.classList.add("ux4g-accessibility-active");
        }
      });
      lineHeightCheck.classList.add("ux4g-accessibility-featureSteps-visible");
    }
    syncLineHeightUIState(lineHeightCount > 0);
    syncLineHeightListSteps()
  }

  function createLineHeightStyles() {
    const existingStyle = document.getElementById("ux4g-line-height-styles");
    if (existingStyle) {
      existingStyle.remove();
    }

    const style = document.createElement("style");
    style.id = "ux4g-line-height-styles";
    const BASE_LINE_HEIGHT = 1.2;
    const STEP = 0.3;
    const MAX_LINE_HEIGHT = 2.4;

    if (lineHeightCount > 0) {
      const rawValue = BASE_LINE_HEIGHT + lineHeightCount * STEP;
      const lineHeightValue = Math.min(
        Number(rawValue.toFixed(1)),
        MAX_LINE_HEIGHT,
      );
      style.textContent = `.ux4g-line-height {line-height: ${lineHeightValue} !important;}`;
    }

    document.head.appendChild(style);
  }

  function updateLineHeight() {
    document.querySelectorAll(".ux4g-line-height").forEach((el) => {
      el.classList.remove("ux4g-line-height");
    });

    if (lineHeightCount > 0) {
      createLineHeightStyles();
      const textElements = document.querySelectorAll(
        "p:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h1:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h2:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h3:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h4:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h5:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        h6:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        div:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        span:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        li:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        td:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui]), \
        th:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui])"
      );
      requestAnimationFrame(() => {
        textElements.forEach((el) => {
          if (el.offsetHeight === 0 || !el.textContent.trim()) return;

          el.classList.add("ux4g-line-height");
        });
      });
    } else {
      const existingStyle = document.getElementById("ux4g-line-height-styles");
      if (existingStyle) {
        existingStyle.remove();
      }
    }
  }

  function syncLineHeightUIState(isActive) {
    const toggle = document.getElementById("toggle-line-hight");
    const wrapper = toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper");
    if (isActive) {
      wrapper?.classList.add("ux4g-accessibility-line-height-active");
    } else {
      wrapper?.classList.remove("ux4g-accessibility-line-height-active");
    }
  }

  function syncLineHeightListSteps() {
    const listSteps = document.querySelector(".ux4g-accessibility-steper-list-lh");
    if (!listSteps) return;

    const steps = listSteps.querySelectorAll(".step");
    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";
    if (lineHeightCount === 0) {
      listSteps.classList.remove(visibleClass);
      steps.forEach(step => step.classList.remove(activeClass));
      return;
    }
    listSteps.classList.add(visibleClass);

    steps.forEach((step, i) => {
      step.classList.toggle(activeClass, i < lineHeightCount);
    });
  }


  ux4gOnReady(function () {
    const lineHeightBtn = document.getElementById("btn-s12");
    if (lineHeightBtn) {
      lineHeightBtn.addEventListener("click", adjustLineHeight);
    }

    const toggleLineHeight = document.getElementById("toggle-line-hight");
    if (toggleLineHeight) {
      toggleLineHeight.addEventListener("click", adjustLineHeight);
    }
  });

  function createTextSpacingStyles() {
    const existingStyle = document.getElementById("ux4g-text-spacing-styles");
    if (existingStyle) {
      existingStyle.remove();
    }

    const style = document.createElement("style");
    style.id = "ux4g-text-spacing-styles";
    if (textSpacingCount > 0) {
      style.textContent = `.ux4g-accessibility-ux4g-text-spacing {letter-spacing: ${textSpacingCount * 0.12}em !important; word-spacing: ${textSpacingCount * 0.16}em !important;}`;
    }
    document.head.appendChild(style);
  }

  function updateLetterSpacing() {
    document.querySelectorAll(".ux4g-accessibility-ux4g-text-spacing").forEach((el) => {
      el.classList.remove("ux4g-accessibility-ux4g-text-spacing");
    });

    if (textSpacingCount > 0) {
      createTextSpacingStyles();

      document.querySelectorAll("body *:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw):not([data-uwaw-ui])").forEach((el) => {
        el.classList.add("ux4g-accessibility-ux4g-text-spacing");
      });
    } else {
      const existingStyle = document.getElementById("ux4g-text-spacing-styles");
      if (existingStyle) {
        existingStyle.remove();
      }
    }
  }

  function adjustTextSpacing() {
    const button = document.getElementById("featureItem-ts");
    button.classList.add("ux4g-accessibility-feature-active");
    textSpacingCount = (textSpacingCount + 1) % 4;

    if (textSpacingCount > 0) {
      updateLetterSpacing();
    }

    saveSettings();
    const tickIcon = document.getElementById("tickIcon-ts");
    const textSpacingCheck = document.getElementById("featureSteps-ts");

    if (textSpacingCount <= 0) {
      button.classList.remove("ux4g-accessibility-feature-active");
      tickIcon.style.display = "none";
      textSpacingCheck.classList.remove("ux4g-accessibility-featureSteps-visible");

      document.querySelectorAll(".ux4g-accessibility-ux4g-text-spacing").forEach((el) => {
        el.classList.remove("ux4g-accessibility-ux4g-text-spacing");
      });

      const existingStyle = document.getElementById("ux4g-text-spacing-styles");
      if (existingStyle) {
        existingStyle.remove();
      }

      textSpacingSpans.forEach((span) =>
        span.classList.remove("ux4g-accessibility-active"),
      );
    } else {
      tickIcon.style.display = "inline-flex";
      textSpacingSpans.forEach((span) =>
        span.classList.remove("ux4g-accessibility-active"),
      );
      textSpacingSpans.forEach((span, index) => {
        if (index <= textSpacingCount - 1) {
          span.classList.add("ux4g-accessibility-active");
        }
      });
      textSpacingCheck.classList.add("ux4g-accessibility-featureSteps-visible");
    }
    syncTextSpacingUIState(textSpacingCount > 0);
    syncTextSpacingListSteps();
  }

  function syncTextSpacingUIState(isActive) {
    const settingBtn = document.getElementById("toggle-text-spacing");
    const wrapper = settingBtn?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper");
    if (isActive) {
      wrapper?.classList.add("ux4g-accessibility-text-spacing-active");
    } else {
      wrapper?.classList.remove("ux4g-accessibility-text-spacing-active");
    }
  }

  function syncTextSpacingListSteps() {
    const listSteps = document.querySelector(".ux4g-accessibility-steper-list-ts");
    if (!listSteps) return;

    const steps = listSteps.querySelectorAll(".step");
    const visibleClass = "ux4g-accessibility-featureSteps-visible";
    const activeClass = "ux4g-accessibility-active";


    if (textSpacingCount === 0) {
      listSteps.classList.remove(visibleClass);
      steps.forEach(step => step.classList.remove(activeClass));
      return;
    }
    listSteps.classList.add(visibleClass);
    steps.forEach((step, i) => {
      step.classList.toggle(activeClass, i < textSpacingCount);
    });
  }


  ux4gOnReady(function () {
    const spacingBtn = document.getElementById("btn-s13");
    if (spacingBtn) {
      spacingBtn.addEventListener("click", adjustTextSpacing);
    }

    const settingSpacingBtn = document.getElementById("toggle-text-spacing");
    if (settingSpacingBtn) {
      settingSpacingBtn.addEventListener("click", adjustTextSpacing);
    }
  });

  function enableHighlightLinks() {
    document.body.classList.add("ux4g-accessibility-highlight-links");
    const featureItem = document.getElementById("featureItem-ht");
    featureItem?.classList.add("ux4g-accessibility-feature-active");

    const tickIcon = document.getElementById("tickIcon-ht");
    if (tickIcon) tickIcon.style.display = "inline-flex";

    const toggle = document.getElementById("toggle-highlight-links");
    if (toggle) toggle.checked = true;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-highlight-active");

    const tool = document.querySelector(".ux4g-accessibility-uwaw");
    tool?.classList.remove("ux4g-accessibility-highlight-links");

    saveSettings();
  }

  function disableHighlightLinks() {
    document.body.classList.remove("ux4g-accessibility-highlight-links");
    const featureItem = document.getElementById("featureItem-ht");
    featureItem?.classList.remove("ux4g-accessibility-feature-active");

    const tickIcon = document.getElementById("tickIcon-ht");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-highlight-links");
    if (toggle) toggle.checked = false;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-highlight-active");

    saveSettings();
  }
  function toggleHighlightLinks() {
    const isActive = document.body.classList.contains(
      "ux4g-accessibility-highlight-links",
    );
    isActive ? disableHighlightLinks() : enableHighlightLinks();
  }

  ux4gOnReady(function () {
    const toggle = document.getElementById("toggle-highlight-links");
    const button = document.getElementById("btn-s10");
    if (document.body.classList.contains("ux4g-accessibility-highlight-links")) {
      enableHighlightLinks();
    } else {
      disableHighlightLinks();
    }

    if (button) {
      button.addEventListener("click", toggleHighlightLinks);
    }

    if (toggle) {
      toggle.addEventListener("change", function () {
        this.checked ? enableHighlightLinks() : disableHighlightLinks();
      });
    }
  });

  function enableDyslexiaMode() {
    document.body.classList.add("ux4g-accessibility-dyslexia-mode");
    document.getElementById("featureItem-df")?.classList.add("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-df");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-dyslexia-friendly");
    if (toggle) toggle.checked = true;
    document.getElementById("toggle-dyslexia-friendly")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-dyslexia-active");

    saveSettings();
  }

  function disableDyslexiaMode() {
    document.body.classList.remove("ux4g-accessibility-dyslexia-mode");
    document.getElementById("featureItem-df")?.classList.remove("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-df");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-dyslexia-friendly");
    if (toggle) toggle.checked = false;
    document.getElementById("toggle-dyslexia-friendly")?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-dyslexia-active");
    saveSettings();
  }

  function toggleDyslexiaMode() {
    const isActive = document.body.classList.contains("ux4g-accessibility-dyslexia-mode");
    if (isActive) {
      disableDyslexiaMode();
    } else {
      enableDyslexiaMode();
    }
  }

  ux4gOnReady(function () {
    const dyslexiaBtn = document.getElementById("btn-df");
    const toggle = document.getElementById("toggle-dyslexia-friendly");
    if (document.body.classList.contains("ux4g-accessibility-dyslexia-mode")) {
      enableDyslexiaMode();
    } else {
      disableDyslexiaMode();
    }
    if (dyslexiaBtn) {
      dyslexiaBtn.addEventListener("click", toggleDyslexiaMode);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableDyslexiaMode();
        } else {
          disableDyslexiaMode();
        }
      });
    }
  });

  function enableScreenReader() {
    const tickIcon = document.getElementById("tickIcon_sp");
    const featureItem = document.getElementById("featureItem_sp");
    const toggle = document.getElementById("toggle-screen-reader");
    featureItem?.classList.add("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    if (toggle) toggle.checked = true;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-text-to-speech-active");
    screenReader = true;
    saveSettings();
  }

  function disableScreenReader() {
    const tickIcon = document.getElementById("tickIcon_sp");
    const featureItem = document.getElementById("featureItem_sp");
    const toggle = document.getElementById("toggle-screen-reader");
    featureItem?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    if (toggle) toggle.checked = false;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-text-to-speech-active");
    screenReader = false;
    saveSettings();
    if (speechSynthesis.speaking) {
      speechSynthesis.cancel();
    }
  }

  function toggleScreenReader() {
    if (screenReader) {
      disableScreenReader();
    } else {
      enableScreenReader();
    }
  }

  ux4gOnReady(function () {
    const speakButton = document.getElementById("speak");
    const toggle = document.getElementById("toggle-screen-reader");
    if (screenReader) {
      enableScreenReader();
    } else {
      disableScreenReader();
    }
    if (speakButton) {
      speakButton.addEventListener("click", toggleScreenReader);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableScreenReader();
        } else {
          disableScreenReader();
        }
      });
    }
  });

  let recognition = null; // SpeechRecognition instance
  let isListening = false; // Indicates if mic is currently listening
  let manualStop = false; // Used to prevent auto-restart when user manually stops mic
  let lastTextElement = null; // Stores last active input/textarea for text commands
  let voiceTextTimer = null;
  let suppressListeningText = false;
  let hintInterval = null;
  let hintIndex = 0;

  function toggleVoiceUI(show) {
    const ui = document.getElementById("ux4g-accessibility-voice-support-ui");
    if (!ui) return;
    ui.classList.toggle("ux4g-accessibility-hidden", !show);
    ui.setAttribute("aria-hidden", (!show).toString());
  }

  function createVoiceUI() {
    if (document.getElementById("ux4g-accessibility-voice-support-ui")) return;
    const ui = document.createElement("div");
    ui.id = "ux4g-accessibility-voice-support-ui";
    ui.className = "ux4g-accessibility-voice-support-ui ux4g-accessibility-hidden";
    ui.setAttribute("aria-hidden", "true");
    ui.setAttribute("data-uwaw-ui", "true");

    ui.innerHTML = `
      <div class="ux4g-accessibility-voice-ui-header">
        <div class="ux4g-accessibility-voice-left">
          <!-- MIC OFF -->
          <span class="ux4g-accessibility-mic-icon ux4g-accessibility-mic-of">
          </span>
            <!-- MIC ON -->
          <span class="ux4g-accessibility-mic-icon ux4g-accessibility-mic-on ux4g-accessibility-hidden">
          </span>
          <!-- GIF ON (same slot as mic) -->
          <span class="ux4g-accessibility-mic-icon ux4g-accessibility-gif-on ux4g-accessibility-hidden">
            <span class="ux4g-accessibility-gif-outer-circle">
           <div class="ux4g-accessibility-gif-inner-circle">
              <span></span>
              <span></span>
              <span></span>
              <span></span>
            </div>
            </span>
          </span>
          <span class="ux4g-accessibility-voice-title">Turn on the mic.</span>
        </div>
        <button class="ux4g-accessibility-voice-help-btn" type="button" aria-label="Open voice navigation help">
          Need Help
        </button>
    </div>
  `;

    document.body.appendChild(ui);

    const helpBtn = ui.querySelector(".ux4g-accessibility-voice-help-btn");
    if (helpBtn) {
      helpBtn.addEventListener("click", (e) => {
        e.stopPropagation();
        e.preventDefault();
        openVoiceHelp();
      });
    }

    ui.addEventListener("click", () => {
      if (!document.body.classList.contains("ux4g-accessibility-voice-support")) return;
      if (!recognition) initVoiceRecognition();
      if (!isListening) {
        manualStop = false;
        recognition.start();
      } else {
        manualStop = true;
        recognition.stop();
      }
    });
  }

  function updateMicUI(listening, speaking = false) {
    const micOff = document.querySelector(".ux4g-accessibility-mic-of");
    const micOn = document.querySelector(".ux4g-accessibility-mic-on");
    const gifOn = document.querySelector(".ux4g-accessibility-gif-on");
    const title = document.querySelector(".ux4g-accessibility-voice-title");
    if (!micOff || !micOn || !gifOn || !title) return;
    micOff.classList.add("ux4g-accessibility-hidden");
    micOn.classList.add("ux4g-accessibility-hidden");
    gifOn.classList.add("ux4g-accessibility-hidden");

    if (!listening) {
      micOff.classList.remove("ux4g-accessibility-hidden");
      title.textContent = "Turn on the mic.";

      suppressListeningText = false;
      if (voiceTextTimer) {
        clearTimeout(voiceTextTimer);
        voiceTextTimer = null;
      }
      return;
    }
    if (speaking) {
      gifOn.classList.remove("ux4g-accessibility-hidden");
      title.textContent = "Listening...";
      return;
    }
    micOn.classList.remove("ux4g-accessibility-hidden");
    if (!suppressListeningText) {
      title.textContent = "Listening...";
    }
  }

  function normalizeCommand(text) {
    return text.toLowerCase().replace(/[^\w\s]/g, "").trim();
  }

  function getActiveTextElement() {
    if (document.activeElement && (document.activeElement.tagName === "INPUT" || document.activeElement.tagName === "TEXTAREA")) {
      return document.activeElement;
    }
    return lastTextElement;
  }

  function transformSelection(transformFn) {
    const el = getActiveTextElement();
    if (!el) return;
    el.focus();
    const { selectionStart, selectionEnd, value } = el;
    if (selectionStart === selectionEnd) return; // Do nothing if no selection
    const selected = value.slice(selectionStart, selectionEnd);
    const transformed = transformFn(selected);
    el.value = value.slice(0, selectionStart) + transformed + value.slice(selectionEnd); // Replace selected text
    el.setSelectionRange(selectionStart, selectionStart + transformed.length); // Restore cursor position
  }

  function updateVoiceText(spokenText) {
    const title = document.querySelector(".ux4g-accessibility-voice-title");
    if (!title || !isListening) return;
    suppressListeningText = true;
    const trimmedText = spokenText.length > 20 ? spokenText.slice(0, 20) + "…" : spokenText;
    title.textContent = trimmedText;
    if (voiceTextTimer) {
      clearTimeout(voiceTextTimer);
    }

    voiceTextTimer = setTimeout(() => {
      suppressListeningText = false;
      if (isListening) {
        title.textContent = "Listening...";
      }
    }, 2000);
  }

  // Shows a transient error/status message in the voice UI title (mic is off at this point)
  function updateMicHint(message) {
    const title = document.querySelector(".ux4g-accessibility-voice-title");
    if (!title) return;
    suppressListeningText = true;
    title.textContent = message;
    if (voiceTextTimer) {
      clearTimeout(voiceTextTimer);
    }

    voiceTextTimer = setTimeout(() => {
      suppressListeningText = false;
      if (!isListening) {
        title.textContent = "Turn on the mic.";
      }
    }, 4000);
  }

  function openAccessibilityWidget() {
    openPanel();
    const panel = document.getElementById("uw-main");
    if (!panel) return;
    const firstFocusable = panel.querySelector('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
    firstFocusable?.focus();
  }

  function closeAccessibilityWidget() {
    closePanel();
  }

  function openVoiceHelp() {
    window.open("https://www.ux4g.gov.in/voice-need-help", "_blank", "noopener,noreferrer");
  }

  const FOCUSABLE_SELECTOR = "a, button, input, textarea, select";
  function jumpToSection(selector) {
    const el = document.querySelector(selector);
    if (!el) return;
    el.scrollIntoView({ behavior: "auto", block: "start" });
    const focusable = el.querySelector(FOCUSABLE_SELECTOR);
    if (focusable) {
      focusable.focus({ preventScroll: true });
    }
  }

  function clearActiveInput() {
    const el = document.activeElement;
    if (!el) return;
    const isInput = el.tagName === "INPUT" || el.tagName === "TEXTAREA" || el.isContentEditable;
    if (!isInput) return;
    if (el.isContentEditable) {
      el.innerText = "";
    } else {
      el.value = "";
    }
    el.dispatchEvent(new Event("input", { bubbles: true }));
  }

  function clearSelection() {
    const active = document.activeElement;
    if (active && (active.tagName === "INPUT" || active.tagName === "TEXTAREA")) {
      const end = active.selectionEnd ?? active.value.length;
      active.setSelectionRange(end, end);
      return;
    }

    const selection = window.getSelection();
    if (selection) selection.removeAllRanges();
  }

  const COMMAND_HINTS = ["Open accessibility", "Close accessibility", "Scroll down", "Scroll to top", "Go back", "Zoom in", "Zoom out", "Select all", "Copy text", "Paste here", "Skip to content", "Go home", "Stop listening"];

  function startHintRotation() {
    const title = document.querySelector(".ux4g-accessibility-voice-title");
    if (!title) return;
    stopHintRotation();

    hintInterval = setInterval(() => {
      if (!isListening || suppressListeningText) return;
      const cmd = COMMAND_HINTS[hintIndex];
      title.textContent = `Try "${cmd}"`;
      hintIndex = (hintIndex + 1) % COMMAND_HINTS.length;
    }, 1000);
  }

  function stopHintRotation() {
    if (hintInterval) {
      clearInterval(hintInterval);
      hintInterval = null;
    }
  }

  function initVoiceRecognition() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) {
      if (typeof ANALYTICS_CONFIG !== 'undefined' && ANALYTICS_CONFIG.debug) console.warn("Speech Recognition not supported");
      return;
    }
    recognition = new SpeechRecognition();
    recognition.lang = "en-IN";
    recognition.continuous = false;
    recognition.interimResults = false;

    recognition.onstart = () => {
      isListening = true;
      updateMicUI(true, false);
      setTimeout(startHintRotation, 1000); // start after 1 sec
    };

    recognition.onspeechstart = () => {
      if (isListening) updateMicUI(true, true);
    };

    recognition.onspeechend = () => {
      if (isListening) updateMicUI(true, false);
    };

    recognition.onresult = (event) => {
      const spokenRaw = event.results[0][0].transcript;
      const spoken = normalizeCommand(spokenRaw);
      if (spoken) {
        stopHintRotation();
        updateMicUI(true, true);
        updateVoiceText(spokenRaw);
      }
      if (ANALYTICS_CONFIG && ANALYTICS_CONFIG.debug) console.log("Voice Command:", spoken);

      const COMMANDS = [
        { phrases: ["open accessibility"], action: () => { speakText("Opening accessibility"); openAccessibilityWidget(); } },
        { phrases: ["close accessibility"], action: () => { speakText("Closing accessibility"); closeAccessibilityWidget(); } },
        { phrases: ["stop listening"], action: () => { speakText("Voice control stopped"); manualStop = true; recognition.stop(); isListening = false; updateMicUI(false); } },
        { phrases: ["refresh page"], action: () => { speakText("Refreshing page"); try { recognition.stop(); } catch { } setTimeout(() => window.location.reload(), 300); } },
        { phrases: ["scroll down"], action: () => { speakText("Scrolling down"); window.scrollBy({ top: 300, behavior: "smooth" }); } },
        { phrases: ["scroll up"], action: () => { speakText("Scrolling up"); window.scrollBy({ top: -300, behavior: "smooth" }); } },
        { phrases: ["scroll to top"], action: () => { speakText("Going to top"); window.scrollTo({ top: 0, behavior: "smooth" }); } },
        { phrases: ["scroll to bottom"], action: () => { speakText("Going to bottom"); window.scrollTo({ top: document.body.scrollHeight, behavior: "smooth" }); } },
        { phrases: ["go back"], action: () => { speakText("Going back"); history.back(); } },
        { phrases: ["go home"], action: () => { speakText("Going home"); window.location.href = "/"; } },
        { phrases: ["zoom in"], action: () => { speakText("Zooming in"); const z = Number(document.body.style.zoom || 1); document.body.style.zoom = (z + .1).toFixed(1); } },
        { phrases: ["zoom out"], action: () => { speakText("Zooming out"); const z = Number(document.body.style.zoom || 1); document.body.style.zoom = Math.max(z - .1, .5).toFixed(1); } },
        { phrases: ["select all"], action: () => { speakText("Selecting all"); const s = window.getSelection(); if (!s) return; s.removeAllRanges(); const r = document.createRange(); r.selectNodeContents(document.body); s.addRange(r); } },
        { phrases: ["clear selection"], action: () => { speakText("Selection cleared"); clearSelection(); } },
        { phrases: ["copy text"], action: async () => { speakText("Copied"); const s = window.getSelection(); if (s?.toString()) await navigator.clipboard.writeText(s.toString()); } },
        { phrases: ["skip to content"], action: () => { speakText("Skipping to main content"); jumpToSection("main"); } },
        { phrases: ["skip to navigation"], action: () => { speakText("Skipping to navigation"); jumpToSection("nav"); } },
        { phrases: ["skip to footer"], action: () => { speakText("Skipping to footer"); jumpToSection("footer"); } },
        { phrases: ["enable bigger text"], action: () => { speakText("Bigger text enabled"); setFeatureUI("featureItem", "tickIcon", true, "ux4g-accessibility-bigger-text", document.documentElement); } },
        { phrases: ["disable bigger text"], action: () => { speakText("Bigger text disabled"); setFeatureUI("featureItem", "tickIcon", false, "ux4g-accessibility-bigger-text", document.documentElement); } },
        { phrases: ["enable low saturate"], action: () => { speakText("Low saturation enabled"); enableLowSaturate(); } },
        { phrases: ["disable low saturate"], action: () => { speakText("Low saturation disabled"); disableSaturation(); } },
        { phrases: ["enable high saturate"], action: () => { speakText("High saturation enabled"); enableHighSaturate(); } },
        { phrases: ["disable high saturate"], action: () => { speakText("High saturation disabled"); disableSaturation(); } },
        { phrases: ["enable monochrome"], action: () => { speakText("Monochrome enabled"); enableMonochrome(); } },
        { phrases: ["disable monochrome"], action: () => { speakText("Monochrome disabled"); disableSaturation(); } },
        { phrases: ["enable line height"], action: () => { speakText("Line height enabled"); handleLineHeightProfile(true); } },
        { phrases: ["disable line height"], action: () => { speakText("Line height disabled"); handleLineHeightProfile(false); } },
        { phrases: ["enable dyslexia mode"], action: () => { speakText("Dyslexia mode enabled"); enableDyslexiaMode(); } },
        { phrases: ["disable dyslexia mode"], action: () => { speakText("Dyslexia mode disabled"); disableDyslexiaMode(); } },
        { phrases: ["enable reading guides"], action: () => { speakText("Reading guides enabled"); enableReadingGuides(); } },
        { phrases: ["disable reading guides"], action: () => { speakText("Reading guides disabled"); disableReadingGuides(); } },
        { phrases: ["enable text magnify"], action: () => { speakText("Text magnify enabled"); enableTextMagnify(); } },
        { phrases: ["disable text magnify"], action: () => { speakText("Text magnify disabled"); disableTextMagnify(); } },
        { phrases: ["enable screen reader"], action: () => { speakText("Screen reader enabled"); enableScreenReader(); } },
        { phrases: ["disable screen reader"], action: () => { speakText("Screen reader disabled"); disableScreenReader(); } },
        { phrases: ["disable voice support"], action: () => { speakText("Voice support disabled"); disableVoiceSupport(); } },
        { phrases: ["enable highlight links"], action: () => { speakText("Highlight links enabled"); enableHighlightLinks(); } },
        { phrases: ["disable highlight links"], action: () => { speakText("Highlight links disabled"); disableHighlightLinks(); } },
        { phrases: ["pause animations", "stop animations"], action: () => { speakText("Animations paused"); enablePauseAnimation(); } },
        { phrases: ["resume animations", "start animations"], action: () => { speakText("Animations resumed"); disablePauseAnimation(); } },
        { phrases: ["enable cursor"], action: () => { speakText("Cursor size increased"); enableCursorSize(); } },
        { phrases: ["disable cursor"], action: () => { speakText("Cursor size normal"); disableCursorSize(); } },
        { phrases: ["enable hide images"], action: () => { speakText("Images hidden"); enableHideImages(); } },
        { phrases: ["disable hide images"], action: () => { speakText("Images restored"); disableHideImages(); } },
        { phrases: ["enable dictionary"], action: () => { speakText("Dictionary enabled"); enableDictionary(); } },
        { phrases: ["disable dictionary"], action: () => { speakText("Dictionary disabled"); disableDictionary(); } },
        { phrases: ["enable focus mode"], action: () => { speakText("Focus mode enabled"); applyFocusMode(true); } },
        { phrases: ["disable focus mode"], action: () => { speakText("Focus mode disabled"); applyFocusMode(false); } },
        { phrases: ["enable invert mode"], action: () => { speakText("Invert colors enabled"); enableInvertColors(); } },
        { phrases: ["disable invert mode"], action: () => { speakText("Invert colors disabled"); disableInvertColors(); } },
        { phrases: ["enable dark mode"], action: () => { speakText("Dark mode enabled"); enableDarkMode(); } },
        { phrases: ["disable dark mode"], action: () => { speakText("Dark mode disabled"); disableDarkMode(); } }
      ];

      for (const cmd of COMMANDS) {
        if (cmd.phrases.some((p) => spoken.includes(p))) {
          cmd.action();
          return;
        }
      }

      if (spoken.startsWith("type")) {
        const text = spoken.replace("type", "");
        const el = getActiveTextElement();
        if (el) el.value += text;
        return;
      }

      if (spoken.includes("lowercase that", "lowercase text")) {
        transformSelection((t) => t.toLowerCase());
        return;
      }

      if (spoken.includes("uppercase that", "uppercase text")) {
        transformSelection((t) => t.toUpperCase());
        return;
      }
      if (spoken.includes("clear input") || spoken.includes("clear text")) {
        clearActiveInput();
        return;
      }


      if (spoken.includes("capitalize that", "capitalize text")) {
        transformSelection((t) => t.replace(/\b\w/g, (c) => c.toUpperCase()));
        return;
      }

      const replaceMatch = spoken.match(/replace (.+) with (.+)/);
      if (replaceMatch) {
        const [, oldText, newText] = replaceMatch;
        const el = getActiveTextElement();
        if (el) el.value = el.value.replace(oldText, newText);
        return;
      }

      if (spoken.includes("delete selected")) {
        const el = getActiveTextElement();
        if (!el) return;

        const { selectionStart, selectionEnd, value } = el;
        if (selectionStart !== selectionEnd) {
          el.value = value.slice(0, selectionStart) + value.slice(selectionEnd);
          el.setSelectionRange(selectionStart, selectionStart);
        }
        return;
      }

      if (spoken.includes("deselect that")) {
        const el = getActiveTextElement();
        if (!el) return;

        el.focus();
        const end = el.selectionEnd ?? el.value.length;
        el.setSelectionRange(end, end);
        return;
      }

      if (ANALYTICS_CONFIG && ANALYTICS_CONFIG.debug) console.warn("No matching command:", spoken);
    };

    recognition.onend = () => {
      stopHintRotation();
      if (manualStop) {
        isListening = false;
        updateMicUI(false);
      } else {
        try {
          recognition.start();
        } catch (e) {
          isListening = false;
          updateMicUI(false);
        }
      }
    };

    recognition.onerror = (event) => {
      stopHintRotation();
      isListening = false;
      updateMicUI(false);

      console.error('[UX4G Accessibility Widget] SpeechRecognition error:', event.error);

      const micErrorMessages = {
        'not-allowed': 'Microphone access is blocked. Check your browser or site permissions.',
        'service-not-allowed': 'Speech service is unavailable — this may be blocked by network policy.',
        'no-speech': 'No speech detected. Try again.',
        'audio-capture': 'No microphone was found.',
        'network': 'Network error — speech service could not be reached.',
        'aborted': null,
      };

      const message = micErrorMessages[event.error] ?? `Voice support error: ${event.error}`;
      if (message) {
        updateMicHint(message);
      }
    };
  }

  function enableVoiceSupport() {
    const btn = document.getElementById("btn-voice-support");
    const wrapper = document.getElementById("featureItem-voice-support");
    const tickIcon = document.getElementById("tickIcon-voice");
    const toggle = document.getElementById("toggle-voice-support");

    wrapper?.classList.add("ux4g-accessibility-feature-active");
    btn?.classList.add("ux4g-accessibility-feature-active");
    btn?.setAttribute("aria-pressed", "true");

    if (tickIcon) tickIcon.style.display = "inline-flex";
    if (toggle) toggle.checked = true;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-voice-support-active");

    document.body.classList.add("ux4g-accessibility-voice-support");

    toggleVoiceUI(true);
    updateMicUI(false);

    saveSettings();
  }

  function disableVoiceSupport() {
    const btn = document.getElementById("btn-voice-support");
    const wrapper = document.getElementById("featureItem-voice-support");
    const tickIcon = document.getElementById("tickIcon-voice");
    const toggle = document.getElementById("toggle-voice-support");

    wrapper?.classList.remove("ux4g-accessibility-feature-active");
    btn?.classList.remove("ux4g-accessibility-feature-active");
    btn?.setAttribute("aria-pressed", "false");

    if (tickIcon) tickIcon.style.display = "none";
    if (toggle) toggle.checked = false;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-voice-support-active");

    document.body.classList.remove("ux4g-accessibility-voice-support");
    toggleVoiceUI(false);
    if (isListening) {
      recognition?.stop();
    }
    updateMicUI(false);
    saveSettings();
  }

  function toggleVoiceSupport() {
    const active = document.body.classList.contains("ux4g-accessibility-voice-support");

    if (active) {
      disableVoiceSupport();
    } else {
      enableVoiceSupport();
    }
  }

  ux4gOnReady(() => {
    createVoiceUI();
    const btn = document.getElementById("btn-voice-support");
    const toggle = document.getElementById("toggle-voice-support");
    if (document.body.classList.contains("ux4g-accessibility-voice-support")) {
      enableVoiceSupport();
    } else {
      disableVoiceSupport();
    }

    btn?.addEventListener("click", toggleVoiceSupport);
    toggle?.addEventListener("change", function () {
      if (this.checked) {
        enableVoiceSupport();
      } else {
        disableVoiceSupport();
      }
    });
  });

  function enableHideImages() {
    const toggle = document.getElementById("toggle-hide-images");
    const button = document.getElementById("featureItem-hi");
    const tickIcon = document.getElementById("tickIcon-hi");

    document.body.classList.add("ux4g-accessibility-hide-images");

    button?.classList.add("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    if (toggle) toggle.checked = true;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-hide-images-active");

    saveSettings();
  }

  function disableHideImages() {
    const toggle = document.getElementById("toggle-hide-images");
    const button = document.getElementById("featureItem-hi");
    const tickIcon = document.getElementById("tickIcon-hi");
    document.body.classList.remove("ux4g-accessibility-hide-images");
    button?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    if (toggle) toggle.checked = false;
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-hide-images-active");
    saveSettings();
  }

  function toggleHideImages() {
    if (document.body.classList.contains("ux4g-accessibility-hide-images")) {
      disableHideImages();
    } else {
      enableHideImages();
    }
  }

  ux4gOnReady(() => {
    const hideImagesBtn = document.getElementById("btn-s11");
    const hideImagesToggle = document.getElementById("toggle-hide-images");
    if (document.body.classList.contains("ux4g-accessibility-hide-images")) {
      enableHideImages();
    } else {
      disableHideImages();
    }
    hideImagesBtn?.addEventListener("click", toggleHideImages);
    hideImagesToggle?.addEventListener("change", function () {
      this.checked ? enableHideImages() : disableHideImages();
    });
  });

  function deactivateConflictingFeatures(activeFeature) {
    const conflicts = {
      "reading-guides": ["cursor-size"],
      "cursor-size": ["reading-guides"],
    };

    if (!conflicts[activeFeature]) return;

    conflicts[activeFeature].forEach((feature) => {
      switch (feature) {
        case "reading-guides":
          if (document.body.classList.contains("ux4g-accessibility-reading-guides")) {
            disableReadingGuides();
          }
          break;

        case "cursor-size":
          if (document.body.classList.contains("ux4g-accessibility-custom-cursor")) {
            disableCursorSize();
          }
          break;
      }
    });
  }

  function enableReadingGuides() {
    deactivateConflictingFeatures("reading-guides");
    document.body.classList.add("ux4g-accessibility-reading-guides");
    document.getElementById("featureItem-reading-guides")?.classList.add("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-read");
    if (tickIcon) tickIcon.style.display = "inline-flex";

    const toggle = document.getElementById("toggle-reading-guides");
    if (toggle) toggle.checked = true;

    const button = document.getElementById("btn-reading-guides");
    if (button) button.setAttribute("aria-pressed", "true");

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-reading-guides-active");

    saveSettings();
  }

  function disableReadingGuides() {
    document.body.classList.remove("ux4g-accessibility-reading-guides");
    document.getElementById("featureItem-reading-guides")?.classList.remove("ux4g-accessibility-feature-active");
    const tickIcon = document.getElementById("tickIcon-read");
    if (tickIcon) tickIcon.style.display = "none";
    const toggle = document.getElementById("toggle-reading-guides");
    if (toggle) toggle.checked = false;
    const button = document.getElementById("btn-reading-guides");
    if (button) button.setAttribute("aria-pressed", "false");

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-reading-guides-active");
    saveSettings();
  }

  function toggleReadingGuides() {
    const isActive = document.body.classList.contains(
      "ux4g-accessibility-reading-guides",
    );
    if (isActive) {
      disableReadingGuides();
    } else {
      enableReadingGuides();
    }
  }

  ux4gOnReady(function () {
    const btn = document.getElementById("btn-reading-guides");
    const toggle = document.getElementById("toggle-reading-guides");

    if (document.body.classList.contains("ux4g-accessibility-reading-guides")) {
      enableReadingGuides();
    } else {
      disableReadingGuides();
    }
    if (btn) {
      btn.addEventListener("click", toggleReadingGuides);
    }

    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableReadingGuides();
        } else {
          disableReadingGuides();
        }
      });
    }
  });

  (function () {
    const guide = document.createElement("div");
    guide.className = "ux4g-accessibility-uwaw-text-reading-guide";
    document.body.appendChild(guide);

    document.addEventListener("mousemove", (e) => {
      if (!document.body.classList.contains("ux4g-accessibility-reading-guides")) return;
      guide.style.top = e.clientY + "px";
      guide.style.left = e.clientX + "px";
    });
  })();

  function applyFocusMode(isActive) {
    const button = document.getElementById("featureItem-foucs");
    const tickIcon = document.getElementById("tickIcon-focus");
    const toggle = document.getElementById("toggle-focus-mode");
    adhdActive = isActive;
    if (adhdActive) {
      button.classList.add("ux4g-accessibility-feature-active");
      tickIcon.style.display = "inline-flex";
      readingMask.classList.remove("ux4g-accessibility-mask-hidden");
      readingMask.classList.add("ux4g-accessibility-mask-visible");
      document.body.classList.add("ux4g-accessibility-adhd-saturate");
      toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-focus-mode-active");
      if (toggle) toggle.checked = true;
    } else {
      button.classList.remove("ux4g-accessibility-feature-active");
      tickIcon.style.display = "none";
      readingMask.classList.add("ux4g-accessibility-mask-hidden");
      readingMask.classList.remove("ux4g-accessibility-mask-visible");
      document.body.classList.remove("ux4g-accessibility-adhd-saturate");
      toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-focus-mode-active");
      if (toggle) toggle.checked = false;
    }
    saveSettings();
  }

  function getFocusMode() {
    applyFocusMode(!adhdActive);
  }

  ux4gOnReady(function () {
    const adhdBtn = document.getElementById("btn-focus");
    const toggle = document.getElementById("toggle-focus-mode");
    if (adhdBtn) {
      adhdBtn.addEventListener("click", getFocusMode);
    }
    if (toggle) {
      toggle.addEventListener("change", function () {
        applyFocusMode(this.checked);
      });
    }
  });

  function enableCursorSize() {
    deactivateConflictingFeatures("cursor-size");
    const toggle = document.getElementById("toggle-cursor-size");
    const button = document.getElementById("featureItem-Cursor");
    const tickIcon = document.getElementById("tickIcon-cursor");

    document.body.classList.add("ux4g-accessibility-custom-cursor");

    button?.classList.add("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "inline-flex";
    if (toggle) toggle.checked = true;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-cursor-size-active");

    saveSettings();
  }

  function disableCursorSize() {
    const toggle = document.getElementById("toggle-cursor-size");
    const button = document.getElementById("featureItem-Cursor");
    const tickIcon = document.getElementById("tickIcon-cursor");

    document.body.classList.remove("ux4g-accessibility-custom-cursor");

    button?.classList.remove("ux4g-accessibility-feature-active");
    if (tickIcon) tickIcon.style.display = "none";
    if (toggle) toggle.checked = false;

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-cursor-size-active");

    saveSettings();
  }

  function toggleCursorSize() {
    if (document.body.classList.contains("ux4g-accessibility-custom-cursor")) {
      disableCursorSize();
    } else {
      enableCursorSize();
    }
  }

  ux4gOnReady(() => {
    const cursorBtn = document.getElementById("btn-cursor");
    const cursorToggle = document.getElementById("toggle-cursor-size");
    if (document.body.classList.contains("ux4g-accessibility-custom-cursor")) {
      enableCursorSize();
    } else {
      disableCursorSize();
    }
    cursorBtn?.addEventListener("click", toggleCursorSize);
    cursorToggle?.addEventListener("change", function () {
      this.checked ? enableCursorSize() : disableCursorSize();
    });
  });

  function enablePauseAnimation() {
    document.body.classList.add("ux4g-accessibility-animation-pause");
    document.getElementById("featureItem-animate")?.classList.add("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-animate");
    if (tick) tick.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-pause-animation");
    if (toggle) toggle.checked = true;
    const button = document.getElementById("btn-animation");
    if (button) button.setAttribute("aria-pressed", "true");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-pause-animation-active");
    document.querySelectorAll("video:not(.ux4g-accessibility-uwaw video):not(.ux4g-accessibility-uwaw)").forEach((video) => {
      if (!video.paused) {
        video.setAttribute("data-was-playing", "true");
        video.pause();
      }
    });

    document.querySelectorAll("audio:not(.ux4g-accessibility-uwaw audio):not(.ux4g-accessibility-uwaw)").forEach((audio) => {
      if (!audio.paused) {
        audio.setAttribute("data-was-playing", "true");
        audio.pause();
      }
    });

    saveSettings();
  }

  function disablePauseAnimation() {
    document.body.classList.remove("ux4g-accessibility-animation-pause");
    document.getElementById("featureItem-animate")?.classList.remove("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-animate");
    if (tick) tick.style.display = "none";
    const toggle = document.getElementById("toggle-pause-animation");
    if (toggle) toggle.checked = false;
    const button = document.getElementById("btn-animation");
    if (button) button.setAttribute("aria-pressed", "false");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-pause-animation-active");
    document.querySelectorAll('video[data-was-playing="true"]:not(.ux4g-accessibility-uwaw video):not(.ux4g-accessibility-uwaw)')
      .forEach((video) => {
        video.play();
        video.removeAttribute("data-was-playing");
      });

    document.querySelectorAll('audio[data-was-playing="true"]:not(.ux4g-accessibility-uwaw audio):not(.ux4g-accessibility-uwaw)')
      .forEach((audio) => {
        audio.play();
        audio.removeAttribute("data-was-playing");
      });
    saveSettings();
  }

  function togglePauseAnimation() {
    const isActive = document.body.classList.contains("ux4g-accessibility-animation-pause");

    if (isActive) {
      disablePauseAnimation();
    } else {
      enablePauseAnimation();
    }
  }

  ux4gOnReady(function () {
    const btn = document.getElementById("btn-animation");
    const toggle = document.getElementById("toggle-pause-animation");

    if (document.body.classList.contains("ux4g-accessibility-animation-pause")) {
      enablePauseAnimation();
    } else {
      disablePauseAnimation();
    }

    if (btn) {
      btn.addEventListener("click", togglePauseAnimation);
    }

    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enablePauseAnimation();
        } else {
          disablePauseAnimation();
        }
      });
    }
  });

  function enableDictionary() {
    document.body.classList.add("ux4g-accessibility-dictionary");
    document.getElementById("featureItem-dictionary")?.classList.add("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-dictionary");
    if (tick) tick.style.display = "inline-flex";
    const toggle = document.getElementById("toggle-dictionary");
    if (toggle) toggle.checked = true;
    const button = document.getElementById("btn-dictionary");
    if (button) button.setAttribute("aria-pressed", "true");

    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-dictionary-active");
    saveSettings();
  }

  function disableDictionary() {
    document.body.classList.remove("ux4g-accessibility-dictionary");
    document.getElementById("featureItem-dictionary")?.classList.remove("ux4g-accessibility-feature-active");
    const tick = document.getElementById("tickIcon-dictionary");
    if (tick) tick.style.display = "none";
    const toggle = document.getElementById("toggle-dictionary");
    if (toggle) toggle.checked = false;
    const button = document.getElementById("btn-dictionary");
    if (button) button.setAttribute("aria-pressed", "false");
    toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove("ux4g-accessibility-dictionary-active");
    document.getElementById("ux4g-dictionary-popup")?.classList.add("ux4g-accessibility-hidden");
    document.getElementById("ux4g-dictionary-overlay")?.classList.add("ux4g-accessibility-hidden");

    saveSettings();
  }

  function toggleDictionary() {
    const isActive = document.body.classList.contains("ux4g-accessibility-dictionary");
    if (isActive) {
      disableDictionary();
    } else {
      enableDictionary();
    }
  }

  ux4gOnReady(function () {
    const btn = document.getElementById("btn-dictionary");
    const toggle = document.getElementById("toggle-dictionary");

    if (document.body.classList.contains("ux4g-accessibility-dictionary")) {
      enableDictionary();
    } else {
      disableDictionary();
    }

    if (btn) {
      btn.addEventListener("click", toggleDictionary);
    }

    if (toggle) {
      toggle.addEventListener("change", function () {
        if (this.checked) {
          enableDictionary();
        } else {
          disableDictionary();
        }
      });
    }
  });

  (function () {
    const dictHTML = `
  <div id="ux4g-dictionary-overlay" class="ux4g-accessibility-dict-overlay ux4g-accessibility-hidden" style="display: none !important;"></div>
    <div id="ux4g-dictionary-popup" class="ux4g-accessibility-dict-popup ux4g-accessibility-hidden" style="display: none !important;">
      <div class="ux4g-accessibility-dict-header">
        <div class="ux4g-accessibility-dict-header-left">
          <svg class="ux4g-accessibility-dict-header-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960" width="24" height="24"
            fill="#1f1f1f">
            <path
              d="M240-60.78q-58.01 0-98.61-40.44-40.61-40.44-40.61-98.21v-558.31q0-58.95 41.27-100.21 41.26-41.27 100.21-41.27h436.61v658.09H240q-16.52 0-27.69 11.5-11.18 11.5-11.18 28.5t11.18 28.5q11.17 11.5 27.69 11.5h518.87v-658.09h100.35v758.44H240Zm0-277.87h338.52v-460.22H242.26q-17 0-29.06 12.07-12.07 12.06-12.07 29.06v424.96q9.61-2.52 18.74-4.2 9.13-1.67 20.13-1.67ZM254.17-420h59.87l20.92-60.13h109.6L465.04-420h61L423.3-700h-66.95L254.17-420Zm98.18-112 35.35-104.7h3.13L426.74-532h-74.39ZM201.13-332.78v-466.09 466.09Z" />
          </svg>
          <span class="ux4g-accessibility-dict-header-title">Dictionary</span>
        </div>
        <button id="dict-close" class="ux4g-accessibility-dict-close-outline" type="button">✕</button>
      </div>
      <div class="ux4g-accessibility-dict-inner">
        <!-- SEARCH -->
        <div class="ux4g-accessibility-dict-search">
          <input id="dict-input" type="text" placeholder="Search definition..." />
          <button id="dict-search-btn" class="ux4g-accessibility-dict-search-icon" type="button">
          </button>
        </div>
        <!-- RESULT AREA -->
        <div id="dict-content"></div>
        <!-- FOOTER -->
        <div class="ux4g-accessibility-dict-footer"  id="dict-footer">
          <div class="ux4g-accessibility-dict-page-controls">
            <button id="dict-prev" type="button" class="ux4g-accessibility-dict-page-btn"><svg xmlns="http://www.w3.org/2000/svg" height="16px"
                viewBox="0 -960 960 960" width="16px" fill="#1f1f1f">
                <path d="M418.09-61.91 0-480l418.09-418.09L507.18-809l-329 329 329 329-89.09 89.09Z" />
              </svg></button>
            <span id="dict-page-info" class="ux4g-accessibility-page-info"></span>
            <button id="dict-next" type="button" class="ux4g-accessibility-dict-page-btn"><svg xmlns="http://www.w3.org/2000/svg" height="16px"
                viewBox="0 -960 960 960" width="16px" fill="#1f1f1f">
                <path d="M321-61.91 231.91-151l329-329-329-329L321-898.09 739.09-480 321-61.91Z" />
              </svg></button>
          </div>
        </div>
      </div>
  </div>`;

    document.body.insertAdjacentHTML("beforeend", dictHTML);
    const popup = document.getElementById("ux4g-dictionary-popup");
    const overlay = document.getElementById("ux4g-dictionary-overlay");
    const closeBtn = document.getElementById("dict-close");
    const input = document.getElementById("dict-input");
    const searchBtn = document.getElementById("dict-search-btn");
    const content = document.getElementById("dict-content");
    const prevBtn = document.getElementById("dict-prev");
    const nextBtn = document.getElementById("dict-next");
    const pageInfo = document.getElementById("dict-page-info");

    let results = [];
    let page = 0;

    function render() {
      const footer = document.getElementById("ux4g-accessibility-dict-footer");
      if (!results.length) {
        content.innerHTML = dictNotFoundHTML; // hardcoded/safe
        pageInfo.textContent = "";
        footer.style.display = "none";
        return;
      }
      const entry = results[page];

      content.textContent = '';

      const dictLine = document.createElement('div');
      dictLine.className = 'ux4g-accessibility-dict-line';

      const strongWord = document.createElement('strong');
      strongWord.textContent = entry.word; // Safely escapes HTML

      const strongPOS = document.createElement('strong');
      strongPOS.textContent = ` (${entry.partOfSpeech})`; // Safely escapes HTML

      dictLine.appendChild(strongWord);
      dictLine.appendChild(strongPOS);
      dictLine.append(': ');
      dictLine.append(entry.definition); // Safely appends as text

      content.appendChild(dictLine);

      pageInfo.textContent = `${page + 1} of ${results.length}`;
      footer.style.display = results.length > 1 ? "flex" : "none";
    }

    const dictLoaderHTML = `
      <div class="ux4g-accessibility-dict-loader">
        <div class="ux4g-accessibility-dict-spinner"></div>
        <p class="ux4g-accessibility-p-txt">Please wait while we get that definition for you…</p>
      </div>`;

    const dictNotFoundHTML = `
      <div class="ux4g-accessibility-dict-loader">
        <p class="ux4g-accessibility-p-txt">We couldn't find a definition for that word<br/>
        Try another word.</p>
      </div>`;

    // Shown when the dictionary service itself can't be reached (network down,
    // proxy unreachable, timeout, or a 5xx from the server) — not the same as a
    // word simply having no definition.
    const dictUnavailableHTML = `
      <div class="ux4g-accessibility-dict-loader">
        <p class="ux4g-accessibility-p-txt">The dictionary service is currently unavailable.<br/>
        Please check your connection and try again in a moment.</p>
        <button type="button" id="ux4g-dict-retry" class="ux4g-accessibility-dict-retry-btn">Retry</button>
      </div>`;

    function wait(ms) {
      return new Promise((r) => setTimeout(r, ms));
    }

    // Distinguish "no definition" from "service unreachable" so we can show the
    // right message. Thrown errors carry a `kind` so the caller can branch.
    async function fetchDefinition(word) {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 10000);
      let res;
      try {
        res = await fetch(
          `https://cdn.ux4g.gov.in/api/dictionary/${encodeURIComponent(word)}`,
          { signal: controller.signal },
        );
      } catch (networkErr) {
        // fetch rejects on network failure, DNS failure, CORS block, or abort/timeout
        clearTimeout(timeoutId);
        const err = new Error("dictionary service unreachable");
        err.kind = "unavailable";
        throw err;
      }
      clearTimeout(timeoutId);

      // 404 => the word has no definition (upstream "No Definitions Found").
      if (res.status === 404) {
        const err = new Error("no definition found");
        err.kind = "notfound";
        throw err;
      }

      // Any other non-2xx (5xx from our proxy, 429 rate limit, etc.) => service problem.
      if (!res.ok) {
        const err = new Error("dictionary service error: " + res.status);
        err.kind = "unavailable";
        throw err;
      }

      let data;
      try {
        data = await res.json();
      } catch (parseErr) {
        const err = new Error("invalid dictionary response");
        err.kind = "unavailable";
        throw err;
      }

      // A 200 that isn't the expected array shape means no usable definition.
      if (!Array.isArray(data) || !data.length || !data[0].meanings) {
        const err = new Error("no definition found");
        err.kind = "notfound";
        throw err;
      }
      return data;
    }

    async function lookup(word) {
      if (!word) return;
      popup.classList.remove("ux4g-accessibility-hidden");
      overlay.classList.remove("ux4g-accessibility-hidden");
      input.value = word;
      content.innerHTML = dictLoaderHTML;
      const start = Date.now();
      try {
        const data = await fetchDefinition(word);
        const meanings = data[0].meanings || [];
        meanings.sort((a, b) =>
          (a.partOfSpeech || "").localeCompare(b.partOfSpeech || ""),
        );
        results = meanings.flatMap((m) =>
          m.definitions.map((d) => ({
            word: data[0].word,
            partOfSpeech: m.partOfSpeech,
            definition: d.definition,
          })),
        );
        page = 0;
        // Keep loader visible at least 400ms to avoid flicker
        const elapsed = Date.now() - start;
        await wait(Math.max(0, 400 - elapsed));
        render();
      } catch (e) {
        results = [];
        page = 0;
        pageInfo.textContent = "";
        const footer = document.getElementById("ux4g-accessibility-dict-footer");
        if (footer) footer.style.display = "none";
        const elapsed = Date.now() - start;
        await wait(Math.max(0, 400 - elapsed));

        if (e && e.kind === "unavailable") {
          content.innerHTML = dictUnavailableHTML;
          // Wire up the Retry button to attempt the same lookup again.
          const retryBtn = document.getElementById("ux4g-dict-retry");
          if (retryBtn) {
            retryBtn.addEventListener("click", () => lookup(word), { once: true });
          }
        } else {
          content.innerHTML = dictNotFoundHTML;
        }
      }
    }

    searchBtn.addEventListener("click", () => lookup(input.value.trim()));
    closeBtn.addEventListener("click", () => {
      popup.classList.add("ux4g-accessibility-hidden");
      overlay.classList.add("ux4g-accessibility-hidden");
    });

    overlay.addEventListener("click", () => {
      popup.classList.add("ux4g-accessibility-hidden");
      overlay.classList.add("ux4g-accessibility-hidden");
    });

    nextBtn.addEventListener("click", () => {
      if (page < results.length - 1) {
        page++;
        render();
      }
    });

    prevBtn.addEventListener("click", () => {
      if (page > 0) {
        page--;
        render();
      }
    });

    document.addEventListener("mouseup", (e) => {
      if (e.target.closest("#ux4g-dictionary-popup")) return;
      if (!document.body.classList.contains("ux4g-accessibility-dictionary"))
        return;
      const selected = window.getSelection().toString().trim();
      if (selected) lookup(selected);
    });
  })();

  function resetSettings(keepCookie = false) {
    if (!keepCookie) {
      const cookieDomain = getCookieDomain();
      if (cookieDomain) {
        document.cookie = `${SETTINGS_KEY}=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/; domain=${cookieDomain}`;
      } else {
        document.cookie = `${SETTINGS_KEY}=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/`;
      }
    }

    speechSynthesisInstance.cancel();
    // Sargam: upstream re-assigned innerHTML on every p/h1-h6/span/li/a here to unwrap bold spans
    // that nothing in this version creates; the re-parse dropped the page's own event handlers.

    const featureResets = [
      { "toggleId": "toggle-text-magnify", "wrapperClass": "ux4g-accessibility-magnify-active", "bodyClass": "ux4g-text-magnify", "tickId": "tickIcon-magnify", "featureItemId": "featureItem-magnify" },
      { "toggleId": "toggle-dyslexia-friendly", "wrapperClass": "ux4g-accessibility-dyslexia-active", "bodyClass": "ux4g-dyslexia-mode", "tickId": "tickIcon-df", "featureItemId": "featureItem-df" },
      { "toggleId": "toggle-highlight-links", "wrapperClass": "ux4g-accessibility-highlight-active", "bodyClass": "ux4g-highlight-links", "tickId": "tickIcon-ht", "featureItemId": "featureItem-ht" },
      { "toggleId": "toggle-monochrome", "wrapperClass": "ux4g-accessibility-monochrome-active", "htmlClass": "ux4g-saturate-desaturate", "tickId": "tickIcon-saturate-mono", "featureItemId": "featureItem-saturate-mono" },
      { "toggleId": "toggle-high-saturate", "wrapperClass": "ux4g-accessibility-high-saturate-active", "htmlClass": "ux4g-saturate-high", "tickId": "tickIcon-saturate-high", "featureItemId": "featureItem-saturate-high" },
      { "toggleId": "toggle-low-saturate", "wrapperClass": "ux4g-accessibility-low-saturate-active", "htmlClass": "ux4g-saturate-low", "tickId": "tickIcon-saturate-low", "featureItemId": "featureItem-saturate-low" },
      { "toggleId": "toggle-dark-mode", "wrapperClass": "ux4g-accessibility-dark-mode-active", "bodyClass": "ux4g-dark-mode", "tickId": "tickIcon-ht-dark", "featureItemId": "featureItem-ht-dark" },
      { "toggleId": "toggle-invert-colors", "wrapperClass": "ux4g-accessibility-invert-color-active", "htmlClass": "ux4g-invert-colors", "tickId": "tickIcon-ic", "featureItemId": "featureItem-ic" },
      { "toggleId": "toggle-screen-reader", "wrapperClass": "ux4g-accessibility-text-to-speech-active", "htmlClass": "ux4g-speak", "tickId": "tickIcon_sp", "featureItemId": "featureItem_sp" },
      { "toggleId": "toggle-voice-support", "wrapperClass": "ux4g-accessibility-voice-support-active", "bodyClass": "ux4g-voice-support", "tickId": "tickIcon-voice", "featureItemId": "featureItem-voice-support" },
      { "toggleId": "toggle-hide-images", "wrapperClass": "ux4g-accessibility-hide-images-active", "bodyClass": "ux4g-hide-images", "tickId": "tickIcon-hi", "featureItemId": "featureItem-hi" },
      { "toggleId": "toggle-reading-guides", "wrapperClass": "ux4g-accessibility-reading-guides-active", "bodyClass": "ux4g-reading-guides", "tickId": "tickIcon-read", "featureItemId": "featureItem-reading-guides" },
      { "toggleId": "toggle-focus-mode", "wrapperClass": "ux4g-accessibility-focus-mode-active", "bodyClass": "ux4g-adhd-saturate", "tickId": "tickIcon-focus", "featureItemId": "featureItem-foucs" },
      { "toggleId": "toggle-cursor-size", "wrapperClass": "ux4g-accessibility-cursor-size-active", "bodyClass": "ux4g-custom-cursor", "tickId": "tickIcon-cursor", "featureItemId": "featureItem-Cursor" },
      { "toggleId": "toggle-pause-animation", "wrapperClass": "ux4g-accessibility-pause-animation-active", "bodyClass": "ux4g-animation-pause", "tickId": "tickIcon-animate", "featureItemId": "featureItem-animate" },
      { "toggleId": "toggle-dictionary", "wrapperClass": "ux4g-accessibility-dictionary-active", "bodyClass": "ux4g-dictionary", "tickId": "tickIcon-dictionary", "featureItemId": "featureItem-dictionary" }
    ];

    featureResets.forEach(({ toggleId, wrapperClass, bodyClass, htmlClass, tickId, featureItemId }) => {
      const toggle = document.getElementById(toggleId);
      if (toggle) toggle.checked = false;
      toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.remove(wrapperClass);

      if (bodyClass) {
        document.body.classList.remove(bodyClass);
      }

      if (htmlClass) {
        document.documentElement.classList.remove(htmlClass);
      }

      const tick = document.getElementById(tickId);
      if (tick) tick.style.display = "none";

      document.getElementById(featureItemId)?.classList.remove("ux4g-accessibility-feature-active");
    },
    );

    syncTextSpacingUIState(false);
    syncLineHeightUIState(false);

    resetBiggerTextFeature();
    resetLineHeightFeature();
    resetTextSpacingFeature();

    document.querySelectorAll(".ux4g-line-height").forEach((el) => {
      el.classList.remove("ux4g-line-height");
    });

    document.querySelectorAll(".ux4g-accessibility-profile-item").forEach((b) => b.classList.remove("ux4g-accessibility-active"));

    const lineHeightStyle = document.getElementById("ux4g-line-height-styles");
    if (lineHeightStyle) {
      lineHeightStyle.remove();
    }

    document.querySelectorAll(".ux4g-accessibility-ux4g-text-spacing").forEach((el) => {
      el.classList.remove("ux4g-accessibility-ux4g-text-spacing");
    });

    const textSpacingStyle = document.getElementById(
      "ux4g-text-spacing-styles",
    );
    if (textSpacingStyle) {
      textSpacingStyle.remove();
    }

    document
      .querySelectorAll("body *:not(.ux4g-accessibility-uwaw *):not(.ux4g-accessibility-uwaw)")
      .forEach((el) => {
        el.style.fontSize = "";
        el.style.lineHeight = "";
        el.style.cursor = "";
        el.style.zoom = "1";
        el.classList.remove("ux4g-accessibility-active");
        el.classList.remove("ux4g-accessibility-animation-pause");
      });

    adhdActive = false;
    document.body.classList.remove(
      "ux4g-accessibility-dark-mode",
      "ux4g-accessibility-custom-cursor",
      "ux4g-accessibility-dyslexia-mode",
      "ux4g-accessibility-highlight-links",
      "ux4g-accessibility-hide-images",
      "ux4g-accessibility-animation-pause",
      "ux4g-accessibility-saturate-low",
      "ux4g-accessibility-saturate-high",
      "ux4g-accessibility-saturate-desaturate",
      "ux4g-accessibility-adhd-saturate",
      "ux4g-accessibility-text-magnify",
      "ux4g-accessibility-reading-guides",
      "ux4g-accessibility-voice-support",
      "ux4g-accessibility-dictionary",
    );

    const dictPopup = document.getElementById("ux4g-dictionary-popup");
    const dictOverlay = document.getElementById("ux4g-dictionary-overlay");

    if (dictPopup && dictOverlay) {
      dictPopup.classList.add("ux4g-accessibility-hidden");
      dictOverlay.classList.add("ux4g-accessibility-hidden");
    }

    toggleVoiceUI(false);
    document.querySelectorAll(`[class*="${prefix}feature-active"]`).forEach((el) => el.classList.remove("ux4g-accessibility-feature-active"));

    document
      .querySelectorAll('video[data-was-playing="true"]:not(.ux4g-accessibility-uwaw video):not(.ux4g-accessibility-uwaw)')
      .forEach((video) => {
        video.play();
        video.removeAttribute("data-was-playing");
      });

    document.querySelectorAll('audio[data-was-playing="true"]:not(.ux4g-accessibility-uwaw audio):not(.ux4g-accessibility-uwaw)')
      .forEach((audio) => {
        audio.play();
        audio.removeAttribute("data-was-playing");
      });


    document.documentElement.classList.remove("ux4g-accessibility-invert-colors");
    fontSizeCount = 0;
    lineHeightCount = 0;
    textSpacingCount = 0;
    saturateCount = 0;
    screenReader = !1;
    if (!keepCookie) {
      saveSettings();
      loadSettings();
    }

    const checkboxes = document.querySelectorAll('.ux4g-accessibility-uwaw input[type="checkbox"]');
    checkboxes.forEach((checkbox) => (checkbox.checked = !1));
    document.querySelectorAll(".font-size-visible, .line-height-visible, .text-spacing-visible").forEach((el) => el.classList.remove("ux4g-accessibility-span-visible"));
    readingMask.classList.add("ux4g-accessibility-mask-hidden");
    readingMask.classList.remove("ux4g-accessibility-mask-visible");

    ["featureItem-saturate-mono", "featureItem-saturate-high", "featureItem-saturate-low"].forEach((id) => document.getElementById(id)?.classList.remove("ux4g-accessibility-feature-active"));

    ["tickIcon-saturate-mono", "tickIcon-saturate-high", "tickIcon-saturate-low"].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.style.display = "none";
    });

    document.documentElement.classList.remove("ux4g-accessibility-saturate-low", "ux4g-accessibility-saturate-high", "ux4g-accessibility-saturate-desaturate");
    saturateCount = 0;
  }

  ux4gOnReady(function () {
    const resetBtn = document.getElementById("reset-all");
    if (resetBtn) {
      resetBtn.addEventListener("click", () => resetSettings(false));
    }
  });

  function getCookie(name) {
    const value = "; " + document.cookie;
    const parts = value.split("; " + name + "=");
    if (parts.length === 2)
      return decodeURIComponent(parts.pop().split(";").shift());
  }

  function isFeatureEnabled(featureId) {
    const elContains = (cls) => document.body.classList.contains(cls) || document.documentElement.classList.contains(cls);
    switch (featureId) {
      case "low_saturate":
        return saturateCount === 1;
      case "pause_animation":
        return elContains("ux4g-accessibility-animation-pause");
      case "line_height":
        return lineHeightCount > 0;
      case "text_spacing":
        return textSpacingCount > 0;
      case "high_saturate":
        return saturateCount === 2;
      case "highlight_links":
        return elContains("ux4g-accessibility-highlight-links");
      case "text_magnify":
        return elContains("ux4g-accessibility-text-magnify");
      case "screen_reader":
        return !!screenReader;
      case "voice_support":
        return elContains("ux4g-accessibility-voice-support");
      case "monochrome":
        return saturateCount === 3;
      case "dyslexia_friendly":
        return elContains("ux4g-accessibility-dyslexia-mode");
      case "reading_guides":
        return elContains("ux4g-accessibility-reading-guides");
      case "focus_mode":
        return elContains("ux4g-accessibility-adhd-saturate");
      case "hide_images":
        return elContains("ux4g-accessibility-hide-images");
      case "dictionary":
        return elContains("ux4g-accessibility-dictionary");
      case "cursor_size":
        return elContains("ux4g-accessibility-custom-cursor");
      case "bigger_text":
        return fontSizeCount > 0;
      default:
        return false;
    }
  }

  function saveSettings() {
    if (!isApplyingProfile) {
      const activeProfileBtn = document.querySelector(".ux4g-accessibility-profile-item.ux4g-accessibility-active");
      if (activeProfileBtn) {
        const profileId = activeProfileBtn.getAttribute("data-profile");
        const features = PROFILE_FEATURE_MAP[profileId];
        if (features) {
          let anyEnabled = false;
          for (const feat of features) {
            if (isFeatureEnabled(feat)) {
              anyEnabled = true;
              break;
            }
          }
          if (!anyEnabled) {
            activeProfileBtn.classList.remove("ux4g-accessibility-active");
          }
        }
      }
    }

    const settings = {
      screenReader: screenReader,
      fontSizeCount: fontSizeCount - 1,
      lineHeightCount: lineHeightCount - 1,
      textSpacingCount: textSpacingCount - 1,
      saturateCount: saturateCount,
      highlightLinks: document.body.classList.contains(
        "ux4g-accessibility-highlight-links",
      ),
      dyslexiaMode: document.body.classList.contains("ux4g-accessibility-dyslexia-mode"),
      hideImages: document.body.classList.contains("ux4g-accessibility-hide-images"),
      darkMode: document.body.classList.contains("ux4g-accessibility-dark-mode"),
      cursorChanged: document.body.classList.contains("ux4g-accessibility-custom-cursor"),
      textMagnify: document.body.classList.contains("ux4g-accessibility-text-magnify"),
      voiceSupport: document.body.classList.contains("ux4g-accessibility-voice-support"),
      dictionary: document.body.classList.contains("ux4g-accessibility-dictionary"),
      reading__Guides: document.body.classList.contains(
        "ux4g-accessibility-reading-guides",
      ),
      invert: document.documentElement.classList.contains(
        "ux4g-accessibility-invert-colors",
      ),
      adhdFriendly: document.body.classList.contains("ux4g-accessibility-adhd-saturate"),
      pauseAnimation: document.body.classList.contains(
        "ux4g-accessibility-animation-pause",
      ),
      selectedProfile:
        document
          .querySelector(".ux4g-accessibility-profile-item.ux4g-accessibility-active")
          ?.getAttribute("data-profile") || null,
    };

    const jsonStr = JSON.stringify(settings);
    const expiryDate = new Date(
      Date.now() + 30 * 24 * 60 * 60 * 1000,
    ).toUTCString(); // 30 days

    const cookieDomain = getCookieDomain();
    if (location.protocol === "https:") {
      if (cookieDomain) {
        document.cookie = `accessibilitySettings=${encodeURIComponent(
          jsonStr,
        )}; expires=${expiryDate}; path=/; domain=${cookieDomain}; SameSite=Strict; Secure`;
      } else {
        document.cookie = `accessibilitySettings=${encodeURIComponent(
          jsonStr,
        )}; expires=${expiryDate}; path=/; SameSite=Strict; Secure`;
      }
    } else {
      if (cookieDomain) {
        document.cookie = `accessibilitySettings=${encodeURIComponent(
          jsonStr,
        )}; expires=${expiryDate}; path=/; domain=${cookieDomain}; SameSite=Strict`;
      } else {
        document.cookie = `accessibilitySettings=${encodeURIComponent(
          jsonStr,
        )}; expires=${expiryDate}; path=/; SameSite=Strict`;
      }
    }

    LOG(" Cookie saved for domain:", cookieDomain || "current domain");
  }

  function updateWidgetToggles(settings) {
    const speakOn = document.getElementById("tickIcon_sp");
    if (speakOn) {
      speakOn.style.display = settings.screenReader ? "inline-flex" : "none";
    }
    const highlightToggle = document.getElementById("tickIcon-ht");
    if (highlightToggle) {
      highlightToggle.style.display = settings.highlightLinks ? "inline-flex" : "none";
    }

    const darkModeToggle = document.getElementById("tickIcon-ht-dark");
    if (darkModeToggle) {
      darkModeToggle.style.display = settings.darkMode ? "inline-flex" : "none";
    }
    const invertToggle = document.getElementById("tickIcon-ic");
    if (invertToggle) {
      invertToggle.style.display = settings.invert ? "inline-flex" : "none";
    }
    const dyslexiaToggle = document.getElementById("tickIcon-df");
    if (dyslexiaToggle) {
      dyslexiaToggle.style.display = settings.dyslexiaMode ? "inline-flex" : "none";
    }
    const adhdToggle = document.getElementById("tickIcon-focus");
    if (adhdToggle) {
      adhdToggle.style.display = settings.adhdFriendly ? "inline-flex" : "none";
    }
    const hideImagesToggle = document.getElementById("tickIcon-hi");
    if (hideImagesToggle) {
      hideImagesToggle.style.display = settings.hideImages ? "inline-flex" : "none";
    }
    const cursorToggle = document.getElementById("tickIcon-cursor");
    if (cursorToggle) {
      cursorToggle.style.display = settings.cursorChanged ? "inline-flex" : "none";
    }

    const magnifyToggle = document.getElementById("tickIcon-magnify");
    if (magnifyToggle) {
      magnifyToggle.style.display = settings.textMagnify ? "inline-flex" : "none";
    }

    const voiceSupportToggle = document.getElementById("tickIcon-voice");
    if (voiceSupportToggle) {
      voiceSupportToggle.style.display = settings.voiceSupport ? "inline-flex" : "none";
    }

    const dictionaryToggle = document.getElementById("tickIcon-dictionary");
    if (dictionaryToggle) {
      dictionaryToggle.style.display = settings.dictionary ? "inline-flex" : "none";
    }

    const readingGuidesToggle = document.getElementById("tickIcon-read");
    if (readingGuidesToggle) {
      readingGuidesToggle.style.display = settings.reading__Guides ? "inline-flex" : "none";
    }

    const saturateToggle = document.getElementById("tickIcon-saturate");
    if (saturateToggle) {
      saturateToggle.style.display = settings.saturateCount > 0 ? "inline-flex" : "none";
    }

    const animationToggle = document.getElementById("tickIcon-animate");
    if (animationToggle) {
      animationToggle.style.display = settings.pauseAnimation ? "inline-flex" : "none";
    }

    adjustFontSize("+1");
    adjustLineHeight();
    adjustTextSpacing();
  }

  function loadSettings() {
    let settings = getCookie(SETTINGS_KEY);
    if (!settings) {
      settings = getCookie(SETTINGS_KEY);
    }

    if (settings) {
      settings = JSON.parse(settings);
      // If a profile is active, restore ONLY the profile and its features
      if (settings.selectedProfile && PROFILE_FEATURES[settings.selectedProfile]) {
        isApplyingProfile = true;
        try {
          resetSettings(true);
          const savedBtn = document.querySelector(`.ux4g-accessibility-profile-item[data-profile="${settings.selectedProfile}"]`);
          if (savedBtn) savedBtn.classList.add("ux4g-accessibility-active");
          PROFILE_FEATURES[settings.selectedProfile](true);
        } finally {
          isApplyingProfile = false;
        }
        saveSettings();
        // updateWidgetToggles is deliberately NOT called here because it unconditionally
        // increments text settings (fontSizeCount, etc.), which causes them to falsely activate.
        // PROFILE_FEATURES already handles all UI updates perfectly.
        return;
      }

      fontSizeCount = settings.fontSizeCount || 0;
      lineHeightCount = settings.lineHeightCount || 0;
      textSpacingCount = settings.textSpacingCount || 0;
      saturateCount = settings.saturateCount || 0;
      if (settings.screenReader) {
        screenReader = settings.screenReader;
        const button = document.getElementById("featureItem_sp");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem_sp");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.highlightLinks) {
        document.body.classList.add("ux4g-accessibility-highlight-links");
        const button = document.getElementById("featureItem-ht");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-ht");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.dyslexiaMode) {
        document.body.classList.add("ux4g-accessibility-dyslexia-mode");
        const button = document.getElementById("featureItem-df");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-df");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.hideImages) {
        document.body.classList.add("ux4g-accessibility-hide-images");
        const button = document.getElementById("featureItem-hi");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-hi");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.darkMode) {
        document.body.classList.add("ux4g-accessibility-dark-mode");
        const button = document.getElementById("featureItem-ht-dark");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-ht-dark");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.invert) {
        document.documentElement.classList.toggle("ux4g-accessibility-invert-colors");
        const button = document.getElementById("featureItem-ic");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-ic");
        button.classList.remove("ux4g-accessibility-feature-active");
      }
      if (settings.cursorChanged) {
        document.body.classList.add("ux4g-accessibility-custom-cursor");
        const button = document.getElementById("featureItem-Cursor");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-Cursor");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (settings.textMagnify) {
        document.body.classList.add("ux4g-accessibility-text-magnify");
        const button = document.getElementById("featureItem-magnify");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-magnify");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (settings.voiceSupport) {
        document.body.classList.add("ux4g-accessibility-voice-support");
        const button = document.getElementById("featureItem-voice-support");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-voice-support");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (settings.dictionary) {
        document.body.classList.add("ux4g-accessibility-dictionary");
        const button = document.getElementById("featureItem-dictionary");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-dictionary");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (settings.reading__Guides) {
        document.body.classList.add("ux4g-accessibility-reading-guides");
        const button = document.getElementById("featureItem-reading-guides");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        const button = document.getElementById("featureItem-reading-guides");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (settings.adhdFriendly) {
        getFocusMode();
        readingMask.classList.remove("ux4g-accessibility-mask-hidden");
        const button = document.getElementById("featureItem-foucs");
        button.classList.add("ux4g-accessibility-feature-active");
      } else {
        readingMask.classList.add("ux4g-accessibility-mask-hidden");
        const button = document.getElementById("featureItem-foucs");
        button.classList.remove("ux4g-accessibility-feature-active");
      }

      if (fontSizeCount > 0) {
        applyTextSettings();
      }

      if (lineHeightCount > 0) {
        updateLineHeight();
      }

      if (textSpacingCount > 0) {
        updateLetterSpacing();
      }

      if (saturateCount === 1) {
        document.documentElement.classList.add("ux4g-accessibility-saturate-low");
        document.getElementById("featureItem-saturate-low")?.classList.add("ux4g-accessibility-feature-active");
        document.getElementById("tickIcon-saturate-low").style.display = "inline-flex";
        const toggle = document.getElementById("toggle-low-saturate");
        if (toggle) toggle.checked = true;
        toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-low-saturate-active");
      } else if (saturateCount === 2) {
        document.documentElement.classList.add("ux4g-accessibility-saturate-high");
        document.getElementById("featureItem-saturate-high")?.classList.add("ux4g-accessibility-feature-active");
        document.getElementById("tickIcon-saturate-high").style.display = "inline-flex";
        const toggle = document.getElementById("toggle-high-saturate");
        if (toggle) toggle.checked = true;
        toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-high-saturate-active");
      } else if (saturateCount === 3) {
        document.documentElement.classList.add("ux4g-accessibility-saturate-desaturate");
        document.getElementById("featureItem-saturate-mono")?.classList.add("ux4g-accessibility-feature-active");
        document.getElementById("tickIcon-saturate-mono").style.display = "inline-flex";
        const toggle = document.getElementById("toggle-monochrome");
        if (toggle) toggle.checked = true;
        toggle?.closest(".ux4g-accessibility-setting-row")?.querySelector(".ux4g-accessibility-main__wrapper")?.classList.add("ux4g-accessibility-monochrome-active");
      }

      if (settings.pauseAnimation) {
        const button = document.getElementById("featureItem-animate");
        const tickIcon = document.getElementById("tickIcon-animate");

        if (button) button.classList.add("ux4g-accessibility-feature-active");
        if (tickIcon) tickIcon.style.display = "inline-flex";

        document.body.classList.add("ux4g-accessibility-animation-pause");

        // Delay pausing slightly to let media finish initializing
        setTimeout(() => {
          document.querySelectorAll("video:not(.ux4g-accessibility-uwaw video):not(.ux4g-accessibility-uwaw)").forEach((video) => {
            video.setAttribute("data-was-playing", "true");
            video.pause();
          });

          document.querySelectorAll("audio:not(.ux4g-accessibility-uwaw audio):not(.ux4g-accessibility-uwaw)").forEach((audio) => {
            audio.setAttribute("data-was-playing", "true");
            audio.pause();
          });
        }, 300);
      } else {
        const button = document.getElementById("featureItem-animate");
        const tickIcon = document.getElementById("tickIcon-animate");
        if (button) button.classList.remove("ux4g-accessibility-feature-active");
        if (tickIcon) tickIcon.style.display = "none";
      }
      updateWidgetToggles(settings);
    }
  }

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
      closePanel();
    }
  });

  // Sargam: the second Ctrl+F2 handler that was here is removed; with its own idea of "open"
  // it undid the first one's toggle (press after an outside-click close did nothing).

  function detectRouteChange() {
    setInterval(() => {
      let currentPath = window.location.pathname;
      if (currentPath !== lastPath) {
        speechSynthesisInstance.cancel();
        lastPath = currentPath;

        const settingsStr = getCookie(SETTINGS_KEY);
        if (settingsStr) {
          const settings = JSON.parse(settingsStr);

          if (settings.adhdFriendly && !adhdActive) {
            getFocusMode();
          }
          if (settings.lineHeightCount && settings.lineHeightCount > 0) {
            lineHeightCount = settings.lineHeightCount + 1;
            updateLineHeight();
          }

          if (settings.textSpacingCount && settings.textSpacingCount > 0) {
            textSpacingCount = settings.textSpacingCount + 1;
            updateLetterSpacing();
          }
        }
      }
    }, 1000);
  }

  'use strict';

  const UX4GAnalytics = {
    sessionId: null,
    pageLoadTime: Date.now(),
    initialized: false,

    init() {
      if (!ANALYTICS_CONFIG.enabled) {
        WARN('⚠️ Analytics is DISABLED');
        return;
      }

      if (this.initialized) {
        WARN('⚠️ Analytics already initialized');
        return;
      }

      LOG('🚀 Initializing analytics...');

      try {
        this.sessionId = sessionStorage.getItem('ux4g_session_id');
        if (!this.sessionId) {
          this.sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
          sessionStorage.setItem('ux4g_session_id', this.sessionId);
        }
        LOG('✅ Session ID:', this.sessionId);
      } catch (e) {
        if (ANALYTICS_CONFIG.debug) console.error('❌ SessionStorage error:', e);
        this.sessionId = 'sess_' + Date.now();
      }

      this.initialized = true;

      // Widget load is the only event that hits the track API
      this.trackWidgetLoad();

      LOG('✅ Analytics initialized successfully');
    },

    collectBaseData(eventType, additionalData = {}) {
      const data = {
        pathname: window.location.pathname,
        url: window.location.href,
        widgetVersion: ANALYTICS_CONFIG.widgetVersion
      };

      if (ANALYTICS_CONFIG.debug) {
        console.log('📋 Data collected:', data);
      }

      return data;
    },

    send(data) {
      if (!ANALYTICS_CONFIG.enabled) {
        WARN('⚠️ Analytics disabled, not sending');
        return;
      }

      LOG('📤 Attempting to send data to:', ANALYTICS_CONFIG.endpoint);
      LOG('📦 Payload:', JSON.stringify(data, null, 2));

      try {
        // Use Beacon API (most reliable, doesn't block page)
        if (navigator.sendBeacon) {
          const blob = new Blob([JSON.stringify(data)], {
            type: 'application/json'
          });
          const sent = navigator.sendBeacon(ANALYTICS_CONFIG.endpoint, blob);

          LOG(sent ? '✅ Beacon sent successfully' : '❌ Beacon failed');

          if (!sent) {
            if (ANALYTICS_CONFIG.debug) console.error('❌ Beacon API returned false - trying fetch fallback');
            this.sendViaFetch(data);
          }
        } else {
          WARN('⚠️ Beacon API not supported, using fetch');
          this.sendViaFetch(data);
        }
      } catch (error) {
        if (ANALYTICS_CONFIG.debug) console.error('❌ Send error:', error);
        this.sendViaFetch(data);
      }
    },

    sendViaFetch(data) {
      LOG('📤 Sending via Fetch...');

      fetch(ANALYTICS_CONFIG.endpoint, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify(data),
        keepalive: true,
        mode: 'cors'
      })
        .then(response => {
          LOG('📥 Response status:', response.status);
          LOG('📥 Response headers:', [...response.headers.entries()]);
          return response.text();
        })
        .then(text => {
          LOG('✅ Fetch successful, response:', text);
        })
        .catch(err => {
          if (ANALYTICS_CONFIG.debug) console.error('❌ Fetch error:', err);
          if (ANALYTICS_CONFIG.debug) console.error('❌ Error details:', {
            message: err.message,
            stack: err.stack
          });
        });
    },

    trackWidgetLoad() {
      LOG('📊 Tracking widget load...');
      const data = this.collectBaseData('widget_load', {
        pageLoadTime: Date.now() - this.pageLoadTime
      });
      this.send(data);
    },

    trackFeature(featureName, action = 'click') {
      LOG('🎯 Tracking feature:', featureName, action);
      const data = this.collectBaseData('feature_use', {
        feature: featureName,
        action: action
      });
      this.send(data);
    },

    trackProfile(profileId, featuresArray) {
      LOG('👤 Tracking profile:', profileId, 'Features:', featuresArray);
      const data = this.collectBaseData('profile_use', {
        profile: profileId,
        features: featuresArray,
        action: 'select'
      });
      this.send(data);
    },

  };

  LOG('⏳ Waiting for initialization...');

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      LOG('📄 DOM loaded, initializing...');
      UX4GAnalytics.init();
    });
  } else {
    LOG('📄 DOM already loaded, initializing...');
    // Small delay to ensure widget HTML is inserted first
    setTimeout(() => {
      UX4GAnalytics.init();
    }, 100);
  }

  // Expose for manual testing
  window.UX4G_Analytics = {
    track: (feature, action) => UX4GAnalytics.trackFeature(feature, action),
    trackProfile: (profileId, features) => UX4GAnalytics.trackProfile(profileId, features),
    config: ANALYTICS_CONFIG,
    test: () => {
      LOG('🧪 Running test...');
      UX4GAnalytics.trackFeature('test_feature', 'test_action');
    }
  };

  LOG('🎯 Analytics module loaded and exposed as window.UX4G_Analytics');
});

window.addEventListener("load", function () {
  document.body.classList.remove("ux4g-accessibility-accessibility-loading");
});

// The rest of the script (background-image hiding, the help/feedback form
// wiring) also touches document.body/DOM elements immediately, so it must
// wait for the DOM the same way the block above does. Without this, an
// `async` <script> placed in <head> can execute before document.body
// exists, throwing "Cannot read properties of null (reading
// 'insertAdjacentHTML')" or similar on `document.body`/getElementById
// lookups.
ux4gOnReady(function () {

function hideBackgroundImages() {
  if (!document.body.classList.contains("ux4g-accessibility-hide-images"))
    return;
  document.querySelectorAll("*:not(#uw-main):not(#uw-main *):not(.ux4g-accessibility-reading-mask-horizontal)")
    .forEach((el) => {
      const bgImage = getComputedStyle(el).backgroundImage;
      if (bgImage.includes("url(")) {
        el.dataset.origBgImage = bgImage;
        el.style.setProperty("background-image", "none", "important");
      }
    });
}

function restoreBackgroundImages() {
  document.querySelectorAll("[data-orig-bg-image]").forEach((el) => {
    el.style.backgroundImage = el.dataset.origBgImage;
    delete el.dataset.origBgImage;
  });
}

function toggleBackgroundImageHiding() {
  if (document.body.classList.contains("ux4g-accessibility-hide-images")) {
    hideBackgroundImages();
  } else {
    restoreBackgroundImages();
  }
}

ux4gOnReady(hideBackgroundImages);
new MutationObserver((mutations) => {
  if (mutations.some((m) => m.attributeName === "class")) {
    toggleBackgroundImageHiding();
  }
}).observe(document.body, { attributes: true });

const helpToggleBtn = document.getElementById("helpToggleBtn");
const helpBtnText = document.getElementById("helpBtnText");

const helpForm = document.getElementById("helpForm");
const reportIssueHeader = document.getElementById("reportIssueHeader");
if (reportIssueHeader) reportIssueHeader.style.display = "none";

const scrollContent = document.querySelector(".ux4g-accessibility-h-scroll");
const mainHeader = document.querySelector(".ux4g-accessibility-view-header");
const resetBtn = document.getElementById("reset-all");

let isHelpOpen = false;

helpToggleBtn?.addEventListener("click", function (e) {
  e.preventDefault();

  if (!isHelpOpen) {
    resetBtn.classList.add("ux4g-accessibility-hide-reset");

    scrollContent.scrollTop = 0;

    scrollContent.style.display = "none";
    mainHeader.style.display = "none";

    reportIssueHeader.style.display = "flex";
    helpForm.style.display = "block";

    setTimeout(() => {
      helpForm.scrollTop = 0;
    }, 0);

    helpBtnText.textContent = "Close";
    isHelpOpen = true;

  } else {
    resetBtn.classList.remove("ux4g-accessibility-hide-reset");
    helpForm.scrollTop = 0;

    reportIssueHeader.style.display = "none";
    helpForm.style.display = "none";

    scrollContent.style.display = "";
    mainHeader.style.display = "";

    setTimeout(() => {
      scrollContent.scrollTop = 0;
    }, 50);

    helpBtnText.textContent = "Need Help?";
    isHelpOpen = false;
  }
});

const helpFormEl = document.getElementById("helpForm");
const issueTextarea = helpFormEl ? helpFormEl.querySelector("#issueText") : null;
const count = helpFormEl ? helpFormEl.querySelector("#charCount") : null;
const submitBtn = helpFormEl ? helpFormEl.querySelector(".ux4g-accessibility-btn-submit") : null;
const emailInput = helpFormEl ? helpFormEl.querySelector("#emailInput") : null;
const checkboxes = helpFormEl ? helpFormEl.querySelectorAll(".query-checkbox") : [];
const issueError = helpFormEl ? helpFormEl.querySelector("#issueError") : null;
const otherCheckbox = helpFormEl ? helpFormEl.querySelector("#otherCheckbox") : null;

if (issueTextarea && count) {
  issueTextarea.addEventListener("input", () => {
    count.textContent = issueTextarea.value.length;
  });
}

function showToast(message) {
  const toast = document.createElement("div");
  toast.className = "ux4g-accessibility-uwaw-toast";
  toast.textContent = message;
  document.body.appendChild(toast);

  setTimeout(() => {
    toast.classList.add("ux4g-accessibility-show");
  }, 10);

  setTimeout(() => {
    toast.classList.remove("ux4g-accessibility-show");
    setTimeout(() => {
      toast.remove();
    }, 300);
  }, 3000);
}

if (submitBtn) {
  submitBtn.addEventListener("click", function (e) {
    e.preventDefault();

    if (helpFormEl) {
      helpFormEl.querySelectorAll(".dynamic-error").forEach(el => el.remove());
    }

    if (issueError) issueError.textContent = "";

    let isValid = true;

    const emailValue = emailInput ? emailInput.value.trim() : "";
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!emailValue) {
      isValid = false;
    } else if (!emailPattern.test(emailValue)) {
      isValid = false;
    }

    const isChecked = [...checkboxes].some(cb => cb.checked);
    if (!isChecked) {
      isValid = false;
    }

    const isDescriptionValid = !otherCheckbox || !otherCheckbox.checked || (issueTextarea && issueTextarea.value.trim() !== "");
    if (!isDescriptionValid) {
      isValid = false;
    }

    if (isValid) {
      submitBtn.disabled = true;
      const originalBtnText = submitBtn.textContent;
      submitBtn.textContent = "Submitting...";

      const topics = [];
      checkboxes.forEach((cb, index) => {
        if (cb.checked) {
          topics.push(index + 1);
        }
      });

      const payload = {
        email: emailValue,
        topics: topics
      };

      const descriptionVal = issueTextarea ? issueTextarea.value.trim() : "";
      if (descriptionVal) {
        payload.description = descriptionVal;
      }

      fetch('https://audit360.ux4g.gov.in/api/v2/widget-feedback', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        body: JSON.stringify(payload)
      })
        .then(response => {
          return response.json().then(data => ({ status: response.status, body: data }));
        })
        .then(({ status, body }) => {
          if (status === 201 || body.success) {
            showToast("Feedback submitted successfully!");

            if (emailInput) emailInput.value = "";
            if (issueTextarea) issueTextarea.value = "";
            if (count) count.textContent = "0";
            checkboxes.forEach(cb => {
              cb.checked = false;
            });
            if (issueError) issueError.textContent = "";
            validateForm();
          } else {
            if (issueError) {
              issueError.style.color = "red";
              issueError.textContent = body.message || "Failed to submit feedback. Please try again.";
            }
          }
        })
        .catch(error => {
          if (typeof ANALYTICS_CONFIG !== 'undefined' && ANALYTICS_CONFIG.debug) console.error("Feedback submission error:", error);
          if (issueError) {
            issueError.style.color = "red";
            issueError.textContent = "An error occurred. Please check your network connection and try again.";
          }
        })
        .finally(() => {
          submitBtn.textContent = originalBtnText;
          submitBtn.disabled = false;
          validateForm();
        });
    }
  });
}

function validateForm() {
  if (!emailInput || !submitBtn || !otherCheckbox || !issueTextarea) return;
  const emailValue = emailInput.value.trim();
  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  const isEmailValid = emailPattern.test(emailValue);
  const isCheckboxChecked = [...checkboxes].some(cb => cb.checked);
  const isDescriptionValid =
    !otherCheckbox.checked || issueTextarea.value.trim() !== "";

  checkboxes.forEach(cb => {
    const label = cb.closest("label");
    if (label) {
      label.classList.toggle("ux4g-accessibility-checked", cb.checked);
    }
  });

  submitBtn.disabled = !(
    isEmailValid &&
    isCheckboxChecked &&
    isDescriptionValid
  );
}

if (emailInput) emailInput.addEventListener("input", validateForm);

if (issueTextarea) {
  issueTextarea.addEventListener("input", () => {
    if (count) count.textContent = issueTextarea.value.length;
    if (issueError) issueError.textContent = "";
    validateForm();
  });
}

checkboxes.forEach(cb => {
  cb.addEventListener("change", validateForm);
});

});
