<?php
/* Packs the Anthropic PHP library (installed here by Composer from the pinned
 * composer.json and composer.lock) into ONE file, anthropic-sdk.phar, for
 * lib/tutor_claude.php to load from ~/private/anthropic-sdk.phar.
 *
 * Why one file: the library is ~4,900 files, Xneelo has no shell to unzip on,
 * and the deploys upload over SFTP one file at a time. PHP reads a phar
 * directly (Composer itself ships as one), so a single upload does it.
 *
 *   composer install --no-dev --optimize-autoloader --no-interaction
 *   php -d phar.readonly=0 build-phar.php
 *
 * Run by .github/workflows/install-tutor-sdk.yml; locally only to test.
 */
declare(strict_types=1);

$here = __DIR__;
if (!is_file("$here/vendor/autoload.php")) { fwrite(STDERR, "run composer install first\n"); exit(1); }
if (ini_get('phar.readonly')) { fwrite(STDERR, "run with: php -d phar.readonly=0 build-phar.php\n"); exit(1); }

$out = "$here/anthropic-sdk.phar";
@unlink($out);
$phar = new Phar($out);
/* Runtime code only: no docs, examples, fixtures or tests. One bulk call;
   adding files one by one is minutes on Windows. */
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$here/vendor", FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = 'vendor/' . str_replace('\\', '/', substr($f->getPathname(), strlen("$here/vendor/")));
    if (preg_match('#/(examples|fixtures|tests?|docs?)/#i', $rel)) continue;
    if (!str_ends_with($rel, '.php') && !str_ends_with($rel, 'installed.json')) continue;
    $files[$rel] = $f->getPathname();
}
$phar->startBuffering();
$phar->buildFromIterator(new ArrayIterator($files));
$phar->setStub("<?php __HALT_COMPILER();");
$phar->stopBuffering();
$n = count($files);
printf("%s: %d files, %.1f MB\n", basename($out), $n, filesize($out) / 1048576);
