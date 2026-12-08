<?php
declare(strict_types=1);

/* Job applications from the Careers page (8 Dec 2026, Sibusiso: "make the careers
 * form for job seekers with CV upload").
 *
 * A job seeker sends their details and a CV from careers-apply.php. The CV is kept
 * outside the web root (private/cv-files) under a random name, so it can never be
 * reached by URL. Only an administrator can download it (careers-cv.php) or delete
 * it (admin-careers.php), and every download and delete is audited.
 *
 * The consent wording on the form is a DRAFT pending Kgomotso (POPIA). An
 * application is kept for CAREERS_RETENTION_MONTHS and then deleted by hand from
 * Administration > Careers; purge_after records the date.
 */

const CAREERS_MAX_BYTES = 5 * 1024 * 1024;   // 5 MB is plenty for a CV
const CAREERS_RETENTION_MONTHS = 12;
const CAREERS_RATE_LIMIT = 5;                  // applications per connection per hour

/** The CV types accepted: extension => [mime type, how the file must start]. */
function careers_cv_types(): array
{
    return [
        'pdf'  => ['application/pdf', '%PDF-'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', "PK\x03\x04"],
        'doc'  => ['application/msword', "\xD0\xCF\x11\xE0"],
    ];
}

/** @return array{0:array,1:array} the cleaned input and the errors by field */
function careers_validate(array $in, array $file): array
{
    $clean = [
        'full_name'   => trim((string) ($in['full_name']   ?? '')),
        'email'       => trim((string) ($in['email']       ?? '')),
        'phone'       => trim((string) ($in['phone']       ?? '')),
        'role_wanted' => trim((string) ($in['role_wanted'] ?? '')),
        'location'    => trim((string) ($in['location']    ?? '')),
        'message'     => trim((string) ($in['message']     ?? '')),
        'consent'     => !empty($in['consent']),
    ];
    $errors = [];

    if ($clean['full_name'] === '') $errors['full_name'] = 'Please give us your name.';
    elseif (mb_strlen($clean['full_name']) > 160) $errors['full_name'] = 'That name is longer than we can store.';

    if ($clean['email'] === '') $errors['email'] = 'We need an email address to reply to.';
    elseif (!filter_var($clean['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($clean['email']) > 190) {
        $errors['email'] = 'That does not look like an email address.';
    }

    if ($clean['phone'] === '') $errors['phone'] = 'Please give us a number we can call you on.';
    elseif (!preg_match('/^[0-9+()\s\-]{6,40}$/', $clean['phone'])) $errors['phone'] = 'Please use digits, spaces, + and - only.';

    if ($clean['role_wanted'] === '') $errors['role_wanted'] = 'Tell us the kind of work you are looking for.';

    if (($p = careers_file_problem($file)) !== '') $errors['cv'] = $p;

    if (!$clean['consent']) $errors['consent'] = 'Please confirm you have read how we handle your information.';

    foreach (['role_wanted' => 190, 'location' => 120, 'message' => 4000] as $f => $max) {
        $clean[$f] = mb_substr($clean[$f], 0, $max);
    }
    return [$clean, $errors];
}

/** Why this upload is not a usable CV, or '' if it is. */
function careers_file_problem(array $file): string
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) return 'Please attach your CV.';
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return 'That file is too large. A CV should be under 5 MB.';
    if ($err !== UPLOAD_ERR_OK) return 'That upload did not complete. Please try again.';
    $ext = strtolower((string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $types = careers_cv_types();
    if (!isset($types[$ext])) return 'Please send your CV as a PDF or a Word document (.pdf, .docx or .doc).';
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) return 'That file appears to be empty.';
    if ($size > CAREERS_MAX_BYTES) return 'That file is too large. A CV should be under 5 MB.';
    $magic = $types[$ext][1];
    $head = (string) @file_get_contents((string) $file['tmp_name'], false, null, 0, strlen($magic));
    if ($head !== $magic) return 'That file does not look like a real ' . strtoupper($ext) . ' file.';
    return '';
}

function careers_rate_limited(): bool
{
    $n = (int) db_value(
        'SELECT COUNT(*) FROM job_applications WHERE tenant_id = ? AND ip_hash = ? AND created_at > ?',
        [tenant_id(), client_ip_hash(), gmdate('Y-m-d H:i:s', time() - 3600)]
    );
    return $n >= CAREERS_RATE_LIMIT;
}

/** @return array{0:bool,1:string|int} [true, id] or [false, message] */
function careers_store(array $clean, array $file): array
{
    $dir = app_private_dir('cv-files');
    if ($dir === null) return [false, 'Storage is not available right now. Please try again shortly.'];

    $ext  = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $disk = bin2hex(random_bytes(16));
    $dest = $dir . '/' . $disk;
    if (!@move_uploaded_file((string) $file['tmp_name'], $dest)) {
        app_log('CV UPLOAD FAILED to move to ' . $dest);
        return [false, 'Your CV could not be saved. Please try again.'];
    }

    try {
        $id = db_insert('job_applications', [
            'tenant_id'      => tenant_id(),
            'full_name'      => $clean['full_name'],
            'email'          => $clean['email'],
            'phone'          => $clean['phone'],
            'role_wanted'    => $clean['role_wanted'],
            'location'       => $clean['location'] !== '' ? $clean['location'] : null,
            'message'        => $clean['message'] !== '' ? $clean['message'] : null,
            'disk_name'      => $disk,
            'original_name'  => mb_substr(preg_replace('/[\x00-\x1F"\\\\\/]/', '', (string) $file['name']), 0, 255),
            'mime_type'      => careers_cv_types()[$ext][0],
            'size_bytes'     => (int) $file['size'],
            'policy_version' => (string) (app_config('policy_version') ?? 'unversioned'),
            'consent_at'     => now(),
            'ip_hash'        => client_ip_hash(),
            'created_at'     => now(),
            'purge_after'    => gmdate('Y-m-d', strtotime('+' . CAREERS_RETENTION_MONTHS . ' months')),
        ]);
    } catch (Throwable $e) {
        @unlink($dest);
        app_log('JOB APPLICATION DB WRITE FAILED: ' . $e->getMessage());
        return [false, 'That could not be saved. Nothing was kept. Please try again.'];
    }

    audit('careers.application', 'job_applications', $id, $clean['role_wanted']);
    return [true, $id];
}

/** Tell HR. The CV is not attached: email is not where personal files should live. */
function careers_notify(array $clean, int $id): void
{
    $t = tenant();
    notify(
        ($t['academy_name'] ?? 'Academy') . ' — new job application #' . $id,
        implode("\n", [
            'A job seeker has sent their details and CV from the Careers page.',
            '',
            'Name     : ' . $clean['full_name'],
            'Email    : ' . $clean['email'],
            'Phone    : ' . $clean['phone'],
            'Looking  : ' . $clean['role_wanted'],
            'Location : ' . ($clean['location'] ?: '—'),
            '',
            'Message:',
            $clean['message'] !== '' ? $clean['message'] : '(none)',
            '',
            '— Application #' . $id . '. The CV is held on the academy server, not in this',
            'email. Sign in as an administrator and open Administration > Careers to download it.',
        ]),
        $clean['email']
    );
}

function careers_list(): array
{
    return db_all('SELECT * FROM job_applications WHERE tenant_id = ? ORDER BY id DESC', [tenant_id()]);
}

function careers_get(int $id): ?array
{
    return db_one('SELECT * FROM job_applications WHERE tenant_id = ? AND id = ?', [tenant_id(), $id]);
}

/** Delete an application and its CV file. */
function careers_delete(int $id): bool
{
    $row = careers_get($id);
    if ($row === null) return false;
    $dir = app_private_dir('cv-files');
    if ($dir !== null && preg_match('/^[0-9a-f]{32}$/', (string) $row['disk_name'])) @unlink($dir . '/' . $row['disk_name']);
    db_run('DELETE FROM job_applications WHERE tenant_id = ? AND id = ?', [tenant_id(), $id]);
    audit('careers.deleted', 'job_applications', $id, (string) $row['role_wanted']);
    return true;
}
