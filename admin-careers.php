<?php
declare(strict_types=1);

/* Administration > Careers (8 Dec 2026): the job seekers who sent a CV from the
 * Careers page. Download a CV, or delete an application (its CV goes with it).
 * Linked where lib/brand.php has 'careers'. See lib/careers.php. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/audit.php';
require __DIR__ . '/lib/csrf.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/careers.php';
require __DIR__ . '/lib/chrome.php';

$me = require_admin();
if (!brand_has('careers')) { header('Location: admin', true, 303); exit; }

$notice = '';
$errors = [];

if (is_post()) {
    if (!csrf_valid()) {
        $errors[] = 'That form had expired. Nothing was changed, so please try again.';
    } elseif ((string) ($_POST['do'] ?? '') === 'delete') {
        $ok = db_optional(fn() => careers_delete((int) ($_POST['id'] ?? 0)), null);
        if ($ok === null) $errors[] = db_schema_notice();
        elseif ($ok) $notice = 'The application and its CV have been deleted.';
        else $errors[] = 'That application was not found. It may already have been deleted.';
    }
    csrf_rotate();
}

$rows  = db_optional(fn() => careers_list(), []) ?: [];
$today = gmdate('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Careers — <?= e(brand('academy')) ?></title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= e(asset('styles.css')) ?>">
</head>
<body>
<?php chrome_nav('admin', ['active' => 'admin-careers']); ?>

<section class="section page-top">
  <div class="wrap">
    <div class="adm-head">
      <div>
        <span class="eyebrow">Careers page</span>
        <h2>Job applications</h2>
      </div>
    </div>

    <div class="mat-intro">
      <p>Job seekers who sent their details and CV from the <a href="careers">Careers page</a>, newest first.
         Each one agreed to their CV being kept for <?= CAREERS_RETENTION_MONTHS ?> months. Delete an application
         once it has passed its "keep until" date, or straight away if the person asks.</p>
    </div>

    <?php if (db_schema_incomplete()): ?><p class="form-err" role="alert"><?= e(db_schema_notice()) ?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p class="adm-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php foreach ($errors as $er): ?><p class="form-err" role="alert"><?= e($er) ?></p><?php endforeach; ?>

    <?php if (!$rows): ?>
      <div class="adm-empty"><strong>No applications yet</strong><p>When someone sends their CV from the Careers page, it appears here and HR gets an email.</p></div>
    <?php else: ?>
      <div class="adm-scroll">
      <table class="adm-table">
        <thead><tr><th>Applicant</th><th>Looking for</th><th>Sent</th><th>CV</th><th>Keep until</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <?php $old = (string) $r['purge_after'] < $today; ?>
          <tr<?= $old ? ' class="adm-off"' : '' ?>>
            <td><strong><?= e((string) $r['full_name']) ?></strong>
                <span class="adm-sub"><a href="mailto:<?= e((string) $r['email']) ?>"><?= e((string) $r['email']) ?></a> · <?= e((string) $r['phone']) ?><?= $r['location'] ? ' · ' . e((string) $r['location']) : '' ?></span>
                <?php if (!empty($r['message'])): ?><span class="adm-sub"><?= nl2br(e((string) $r['message'])) ?></span><?php endif; ?></td>
            <td><?= e((string) $r['role_wanted']) ?></td>
            <td><?= e(date('j M Y', strtotime((string) $r['created_at'] . ' UTC'))) ?></td>
            <td><a class="btn btn-ghost" href="careers-cv?id=<?= (int) $r['id'] ?>">Download</a></td>
            <td><?= e(date('j M Y', strtotime((string) $r['purge_after']))) ?><?= $old ? ' (due)' : '' ?></td>
            <td>
              <form method="POST" style="display:inline" onsubmit="return confirm('Delete this application and its CV? This cannot be undone.');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-ghost" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php chrome_footer('slim'); ?>
</body>
</html>
