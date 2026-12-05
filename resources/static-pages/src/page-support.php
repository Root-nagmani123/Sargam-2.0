<?php
$page = [
    'title' => 'Support | SARGAM 2.0 – LBSNAA',
    'desc' => 'Support and contact details for SARGAM 2.0, Lal Bahadur Shastri National Academy of Administration, Mussoorie.',
    'h1' => 'Support',
    'lead' => 'Contact the Lal Bahadur Shastri National Academy of Administration for help with SARGAM 2.0.',
    'extraTitle' => '',
    'wide' => false,
    'js' => '',
    'css' => <<<'CSS'
  .contact-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
  .contact-item { display: flex; gap: 12px; align-items: flex-start; background: var(--bg); border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; }
  .contact-item > .ico { color: var(--primary); margin-top: 3px; }
  .contact-item .label { font-size: 12px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 0; }
  .contact-item .value { font-size: 17px; font-weight: 600; color: var(--ink); margin: 2px 0 0; }
  .contact-item .value a { text-decoration: none; }
  .contact-item .value a:hover { text-decoration: underline; }
  .contact-item .hint { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted); margin: 4px 0 0; }
  .contact-item .hint .ico { width: 14px; height: 14px; }
  .email-value { font-size: 17px; font-weight: 600; margin: 0 0 8px; word-break: break-word; }
  address { font-style: normal; font-size: 16px; line-height: 1.7; }
  @media (max-width: 600px) { .contact-grid { grid-template-columns: 1fr; } }
CSS,
];
?>
    <section class="card" aria-labelledby="contact-title">
      <h2 class="card-title" id="contact-title"><span class="badge-ico"><svg class="ico"><use href="#i-phone"/></svg></span>External Communication with Academy</h2>
      <div class="contact-grid">
        <div class="contact-item">
          <svg class="ico"><use href="#i-phone"/></svg>
          <div>
            <p class="label">EPABX</p>
            <p class="value"><a href="tel:+911352222000">0135-2222000</a></p>
            <p class="hint"><svg class="ico"><use href="#i-clock"/></svg>Available 24 × 7</p>
          </div>
        </div>
        <div class="contact-item">
          <svg class="ico"><use href="#i-phone"/></svg>
          <div>
            <p class="label">Phone</p>
            <p class="value"><a href="tel:+911352222346">0135-2222346</a></p>
            <p class="hint"><svg class="ico"><use href="#i-clock"/></svg>Mon–Fri, 9:00 AM – 5:30 PM</p>
          </div>
        </div>
        <div class="contact-item">
          <svg class="ico"><use href="#i-fax"/></svg>
          <div>
            <p class="label">Fax No.</p>
            <p class="value">0135-2632350<br>0135-2632720</p>
          </div>
        </div>
        <div class="contact-item">
          <svg class="ico"><use href="#i-fax"/></svg>
          <div>
            <p class="label">Director's Office Fax No.</p>
            <p class="value">0135-2632369</p>
          </div>
        </div>
      </div>
    </section>

    <div class="split">
      <section class="card" aria-labelledby="email-title">
        <h2 class="card-title" id="email-title"><span class="badge-ico"><svg class="ico"><use href="#i-mail"/></svg></span>E-mail</h2>
        <p class="email-value">support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in</p>
        <p class="muted">For a SARGAM 2.0 login or account issue, please mention your User ID and the screen or module you need help with.</p>
      </section>
      <section class="card" aria-labelledby="address-title">
        <h2 class="card-title" id="address-title"><span class="badge-ico"><svg class="ico"><use href="#i-pin"/></svg></span>Postal Address</h2>
        <address>
          Lal Bahadur Shastri National Academy of Administration,<br>
          Mussoorie – 248179 (Uttarakhand)
        </address>
      </section>
    </div>

    <div class="link-tiles no-print" style="margin-top:20px">
      <a class="link-tile" href="/privacy-policy">
        <span class="badge-ico"><svg class="ico"><use href="#i-shield"/></svg></span>
        <span><strong>Privacy Policy</strong><span class="sub">How SARGAM 2.0 handles your personal information</span></span>
        <svg class="ico go"><use href="#i-arrow-right"/></svg>
      </a>
      <a class="link-tile" href="/deletion-account">
        <span class="badge-ico"><svg class="ico"><use href="#i-user-x"/></svg></span>
        <span><strong>Delete Account</strong><span class="sub">Request deletion of your SARGAM 2.0 account</span></span>
        <svg class="ico go"><use href="#i-arrow-right"/></svg>
      </a>
    </div>
