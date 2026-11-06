#!/usr/bin/env python3
"""Own process-group metadata; no database access and no automatic signals."""
import json,os,sys
from pathlib import Path
if sys.argv[1]=='status':
    meta=json.loads(Path(sys.argv[2]).read_text())
    try:os.killpg(meta['process_group'],0)
    except ProcessLookupError:sys.exit(3)
    except PermissionError:sys.exit(4)
    else:
        for entry in Path('/proc').iterdir():
            if not entry.name.isdigit():continue
            try:
                fields=(entry/'stat').read_text().rsplit(') ',1)[1].split()
                if int(fields[2])==meta['process_group'] and fields[0] not in ('Z','X'):sys.exit(0)
            except (FileNotFoundError,ProcessLookupError,PermissionError):continue
        sys.exit(3)
assert sys.argv[1]=='start' and len(sys.argv)==4
os.setsid()
path=Path(os.environ['C51_PANEL_PROCESS_RECORD'])
with path.open('x') as stream:
    json.dump({'process_group':os.getpgrp(),'pid':os.getpid()},stream)
    stream.flush();os.fsync(stream.fileno())
os.execv(sys.argv[2],[sys.argv[2],'--noprofile','--norc',sys.argv[3]])
