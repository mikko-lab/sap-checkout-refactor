<?php
/**
 * Test bootstrap for the checkout modernization PoC.
 *
 * Loads the REAL catalog/includes/functions/general.php rather than
 * reimplementing tep_get_prid()/tep_not_null() as stubs -- these are pure
 * functions (no DB/session access at the point our units call them) and
 * using the genuine implementation means the tests exercise the actual
 * legacy behaviour, not our guess at it.
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../catalog/includes/functions/general.php';
