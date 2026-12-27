"""Static checks, not a financial or MySQL simulation."""
import re
from pathlib import Path
ROOT = Path(__file__).resolve().parents[2]
DIR = ROOT / 'sif/database/dev-fixtures/fac044'
def sql(name):
    return re.sub(r'^\s*--[^\n]*', '', (DIR / name).read_text(), flags=re.M)
setup = sql('15-web-preparar-matriu-operativa.sql')
doc = (DIR / 'README-matriu-operativa-20261227.md').read_text()
codes = re.findall(r"SELECT '(O\d\d|C\d\d)'(?: code)?,", setup)
expected = [f'O{i:02}' for i in range(1,19)] + [f'C{i:02}' for i in range(1,7)]
assert codes == expected
assert re.findall(r'^\| ((?:O|C)\d\d) \|', doc, re.M) == expected
assert re.findall(r'^\| (E\d\d) \|', doc, re.M) == [f'E{i:02}' for i in range(1,14)]
# Only the intended sequence and WEB enrollment may be written.
assert re.findall(r'(?im)^\s*UPDATE\s+(\w+)', setup) == ['idpag_sequence']
assert re.findall(r'(?im)^\s*INSERT\s+INTO\s+(\w+)', setup) == ['inscripcions']
assert not re.search(r'(?im)^\s*(DELETE|REPLACE|GRANT|ALTER|DROP|TRUNCATE|CREATE|CALL)\b', setup)
for guard in ('@confirm_preflight=0','DATABASE()=\'web_dev\'','ENGINE=\'InnoDB\'',
              'STRICT_TRANS_TABLES','SET TRANSACTION ISOLATION LEVEL READ COMMITTED',
              '@allocated=ROW_COUNT()', '@inserted=ROW_COUNT()', 'FOR UPDATE',
              '@selected_rows=@qty','@valid_rows=@qty','@persisted=@qty',
              "IF(@commit_ok=1,'COMMIT','DO 0')",'ROLLBACK;', 'PAGAMENT=0',
              'FACTURA_RELACIONADA IS NULL','DATA_BAIXA IS NULL'):
    assert guard in setup, guard
assert setup.index('SELECT LAST_IDPAG INTO @base_idpag') < setup.index("DNI LIKE 'QA44MO%'")
assert setup.index('UPDATE idpag_sequence') < setup.index('INSERT INTO inscripcions')
assert setup.index('SET @commit_ok=IF') < setup.index('EXECUTE fac044_finish') < setup.index('ROLLBACK;')
for name in ['16-web-verificar-matriu-operativa.sql','17-sif-verificar-matriu-operativa.sql','18-sif-verificar-cas-especialista.sql']:
    s = sql(name)
    assert not re.search(r'(?im)^\s*(INSERT|UPDATE|DELETE|REPLACE|GRANT|ALTER|DROP|TRUNCATE|CREATE|CALL|COMMIT|PREPARE|EXECUTE)\b', s), name
sif = sql('17-sif-verificar-matriu-operativa.sql')
assert "SET @manifest='[]'" in sif and '@n=@codes AND @n=@ids AND @n=@payments AND @n=@valid' in sif
assert all(x in sif for x in ('pending_refund_access','pending_refund_event','pending_refund_settlement','factura_documents'))
print('PASS: 24 unique WEB preparation cases, 13 specialist scenarios, only 2 allowed writes, transaction gates and 3 read-only diagnostics.')
