<?php
declare(strict_types=1);

/* Push the shared academy back end from SPS to the other academies.
 *
 *   php tools/sync-backend.php --check                  what has drifted, change nothing
 *   php tools/sync-backend.php --check ../fungi         one target only
 *   php tools/sync-backend.php --apply ../fungi         write it
 *
 * WHY THIS EXISTS
 *
 * Four sites run one application. Before the chrome was extracted into
 * lib/chrome.php they could not share pages at all, because every page had the
 * client's name and logo baked into it. Now the only per-site PHP file is
 * lib/brand.php, and everything else can be — must be — identical.
 *
 * "Must be" is the part that needs a tool. Four copies that are allowed to
 * drift are not a shared core, they are four codebases with a common ancestor,
 * and the difference shows up the day a security fix lands in one of them. The
 * four copies of styles.css already proved this: Fungi's was 293 lines behind,
 * and nobody knew until it was measured.
 *
 * WHAT IT WILL NOT DO
 *
 *   - It never touches lib/brand.php, the site's own .html, .js, images, README
 *     or workflow. Those are the site.
 *   - It never touches a configuration file. Those are not in any repository.
 *   - It refuses to run from a dirty SPS working tree, so that whatever gets
 *     copied into three other repositories is something that exists in a commit
 *     here and can be traced back to it.
 *   - It does not commit or push. A human reads the diff in the target repo.
 */

$root   = dirname(__DIR__);            // the SPS repository — the source of truth
$argv   = $_SERVER['argv'] ?? [];
$mode   = '';
$only   = [];

foreach (array_slice($argv, 1) as $a) {
    if ($a === '--check' || $a === '--apply') { $mode = substr($a, 2); continue; }
    if ($a === '--force') { $force = true; continue; }
    $only[] = $a;
}
$force = $force ?? false;

if ($mode === '') {
    fwrite(STDERR, "usage: php tools/sync-backend.php --check|--apply [target ...] [--force]\n");
    exit(2);
}

/* ---------------------------------------------------------------------------
   The manifest.

   A file is on this list if its content is the application, and off it if its
   content is the client. There is no third category on purpose: "mostly shared
   with a few local tweaks" is how the four copies of styles.css got into the
   state they were in.
   --------------------------------------------------------------------------- */

