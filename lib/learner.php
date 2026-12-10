<?php
declare(strict_types=1);

/* Learner accounts, enrolments, and progress that survives a change of browser.
 *
 * WHY ACCOUNTS EXIST AT ALL
 *
 * Progress used to live in localStorage, which was the right answer while the
 * sites were static files on GitHub Pages — there was nowhere else to put it.
 * It has three properties nobody chose:
 *
 *   - it is tied to one browser on one device, so a learner who opens the site
 *     on their phone starts again from zero;
 *   - clearing browsing data deletes months of work with no warning;
 *   - on a shared site machine, the next learner sees the previous learner's
 *     record — which is a disclosure of somebody's training performance to a
 *     colleague, not merely an inconvenience.
 *
 * An account fixes all three, and it is the same three-line answer to every
 * "can we do what GIBS does": gated material, a real dashboard, submissions
 * that are attributable. All of it reduces to the site knowing who you are.
 *
 * HOW SOMEBODY GETS AN ACCOUNT
 *
 * An administrator presses "Enrol" on a registration. There is no self-signup,
 * and that is a decision rather than an omission: the site is on a public URL,
 * so self-signup without a verified address would mean anybody who can type an
 * email address gets an account, with nothing behind the door but our own
 * material.
 *
 * The credential can reach the learner two ways — see $delivery on
 * learner_enrol_registration() below and lib/invite.php. Both are still
 * entirely admin-initiated; only the last step differs:
 *
 *   - shown once on screen, for the administrator to hand over in person; or
 *   - a one-time set-password link, emailed by lib/invite.php.
 *
 * The email route depends on mail this server cannot yet be relied on to
 * deliver — the domain's SPF record still authorises Google rather than
 * Xneelo, see lib/mail.php — so admin.php offers both and defaults to the one
 * that always works.
 *
 * WHAT IS DELIBERATELY NOT HERE
 *
 * No consent row is written when an account is created. Consent is not the
 * lawful basis for it: the learner asked to be put on a course, and giving them
 * a way to reach the material is performance of that, not a separate purpose
 * they need to agree to. Writing a consent row nobody ticked would be evidence
 * of something that did not happen, which is worse than no row. What we do
 * record is the administrator who enrolled them, in the audit log and on the
 * enrolment itself, so "why does this person have access" has a name and a date
 * against it.
 */

defined('APP_BOOTED') or exit('lib/learner.php is not a page.');

/* Progress is one row per tick. This ceiling is not a business rule — it is the
   most rows any legitimate learner could produce (11 modules × 51 topics for
   the Project Manager, with room for a second qualification) rounded up, so a
   script pointed at the endpoint fills a log rather than a disk. */
const LEARNER_PROGRESS_MAX_ROWS = 2000;

/**
 * The qualifications an SPS learner is ENROLLED on, as opposed to the courses
 * the catalogue links to.
 *
 * The short list is the point. The internationally recognised courses on the
 * catalogue page are studied on Coursera or edX, where the enrolment is between
 * the learner and that provider — recording one here would be inventing a
 * record we do not hold. What Centenary enrols people on is the Project Manager
 * qualification, the programmes we run ourselves, and a catch-all short course
 * whose title comes from whatever the learner registered for.
 *
 * Computer Technician was here until August 2026 and was removed on Kgomotso's
 * instruction. Anyone already enrolled against that slug keeps their row: this
 * list governs what a new enrolment may be filed under, and learner_course_title()
 * falls back to the registered wording for a slug it no longer recognises.
 *
 * 'tracked' says whether this site carries the module structure for the course.
 * Today exactly one does; pm-modules.js is that structure, and it is generated
 * from the registered curriculum rather than written by hand.
 */
