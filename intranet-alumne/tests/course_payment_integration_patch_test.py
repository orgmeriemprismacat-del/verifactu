"""Apply integration deltas only in temporary copies; never edit reference trees."""
from pathlib import Path
import hashlib
import json
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
sources = [
    ('original/intranet-alumne/meus-cursos.php', 'f409d45f582c9b51a36d82caff2bc9448054084a',
     'intranet-alumne/meus-cursos.php', 'intranet-alumne/integration/uc106-meus-cursos.patch',
     '\t\t<script defer src="/intranet-alumnes/js/course-payment.js?ver=uc106-2"></script>'),
    ('codi-drive/intranet-actual/alumnes-mostrar-alumne.php', '83d6165b3e0fb243e475cbf5663b0dd6cc316e69',
     'intranet/alumnes-mostrar-alumne.php', 'intranet/integration/uc106-consulta-alumne.patch',
     '\t\t<script defer src="/js/uc106-course-payment-navigation.js?ver=uc106-1"></script>'),
]
fixtures = json.loads(Path(os.environ['UC106_NAVIGATION_REFERENCE_FIXTURES']).read_text()) if os.environ.get('UC106_NAVIGATION_REFERENCE_FIXTURES') else None
checks = 0
for source, sha, target, patch, tag in sources:
    content = fixtures[source].encode() if fixtures else (root / source).read_bytes()
    assert hashlib.sha1(b'blob ' + str(len(content)).encode() + b'\0' + content).hexdigest() == sha
    checks += 1
    with tempfile.TemporaryDirectory(prefix='uc106-navigation-') as temp:
        destination = Path(temp) / target
        destination.parent.mkdir(parents=True)
        destination.write_bytes(content)
        subprocess.run(['git', 'apply', '--check', str(root / patch)], cwd=temp, check=True, capture_output=True)
        checks += 1
        subprocess.run(['git', 'apply', str(root / patch)], cwd=temp, check=True, capture_output=True)
        expected = content.replace(b'\t</body>', tag.encode() + b'\n\t</body>', 1)
        assert destination.read_bytes() == expected
        checks += 1
        assert subprocess.run(['git', 'apply', '--check', str(root / patch)], cwd=temp, capture_output=True).returncode != 0
        checks += 1
        subprocess.run(['php', '-l', str(destination)], check=True, capture_output=True)
        checks += 1
        if 'intranet/alumnes' in target:
            for marker in ['csrf_alumnes_lifecycle', 'SIF_COURSE_CHANGE_UI_ENABLED', 'SIF_ENROLLMENT_CANCELLATION_UI_ENABLED', 'SIF_USOC_UI_ENABLED', 'SIF_NOVICE_PROMOTION_UI_ENABLED']:
                assert marker.encode() in destination.read_bytes()
                checks += 1
print(f'UC106 integration patches: {checks} PASS / 0 FAIL (temporary exact-reference copies; not applied to channels)')