$shared = [
    // The engine.
    'lib/audit.php', 'lib/auth.php', 'lib/bootstrap.php', 'lib/chrome.php',
    'lib/config.sample.php', 'lib/csrf.php', 'lib/db.php', 'lib/install.php',
    'lib/learner.php', 'lib/mail.php', 'lib/progress.php', 'lib/registration.php',
    'lib/reset.php', 'lib/materials.php', 'lib/.htaccess',

    // These four were missing from this list until 3 Sep 2026, and the omission
    // was not harmless: admin.php, materials.php, admin-materials.php and my.php
    // are all on it and every one of them does a HARD require of one of these.
    // Syncing the pages without the libraries wrote a fatal error into three
    // live client sites — a white screen, not a degraded page — and it was
    // caught by walking every require in the target repos rather than by
    // anything this tool checked. If you add a page below that requires a new
    // library, the library belongs here in the same edit.
    'lib/invite.php', 'lib/material_files.php', 'lib/quiz.php', 'lib/sections.php',
    'lib/bundle.php', 'lib/curriculum.php', 'lib/letters.php', 'lib/classes.php',

    // The database.
    'schema/schema.mysql.sql', 'schema/schema.sqlite.sql',

    // The pages. Every one of these is now brand-neutral; see lib/chrome.php.
    'account.php', 'admin.php', 'admin-progress.php', 'admin-users.php',
    'contact.php', 'forgot.php', 'login.php', 'logout.php', 'my.php',
    'phpcheck.php', 'pm-progress.php', 'privacy.php', 'reset.php', 'setup.php',
    'admin-materials.php', 'materials.php',

    // Added 3 Sep 2026, same omission as the libraries above. lib/chrome.php is
    // synced and its admin nav renders links to admin-lessons and admin-quizzes,
    // so without these two the nav on the other academies points at 404s. invite
    // is the pair to lib/invite.php: shipping one without the other leaves a
    // link in somebody's inbox that fails when they open it.
    'invite.php', 'quiz.php', 'admin-quizzes.php',
    'lessons.php', 'admin-lessons.php',

    // The trainer role, 10 Sep 2026. trainer.php is brand-neutral like every
    // other page on this list — it draws its chrome from lib/brand.php — and it
    // is the only page a trainer account has of its own, so a site without it
    // gives them a nav link to a 404.
    'trainer.php',

    // 10 Nov 2026. lib/chrome.php's learner nav links to files.php, and my.php
    // loads module-info.js. signup.php ships everywhere but only switches on
    // where lib/brand.php has 'self_signup' (SPS only).
    'files.php', 'signup.php', 'module-info.js', 'learner-nav.js',

    // The signed-in app frame, 16 Nov 2026. lib/chrome.php (synced) prints it
    // wherever a site's lib/brand.php has 'app_shell', loading app.css and
    // linking Home, Skills and Account; journey.php is hard-required by all three.
    // Without the flag the pages send a learner to /my, so shipping them is harmless.
    'app.css', 'dashboard.php', 'skills.php', 'me.php', 'lib/journey.php',

    // The study tutor, 16 Nov 2026. lib/chrome.php links tutor.php where
    // lib/brand.php has 'tutor'; learner-nav.js loads tutor.js on module pages.
    'tutor.php', 'tutor.js', 'lib/tutor.php',
    // 30 Nov 2026: Claude answers, off unless the server config switches it on (see the file).
    'lib/tutor_claude.php',
    // 8 Dec 2026: the paid AI Tutor tab and its admin page; shown where lib/brand.php has 'ai_tutor'.
    'ai-tutor.php', 'admin-ai-tutor.php',
    // 8 Dec 2026: the job seekers' CV form and Administration > Careers; shown where lib/brand.php has 'careers'.
    // careers.html is NOT here: like every .html it carries the site's own chrome and company name.
    'lib/careers.php', 'careers-apply.php', 'careers-cv.php', 'admin-careers.php',
    // 18 Nov 2026: the guided tour. Loaded by lib/chrome.php only where brand 'tour' is set.
    'tour.js',

    // In-person classes, 11 Sep 2026. admin-classes.php is linked from the
    // admin nav in lib/chrome.php — which IS synced — so a site without it gets
    // an "In-person" link to a 404; register.php is linked from every row of
    // that page for the same reason. lib/classes.php is hard-required by both,
    // so it travels with them: see the note above about shipping a page without
    // its library.
    'admin-classes.php', 'register.php',

    // Live sessions, the logbook and the paper trail, 25 Sep 2026 — and all four
    // files travel together for the reason at the top of this list.
    //
    // lib/sessions.php is required by admin-classes.php AND by my.php, both of
    // which are already here, so a site that got the pages without it is a white
    // screen on the learner dashboard rather than a missing feature.
    //
    // logbook.php is linked from the LEARNER nav in lib/chrome.php and admin-poe.php
    // from the admin nav — both of those navs are synced, so leaving either page
    // behind puts a nav link to a 404 on every other academy. lib/logbook.php
    // carries both the logbook and the hand-in record and is hard-required by
    // both pages.
    'lib/sessions.php', 'lib/logbook.php', 'logbook.php', 'admin-poe.php',

    // The notice board and workbooks submitted on the platform, 7 Oct 2026. Same
    // rule as above: notices.php and submit.php are linked from the LEARNER nav in
    // lib/chrome.php and admin-notices.php from the admin nav, so a site that gets
    // the nav without them has links to 404s. poe-file.php is how a submitted file
    // is read back and lib/submissions.php is hard-required by it, by submit.php and
    // by admin-poe.php. NOTE the schema changes (notices, poe_files): a site that
    // receives these also needs its /setup run, or the pages show a notice instead
    // of working.
    'lib/notices.php', 'notices.php', 'admin-notices.php',
    'lib/submissions.php', 'submit.php', 'poe-file.php',

    // Training evidence for the B-BBEE practitioner, 27 Oct 2026. Linked from the
    // admin nav in lib/chrome.php, so same rule again. No schema change — it only
    // reads tables the 7 Oct release already created.
    'admin-evidence.php',

    // Recognition of prior learning, 28 Oct 2026: the Google certificate route on
    // the Project Manager. admin-rpl.php is linked from the admin nav and
    // prior-learning.php from my.php, both synced; lib/rpl.php is hard-required by
    // all three pages. Schema change (rpl_claims, rpl_credits, rpl_standard), so a
    // site that receives these needs its /setup run.
    'lib/rpl.php', 'admin-rpl.php', 'prior-learning.php', 'rpl-file.php',

    // Raises the PHP-FPM upload limits that file-backed material needs. Nothing
    // in it is the client, and admin-materials.php reports the effective cap it
    // produces, so a site without it silently offers a much smaller one.
    '.user.ini',

    // profile-page.js joined this list on 19 Aug 2026, after the four copies had
    // been allowed to diverge and three of them broke: profile.js is shared and
    // names its API window.SPSProfile, while their profile-page.js still looked
    // for window.FungiProfile and friends. Nothing about that file is the client.
    //
    // Client-side code that talks to the back end. profile.js and pm-progress.js
    // know the shape of account.php's JSON, so they are part of the application
    // and not part of the site — a stale copy of either is a broken sign-in.
    // quiz-widget.js and lessons.js joined on 3 Sep 2026. Both know the JSON
    // shape of a page above — quiz.php and lessons.php — so they are the
    // application, not the site, and module.html loads them by name on every
    // academy.
    'profile.js', 'profile-page.js', 'pm-progress.js', 'materials.js',
    'quiz-widget.js', 'lessons.js',
    // 19 Nov 2026: the topic reader and read-aloud; lessons.js loads it at its own version.
    'reader.css',

    // password-toggle.js joined on 28 Oct 2026: login, reset, invite, my and
    // setup load it by name, so a site without it has a broken script tag.
    'password-toggle.js',

    // course-context.js joined on 16 Sep 2026, when a second qualification made
    // "which course is this page about" a question rather than a constant. The
    // four files above read the answer from it, and a copy of it that disagreed
    // with them would file material and progress under the wrong course.
    'course-context.js',

    // The graduate list. Centenary's people, not the client's, so it is the same
    // list on all four sites and there is no reason for four copies of it to
    // disagree about who has given consent. graduates.html is NOT here: like
    // every other .html it carries the site's own chrome.
    'graduates.js',

    // The trainer list, for exactly the same reason. Centenary engages the
    // specialists and they teach on every academy, so one list decides who has
    // consented and who has not — four copies would eventually disagree, and the
    // thing they would disagree about is whether a named person may be published.
    // trainers.html is NOT here, and neither is styles.css: both carry the site's
    // own chrome and have to be copied into a target repo by hand before this
    // file or lib/chrome.php is synced into it, or the nav link 404s there.
    'trainers.js',

    // The partner programme menu — Fisha Renaissance's 57 programmes. Their
    // offering is Centenary's to place, not any one client's, so the list is one
    // list. Which SITES show it is a separate decision, made by whether that
    // site's courses.html carries the band: as of 24 Aug 2026, SPS and Fungi.
    // programmes.html is not here; like every other .html it carries the site's
    // own chrome, and neither is the .pg-* block in styles.css.
    'programmes.js',

    // The registered curricula — Project Manager, Procurement Officer since
    // 16 Sep 2026, and New Venture Creation since 23 Sep 2026. Identical in
    // every repository and read by module.html, the pathway page and the
    // Material admin page — one source of truth for the module codes, or the
    // admin page offers slots for modules that no longer exist. Generated from
    // the provider's own documents, never hand-edited.
    //
    // nvc-modules.js also carries the LABELS that keep a unit-standard
    // qualification from being described in QCTO language — "knowledge module",
    // "notional hours", "EISA". A stale copy of it would put the wrong words on
    // a page rather than merely an old module title, so it travels with them.
    'pm-modules.js', 'po-modules.js', 'nvc-modules.js',
    // The two Software Developer certificates (20 Nov 2026), admin-only until
    // published. The PHP pages that load them are on this list, so these must be.
    'sd-modules.js', 'aisd-modules.js',

    // Server configuration and the tools.
    '.htaccess',
    'tools/migrate.php', 'tools/make-user.php', 'tools/make-deploy-zip.php',
    'tools/dev-server.php',
];