function learner_catalogue(): array
{
    $catalogue = [
        'project-management' => [
            'title'   => 'Occupational Certificate: Project Manager',
            'note'    => 'NQF 5 · 240 credits · SAQA 101869',
            'tracked' => true,
            'assessed' => 'the qualification is awarded by the QCTO after the EISA',
        ],
        /* Added 16 Sep 2026 as the second accredited qualification. Listed as a
           NON-ACCREDITED SHORT COURSE since 26 Oct 2026, on Kgomotso's word: the
           full certificate accreditation has expired, and the QCTO is bringing it
           back as a short skills course with credits that are not confirmed yet.
           Until they are, no title, note or sentence here may claim an NQF level,
           credits or a SAQA ID. Its module structure is po-modules.js.
           NOT the same thing as 'procurement' below, which is the customised
           skills course — they are told apart by slug everywhere. */
        'procurement-officer' => [
            'title'   => 'Procurement Officer',
            'note'    => 'A short course, not an accredited qualification',
            'tracked' => true,
            'assessed' => 'this short course is not accredited, so it does not lead to a registered qualification',
        ],
        /* Added 23 Sep 2026 as the third accredited qualification (Skills
           Programme 1 of the FETC). Listed as a NON-ACCREDITED SHORT COURSE
           beside the Procurement Officer since 26 Oct 2026, on Kgomotso's word.
           Its module structure is nvc-modules.js.

           NOT the same thing as the 'new-venture' short course in the
           catalogue, which is an AI course of a similar name. They are told
           apart by slug everywhere. */
        'new-venture-creation' => [
            'title'   => 'New Venture Creation',
            'note'    => 'A short course, not an accredited qualification',
            'tracked' => true,
            'assessed' => 'this short course is not accredited, so it does not lead to a registered qualification',
        ],
        /* A professional REGISTRATION route, added 28 Sep 2026 — the first thing
           in this catalogue that is not a course and never becomes one.
           Candidacy is structured mentoring on engineering work a candidate is
           already doing, so that it adds up to what the Engineering Council of
           South Africa asks. ECSA registers people. Centenary prepares them and
           awards nothing at the end of it.

           TECHNICIAN CATEGORY ONLY (Sibusiso, 28 Sep 2026). The programme this
           was modelled on lists technologist and engineer routes as well; we
           hold neither, and a candidate who reads otherwise collects the wrong
           evidence for years before anyone notices.

           tracked => false, and it must stay that way until ECSA's own
           competency standard for the technician category is in hand. There is
           no module structure to parse, and an invented one would be a
           curriculum for a registration that nobody assesses that way. */
        'engineering-candidacy' => [
            'title'   => 'Engineering Candidacy Programme',
            'note'    => 'Professional registration with ECSA · Technician category · not an NQF qualification',
            'tracked' => false,
            /* Not 'assessed'. See learner_assessment_route(): 'assessed' adds a
               clause to a sentence that opens with Centenary deciding, and on
               this one Centenary decides nothing at all — so this replaces the
               whole sentence, capital and full stop included. */
            'route'   => 'Registration as a Professional Engineering Technician is the '
                       . 'Engineering Council of South Africa’s decision, on its own '
                       . 'assessment of your evidence.',
        ],
        /* The two Software Developer occupational certificates, added 20 Nov
           2026 when the provider's packs arrived (SAQA 118707 and 118792).
           ACCREDITED, on Kgomotso's rule of 20 Nov 2026 (via Sibusiso): "the
           ones we have material for are the accredited, the ones without
           material are short courses for now". Procurement Officer and New
           Venture Creation stay short courses all the same (Sibusiso, same day:
           her 26 Oct decision stands until she says otherwise).
           ADMIN-ONLY until the branded material is uploaded and checked: an
           admin can put a learner on one, but they are not in
           LEARNER_SELF_ENROL_COURSES and not on the public catalogue yet.
           Module structure: sd-modules.js and aisd-modules.js.
           NOT the same thing as 'ai-software-development' below, the short
           professional programme. Told apart by slug everywhere. */
        'software-developer' => [
            'title'   => 'Occupational Certificate: Software Developer',
            'note'    => 'NQF 5 · 220 credits · SAQA 118707',
            'tracked' => true,
            'admin_only' => true,
            'assessed' => 'the qualification is awarded by the QCTO after the EISA',
        ],
        /* No NQF level in the note: the pack never states the qualification's
           own level (NQF 4 is its entry requirement). Add it from the SAQA
           record, not by inference from the modules. */
        'ai-software-developer' => [
            'title'   => 'Occupational Certificate: AI Software Developer',
            'note'    => 'NQF 4 · 209 credits · SAQA 118792',
            'tracked' => true,
            'admin_only' => true,
            'assessed' => 'the qualification is awarded by the QCTO after the EISA',
        ],
        'ai-software-development' => [
            'title'   => 'AI & Software Development',
            'note'    => 'A professional programme, not an accredited qualification',
            'tracked' => false,   // no module structure on the site yet
        ],
        /* "Skills course" is Kgomotso's own label for these, given 22 Aug 2026:
           a customised short course, built with a specialist, deliberately not
           accredited. Only the Project Manager route is the qualification. */
        'procurement' => [
            'title'   => 'Procurement Skills',
            'note'    => 'A skills course — customised, and not accredited',
            'tracked' => false,   // no module structure on the site yet
        ],
        'short-course' => [
            'title'   => null,   // whatever the registration asked for
            'note'    => 'A short course, not an accredited qualification',
            'tracked' => false,
        ],
    ];

    /* A site's own courses, from 'extra_courses' in its lib/brand.php — Anglo
       American's foundation learning for Sishen Mine is the first. Same shape as
       the entries above, placed before the catch-all short course. They cannot
       replace a shared course: + keeps the left-hand key. */
    $short = ['short-course' => $catalogue['short-course']];
    unset($catalogue['short-course']);
    return $catalogue + brand_list('extra_courses') + $short;
}

/* The courses a learner may put themselves on, at sign-up (signup.php) and from
   "Add a course" on /my. Added 10 Nov 2026 when Kgomotso removed the HR step.
   Only courses with modules and material behind them: a course with nothing on
   the platform yet would be an empty dashboard and a question for HR. */
const LEARNER_SELF_ENROL_COURSES = ['project-management', 'procurement-officer', 'new-venture-creation'];

/* The self-enrol list for THIS academy: the shared list above plus whatever its
   lib/brand.php names in 'self_enrol_extra' (2 Dec 2026, AI&U: the two Software
   Developer certificates, for the hub learners). Only a course this catalogue
   knows and carries the module structure for ('tracked') can be added, so a
   typo or an empty course can never reach a sign-up form. Every caller uses
   this, never the constant, so a site's additions show everywhere at once. */
function learner_self_enrol_courses(): array
{
    $cat  = learner_catalogue();
    $list = LEARNER_SELF_ENROL_COURSES;
    foreach (brand_list('self_enrol_extra') as $slug) {
        $slug = (string) $slug;
        if (isset($cat[$slug]) && !empty($cat[$slug]['tracked']) && !in_array($slug, $list, true)) {
            $list[] = $slug;
        }
    }
    return $list;
}

function learner_course_valid(string $slug): bool
{
    return array_key_exists($slug, learner_catalogue());
}

/**
 * The sentence that says who actually decides competence on a course, for the
 * many places that disclaim a self-check score, a progress bar or a letter.
 *
 * WHY THIS IS NOT ONE CONSTANT ANY MORE
 *
 * It was, and it said "the qualification is awarded by the QCTO after the EISA"
 * — true of both occupational certificates and written into quiz.php,
 * lib/letters.php, my.php and privacy.php as a fact about the platform. FETC:
 * New Venture Creation is a legacy unit-standard qualification: there is no
 * EISA and the QCTO does not award it. A registered assessor decides, a
 * moderator confirms, the SETA verifies.
 *
 * Telling a learner the wrong awarding body is not a wording slip. It is the
 * wrong answer to "what do I have to do to pass", so the sentence comes off the
 * course, from learner_catalogue()['assessed'], and the fallback says only what
 * is true of every course on the platform.
 */
