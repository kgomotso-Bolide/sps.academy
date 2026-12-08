<?php
declare(strict_types=1);

/* The AI Tutor (8 Dec 2026): the paid tab, where Claude writes the answers.
 * The same page as the free Tutor, so it lives in tutor.php; this file only
 * says which one. Access rules: ai_tutor_allowed() in lib/tutor_claude.php.
 * SHARED: synced to every academy; the tab shows where lib/brand.php has 'ai_tutor'. */
define('AI_TUTOR_PAGE', true);
require __DIR__ . '/tutor.php';