/* Never synced, and listed explicitly so that adding a file to the wrong side
   of the line is a decision somebody made rather than an omission. */
$neverSync = [
    'lib/brand.php',        // the whole point: this is what makes a site itself
    'lib/config.local.php', // gitignored, developer's own, points at their SQLite
    'tools/sync-backend.php',
];

/* The one file that is neither wholly shared nor wholly local. Its palette
   belongs to the client and its component styles belong to the application, so
   the application's half lives between two markers and only that half moves. */
const CSS_FILE  = 'styles.css';
const CSS_BEGIN = '/* >>> SHARED ACADEMY STYLES — BEGIN';
const CSS_END   = '/* <<< SHARED ACADEMY STYLES — END';

/* ---------------------------------------------------------------------------
   Targets
   --------------------------------------------------------------------------- */

/* M-T joined on 12 Sep 2026, the day it was stood up — added here at once rather
   than "when it goes live", because a site left off this list is exactly how
   Fungi drifted 293 lines behind. Inhance joined on 25 Sep 2026 for the same
   reason, on the day it was cloned and while it is still only a pitch: a site
   that is not on this list is a site whose shared core stops moving, and
   "we'll add it when they sign" is how that starts. Tracker is still named
   explicitly on the command line, since it has no remote and cannot be
   deployed. Anglo American and ALT Capital Partners joined on 27 Oct 2026, late
   — both were cloned without being added, which is the drift described above. */