function learner_assessment_route(string $slug): string
{
    $cat = learner_catalogue()[$slug] ?? null;

    /* AND WHEN CENTENARY DECIDES NOTHING AT ALL
       'assessed' extends a sentence whose opening clause is "Being found
       competent is Centenary's decision". The engineering candidacy programme
       is not assessed by Centenary in any sense: ECSA registers, on its own
       assessment, after its own review. Appending a clause there would leave
       the untrue half standing, so 'route' replaces the sentence outright. It
       is a whole sentence in the catalogue, punctuation and all. */
    if (isset($cat['route']) && $cat['route'] !== '') return (string) $cat['route'];

    $tail = $cat['assessed'] ?? null;
    return 'Being found competent is Centenary’s decision after the real assessment'
        . ($tail ? ', and ' . $tail : '') . '.';
}

/** The title to store on the enrolment, given the slug and what was registered for. */
function learner_course_title(string $slug, ?string $registered = null): string
{
    $cat = learner_catalogue()[$slug] ?? null;
    if ($cat === null) return trim((string) $registered) ?: 'Course to be confirmed';
    if ($cat['title'] !== null) return $cat['title'];
    return trim((string) $registered) ?: 'Course to be confirmed';
}

function learner_course_tracked(string $slug): bool
{
    return (bool) (learner_catalogue()[$slug]['tracked'] ?? false);
}

/**
 * Split a single name field into first and last.
 *
 * The registration form asks for one "Name", because asking a person to file
 * themselves into two boxes is a small rudeness and the form is the first thing
 * they see. The users table has two columns because greetings and sorting both
 * want the first name on its own. This is where the two shapes meet, and it
 * does the obvious thing: everything after the first word is the surname, and a
 * single word is a first name with no surname rather than a surname with no
 * first name — "Hello, Thabo" reads better than "Hello," on the dashboard.
 */
function learner_split_name(string $full): array
{
    $parts = preg_split('/\s+/', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) return ['Learner', ''];
    $first = array_shift($parts);
    return [mb_substr($first, 0, 80), mb_substr(implode(' ', $parts), 0, 80)];
}

/* ---------------------------------------------------------------------------
   Enrolling
   --------------------------------------------------------------------------- */

/**
 * Turn a registration into a learner account and an enrolment.
 *
 * Idempotent in the ways that matter, because the button is on a table row and
 * will be pressed twice. An existing account is reused and its password is NOT
 * reset — resetting it would lock out somebody who is already working, to fix
 * nothing. An existing enrolment is left alone.
 *
 * $delivery chooses how a NEW account's credential reaches the learner:
 *
 *   'show'   (default) — a generated password is returned once, for the
 *            administrator to read off the screen and hand over in person or
 *            by phone. Always works, whatever state the domain's DNS is in.
 *   'invite' — no password is generated or ever known to us. Instead the new
 *            row gets an unusable random hash and an email carrying a
 *            one-time set-password link — see lib/invite.php. Depends on mail
 *            actually arriving, which mail from this server cannot yet be
 *            relied on to do; the caller must check 'invite_sent' and fall
 *            back to telling the administrator to use 'show' for this person
 *            if it came back false.
 *
 * Meaningless, and ignored, when the person already has an account: an
 * existing password is never touched by enrolling them on a second course.
 *
 * @return array{
 *   ok: bool, message: string, user: ?array, password: ?string,
 *   user_created: bool, enrolment_created: bool,
 *   invited: bool, invite_sent: ?bool
 * }
 */
