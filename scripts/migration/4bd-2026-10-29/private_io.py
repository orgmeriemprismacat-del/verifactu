"""Private ETL artifacts must stay outside the whole checkout, with no overwrite."""
import os
from pathlib import Path
REPO=Path(__file__).resolve().parents[3]
class PrivatePathError(ValueError):pass

def outside(path):
    path=Path(path).resolve()
    if path==REPO or REPO in path.parents:raise PrivatePathError('PRIVATE_PATH_INSIDE_REPOSITORY')
    return path

def directory(path):
    path=outside(path)
    path.mkdir(parents=True,mode=0o700,exist_ok=False)
    return path

def write(path,text):
    path=outside(path)
    if not path.parent.is_dir():path.parent.mkdir(parents=True,mode=0o700)
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    with os.fdopen(fd,'w',encoding='utf8') as out:out.write(text)
    return path
