<?php

/**
 * Bootstrap for the tests of the framework packages that are still embedded
 * in depage-cms, i.e. the ones that have not been extracted into their own
 * composer package yet.
 *
 * The redirector is self contained, so only its two classes are loaded. The
 * full framework autoloader in framework/Depage/Runner.php must not be used
 * here, it expects a --dp-path argument and exits when it is missing.
 **/

require_once(__DIR__ . '/../Redirector.php');
require_once(__DIR__ . '/../Result.php');
