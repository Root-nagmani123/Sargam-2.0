<?php
$sections = [
    'Introduction',
    'Information We Collect',
    'Purpose of Collection and Processing',
    'Data Sharing and Disclosure',
    'Integration with Other Government Applications',
    'Data Security',
    'Cookies and Session Management',
    'Data Retention',
    'User Responsibilities',
    'Third-Party Websites and Applications',
    'Rights of Users',
    'Privacy Grievances and Contact Information',
    'Changes to This Privacy Policy',
    'Applicable Laws',
];
$toc = '';
foreach ($sections as $i => $s) {
    $n = $i + 1;
    $toc .= "          <li><a href=\"#pp-$n\"><span>$n.</span>$s</a></li>\n";
}

$page = [
    'title' => 'Privacy Policy | SARGAM 2.0 – LBSNAA',
    'desc' => 'Privacy Policy of SARGAM 2.0, the Training Management and Administrative Portal of the Lal Bahadur Shastri National Academy of Administration, Mussoorie.',
    'h1' => 'Privacy Policy',
    'lead' => 'How SARGAM 2.0 collects, uses, stores, protects and shares personal information.',
    // Print / Download PDF are the app's own routes (privacy-policy.print / .download).
    'extraTitle' => '<div class="title-actions">'
        . '<p class="updated"><svg class="ico"><use href="#i-clock"/></svg>Last updated: 25 November 2026</p>'
        . '<a class="title-btn no-print" href="/privacy-policy/print" target="_blank" rel="noopener"><svg class="ico"><use href="#i-fax"/></svg>Print</a>'
        . '<a class="title-btn no-print" href="/privacy-policy/download"><svg class="ico"><use href="#i-download"/></svg>Download PDF</a>'
        . '</div>',
    'wide' => true,
    'css' => <<<'CSS'
  .title-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 14px; }
  .title-btn { display: inline-flex; align-items: center; gap: 6px; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600; padding: 4px 12px; border-radius: 999px; border: 1px solid rgba(255, 255, 255, .45); }
  .title-btn:hover { background: #fff; color: var(--primary); }
  .title-btn .ico { width: 15px; height: 15px; }
  .updated { display: inline-flex; align-items: center; gap: 8px; margin: 0; background: rgba(255, 255, 255, .12); border: 1px solid rgba(255, 255, 255, .2); color: #fff; border-radius: 999px; padding: 4px 12px; font-size: 13px; font-weight: 600; }
  .updated .ico { width: 15px; height: 15px; }
  .doc { display: grid; grid-template-columns: 290px minmax(0, 1fr); gap: 24px; align-items: start; }
  .doc > .card { margin-bottom: 0; }
  .toc { position: sticky; top: 16px; max-height: calc(100vh - 32px); overflow-y: auto; padding: 20px; }
  .toc-title { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); margin: 0 0 10px; }
  .toc-title .ico { width: 16px; height: 16px; }
  summary.toc-title { list-style: none; cursor: pointer; }
  summary.toc-title::-webkit-details-marker { display: none; }
  .toc-title .chev { margin-left: auto; transition: transform .2s; }
  .toc details[open] .chev { transform: rotate(180deg); }
  .toc details:not([open]) summary.toc-title { margin-bottom: 0; }
  @media (min-width: 961px) {
    summary.toc-title { pointer-events: none; cursor: default; }
    .toc-title .chev { display: none; }
  }
  .toc ol { list-style: none; padding: 0; margin: 0; }
  .toc a { display: flex; gap: 8px; font-size: 14px; line-height: 1.4; color: var(--muted); text-decoration: none; padding: 7px 10px; border-radius: 6px; border-left: 3px solid transparent; }
  .toc a span { color: var(--primary); font-weight: 600; min-width: 22px; }
  .toc a:hover { background: var(--bg); color: var(--ink); }
  .toc a.active { background: var(--primary-soft); color: var(--primary); font-weight: 600; border-left-color: var(--primary); }
  .policy-body { padding: 8px 32px 28px; }
  section.policy { padding: 24px 0; border-top: 1px solid var(--line); scroll-margin-top: 16px; }
  section.policy:first-child { border-top: 0; }
  section.policy h2 { display: flex; gap: 10px; font-size: 20px; font-weight: 600; margin: 0 0 12px; }
  section.policy h2 .num { color: var(--primary); }
  section.policy h3 { font-size: 15px; font-weight: 600; margin: 18px 0 6px; color: var(--primary); }
  section.policy p { margin: 0 0 12px; }
  section.policy ul { padding-left: 22px; margin: 0 0 12px; }
  section.policy li { margin-bottom: 4px; }
  section.policy li::marker { color: var(--primary); }
  address.contact { display: flex; gap: 12px; background: var(--primary-soft); border: 1px solid #c9d9ea; border-radius: 10px; padding: 16px 18px; font-style: normal; line-height: 1.7; margin-bottom: 12px; }
  address.contact .ico { color: var(--primary); margin-top: 4px; }
  .signoff { font-size: 14px; color: var(--muted); line-height: 1.7; margin: 8px 0 0; padding-top: 20px; border-top: 1px solid var(--line); }
  .to-top { position: fixed; right: 20px; bottom: 20px; width: 44px; height: 44px; border-radius: 50%; border: 0; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 6px 18px rgba(0, 0, 0, .2); opacity: 0; visibility: hidden; transition: opacity .2s, visibility .2s; }
  .to-top.show { opacity: 1; visibility: visible; }
  .to-top:hover { background: var(--primary-dark); }
  @media (max-width: 960px) {
    .doc { grid-template-columns: 1fr; }
    .toc { position: static; max-height: none; }
    .toc ol { columns: 2 240px; column-gap: 16px; }
    .toc li { break-inside: avoid; }
  }
  @media (max-width: 600px) {
    .policy-body { padding: 4px 18px 20px; }
    section.policy h2 { font-size: 18px; }
  }
  @media print {
    .doc { display: block; }
    .policy-body { padding: 0; }
    .updated { color: var(--ink); border-color: var(--line); }
  }
CSS,
    'js' => <<<'JS'
(function () {
  // Contents starts collapsed on small screens; a tap on an entry closes it again.
  var details = document.querySelector('.toc details');
  var small = window.matchMedia('(max-width: 960px)');
  if (small.matches) details.open = false;
  details.addEventListener('click', function (e) {
    if (small.matches && e.target.closest('a')) details.open = false;
  });
  // Highlight the section being read in the contents list.
  var links = {};
  document.querySelectorAll('.toc a').forEach(function (a) { links[a.getAttribute('href').slice(1)] = a; });
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) return;
        Object.keys(links).forEach(function (id) { links[id].classList.toggle('active', id === e.target.id); });
      });
    }, { rootMargin: '-15% 0px -75% 0px' });
    document.querySelectorAll('section.policy').forEach(function (s) { io.observe(s); });
  }
  // Back to top.
  var btn = document.querySelector('.to-top');
  var toggle = function () { btn.classList.toggle('show', window.scrollY > 600); };
  window.addEventListener('scroll', toggle, { passive: true });
  toggle();
  btn.addEventListener('click', function () { window.scrollTo({ top: 0 }); document.getElementById('main').focus({ preventScroll: true }); });
})();
JS,
];
?>
    <div class="doc">
      <nav class="card toc no-print" aria-labelledby="toc-title">
        <details open>
          <summary class="toc-title" id="toc-title"><svg class="ico"><use href="#i-list"/></svg>Contents<svg class="ico chev"><use href="#i-chevron"/></svg></summary>
          <ol>