$defaultTargets = ['../fungi', '../Maziv', '../Equinix', '../M-T', '../cricketsa', '../inhance',
                   '../angloAmerican', '../altcapitalpartners', '../aiandu', '../newgx',
                   /* Centenary Networks Academy, cloned from SPS 19 Nov 2026. */
                   '../centenary'];
$targets = $only ?: $defaultTargets;

/* ---------------------------------------------------------------------------
   Refuse to copy uncommitted work
   --------------------------------------------------------------------------- */

if ($mode === 'apply' && !$force) {
    $status = (string) shell_exec('cd ' . escapeshellarg($root) . ' && git status --porcelain 2>&1');

    /* Only the files this run would actually copy. An earlier version refused on
       any dirty file at all, which sounds safer and is not: it fires on a
       scratch directory somebody left lying around, so the habit it teaches is
       --force, and --force is the one thing that must stay rare. Narrow the
       question to "is what I am about to copy committed?" and the answer is
       almost always yes, so a refusal means something. */
    $dirty = [];
    foreach (explode("\n", $status) as $line) {
        $path = trim(substr($line, 2));
        if ($path === '') continue;
        if (str_contains($path, ' -> ')) $path = substr($path, strpos($path, ' -> ') + 4);
        $path = trim($path, '"');
        if (in_array($path, $shared, true) || $path === CSS_FILE) $dirty[] = trim($line);
    }

    if ($dirty) {
        fwrite(STDERR,
            "These are on the shared manifest and are not committed, so a sync now\n"
          . "would copy something that exists in no commit here and cannot be traced\n"
          . "back to one. Commit first, or pass --force if you know why you want this.\n\n"
          . '  ' . implode("\n  ", $dirty) . "\n\n");
        exit(1);
    }
}

/* ---------------------------------------------------------------------------
   Helpers
   --------------------------------------------------------------------------- */