function learner_enrol_registration(int $regId, string $courseSlug, string $delivery = 'show'): array
{
    $fail = static fn(string $m): array => [
        'ok' => false, 'message' => $m, 'user' => null, 'password' => null,
        'user_created' => false, 'enrolment_created' => false,
        'invited' => false, 'invite_sent' => null,
    ];

    if (!learner_course_valid($courseSlug)) {
        return $fail('That is not a course anyone can be enrolled on.');
    }

    $reg = db_one('SELECT * FROM registrations WHERE id = ? AND tenant_id = ?',
                  [$regId, tenant_id()]);
    if ($reg === null) return $fail('That registration no longer exists.');

    $email = mb_strtolower(trim((string) $reg['email']));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $fail('That registration has no usable email address, so there is '
                   . 'nothing to sign in with. Correct it with the learner first.');
    }

    $title      = learner_course_title($courseSlug, $reg['course_title'] ?? null);
    $admin      = current_user();
    $viaInvite  = $delivery === 'invite';

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $user         = db_one('SELECT * FROM users WHERE tenant_id = ? AND email = ?',
                               [tenant_id(), $email]);
        $password     = null;
        $userCreated  = false;

        if ($user === null) {
            [$first, $last] = learner_split_name((string) $reg['full_name']);

            /* Two very different secrets, depending on how it will reach the
               learner. 'show' generates something a person can read off the
               screen and type. 'invite' generates 32 random bytes nobody will
               ever read or type — the account has to have SOME password hash,
               and this one exists purely to be overwritten the moment the
               invite link is used. */
            $password = $viaInvite ? null : install_readable_password();
            $hash     = $viaInvite ? auth_hash(bin2hex(random_bytes(32))) : auth_hash($password);

            $uid = db_insert('users', [
                'tenant_id'     => tenant_id(),
                'email'         => $email,
                'password_hash' => $hash,
                'first_name'    => $first,
                'last_name'     => $last,
                'employee_no'   => ($reg['employee_no'] ?? '') !== '' ? $reg['employee_no'] : null,
                'department'    => ($reg['department']  ?? '') !== '' ? $reg['department']  : null,
                'role'          => 'learner',
                'status'        => 'active',
                'created_at'    => now(),
                'last_login_at' => null,
            ]);
            $user        = db_one('SELECT * FROM users WHERE id = ?', [$uid]);
            $userCreated = true;
        }

        $uid = (int) $user['id'];

        $already = db_value(
            'SELECT id FROM enrolments WHERE tenant_id = ? AND user_id = ? AND course_slug = ?',
            [tenant_id(), $uid, $courseSlug]
        );
        $enrolCreated = false;
        $enrolId      = $already === null ? null : (int) $already;

        if ($already === null) {
            $enrolId = db_insert('enrolments', [
                'tenant_id'       => tenant_id(),
                'user_id'         => $uid,
                'course_slug'     => $courseSlug,
                'course_title'    => $title,
                'registration_id' => (int) $reg['id'],
                'status'          => 'active',
                'enrolled_at'     => now(),
                'enrolled_by'     => $admin['id'] ?? null,
                'completed_at'    => null,
            ]);
            $enrolCreated = true;
        }

        /* Tie the registration to the person it became, and move it out of the
           "new" pile. Without this the list keeps asking to be actioned. */
        db_run('UPDATE registrations SET user_id = ?, status = ? WHERE id = ? AND tenant_id = ?',
               [$uid, 'enrolled', (int) $reg['id'], tenant_id()]);

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        app_log('ENROL FAILED (registration ' . $regId . '): ' . $ex->getMessage());
        return $fail('The enrolment could not be saved. Nothing was changed — please try again.');
    }

    // Outside the transaction: these describe something that already happened.
    if ($userCreated) {
        audit('learner.account_created', 'users', (int) $user['id'], 'from registration ' . $regId);
    }
    if ($enrolCreated) {
        // entity_id is the enrolment, not the learner — the audit table's
        // (entity, entity_id) index is what "everything that ever happened to
        // this enrolment" is looked up by, and pointing it at the user makes
        // that question unanswerable.
        audit('learner.enrolled', 'enrolments', $enrolId,
              'user ' . (int) $user['id'] . ' · ' . $courseSlug . ' — ' . $title);
    }

    /* The invite email, if that is the route asked for. Deliberately AFTER the
       audit calls above, so "an account was created" and "it was enrolled" are
       recorded even if mail fails outright — a failed send must never look
       like a failed enrolment. */
    $invited    = $userCreated && $viaInvite;
    $inviteSent = null;
    if ($invited) {
        /* One letter, not two: the invite and the welcome are the same message,
           because the learner should receive a single email that both confirms
           what they are registered for and offers the password link. See
           invite_send() and lib/letters.php. */
        $inviteSent = invite_create_and_send($user, (int) ($admin['id'] ?? 0), $title, $courseSlug);
    } elseif ($enrolCreated && function_exists('letter_send_welcome')) {
        /* The other route: the account already existed, or the administrator
           chose to read the password off the screen and hand it over. Either
           way the learner is newly enrolled on something and is owed the
           confirmation — WITHOUT a link and without a password, because in this
           branch there is no token to send and the password is not ours to
           email. Wrapped so that no email problem can fail an enrolment that
           has already been committed above. */
        try {
            letter_send_welcome($user, $courseSlug, $title, null);
        } catch (Throwable $e) {
            app_log('WELCOME LETTER FAILED (user ' . (int) $user['id'] . '): ' . $e->getMessage());
        }
    }

    if ($invited) {
        $message = $inviteSent
            ? 'Account created and enrolled on ' . $title . '. An email with a link to set '
                . 'a password is on its way to ' . $user['email'] . '.'
            : 'Account created and enrolled on ' . $title . ', but the invite email could not '
                . 'be sent. The account already exists, so re-enrolling will not generate a '
                . 'password — set one for them from the Accounts page instead.';
    } else {
        $message = $userCreated
            ? 'Account created and enrolled on ' . $title . '.'
            : ($enrolCreated
                ? 'That person already had an account — they are now also enrolled on ' . $title . '.'
                : 'They were already enrolled on ' . $title . '. Nothing was changed.');
    }

    return [
        'ok' => true, 'message' => $message, 'user' => $user, 'password' => $password,
        'user_created' => $userCreated, 'enrolment_created' => $enrolCreated,
        'invited' => $invited, 'invite_sent' => $inviteSent,
    ];
}

/**
 * Read a pasted list of people into rows a bulk add can use.
 *
 * WHY THIS IS FORGIVING
 *
 * The list arrives in an email, from somebody who is not thinking about format.
 * Kgomotso's came as bare addresses with the names in a separate line, and a
 * previous one came as "Name <address>". A parser that insists on one shape
 * means the administrator reformats eight lines by hand, which is the work this
 * is supposed to remove. So it accepts, per line:
 *
 *     someone@example.com
 *     Jane Doe <jane@example.com>
 *     jane@example.com  Jane Doe
 *     Jane Doe, jane@example.com
 *     Jane Doe <jane@example.com>   IN1234   Procurement
 *
 * The EMAIL is the anchor — it is the only field that must be there, because it
 * is what they sign in with. Everything else is whatever is left over: the first
 * leftover word is the first name, the rest the surname.
 *
 * A line it cannot read comes back as an error rather than a guess. An account
 * is a credential; inventing an address to make a line parse would create a
 * login nobody can use and a person who cannot be told why.
 *
 * @return array{rows: list<array{first:string,last:string,email:string}>,
 *               errors: list<array{line:int, text:string, why:string}>}
 */
