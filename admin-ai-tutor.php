<?php
declare(strict_types=1);

/* Administration > AI Tutor (8 Dec 2026): who has the paid AI Tutor, until
 * when, and how much of this month's allowance they have used. An admin grants
 * it here once the learner (or their employer) has paid: payment itself is not
 * taken on the site. Access rules and the table: lib/tutor_claude.php.
 * SHARED: synced to every academy; linked where lib/brand.php has 'ai_tutor'. */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/audit.php';
require __DIR__ . '/lib/csrf.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/learner.php';
require __DIR__ . '/lib/curriculum.php';
require __DIR__ . '/lib/tutor.php';
require __DIR__ . '/lib/tutor_claude.php';
require __DIR__ . '/lib/chrome.php';

$me = require_admin();
if (!brand_has('ai_tutor')) { header('Location: admin', true, 303); exit; }

$notice = '';
$errors = [];

if (is_post()) {
    if (!csrf_valid()) {
        $errors[] = 'That form had expired. Nothing was saved, so please try again.';
    } else {
        $do = (string) ($_POST['do'] ?? '');
        $res = db_optional(function () use ($do, $me) {
            if ($do === 'grant') {
                $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
                $months = (int) ($_POST['months'] ?? 1);
                $u = db_one('SELECT id, first_name, last_name, status FROM users WHERE tenant_id = ? AND email = ?', [tenant_id(), $email]);
                if ($u === null) return [false, 'There is no account with that email address on this academy.'];
                if ((string) $u['status'] !== 'active') return [false, 'That account is disabled. Enable it on Accounts first.'];
                $g = ai_tutor_grant((int) $u['id'], $months, (int) $me['id'], trim((string) ($_POST['note'] ?? '')));
                return [true, $u['first_name'] . ' ' . $u['last_name'] . ' has the Claude AI Tutor until ' . date('j F Y', strtotime($g['ends_on'])) . '.'];
            }
            if ($do === 'revoke') {
                ai_tutor_revoke((int) ($_POST['uid'] ?? 0));
                return [true, 'Access removed.'];
            }
            return null;
        }, false);
        if ($res === false) $errors[] = db_schema_notice();
        elseif (is_array($res)) { [$ok, $msg] = $res; if ($ok) $notice = $msg; else $errors[] = $msg; }
        csrf_rotate();
    }
}

$rows = db_optional(fn() => ai_tutor_list(), []) ?: [];
$today = ai_tutor_today();
$everyone = (string) brand('ai_tutor') === 'all';
$why = tutor_claude_unready();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Claude AI Tutor — <?= e(brand('academy')) ?></title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= e(asset('styles.css')) ?>">
</head>
<body>
<?php chrome_nav('admin', ['active' => 'ai-tutor']); ?>

<section class="section page-top">
  <div class="wrap">

    <div class="adm-head">
      <div>
        <span class="eyebrow">Buy token</span>
        <h2>Claude AI Tutor</h2>
      </div>
    </div>

    <div class="mat-intro">
      <p>The Claude AI Tutor is the study tutor with Claude writing the answers: explanations, worked examples and
         follow-ups, from the learner's own course material. It costs money for every answer, so it is a paid
         add-on. Once a learner (or their employer) has paid, switch it on here for the months they paid for.
         Each learner can ask up to <?= (int) tutor_claude_cap() ?> questions a month. The free Tutor stays
         available to everyone.</p>
    </div>

    <?php if ($why !== '' && $why !== 'switched off'): ?>
      <p class="form-err" role="alert">The Claude AI Tutor is not connected on the server yet (<?= e($why) ?>). Learners you switch on will get the free Tutor's answers until it is.</p>
    <?php elseif ($why === 'switched off'): ?>
      <p class="form-err" role="alert">Claude is not switched on in the server configuration yet. Learners you switch on here will get the free Tutor's answers, with a note saying so, until it is.</p>
    <?php endif; ?>
    <?php if ($everyone): ?>
      <p class="adm-notice" role="status">On this academy every learner has the Claude AI Tutor (lib/brand.php says 'all'), so nobody needs switching on here.</p>
    <?php endif; ?>
    <?php if (db_schema_incomplete()): ?>
      <p class="form-err" role="alert"><?= e(db_schema_notice()) ?></p>
    <?php endif; ?>
    <?php if ($notice !== ''): ?><p class="adm-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php foreach ($errors as $er): ?><p class="form-err" role="alert"><?= e($er) ?></p><?php endforeach; ?>

    <div class="adm-block">
      <h3>Switch it on, or add months</h3>
      <form method="POST" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="grant">
        <div class="field">
          <label for="ait-email">Learner's email address</label>
          <input id="ait-email" type="email" name="email" required maxlength="190" placeholder="name@example.com">
        </div>
        <div class="field">
          <label for="ait-months">For how long</label>
          <select id="ait-months" name="months">
            <option value="1">1 month</option><option value="3">3 months</option>
            <option value="6">6 months</option><option value="12">12 months</option>
          </select>
          <p class="field-hint">If they already have it, the months are added to the end of what they have.</p>
        </div>
        <div class="field">
          <label for="ait-note">Note (optional)</label>
          <input id="ait-note" type="text" name="note" maxlength="255" placeholder="e.g. paid by EFT, ref 1234">
        </div>
        <div class="poe-form-act"><button class="btn btn-primary" type="submit">Switch on</button></div>
      </form>
    </div>

    <h3 class="my-h">Who has it</h3>
    <?php if (!$rows): ?>
      <div class="adm-empty"><strong>Nobody yet</strong><p>Learners you switch on appear here, with their end date and this month's use.</p></div>
    <?php else: ?>
      <div class="adm-scroll">
      <table class="adm-table">
        <thead><tr><th>Learner</th><th>From</th><th>Until</th><th>Used this month</th><th>Note</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <?php $gone = (string) $r['ends_on'] < $today; ?>
          <tr<?= $gone ? ' class="adm-off"' : '' ?>>
            <td><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong><span class="adm-sub"><?= e((string) $r['email']) ?></span></td>
            <td><?= e(date('j M Y', strtotime((string) $r['starts_on']))) ?></td>
            <td><?= e(date('j M Y', strtotime((string) $r['ends_on']))) ?><?= $gone ? ' (ended)' : '' ?></td>
            <td><?= (int) $r['used'] ?> of <?= (int) tutor_claude_cap() ?></td>
            <td><?= e((string) ($r['note'] ?? '')) ?></td>
            <td>
              <form method="POST" style="display:inline" onsubmit="return confirm('Remove Claude AI Tutor access for this learner?');">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="revoke">
                <input type="hidden" name="uid" value="<?= (int) $r['user_id'] ?>">
                <button class="btn btn-ghost" type="submit">Remove</button>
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
