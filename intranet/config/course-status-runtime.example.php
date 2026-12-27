<?php
declare(strict_types=1);
/** Deprecated. Do not copy or deploy a per-section PHP with credentials.
 * CUR010 now consumes the central INTRA private runtime-secrets.ini via
 * CourseStatusCentralConnection. See config/runtime-reconciled.private.example.ini.
 */
throw new RuntimeException('CUR010_USE_CENTRAL_RUNTIME_SECRETS',503);