function learner_parse_people(string $raw): array
{
    $rows = [];
    $errors = [];
    $seen = [];

    foreach (preg_split('/\r\n|\r|\n/', $raw) as $i => $line) {
        $n = $i + 1;
        $text = trim($line);
        if ($text === '') continue;
        /* A line of dashes or a heading somebody pasted along with the list. */
        if (preg_match('/^[-=_*#\s]+$/', $text)) continue;

        if (!preg_match('/[\w.+-]+@[\w.-]+\.\w{2,}/', $text, $m)) {
            $errors[] = ['line' => $n, 'text' => mb_substr($text, 0, 60),
                         'why'  => 'no email address on this line'];
            continue;
        }
        $email = mb_strtolower($m[0]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['line' => $n, 'text' => mb_substr($text, 0, 60),
                         'why'  => 'that address does not look right'];
            continue;
        }
        if (isset($seen[$email])) {
            $errors[] = ['line' => $n, 'text' => mb_substr($text, 0, 60),
                         'why'  => 'the same address is on line ' . $seen[$email]];
            continue;
        }
        $seen[$email] = $n;

        /* Whatever is not the address is the name. Punctuation that only ever
           separated the two is dropped; a hyphen or an apostrophe inside a name
           is not. */
        $rest = trim(str_replace($m[0], ' ', $text));
        $rest = trim(preg_replace('/[<>,;:|]+/', ' ', $rest) ?? '');
        $rest = trim(preg_replace('/\s+/', ' ', $rest) ?? '');

        [$first, $last] = $rest !== '' ? learner_split_name($rest) : ['', ''];
        if ($first === '' || $first === 'Learner') {
            /* No name given. The part before the @ is the best honest guess, and
               a visible guess beats "Learner" eight times down the account list.
               Dots and underscores separate names; a HYPHEN does not — it is
               usually inside one ("sha-sha"), so it stays and is capitalised on
               both sides. The administrator can type a real name in the box
               instead; this is only what happens when they paste bare addresses. */
            $local = (string) strstr($email, '@', true);
            $local = preg_replace('/[^a-z0-9.\-_]+/i', '', $local) ?? '';
            $local = trim((string) preg_replace('/[._]+/', ' ', $local));
            $local = (string) preg_replace_callback('/(^|[\s\-])([a-z])/',
                        static fn(array $m): string => $m[1] . strtoupper($m[2]), $local);
            [$first, $last] = learner_split_name($local !== '' ? $local : 'Learner');
        }

        $rows[] = ['first' => mb_substr($first, 0, 80),
                   'last'  => mb_substr($last, 0, 80),
                   'email' => mb_substr($email, 0, 190)];
    }

    return ['rows' => $rows, 'errors' => $errors];
}

/**
 * Enrol an account that already exists on a course, with no registration behind it.
 *
 * WHY THIS EXISTS (25 Sep 2026)
 *
 * Every enrolment used to come from a registration: somebody filled the form in,
 * an administrator pressed Enrol, and the two were joined up. That is the right
 * default and it stays the default — learner_enrol_registration() above is still
 * how a real learner arrives, and admin-users.php says so above its own form.
 *
 * But "Add someone" on that page creates an account with no registration, for a
 * colleague or a tester, and there was then NO way to put that person on a
 * course: the account existed, saw an empty dashboard, and the only route out
 * was to type a registration on their behalf and enrol that. Inventing a
 * registration to record something that never happened is worse than a nullable
 * column — registrations are evidence of somebody asking.
 *
 * So registration_id stays null here, which is exactly what it means: nobody
 * applied. Everything else is identical, including the audit line and the
 * welcome letter, because from the learner's side nothing is different.
 *
 * Idempotent: enrolling twice is a slip, and the unique key says so anyway.
 * Never touches a password — that is Set a new password, on the same page.
 *
 * @return array{ok: bool, message: string, enrolment_created: bool}
 */