/** Compare ignoring line endings only. The repositories disagree about CRLF and
    that is not drift worth reporting; anything else is. */
function same(string $a, string $b): bool
{
    return str_replace("\r\n", "\n", $a) === str_replace("\r\n", "\n", $b);
}

function css_region(string $css, string $where): ?string
{
    $i = strpos($css, CSS_BEGIN);
    $j = strpos($css, CSS_END);
    if ($i === false || $j === false || $j < $i) {
        fwrite(STDERR, "  ! $where: styles.css has no shared-styles markers\n");
        return null;
    }
    $end = strpos($css, "*/", $j);
    return substr($css, $i, ($end === false ? $j : $end + 2) - $i);
}

$verb  = $mode === 'apply' ? 'wrote' : 'would write';
$total = ['same' => 0, 'changed' => 0, 'new' => 0, 'missing' => 0];

/* ---------------------------------------------------------------------------
   Do it
   --------------------------------------------------------------------------- */

foreach ($targets as $t) {
    $dir = realpath(str_starts_with($t, '.') ? $root . '/' . $t : $t);
    if ($dir === false || !is_dir($dir)) {
        printf("\n%s — not there, skipped\n", $t);
        continue;
    }
    if (realpath($dir) === realpath($root)) {
        printf("\n%s — that is SPS itself, skipped\n", $t);
        continue;
    }

    printf("\n=== %s ===\n", $dir);

    /* A target without lib/brand.php has never been set up, and copying the
       application into it would give a site that fails on every page with
       "no lib/brand.php". Say so instead. */
    if (!is_file($dir . '/lib/brand.php')) {
        printf("  ! no lib/brand.php — set one up first (copy SPS's and change the nouns)\n");
    }

    foreach ($shared as $rel) {
        $src = $root . '/' . $rel;
        $dst = $dir . '/' . $rel;
        if (!is_file($src)) { printf("  ! MISSING IN SPS  %s\n", $rel); $total['missing']++; continue; }

        $new = (string) file_get_contents($src);
        $old = is_file($dst) ? (string) file_get_contents($dst) : null;

        if ($old !== null && same($old, $new)) { $total['same']++; continue; }

        $label = $old === null ? 'new    ' : 'changed';
        $total[$old === null ? 'new' : 'changed']++;
        printf("  %s  %s\n", $label, $rel);

        if ($mode === 'apply') {
            $d = dirname($dst);
            if (!is_dir($d)) mkdir($d, 0775, true);
            file_put_contents($dst, $new);
        }
    }

    /* --- the managed region of styles.css ------------------------------- */
    $srcCss = (string) file_get_contents($root . '/' . CSS_FILE);
    $region = css_region($srcCss, 'sps');
    $dstCssPath = $dir . '/' . CSS_FILE;

    if ($region !== null && is_file($dstCssPath)) {
        $dstCss = (string) file_get_contents($dstCssPath);
        $have   = css_region($dstCss, basename($dir));

        if ($have === null) {
            // First sync into this site: append the block.
            printf("  new      %s  (shared block appended)\n", CSS_FILE);
            $total['new']++;
            if ($mode === 'apply') {
                file_put_contents($dstCssPath, rtrim($dstCss) . "\n\n" . $region . "\n");
            }
        } elseif (!same($have, $region)) {
            printf("  changed  %s  (shared block, %d lines)\n",
                   CSS_FILE, substr_count($region, "\n"));
            $total['changed']++;
            if ($mode === 'apply') {
                file_put_contents($dstCssPath, str_replace($have, $region, $dstCss));
            }
        } else {
            $total['same']++;
        }
    }

    foreach ($neverSync as $rel) {
        if (is_file($dir . '/' . $rel)) printf("  kept     %s  (never synced)\n", $rel);
    }
}

printf("\n%d identical, %d %s, %d new, %d missing in SPS\n",
       $total['same'], $total['changed'], $verb, $total['new'], $total['missing']);

if ($mode === 'check' && ($total['changed'] || $total['new'])) exit(1);
