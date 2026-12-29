<?php

declare(strict_types=1);

/**
 * API-Schluessel im Einstellungsdialog. Ablauf: tests/browser/api_keys.php
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/browser_test_helper.php';

finishBrowserTest(runBrowserHarness('api_keys.php', 8101, 30000));
