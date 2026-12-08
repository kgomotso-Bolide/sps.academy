<?php
declare(strict_types=1);

/* Download a job seeker's CV (8 Dec 2026). Administrators only; the file lives in
 * private/cv-files and is never reachable by URL. Every download and refusal is
 * audited. See lib/careers.php. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/audit.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/learner.php';
require __DIR__ . '/lib/curriculum.php';
require __DIR__ . '/lib/material_files.php';
require __DIR__ . '/lib/logbook.php';
require __DIR__ . '/lib/submissions.php';
require __DIR__ . '/lib/careers.php';

$me = require_admin();

$id  = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? db_optional(fn() => careers_get($id)) : null;

if ($row === null || !preg_match('/^[0-9a-f]{32}$/', (string) $row['disk_name'])) {
    audit('careers.cv_denied', 'job_applications', $id ?: null, (string) ($_SERVER['REQUEST_URI'] ?? ''));
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('That file is not available.');
}

audit('careers.cv_downloaded', 'job_applications', $id, (string) $row['full_name']);
submission_stream($row, 'cv-files');
