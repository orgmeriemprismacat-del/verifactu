"""Extract phpMyAdmin CREATE/ALTER definitions only; never replay dump row data.

The caller must remap/choose an isolated schema. This module never connects to DB.
"""
import re
from pathlib import Path
from additive_schema_runner import statements,Stop

def extract(path):
    result=[];active=[]
    with Path(path).open(encoding='utf8') as source:
        for line in source:
            if not active:
                if re.match(r'^\s*(CREATE TABLE|ALTER TABLE)\s',line,re.I):active=[line]
            else:active.append(line)
            if active and line.rstrip().endswith(';'):
                parsed=statements(''.join(active))
                if len(parsed)!=1:raise Stop('AMBIGUOUS_DUMP_DDL')
                sql=parsed[0]
                if re.search(r'\b(?:DROP|TRUNCATE|RENAME)\b',sql,re.I):raise Stop('NON_ADDITIVE_DUMP_DDL')
                if re.search(r'\b(?:web_dev|gestio_dev|intra_dev|sif_dev)\s*\.',sql,re.I):
                    raise Stop('QUALIFIED_DUMP_SCHEMA_REQUIRES_REVIEW')
                # Preserve original IDs through inserts, not a snapshot auto-increment counter.
                # phpMyAdmin appends the table counter as a comma-separated
                # ALTER option after MODIFY ... AUTO_INCREMENT. Remove that
                # separator too, while preserving the column attribute.
                sql=re.sub(r',\s*AUTO_INCREMENT\s*=\s*\d+','',sql,flags=re.I)
                sql=re.sub(r'\bAUTO_INCREMENT\s*=\s*\d+','',sql,flags=re.I)
                result.append(sql);active=[]
    if active:raise Stop('UNTERMINATED_DUMP_DDL')
    if not result:raise Stop('NO_DUMP_DDL_FOUND')
    return result