function learner_enrol_user(int $userId, string $courseSlug): array
{
    $fail = static fn(string $m): array =>
        ['ok' => false, 'message' => $m, 'enrolment_created' => false];

    if (!learner_course_valid($courseSlug)) {
        return $fail('That is not a course anyone can be enrolled on.');
    }

    // Tenant-scoped, like every other lookup here: never trust a bare id.
    $user = db_one('SELECT * FROM users WHERE id = ? AND tenant_id = ?', [$userId, tenant_id()]);
    if ($user === null)                return $fail('That account no longer exists.');
    if ($user['role'] !== 'learner') {
        /* A trainer or an administrator on a course list would show up in that
           course's learner counts, its registers and its portfolio grid. Their
           access comes from their role, not from an enrolment. */
        return $fail('Only a learner account can be enrolled on a course. '
                   . 'Staff already see every course they are assigned to.');
    }

    $title = learner_course_title($courseSlug);

    $already = db_value('SELECT id FROM enrolments WHERE tenant_id = ? AND user_id = ? AND course_slug = ?',
                        [tenant_id(), $userId, $courseSlug]);
    if ($already !== null) {
        return ['ok' => true, 'enrolment_created' => false,
                'message' => trim($user['first_name'] . ' ' . $user['last_name'])
                           . ' was already on ' . $title . '. Nothing was changed.'];
    }

    try {
        $enrolId = db_insert('enrolments', [
            'tenant_id'       => tenant_id(),
            'user_id'         => $userId,
            'course_slug'     => $courseSlug,
            'course_title'    => $title,
            'registration_id' => null,        // nobody applied; see the note above
            'status'          => 'active',
            'enrolled_at'     => now(),
            'enrolled_by'     => current_user()['id'] ?? null,
            'completed_at'    => null,
        ]);
    } catch (Throwable $ex) {
        app_log('DIRECT ENROL FAILED (user ' . $userId . ', ' . $courseSlug . '): ' . $ex->getMessage());
        return $fail('That enrolment could not be saved. Nothing was changed — please try again.');
    }

    audit('learner.enrolled', 'enrolments', $enrolId,
          'user ' . $userId . ' · ' . $courseSlug . ' — ' . $title . ' (no registration)');

    /* The same confirmation a learner gets when an administrator enrols them off
       a registration, and wrapped the same way: an email problem must never
       fail an enrolment that is already committed. */
    if (function_exists('letter_send_welcome')) {
        try {
            letter_send_welcome($user, $courseSlug, $title, null);
        } catch (Throwable $e) {
            app_log('WELCOME LETTER FAILED (user ' . $userId . '): ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'enrolment_created' => true,
            'message' => trim($user['first_name'] . ' ' . $user['last_name'])
                       . ' is now enrolled on ' . $title . '.'];
}

/**
 * Take a learner off one course (10 Nov 2026, admin only — see admin-users.php).
 *
 * Removes the enrolment row, which is what every learner page and materials.php
 * check, so access to that course's modules and files ends at once. Their
 * progress, quiz attempts and uploads are kept: put them back on the course and
 * it is all still there. Removing those is what deleting the account is for.
 */
function learner_unenrol_user(int $userId, string $courseSlug): array
{
    $row = db_one('SELECT e.id, u.first_name, u.last_name FROM enrolments e JOIN users u ON u.id = e.user_id
                    WHERE e.tenant_id = ? AND e.user_id = ? AND e.course_slug = ?',
                  [tenant_id(), $userId, $courseSlug]);
    if ($row === null) return ['ok' => false, 'message' => 'They are not on that course.'];
    db_run('DELETE FROM enrolments WHERE id = ? AND tenant_id = ?', [(int) $row['id'], tenant_id()]);
    audit('learner.unenrolled', 'enrolments', (int) $row['id'], 'user ' . $userId . ' · ' . $courseSlug);
    return ['ok' => true, 'message' => trim($row['first_name'] . ' ' . $row['last_name'])
                                     . ' is no longer on ' . learner_course_title($courseSlug) . '.'];
}

/**
 * Delete an account for good (10 Nov 2026, Sibusiso: "admin must have the power
 * to remove an account, but first must un-enrol a learner").
 *
 * REFUSED unless: it is not your own account, it is not an administrator, it
 * is on no course (un-enrol first — that is the deliberate second step), and it
 * is not named as the facilitator of a class. Then everything held against the
 * person goes in one transaction: progress, quiz attempts and grants, logbook,
 * workbook uploads and RPL claims (and their files on disk, after the commit),
 * letters, attendance, consents, resets and invites. Registrations stay, with
 * the link to the account cleared, because they have their own 12-month purge.
 * The audit log keeps its rows: it records that things happened, and the
 * deletion itself is one of them. Columns that only say who DID something
 * (updated_by, marked_by...) are cleared rather than deleted.
 */
function learner_delete_account(int $userId, int $byUserId): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m];
    $u = db_one('SELECT * FROM users WHERE id = ? AND tenant_id = ?', [$userId, tenant_id()]);
    if ($u === null)                    return $fail('That account no longer exists.');
    if ($userId === $byUserId)          return $fail('You cannot delete your own account.');
    if ($u['role'] === 'admin')         return $fail('Administrator accounts cannot be deleted here. Change the role to learner first if this person should go.');
    $on = db_all('SELECT course_slug FROM enrolments WHERE tenant_id = ? AND user_id = ?', [tenant_id(), $userId]);
    if ($on) {
        return $fail('Un-enrol ' . trim($u['first_name'] . ' ' . $u['last_name']) . ' from '
                   . implode(', ', array_map(fn($r) => learner_course_title((string) $r['course_slug']), $on))
                   . ' first, then delete the account.');
    }
    $facil = (int) (db_optional(fn() => db_value('SELECT COUNT(*) FROM classes WHERE tenant_id = ? AND facilitator_id = ?',
                                                 [tenant_id(), $userId]), 0) ?? 0);
    if ($facil > 0) return $fail('This person is the facilitator of ' . $facil . ' class(es). Give those classes another facilitator first.');

    /* A table from a later release may not exist on a server that has not run
       /setup yet; that is "nothing to delete", not a failure. */
    $run = static function (string $sql, array $p): void {
        try { db_run($sql, $p); }
        catch (Throwable $e) {
            $m = $e->getMessage();
            if (stripos($m, 'no such table') === false && stripos($m, "doesn't exist") === false) throw $e;
        }
    };
    $files = static function (string $table) use ($userId): array {
        try {
            return array_values(array_filter(array_map(fn($r) => (string) ($r['disk_name'] ?? ''),
                db_all("SELECT disk_name FROM $table WHERE tenant_id = ? AND user_id = ?", [tenant_id(), $userId]))));
        } catch (Throwable $e) { return []; }
    };
    $poeFiles = $files('poe_files');
    $rplFiles = $files('rpl_claims');

    $owned = ['ai_tutor_access', 'rpl_credits', 'rpl_claims', 'poe_files', 'poe_submissions', 'quiz_attempt_grants',
              'quiz_attempts', 'class_attendance', 'logbook_entries', 'letters_sent', 'learner_progress',
              'progress_reports', 'trainer_courses', 'password_resets', 'account_invites', 'consents'];
    $byCols = [['enrolments', 'enrolled_by'], ['account_invites', 'invited_by'], ['quiz_attempt_grants', 'granted_by'],
               ['poe_submissions', 'updated_by'], ['class_attendance', 'marked_by'], ['rpl_claims', 'reviewed_by'],
               ['rpl_credits', 'decided_by'], ['rpl_standard', 'set_by'], ['materials', 'updated_by'],
               ['material_files', 'updated_by'], ['quizzes', 'updated_by'], ['topic_sections', 'updated_by'],
               ['course_links', 'updated_by'], ['class_links', 'updated_by'], ['classes', 'created_by'],
               ['notices', 'created_by'], ['trainer_courses', 'created_by'], ['ai_tutor_access', 'granted_by']];

    $pdo = db();
    $pdo->beginTransaction();
    try {
        /* Answers hang off attempts (fk_qans_attempt, no cascade), so they go
           first or MySQL refuses the attempts. SQLite does not enforce it, which
           is how a local test would miss this. */
        $run('DELETE FROM quiz_attempt_answers WHERE tenant_id = ? AND attempt_id IN
                (SELECT id FROM quiz_attempts WHERE tenant_id = ? AND user_id = ?)',
             [tenant_id(), tenant_id(), $userId]);
        foreach ($owned as $t) $run("DELETE FROM $t WHERE tenant_id = ? AND user_id = ?", [tenant_id(), $userId]);
        $run('UPDATE registrations SET user_id = NULL WHERE tenant_id = ? AND user_id = ?', [tenant_id(), $userId]);
        foreach ($byCols as [$t, $c]) $run("UPDATE $t SET $c = NULL WHERE tenant_id = ? AND $c = ?", [tenant_id(), $userId]);
        db_run('DELETE FROM users WHERE id = ? AND tenant_id = ?', [$userId, tenant_id()]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        app_log('ACCOUNT DELETE FAILED (user ' . $userId . '): ' . $e->getMessage());
        return $fail('The account could not be deleted. Nothing was changed. (' . mb_substr($e->getMessage(), 0, 160) . ')');
    }

    foreach ([['poe-files', $poeFiles], ['rpl-files', $rplFiles]] as [$sub, $names]) {
        $dir = $names ? app_private_dir($sub) : null;
        if ($dir === null) continue;
        foreach ($names as $n) {
            if (preg_match('/^[a-f0-9]{16,64}$/', $n)) @unlink($dir . '/' . $n);
        }
    }
    audit('user.deleted', 'users', $userId, 'role ' . $u['role'] . ' · ' . (count($poeFiles) + count($rplFiles)) . ' file(s) removed');
    return ['ok' => true, 'message' => trim($u['first_name'] . ' ' . $u['last_name']) . '’s account and everything held against it has been deleted.'];
}

/** Everything this learner is on, newest first. */
function learner_enrolments(int $userId): array
{
    return db_all(
        'SELECT * FROM enrolments WHERE tenant_id = ? AND user_id = ? ORDER BY enrolled_at DESC, id DESC',
        [tenant_id(), $userId]
    );
}

/** Is this learner on this course? Everything that reads progress asks first. */
function learner_is_enrolled(int $userId, string $courseSlug): bool
{
    return db_value(
        'SELECT id FROM enrolments WHERE tenant_id = ? AND user_id = ? AND course_slug = ? AND status = ?',
        [tenant_id(), $userId, $courseSlug, 'active']
    ) !== null;
}

/* ---------------------------------------------------------------------------
   Progress

   Deliberately dumb storage. This file knows that a course has modules and a
   module has items; it does not know that there are eleven of them, or what
   they are called, or how many credits each carries. That lives in
   pm-modules.js, generated from the registered curriculum, and having a second
   copy of it in PHP would guarantee the two disagree eventually.
   --------------------------------------------------------------------------- */

function learner_valid_course_slug(string $s): bool
{
    return (bool) preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', $s);
}

function learner_valid_code(string $s, int $max): bool
{
    return $s !== '' && mb_strlen($s) <= $max && (bool) preg_match('/^[A-Za-z0-9._-]+$/', $s);
}

/** UTC 'Y-m-d H:i:s' as the ISO string the browser side has always used. */
function learner_iso(string $sqlDatetime): string
{
    return str_replace(' ', 'T', $sqlDatetime) . 'Z';
}

/**
 * A learner's progress on one course, in the nested shape the pages expect:
 *
 *   { "KM-01": { "topics": { "KM-01-KT01": "2026-08-18T09:00:00Z" },
 *                "done":   "2026-08-20T…" | null } }
 *
 * That shape is not new — it is exactly what was in localStorage, kept
 * unchanged so the module page and the report page did not have to be rewritten
 * around a different structure, and so an import of somebody's existing browser
 * progress is a copy rather than a translation.
 */
function learner_progress_tree(int $userId, string $courseSlug): array
{
    $rows = db_all(
        'SELECT module_code, item_code, completed_at FROM learner_progress
          WHERE tenant_id = ? AND user_id = ? AND course_slug = ?
          ORDER BY module_code, item_code',
        [tenant_id(), $userId, $courseSlug]
    );

    $tree = [];
    foreach ($rows as $r) {
        $m = (string) $r['module_code'];
        if (!isset($tree[$m])) $tree[$m] = ['topics' => new stdClass(), 'done' => null];

        if ((string) $r['item_code'] === '') {
            $tree[$m]['done'] = learner_iso((string) $r['completed_at']);
        } else {
            if ($tree[$m]['topics'] instanceof stdClass) $tree[$m]['topics'] = [];
            $tree[$m]['topics'][(string) $r['item_code']] = learner_iso((string) $r['completed_at']);
        }
    }
    return $tree;
}

/**
 * Tick or un-tick one thing.
 *
 * An empty $item is the module-complete row rather than a missing value — see
 * the note on item_code in schema.mysql.sql. Un-ticking DELETES: a tick the
 * learner has taken back is not something we have a purpose for keeping.
 *
 * @return bool whether the row is now present
 */
function learner_progress_set(
    int $userId, string $courseSlug, string $module, string $item, bool $on
): bool {
    $existing = db_value(
        'SELECT id FROM learner_progress
          WHERE tenant_id = ? AND user_id = ? AND course_slug = ? AND module_code = ? AND item_code = ?',
        [tenant_id(), $userId, $courseSlug, $module, $item]
    );

    if ($on) {
        if ($existing !== null) return true;
        if (learner_progress_row_count($userId) >= LEARNER_PROGRESS_MAX_ROWS) {
            app_log('PROGRESS CAP hit for user ' . $userId);
            return false;
        }
        db_insert('learner_progress', [
            'tenant_id'    => tenant_id(),
            'user_id'      => $userId,
            'course_slug'  => $courseSlug,
            'module_code'  => $module,
            'item_code'    => $item,
            'completed_at' => now(),
        ]);
        return true;
    }

    if ($existing !== null) {
        db_run('DELETE FROM learner_progress WHERE id = ? AND tenant_id = ? AND user_id = ?',
               [(int) $existing, tenant_id(), $userId]);
    }
    return false;
}

function learner_progress_has(int $userId, string $courseSlug, string $module, string $item): bool
{
    return db_value(
        'SELECT id FROM learner_progress
          WHERE tenant_id = ? AND user_id = ? AND course_slug = ? AND module_code = ? AND item_code = ?',
        [tenant_id(), $userId, $courseSlug, $module, $item]
    ) !== null;
}

function learner_progress_row_count(int $userId): int
{
    return (int) db_value(
        'SELECT COUNT(*) FROM learner_progress WHERE tenant_id = ? AND user_id = ?',
        [tenant_id(), $userId]
    );
}

/**
 * When a tick was made, according to the browser bringing it across.
 *
 * The date matters: it is printed on the progress report a manager signs, so
 * importing somebody's year of work as if it all happened this afternoon would
 * quietly falsify the record. It is also entirely under the client's control,
 * so it is bounded rather than trusted — a date that will not parse, or is in
 * the future, or predates the site itself, becomes now(). Neither end of that
 * range is a security control; both stop an obvious mistake being written down
 * as fact.
 */
function learner_import_when($raw): string
{
    if (!is_string($raw) || $raw === '') return now();
    $t = strtotime($raw);
    if ($t === false) return now();
    if ($t > time()) return now();
    if ($t < strtotime('2026-01-01')) return now();
    return gmdate('Y-m-d H:i:s', $t);
}

/**
 * Copy a browser's saved progress into the account, once.
 *
 * This exists because the alternative is telling five people who have been
 * ticking modules off for weeks that their record starts again today. It only
 * ADDS: anything already on the account wins, so running it twice adds nothing
 * and it can never undo a tick made since.
 *
 * @param array $tree the localStorage shape, straight off the browser and
 *                    therefore not trusted: every code is validated and
 *                    anything that fails is skipped rather than stored.
 * @return int rows actually inserted
 */
function learner_progress_import(int $userId, string $courseSlug, array $tree): int
{
    $added = 0;

    /** Insert only if it is not already there, and report honestly. */
    $add = static function (string $module, string $item, $when) use ($userId, $courseSlug, &$added): bool {
        if (learner_progress_has($userId, $courseSlug, $module, $item)) return true;
        if (learner_progress_row_count($userId) >= LEARNER_PROGRESS_MAX_ROWS) return false;
        db_insert('learner_progress', [
            'tenant_id'    => tenant_id(),
            'user_id'      => $userId,
            'course_slug'  => $courseSlug,
            'module_code'  => $module,
            'item_code'    => $item,
            'completed_at' => learner_import_when($when),
        ]);
        $added++;
        return true;
    };

    foreach ($tree as $module => $entry) {
        $module = (string) $module;
        if (!learner_valid_code($module, 20) || !is_array($entry)) continue;

        $topics = $entry['topics'] ?? [];
        if (is_array($topics)) {
            foreach ($topics as $code => $when) {
                $code = (string) $code;
                if (!learner_valid_code($code, 40)) continue;
                if (!$add($module, $code, $when)) break 2;   // the ceiling
            }
        }

        if (!empty($entry['done'])) {
            $add($module, '', $entry['done']);
        }
    }

    if ($added > 0) {
        audit('learner.progress_imported', 'learner_progress', $userId,
              $courseSlug . ': ' . $added . ' items from browser storage');
    }
    return $added;
}

/**
 * Progress counts for a whole page of learners, in one query.
 *
 * Exists because privacy.php tells learners "the academy can see your ticks and
 * their dates, and uses them to know who needs help" — and for the first day
 * after learner accounts shipped, no page in the administration area read the
 * table at all. A privacy notice describing a capability nobody has is worse
 * than one that admits the gap, so the honest fix was to build the capability
 * rather than reword the sentence.
 *
 * DELIBERATELY NO PERCENTAGE. A percentage needs a denominator, the denominator
 * is the registered curriculum, and that lives in pm-modules.js where it is
 * generated from the provider's guides. Copying "51 topics" into PHP would
 * create a second source of truth that silently disagrees the first time a
 * module changes. Counts answer the question that actually gets asked — who has
 * not started, and who has stopped — without needing one.
 *
 * @return array<int, array<string, array{topics:int, modules:int, last:?string}>>
 *         user id => course slug => counts
 */
function learner_progress_counts_bulk(array $userIds): array
{
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
    if (!$userIds) return [];

    $in   = implode(',', array_fill(0, count($userIds), '?'));
    $rows = db_optional(fn() => db_all(
        'SELECT user_id, course_slug,
                SUM(CASE WHEN item_code <> ? THEN 1 ELSE 0 END) AS topics,
                SUM(CASE WHEN item_code =  ? THEN 1 ELSE 0 END) AS modules,
                MAX(completed_at) AS last_at
           FROM learner_progress
          WHERE tenant_id = ? AND user_id IN (' . $in . ')
          GROUP BY user_id, course_slug',
        array_merge(['', '', tenant_id()], $userIds)
    ), []);

    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['user_id']][(string) $r['course_slug']] = [
            'topics'  => (int) $r['topics'],
            'modules' => (int) $r['modules'],
            'last'    => $r['last_at'] !== null ? (string) $r['last_at'] : null,
        ];
    }
    return $out;
}

