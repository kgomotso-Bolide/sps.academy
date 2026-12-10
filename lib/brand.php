<?php
/* Everything that makes this installation SPS rather than Fungi, Equinix or Maziv.
 *
 * THIS IS THE ONLY PER-SITE PHP FILE. Every other .php file in this repository
 * is shared verbatim with the other three academies, and tools/sync-backend.php
 * overwrites them from SPS without asking. It refuses to touch this one.
 *
 * So: if you find yourself wanting to edit a page because "SPS says X and Fungi
 * says Y", the answer is a new key in here and brand('key') in the page. If you
 * edit the page instead, the next sync silently reverts you.
 *
 * Nothing secret belongs here — this file is deployed into the web root along
 * with everything else. Credentials live in ~/private/sps-config.php.
 */

return [

  /* The academy, and the company whose academy it is. Two different names, and
     they are not interchangeable: the academy runs the training, the company
     employs the learners and owns the copyright. */
  'academy'       => 'SPS Academy',
  'company'       => 'SPS — Sustainable Power Solutions',

  /* Used mid-sentence — "for SPS employees", "Fully funded by SPS". The long
     form reads badly there, which is the only reason this key exists. */
  'company_short' => 'SPS',

  /* Relative to the site root. SPS's logo sits at the top level; Fungi's is in
     images/. Both are correct — do not "tidy" one to match the other, because
     the file is referenced from static .html pages this application never
     touches, and moving it breaks those. */
  'logo'          => 'sps-dark-logo.svg',
  'logo_alt'      => 'SPS — Sustainable Power Solutions',

  /* Where registrations and reset notifications go, and what the contact page
     prints. The notification address is ALSO in the server configuration as
     notify_email; this one is the published address on the page. They are the
     same today and need not stay that way. */
  'academy_email'   => 'kgomotso@centenarynetworks.com',

  /* Optional. Fungi publishes a second, company-side address; SPS does not, so
     the line is omitted rather than left blank. */
  'enquiries_email' => '',

  /* Kgomotso's cellphone, on her instruction of 29 Oct 2026: she takes the
     academy's calls herself. The same number is on every academy. */
  'phone'         => '+27 81 015 5135',
  'phone_href'    => '+27810155135',
  'office_hours'  => 'Monday–Friday, 08:00–17:00 SAST',

  /* Placeholder text in the registration form. Each company numbers its staff
     differently and names its teams differently, and a form that suggests
     another company's conventions looks like it was not written for you. */
  'empno_example' => 'e.g. SP1234',
  'dept_example'  => 'e.g. Installations, Sales, Field Ops',

  /* Centenary Networks' accreditation, not the client's. It is identical on all
     four sites because it is one accreditation held by one provider. */
  'accred_no'     => '07-QCTO/SDP180526182035',
  'accred_valid'  => '15 May 2026 – 14 May 2031',

  /* The two brand colours, as plain hex, for EMAIL only.

     Every other surface takes its colours from the --accent and --ink custom
     properties in styles.css. Email cannot: a mail client strips <style> and
     has never heard of var(), so the colour has to be written into each tag as
     it is emitted, and PHP has to know what it is. These must be kept the same
     as --accent and --ink in this site's block of styles.css — they are the
     one deliberate duplication in the palette, and this note is why.

     Fungi, Equinix and Maziv each need their own two values here when their
     letters are switched on; lib/letters.php falls back to a neutral grey
     rather than to SPS orange if a site has not set them, so a missing key
     looks unfinished instead of looking like another company's mail. */
  'email_accent'  => '#f37424',
  'email_ink'     => '#2b2b2b',

  /* Bumped on any release that changes styles.css or a .js file.
     See asset() in lib/chrome.php for why this is not optional. */
  'asset_version' => '20261208c',

  /* Self sign-up (10 Nov 2026, Kgomotso): a person creates their own account on
     signup.php and puts themselves on a course, with no HR step. ON FOR SPS ONLY.
     Leave it out of every other academy's brand.php unless that client asks:
     without it signup.php sends people to the registration form, and /my shows
     no "Add a course" box. */
  'self_signup' => '1',
  /* Graduates page taken off SPS, 10 Nov 2026 (nav, footer and the page). */
  'hide_graduates' => '1',

  /* The signed-in app frame (16 Nov 2026, Sibusiso): a left sidebar and top
     bar for learners (Home, Skills, My files, Account) and for staff (the
     admin links, grouped), in place of the top nav on the signed-in pages.
     The public site is unchanged. See chrome_app_shell() in lib/chrome.php. */
  'app_shell' => '1',

  /* The study tutor (16 Nov 2026, Kgomotso): answers from the course material,
     static until a model is connected. Sidebar item, a Home card, and an
     "Ask your tutor" panel on module pages. See lib/tutor.php. */
  'tutor' => '1',
  /* The paid AI Tutor tab (8 Dec 2026, Sibusiso): Claude writes the answers, for
     learners an admin switches on (Administration > AI Tutor). '1' = per learner,
     'all' = every learner (the company pays). See lib/tutor_claude.php. */
  'ai_tutor' => '1',
  /* 8 Dec 2026: the Careers page (careers.html), in the top menu of the PHP pages too. */
  /* 8 Dec 2026: job seekers send a CV (careers-apply.php); HR reads them in Administration > Careers. */
  'careers' => '1',
  /* 10 Dec 2026 (Kgomotso, on the call): the two Software Developer certificates
     open for self sign-up, with a registration block on the homepage. */
  'self_enrol_extra' => ['software-developer', 'ai-software-developer'],
  'nav_extra' => ['careers' => 'Careers'],
  /* The guided tour of the signed-in area (18 Nov 2026): Skip tour / Back / Next,
     once on first arrival, replayed from "Take the tour". See tour.js. */
  'tour' => '1',
];
