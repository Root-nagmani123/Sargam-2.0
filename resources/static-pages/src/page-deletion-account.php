<?php
$page = [
    'title' => 'Delete Account | SARGAM 2.0 – LBSNAA',
    'desc' => 'How to request deletion of your SARGAM 2.0 account and personal data, Lal Bahadur Shastri National Academy of Administration, Mussoorie.',
    'h1' => 'Delete Account',
    'lead' => 'Users of SARGAM 2.0 (website and mobile app) can request deletion of their account and eligible personal data. Every request is verified and reviewed by the authorised authority of LBSNAA.',
    'extraTitle' => '',
    'wide' => false,
    'js' => '',
    'css' => <<<'CSS'
  ol.steps { list-style: none; padding: 0; margin: 0 0 4px; counter-reset: step; }
  ol.steps li { counter-increment: step; position: relative; padding: 0 0 20px 52px; }
  ol.steps li:last-child { padding-bottom: 0; }
  ol.steps li::before {
    content: counter(step, decimal-leading-zero);
    position: absolute; left: 0; top: 0;
    width: 36px; height: 36px; border-radius: 50%;
    background: var(--primary); color: #fff;
    font-weight: 700; font-size: 13px;
    display: flex; align-items: center; justify-content: center;
  }
  ol.steps li:not(:last-child)::after { content: ""; position: absolute; left: 17px; top: 40px; bottom: 4px; width: 2px; background: var(--line); }
  ol.steps strong { display: block; font-size: 16px; line-height: 36px; }
  ol.steps p { margin: 0; color: var(--muted); }
  .cta { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--line); }
  .cta .muted { font-size: 13px; margin: 0; }
  .panel { border-radius: 10px; padding: 16px 18px; }
  .panel h3 { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 600; margin: 0 0 10px; }
  .panel ul { margin: 0; padding-left: 0; list-style: none; }
  .panel li { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 8px; }
  .panel li:last-child { margin-bottom: 0; }
  .panel li .ico { width: 18px; height: 18px; margin-top: 3px; }
  .panel--primary { background: var(--primary-soft); border: 1px solid #c9d9ea; }
  .panel--primary h3, .panel--primary li .ico { color: var(--primary); }
  .panel--warn { background: var(--warn-soft); border: 1px solid var(--warn-line); }
  .panel--warn h3, .panel--warn li .ico { color: #8a5b00; }
  .panels { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; }
  .contact-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin-top: 16px; }
  .contact-row > div { display: flex; gap: 12px; align-items: flex-start; background: var(--bg); border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; }
  .contact-row .ico { color: var(--primary); margin-top: 3px; }
  .contact-row .label { font-size: 12px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 0; }
  .contact-row .value { font-weight: 600; margin: 2px 0 0; word-break: break-word; }
  .contact-row .value a { text-decoration: none; }
  .contact-row .value a:hover { text-decoration: underline; }
  .contact-row .hint { font-size: 13px; color: var(--muted); margin: 2px 0 0; }
CSS,
];
?>
    <div class="note note--info" role="note">
      <svg class="ico"><use href="#i-info"/></svg>
      <p><strong>Approval is required before deletion</strong>Submitting a request does not delete your account immediately. Your login access remains active until the request is approved.</p>
    </div>

    <section class="card" aria-labelledby="steps-title">
      <h2 class="card-title" id="steps-title"><span class="badge-ico"><svg class="ico"><use href="#i-list"/></svg></span>How to request deletion</h2>
      <ol class="steps">
        <li><strong>Sign in</strong><p>Sign in to SARGAM 2.0 at <a href="https://sargam2.lbsnaa.gov.in" rel="noopener">sargam2.lbsnaa.gov.in</a> with your User ID and password.</p></li>
        <li><strong>Open Account Deletion</strong><p>Click your profile (top right) and choose <b>Account Deletion</b>, then <b>Request account deletion</b>.</p></li>
        <li><strong>Submit the request</strong><p>Enter your registered User ID, choose a reason and confirm that you have read the conditions.</p></li>
        <li><strong>Verify your identity</strong><p>Enter the 6-digit OTP sent to your registered email. You then receive a unique Request ID.</p></li>
        <li><strong>Administrative review</strong><p>The Computer Section, LBSNAA checks your status and associated official records.</p></li>
        <li><strong>Approval and processing</strong><p>An authorised administrator decides on the request with remarks. You are informed of the outcome by email.</p></li>
      </ol>
      <div class="cta no-print">
        <a class="btn" href="/account-deletion" rel="noopener">Sign in and request deletion <svg class="ico"><use href="#i-arrow-right"/></svg></a>
        <p class="muted">You will be asked to sign in first.</p>
      </div>
    </section>

    <section class="card" aria-labelledby="data-title">
      <h2 class="card-title" id="data-title"><span class="badge-ico"><svg class="ico"><use href="#i-database"/></svg></span>What happens to your data</h2>
      <div class="panels">
        <div class="panel panel--primary">
          <h3><svg class="ico"><use href="#i-check"/></svg>After approval</h3>
          <ul>
            <li><svg class="ico"><use href="#i-check"/></svg><span>Your login access to SARGAM 2.0 is revoked, and active sessions and access tokens are ended.</span></li>
            <li><svg class="ico"><use href="#i-check"/></svg><span>Eligible personal data linked to your account is deleted.</span></li>
          </ul>
        </div>
        <div class="panel panel--warn">
          <h3><svg class="ico"><use href="#i-archive"/></svg>Records that are retained</h3>
          <ul>
            <li><svg class="ico"><use href="#i-alert"/></svg><span>Official, academic and administrative records (for example training, attendance, examination and service records) are retained for the periods required under applicable Government of India rules and record-retention policies.</span></li>
          </ul>
        </div>
      </div>
    </section>

    <section class="card" aria-labelledby="help-title">
      <h2 class="card-title" id="help-title"><span class="badge-ico"><svg class="ico"><use href="#i-help"/></svg></span>Unable to sign in?</h2>
      <p class="muted" style="margin:0">If you cannot sign in to your account, write to us from your registered email address with your User ID, full name and the reason for deletion.</p>
      <div class="contact-row">
        <div>
          <svg class="ico"><use href="#i-mail"/></svg>
          <div><p class="label">E-mail</p><p class="value">support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in</p></div>
        </div>
        <div>
          <svg class="ico"><use href="#i-phone"/></svg>
          <div><p class="label">Phone</p><p class="value"><a href="tel:+911352222346">0135-2222346</a></p><p class="hint">Mon–Fri, 9:00 AM – 5:30 PM</p></div>
        </div>
      </div>
    </section>
