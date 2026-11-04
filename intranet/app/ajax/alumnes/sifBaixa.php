<?php
declare(strict_types=1);
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/EnrollmentCancellationEndpoint.php';
EnrollmentCancellationEndpoint::run(false);
