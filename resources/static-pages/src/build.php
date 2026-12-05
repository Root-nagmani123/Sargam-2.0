<?php
/**
 * Builds the public information pages into resources/static-pages/*.html:
 *   /support           -> support.html
 *   /deletion-account  -> deletion-account.html
 *   /privacy-policy    -> privacy-policy.html
 * The routes (PublicPageController, PrivacyPolicyController::show) serve those files as they are.
 *
 * Each output is one self-contained HTML file (CSS, icons, logo and favicon inline). A copy with
 * absolute links (https://sargam2.lbsnaa.gov.in/...) goes to standalone/, for uploading anywhere
 * on its own. Edit the sources in this folder, then run:
 *   php resources/static-pages/src/build.php
 *
 * The privacy text in page-privacy-policy.php must match resources/views/privacy_policy/_content
 * (used by Print / PDF); PrivacyPolicyPageTest fails when they drift.
 */
$src = __DIR__;
$out = dirname(__DIR__) . '/';
// standalone/*.html: the same pages with every site link pointing at the live portal, to upload anywhere.
$liveBase = 'https://sargam2.lbsnaa.gov.in';
is_dir("{$out}standalone") || mkdir("{$out}standalone");
$public = dirname(__DIR__, 3) . '/public/';

// Logo lockup (emblem + Hindi + English name), 400x95.
$logo = base64_encode(file_get_contents($public . 'admin_assets/images/logos/logo-web.png'));

// Favicon: the emblem from the high-res logo, 64x64 PNG, white made transparent.
$img = imagecreatefromjpeg($public . 'images/lbsnaa_logo.jpg');
[$sw, $sh] = [imagesx($img), imagesy($img)];
$size = 64;
$h = $size;
$w = (int) round($sw * $h / $sh);
$ico = imagecreatetruecolor($size, $size);
imagesavealpha($ico, true);
imagealphablending($ico, false);
imagefill($ico, 0, 0, imagecolorallocatealpha($ico, 0, 0, 0, 127));
$tmp = imagecreatetruecolor($w, $h);
imagecopyresampled($tmp, $img, 0, 0, 0, 0, $w, $h, $sw, $sh);
$ox = (int) (($size - $w) / 2);
for ($y = 0; $y < $h; $y++) {
    for ($x = 0; $x < $w; $x++) {
        $c = imagecolorat($tmp, $x, $y);
        $light = min(($c >> 16) & 255, ($c >> 8) & 255, $c & 255);      // 255 = white background
        $alpha = (int) round(127 * max(0, $light - 120) / 135);          // fade near-white to transparent
        imagesetpixel($ico, $x + $ox, $y, imagecolorallocatealpha($ico, 122, 36, 33, min(127, $alpha)));
    }
}
ob_start();
imagepng($ico, null, 9);
$favicon = base64_encode(ob_get_clean());

$css = file_get_contents("$src/common.css");
$sprite = file_get_contents("$src/icons.svg");

// key => [url, tab label]; the key names the source (page-<key>.php) and the output (<key>.html).
$nav = [
    'support' => ['/support', 'Support'],
    'privacy-policy' => ['/privacy-policy', 'Privacy Policy'],
    'deletion-account' => ['/deletion-account', 'Delete Account'],
];

foreach (array_keys($nav) as $key) {
    $page = [];                       // filled by the page file: title, desc, h1, lead, extraTitle, wide, css, js
    ob_start();
    include "$src/page-$key.php";
    $body = ob_get_clean();

    $tabs = '';
    foreach ($nav as $k => [$href, $label]) {
        $tabs .= '<a href="' . $href . '"' . ($k === $key ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    }
    $wrap = ! empty($page['wide']) ? 'wrap wrap--wide' : 'wrap';

    $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$page['title']}</title>
<meta name="description" content="{$page['desc']}">
<meta name="theme-color" content="#004384">
<link rel="icon" type="image/png" href="data:image/png;base64,{$favicon}">
<style>
{$css}
{$page['css']}
</style>
</head>
<body>
{$sprite}
<a class="skip-link" href="#main">Skip to main content</a>

<header class="site-header">
  <div class="gov-strip">
    <div class="{$wrap} gov-inner"><span lang="hi">भारत सरकार</span><span aria-hidden="true">|</span><span>Government of India</span></div>
  </div>
  <div class="brandbar">
    <div class="{$wrap} brandbar-inner">
      <a class="logo" href="http://www.lbsnaa.gov.in" target="_blank" rel="noopener"><img src="data:image/png;base64,{$logo}" width="400" height="95" alt="Lal Bahadur Shastri National Academy of Administration, Mussoorie"></a>
      <a class="app-badge" href="/" title="Go to SARGAM 2.0">SARGAM 2.0 <svg class="ico"><use href="#i-arrow-right"/></svg></a>
    </div>
  </div>
  <div class="titlebar">
    <div class="{$wrap}">
      <h1>{$page['h1']}</h1>
      <p class="lead">{$page['lead']}</p>
      {$page['extraTitle']}
      <nav class="page-nav" aria-label="SARGAM 2.0 information pages">{$tabs}</nav>
    </div>
  </div>
</header>

<main id="main" tabindex="-1">
  <div class="{$wrap}">
{$body}
  </div>
</main>

<footer class="site-footer">
  <div class="{$wrap} footer-grid">
    <div>
      <p class="f-name">Lal Bahadur Shastri National Academy of Administration</p>
      <p>Mussoorie – 248179, Uttarakhand<br>Government of India</p>
    </div>
    <nav class="f-links" aria-label="Footer">
      <a href="/support">Support</a>
      <a href="/privacy-policy">Privacy Policy</a>
      <a href="/deletion-account">Delete Account</a>
      <a href="http://www.lbsnaa.gov.in" target="_blank" rel="noopener">www.lbsnaa.gov.in</a>
    </nav>
  </div>
  <div class="{$wrap} f-copy">&copy; <span id="year">2026</span> Lal Bahadur Shastri National Academy of Administration, Mussoorie. All Rights Reserved.</div>
</footer>

<script>
(function () {
  document.getElementById('year').textContent = new Date().getFullYear();
})();
{$page['js']}
</script>
</body>
</html>

HTML;
    file_put_contents("$out$key.html", $html);
    echo str_pad("$key.html", 34) . strlen($html) . " bytes\n";

    // Standalone copy for uploading anywhere: site-relative links become absolute.
    $standalone = preg_replace('#\bhref="/#', 'href="' . $liveBase . '/', $html);
    file_put_contents("{$out}standalone/$key.html", $standalone);
    echo str_pad("standalone/$key.html", 34) . strlen($standalone) . " bytes\n";
}
