<?php

declare(strict_types=1);

/**
 * UC-074 record approval/execution gates.
 *
 * Separated from shared sif/config/sif.php because the NO_FISCAL_EFFECT
 * producer in PR #1313 owns independent changes in that shared config.
 * No secret material is stored in this file; all flags default OFF.
 */
return [
    'approval_enabled' => filter_var(
        getenv('SIF_UC074_RECORD_APPROVAL_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOL
    ),
    'execution_enabled' => filter_var(
        getenv('SIF_UC074_RECORD_EXECUTION_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOL
    ),
    'approval_roles' => array_values(array_filter(array_map(
        'trim', explode(',', getenv('SIF_UC074_RECORD_APPROVAL_ROLES') ?: '')
    ))),
    'execution_roles' => array_values(array_filter(array_map(
        'trim', explode(',', getenv('SIF_UC074_RECORD_EXECUTION_ROLES') ?: '')
    ))),
    'allowed_record_types' => array_values(array_filter(array_map(
        'trim', explode(',', getenv('SIF_UC074_RECORD_TYPES') ?: '')
    ))),
    'anulacio_reason_codes' => array_values(array_filter(array_map(
        'trim', explode(',', getenv('SIF_UC074_ANULACIO_REASON_CODES') ?: '')
    ))),
    'subsanacio_reason_codes' => array_values(array_filter(array_map(
        'trim', explode(',', getenv('SIF_UC074_SUBSANACIO_REASON_CODES') ?: '')
    ))),
    'signed_path' => getenv('SIF_INTERNAL_UC074_RECORD_SIGNED_PATH')
        ?: '/api/factures/fiscal-record-correction.php',
];
