#!/usr/bin/env python3
"""Read-only coverage fence. No application import, DB, network or activation."""
import hashlib
import json
import re
from pathlib import Path

root = Path(__file__).resolve().parents[2]
inventory = json.loads((root / 'documentacio/04-casos-us/UC-086/inventari-runtime.json').read_text())
declared = {row['path']: row for row in inventory['entries']}
observed = set()
for base in ['sif/public/api', 'sif/scripts']:
    for path in (root / base).rglob('*.php'):
        source = path.read_text()
        if 'PaymentCliReportAudit::start' in source:
            assert not re.search(r'fwrite\s*\(\s*STDOUT|php://(?:stdout|output)|ob_(?:end_flush|end_clean|flush|clean)\s*\(', source, re.I), f'CLI report bypasses output barrier: {path}'
        if re.search(r'new (?:PaymentService|ManualPaymentService|ManualRefundService|CreditBalanceService|EnrollmentFundTransferService)|FROM payment_transaction|FROM payment_allocation|PaymentCliReportAudit|PaymentEvidenceExportAudit|PaymentActionGateway|PaymentProcessPhaseAudit|StudentEconomicReadService|ManualCourseReceiptNoticeService|InstallmentPaymentAuditTrail|PaymentActionReconciliationService|UsocCourseChangeServiceFactory', source, re.I):
            relative = str(path.relative_to(root))
            observed.add(relative)
            assert relative in declared, f'Unreviewed entrypoint: {relative}'
            assert hashlib.sha256(path.read_bytes()).hexdigest() == declared[relative]['sha256'], f'Review inventory after change: {relative}'
        if not path.name.startswith('preflight-'):
            for service in inventory['inactive_services']:
                assert service not in source, f'New operative consumer needs UC086 adoption: {path}'
assert observed == set(declared), 'Inventory contains stale entries'
print(f'{len(observed)} entrypoints accounted for; no unreviewed direct payment entrypoint')
