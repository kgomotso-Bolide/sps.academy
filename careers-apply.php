<?php
/* The job seekers' form (8 Dec 2026): details plus a CV, from the Careers page.
 * Served at /careers-apply. Storage, checks and the email to HR: lib/careers.php.
 * The consent wording below is a DRAFT pending Kgomotso (POPIA). */
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/audit.php';
require __DIR__ . '/lib/mail.php';
require __DIR__ . '/lib/csrf.php';
require __DIR__ . '/lib/careers.php';
require __DIR__ . '/lib/chrome.php';
app_session_start();

if (!brand_has('careers')) { http_response_code(404); exit('Not found.'); }

$errors = [];
$old    = ['role_wanted' => isset($_GET['role']) ? mb_substr(trim((string) $_GET['role']), 0, 190) : ''];
$sent   = isset($_GET['sent']);

if (is_post()) {
    if (post_str('_honey') !== '') {
        audit('careers.honeypot', 'job_applications', null, 'silently discarded');
        redirect('careers-apply?sent=1');
    }
    /* A POST larger than post_max_size arrives with $_POST and $_FILES empty. */
    if (!$_POST && !$_FILES) {
        $errors['_form'] = 'That file is too large. A CV should be under 5 MB.';
    } else {
        $file = $_FILES['cv'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        [$clean, $errors] = careers_validate($_POST, is_array($file) ? $file : ['error' => UPLOAD_ERR_NO_FILE]);
        if (!csrf_valid()) {
            $errors['_form'] = 'This page had been open a while and the form expired. Please attach your CV and send it again.';
        }
        if (!$errors) {
            $res = db_optional(function () use ($clean, $file) {
                if (careers_rate_limited()) return [false, 'That is a lot of applications from one connection in a short time. Please wait a while and try again.'];
                return careers_store($clean, $file);
            }, false);
            if ($res === false) {
                $errors['_form'] = 'Applications cannot be received right now. Please try again later.';
            } elseif ($res[0]) {
                careers_notify($clean, (int) $res[1]);
                csrf_rotate();
                redirect('careers-apply?sent=1');
            } else {
                $errors['_form'] = (string) $res[1];
            }
        }
        $old = $clean;
    }
}

function cerr(array $errors, string $f): string { return isset($errors[$f]) ? '<p class="field-err">' . e($errors[$f]) . '</p>' : ''; }
function cbad(array $errors, string $f): string { return isset($errors[$f]) ? ' has-err' : ''; }
function cold(array $old, string $f): string { return e((string) ($old[$f] ?? '')); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Apply — Careers — <?= e(brand('academy')) ?></title>
<meta name="description" content="Send your details and CV to <?= e(brand('company_short')) ?>.">
<link rel="stylesheet" href="<?= e(asset('styles.css')) ?>">
</head>
<body>
<?php chrome_nav('site', ['active' => 'careers']); ?>
<section class="section page-top" id="apply">
  <div class="wrap">
    <?php if ($sent): ?>
      <div class="no-vacancies reveal">
        <h3>Thank you, we've got your CV</h3>
        <p>Your details are with HR. When a role that suits you opens, we'll be in touch.</p>
        <a href="careers" class="btn btn-primary">Back to Careers</a>
      </div>
    <?php else: ?>
    <div class="sec-head reveal">
      <span class="eyebrow">Careers</span>
      <h2>Send us your CV</h2>
      <p>Tell us who you are and the kind of work you're looking for, and attach your CV. HR will be in touch when a suitable role opens.</p>
    </div>
    <form class="form careers-form reveal" action="careers-apply" method="POST" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= CAREERS_MAX_BYTES ?>">
      <input type="text" name="_honey" tabindex="-1" autocomplete="off" style="display:none">

      <?php if (isset($errors['_form'])): ?>
        <p class="form-err" role="alert"><?= e($errors['_form']) ?></p>
      <?php elseif ($errors): ?>
        <p class="form-err" role="alert">There is something to fix below before this can be sent.<?= isset($errors['cv']) ? '' : ' Please attach your CV again.' ?></p>
      <?php endif; ?>

      <div class="two">
        <div class="field<?= cbad($errors,'full_name') ?>"><label for="j-name">Full name</label>
          <input id="j-name" type="text" name="full_name" value="<?= cold($old,'full_name') ?>" placeholder="Your name" autocomplete="name" required>
          <?= cerr($errors,'full_name') ?></div>
        <div class="field<?= cbad($errors,'email') ?>"><label for="j-email">Email</label>
          <input id="j-email" type="email" name="email" value="<?= cold($old,'email') ?>" placeholder="you@example.com" autocomplete="email" required>
          <?= cerr($errors,'email') ?></div>
      </div>
      <div class="two">
        <div class="field<?= cbad($errors,'phone') ?>"><label for="j-phone">Phone number</label>
          <input id="j-phone" type="tel" name="phone" value="<?= cold($old,'phone') ?>" placeholder="+27" autocomplete="tel" required>
          <?= cerr($errors,'phone') ?></div>
        <div class="field"><label for="j-loc">Where are you based? <span class="opt">(optional)</span></label>
          <input id="j-loc" type="text" name="location" value="<?= cold($old,'location') ?>" placeholder="e.g. Johannesburg"></div>
      </div>
      <div class="field<?= cbad($errors,'role_wanted') ?>"><label for="j-role">What kind of work are you looking for?</label>
        <input id="j-role" type="text" name="role_wanted" value="<?= cold($old,'role_wanted') ?>" placeholder="e.g. Solar PV installer, electrician, project coordinator" required>
        <?= cerr($errors,'role_wanted') ?></div>
      <div class="field<?= cbad($errors,'cv') ?>"><label for="j-cv">Your CV</label>
        <input id="j-cv" type="file" name="cv" accept=".pdf,.docx,.doc,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/msword" required>
        <p class="field-hint">PDF or Word document, up to 5 MB.</p>
        <?= cerr($errors,'cv') ?></div>
      <div class="field"><label for="j-msg">Anything else you'd like us to know? <span class="opt">(optional)</span></label>
        <textarea id="j-msg" name="message" rows="4" placeholder="Qualifications, experience, when you could start"><?= cold($old,'message') ?></textarea></div>

      <?php /* DRAFT consent wording, pending Kgomotso (POPIA). */ ?>
      <div class="field field-consent<?= cbad($errors,'consent') ?>">
        <label class="check">
          <input type="checkbox" name="consent" value="1"<?= !empty($old['consent']) ? ' checked' : '' ?> required>
          <span>I agree that <?= e(brand('company_short')) ?> and Centenary Networks may keep my details and CV for
            <?= CAREERS_RETENTION_MONTHS ?> months and use them to contact me about jobs. I can ask for them to be deleted at any time.
            I have read the <a href="privacy" target="_blank" rel="noopener">privacy notice</a>.</span>
        </label>
        <?= cerr($errors,'consent') ?>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%">Send my CV</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<?php chrome_footer('site', []); ?>
<script src="<?= e(asset('site.js')) ?>"></script>
<?php if (brand_has('self_signup')): ?><script src="<?= e(asset('learner-nav.js')) ?>"></script><?php endif; ?>
</body></html>