/** Everything on one course, gone. The learner's own choice, from their report page. */
function learner_progress_clear(int $userId, string $courseSlug): int
{
    $n = db_run('DELETE FROM learner_progress WHERE tenant_id = ? AND user_id = ? AND course_slug = ?',
                [tenant_id(), $userId, $courseSlug])->rowCount();
    if ($n > 0) {
        audit('learner.progress_cleared', 'learner_progress', $userId, $courseSlug . ': ' . $n . ' items');
    }
    return $n;
}

/**
 * Counts for a summary line, without needing the curriculum.
 *
 * 'topics' is how many topics the learner has ticked and 'modules' how many
 * they have marked complete. Neither is expressed as a percentage here on
 * purpose: a percentage needs a denominator, the denominator is the registered
 * curriculum, and that is in pm-modules.js where it belongs.
 */
function learner_progress_counts(int $userId, string $courseSlug): array
{
    return [
        'topics' => (int) db_value(
            'SELECT COUNT(*) FROM learner_progress
              WHERE tenant_id = ? AND user_id = ? AND course_slug = ? AND item_code <> ?',
            [tenant_id(), $userId, $courseSlug, '']
        ),
        'modules' => (int) db_value(
            'SELECT COUNT(*) FROM learner_progress
              WHERE tenant_id = ? AND user_id = ? AND course_slug = ? AND item_code = ?',
            [tenant_id(), $userId, $courseSlug, '']
        ),
        'last' => db_value(
            'SELECT MAX(completed_at) FROM learner_progress
              WHERE tenant_id = ? AND user_id = ? AND course_slug = ?',
            [tenant_id(), $userId, $courseSlug]
        ),
    ];
}