<?= $toc ?>          </ol>
        </details>
      </nav>

      <article class="card policy-body">
        <section class="policy" id="pp-1">
          <h2><span class="num">1.</span>Introduction</h2>
          <p>SARGAM 2.0 is the integrated Training Management and Administrative Portal of the Lal Bahadur Shastri National Academy of Administration (LBSNAA), Mussoorie, Uttarakhand.</p>
          <p>The portal is designed to facilitate and streamline the Academy's academic, training, administrative and employee-related activities through a unified digital platform.</p>
          <p>LBSNAA is committed to protecting the privacy and confidentiality of personal information submitted, stored, processed or accessed through SARGAM 2.0. This Privacy Policy explains how personal information is collected, used, stored, protected and shared while accessing or using the portal.</p>
        </section>

        <section class="policy" id="pp-2">
          <h2><span class="num">2.</span>Information We Collect</h2>
          <p>Depending on the services and modules accessed, SARGAM 2.0 may collect and process the following categories of information:</p>
          <h3>A. Personal Information</h3>
          <ul>
            <li>Name, date of birth and gender, wherever required.</li>
            <li>Mobile number, email address and correspondence details.</li>
            <li>Photograph and other identification details, wherever applicable.</li>
            <li>Official identification or registration numbers.</li>
          </ul>
          <h3>B. Professional and Employment Information</h3>
          <ul>
            <li>Designation, department, section and office details.</li>
            <li>Employee identification and service-related information.</li>
            <li>Official contact and reporting details.</li>
          </ul>
          <h3>C. Academic and Training Information</h3>
          <ul>
            <li>Course and programme details.</li>
            <li>Officer Trainee registration and academic records.</li>
            <li>Attendance, examination and evaluation records.</li>
            <li>Feedback, assignments and training-related submissions.</li>
            <li>Course participation and performance-related information.</li>
          </ul>
          <h3>D. Administrative Information</h3>
          <ul>
            <li>Leave, tour and other administrative applications.</li>
            <li>Hostel and accommodation-related records, wherever applicable.</li>
            <li>Official requests, approvals and workflow transactions.</li>
            <li>Documents and attachments submitted through the portal.</li>
          </ul>
          <h3>E. Technical Information</h3>
          <p>For security, monitoring and operational purposes, the portal may automatically collect:</p>
          <ul>
            <li>IP address.</li>
            <li>Browser type and operating system.</li>
            <li>Login date and time.</li>
            <li>Access logs and session information.</li>
            <li>Pages and modules accessed.</li>
            <li>Security and error logs.</li>
          </ul>
        </section>

        <section class="policy" id="pp-3">
          <h2><span class="num">3.</span>Purpose of Collection and Processing</h2>
          <p>Information collected through SARGAM 2.0 is used strictly for official, administrative, academic, training and operational purposes, including:</p>
          <ul>
            <li>Managing Officer Trainee and employee records.</li>
            <li>Facilitating academic and training activities.</li>
            <li>Managing courses, schedules, attendance and assessments.</li>
            <li>Processing administrative applications and approvals.</li>
            <li>Providing employee-centric and trainee-centric services.</li>
            <li>Facilitating communication between authorised users and Academy officials.</li>
            <li>Generating reports, dashboards and administrative analytics.</li>
            <li>Maintaining system security, monitoring and preventing unauthorised access.</li>
            <li>Integrating authorised applications and services for seamless functioning.</li>
          </ul>
          <p>Personal information shall not be used for purposes unrelated to the legitimate functions of the Academy, except where permitted or required under applicable law.</p>
        </section>

        <section class="policy" id="pp-4">
          <h2><span class="num">4.</span>Data Sharing and Disclosure</h2>
          <p>LBSNAA does not sell, rent or commercially trade personal information collected through SARGAM 2.0.</p>
          <p>Information may be shared with:</p>
          <ul>
            <li>Authorised officers, departments and sections of LBSNAA for official purposes.</li>
            <li>Government Ministries, Departments and organisations, wherever required for official functions.</li>
            <li>Authorised government platforms and applications integrated with SARGAM 2.0.</li>
            <li>Technology and service providers engaged for hosting, maintenance, security and technical support, subject to appropriate safeguards and applicable requirements.</li>
            <li>Competent authorities, where disclosure is required under applicable laws, rules or government directions.</li>
          </ul>
          <p>Access to personal information shall be restricted to authorised persons on a need-to-know basis.</p>
        </section>

        <section class="policy" id="pp-5">
          <h2><span class="num">5.</span>Integration with Other Government Applications</h2>
          <p>SARGAM 2.0 may provide integration facilities with other authorised government applications and digital platforms to enable seamless access to services and information exchange.</p>
          <p>Such integration may involve the exchange of limited user information, such as user identification, name, official registration details or other information necessary for the intended service.</p>
          <p>Appropriate technical and security measures shall be adopted to ensure that information exchanged between integrated applications is protected against unauthorised access, misuse or disclosure.</p>
        </section>

        <section class="policy" id="pp-6">
          <h2><span class="num">6.</span>Data Security</h2>
          <p>LBSNAA takes appropriate technical and organisational measures to safeguard information maintained in SARGAM 2.0.</p>
          <p>These measures may include:</p>
          <ul>
            <li>Authentication and access-control mechanisms.</li>
            <li>Role-based access permissions.</li>
            <li>Secure communication using HTTPS/SSL.</li>
            <li>Protection against unauthorised access and data breaches.</li>
            <li>Monitoring of login activities and system logs.</li>
            <li>Regular security updates and maintenance.</li>
            <li>Data backup and recovery mechanisms.</li>
            <li>Appropriate safeguards for data sharing and application integration.</li>
          </ul>
          <p>However, users are also responsible for maintaining the confidentiality of their login credentials and must not share their passwords or authentication details with unauthorised persons.</p>
        </section>

        <section class="policy" id="pp-7">
          <h2><span class="num">7.</span>Cookies and Session Management</h2>
          <p>SARGAM 2.0 may use cookies and session-management technologies to facilitate secure login, maintain authenticated sessions and improve the functionality of the portal.</p>
          <p>These technologies are used for operational and security purposes. Users should ensure that their browsers support cookies and JavaScript for the proper functioning of the portal.</p>
        </section>

        <section class="policy" id="pp-8">
          <h2><span class="num">8.</span>Data Retention</h2>
          <p>Personal information shall be retained only for the period necessary to fulfil the purposes for which it was collected or as required under applicable Government of India rules, regulations, departmental instructions and record-retention policies.</p>
          <p>Official records, academic records, administrative transactions and other institutional documents may be retained for the prescribed periods in accordance with applicable government record-management requirements.</p>
          <p>Information that is no longer required shall be securely deleted, anonymised or otherwise disposed of, subject to applicable legal and administrative obligations.</p>
        </section>

        <section class="policy" id="pp-9">
          <h2><span class="num">9.</span>User Responsibilities</h2>
          <p>All users accessing SARGAM 2.0 are expected to:</p>
          <ul>
            <li>Maintain the confidentiality of their login credentials.</li>
            <li>Access only those records and services for which they are authorised.</li>
            <li>Provide accurate and updated information wherever required.</li>
            <li>Avoid sharing confidential information with unauthorised persons.</li>
            <li>Log out after completing their work, particularly when using shared computers.</li>
            <li>Immediately report suspected unauthorised access or security incidents to the concerned authority.</li>
          </ul>
          <p>Any misuse of the portal or unauthorised access may be dealt with in accordance with applicable Government rules and regulations.</p>
        </section>

        <section class="policy" id="pp-10">
          <h2><span class="num">10.</span>Third-Party Websites and Applications</h2>
          <p>SARGAM 2.0 may contain links to or provide integration with external websites, government applications and other digital services.</p>
          <p>Once users access an external website or application, its respective privacy policy and terms of use shall apply. LBSNAA shall not be responsible for the privacy practices or security policies of external platforms beyond its control.</p>
        </section>

        <section class="policy" id="pp-11">
          <h2><span class="num">11.</span>Rights of Users</h2>
          <p>Users may request access to, correction or updating of their personal information, subject to applicable laws, rules and official record-management requirements.</p>
          <p>Requests concerning personal information may be submitted to the designated authority or Grievance Redressal Officer through the prescribed official channel.</p>
          <p>Such requests shall be examined and addressed in accordance with applicable data protection laws and government instructions.</p>
        </section>

        <section class="policy" id="pp-12">
          <h2><span class="num">12.</span>Privacy Grievances and Contact Information</h2>
          <p>For any questions, concerns or grievances relating to privacy, personal information or data security in SARGAM 2.0, users may contact:</p>
          <address class="contact">
            <svg class="ico"><use href="#i-pin"/></svg>
            <span>
              Lal Bahadur Shastri National Academy of Administration (LBSNAA)<br>
              Mussoorie, Uttarakhand – 248179, India.<br>
              Concerned Authority: SARGAM 2.0 / Computer Section, LBSNAA.<br>
              SARGAM 2.0 Portal: <a href="https://sargam2.lbsnaa.gov.in" rel="noopener">https://sargam2.lbsnaa.gov.in</a>
            </span>
          </address>
          <p>The Academy will examine privacy-related grievances through the designated official mechanism in accordance with applicable rules and regulations.</p>
        </section>

        <section class="policy" id="pp-13">
          <h2><span class="num">13.</span>Changes to This Privacy Policy</h2>
          <p>LBSNAA reserves the right to modify or update this Privacy Policy from time to time to reflect changes in the portal's functionality, technology, administrative requirements or applicable laws and regulations.</p>
          <p>Any updated version shall be published on the SARGAM 2.0 portal with the revised date.</p>
          <p>Users are encouraged to periodically review this Privacy Policy.</p>
        </section>

        <section class="policy" id="pp-14">
          <h2><span class="num">14.</span>Applicable Laws</h2>
          <p>This Privacy Policy shall be governed by the applicable laws of India, including the Digital Personal Data Protection Act, 2023, the applicable provisions of the Digital Personal Data Protection Rules, 2025, and other relevant Government of India rules, regulations and instructions, as applicable.</p>
        </section>

        <p class="signoff">
          Lal Bahadur Shastri National Academy of Administration (LBSNAA)<br>
          Mussoorie, Uttarakhand<br>
          Government of India<br>
          All Rights Reserved.
        </p>
      </article>
    </div>

    <button type="button" class="to-top no-print" aria-label="Back to top"><svg class="ico"><use href="#i-arrow-up"/></svg></button>
