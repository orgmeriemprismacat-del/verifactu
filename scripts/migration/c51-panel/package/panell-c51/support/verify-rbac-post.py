#!/usr/bin/env python3
"""Call the existing RBAC analyzer; retain only the approved missing-role scope."""
import json,re,sys
from pathlib import Path
sys.path.insert(0,str(Path(sys.argv[1])/'scripts/migration'))
import prepare_intra_rbac_backfill as rbac
data=rbac.load_snapshot(sys.argv[2]);summary,missing,_=rbac.analyze(data,allow_partial=True)
assert all(not rows for rows in missing.values()),'RBAC_SELECTED_ROWS_STILL_MISSING'
known={row['ID'] for row in data['rols']}
fields={'usuaris':('ROLS',),'apartats':tuple(rbac.APARTAT_FIELDS),'funcionalitats':('ROLS',)}
for table,columns in fields.items():
    for row in data[table]:
        for column in columns:
            for token in (row.get(column) or '').split('|'):
                if re.fullmatch(r'0|[1-9][0-9]{0,9}',token,re.ASCII) and int(token) not in known:
                    assert int(token) in {10,11,12,72},'NEW_UNKNOWN_ROLE_REQUIRES_REVIEW'
print(json.dumps({'status':'KNOWN_ROLE_DOMAINS_RECONCILED','missing_rows':summary['missing_rows'],
    'expected_rows':summary['expected_rows'],'ambiguous_field_count':summary['ambiguous_field_count'],
    'approved_absent_roles':[10,11,12,72],'quarantine_retained':True,'database_connections':0,
    'ready_for_cutover':False}))
