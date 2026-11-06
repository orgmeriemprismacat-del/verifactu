#!/usr/bin/env python3
"""Verify before extraction; never overwrite a different existing member."""
from pathlib import Path
import hashlib,os,stat,sys,tempfile,zipfile
os.umask(0o077)
archive=Path(sys.argv[1]);expected=sys.argv[2];root=Path(sys.argv[3])
with archive.open('rb') as stream:assert hashlib.file_digest(stream,'sha256').hexdigest()==expected,'SEALED_ARCHIVE_CHANGED'
assert root.is_absolute() and root.resolve()==root
root.mkdir(mode=0o700,exist_ok=True)
with zipfile.ZipFile(archive) as bundle, tempfile.TemporaryDirectory(prefix='.c51-extract-',dir=root.parent) as stage:
    names=bundle.namelist();assert len(names)==len(set(names))
    for info in bundle.infolist():
        path=Path(info.filename)
        assert not path.is_absolute() and '..' not in path.parts and not stat.S_ISLNK(info.external_attr>>16)
        target=root/path
        assert target.resolve()==target,'EXTRACTION_SYMLINK_REFUSED'
        if info.is_dir():target.mkdir(parents=True,mode=0o700,exist_ok=True);continue
        target.parent.mkdir(parents=True,mode=0o700,exist_ok=True)
        staged=Path(stage)/'member'
        with staged.open('wb') as out,bundle.open(info) as stream:
            while chunk:=stream.read(1024*1024):out.write(chunk)
            out.flush();os.fsync(out.fileno())
        if target.exists():
            assert target.is_file() and target.stat().st_size==staged.stat().st_size,'EXISTING_EXTRACTION_DIFFERS'
            with target.open('rb') as a,staged.open('rb') as b:
                assert hashlib.file_digest(a,'sha256').digest()==hashlib.file_digest(b,'sha256').digest(),'EXISTING_EXTRACTION_DIFFERS'
        else:os.link(staged,target)
        os.chmod(target,0o700 if info.external_attr>>16&0o100 else 0o600)
        staged.unlink()
    expected_files={info.filename for info in bundle.infolist() if not info.is_dir()}
    actual_files=set()
    for top in {Path(name).parts[0] for name in expected_files}:
        member_root=root/top
        paths=[member_root,*member_root.rglob('*')] if member_root.is_dir() else [member_root]
        for member in paths:
            assert not member.is_symlink(),'EXTRACTION_SYMLINK_REFUSED'
            if member.is_file():actual_files.add(str(member.relative_to(root)))
    assert actual_files==expected_files,'UNEXPECTED_RUNTIME_MEMBER_REVIEW_REQUIRED'
    for path in root.rglob('*'):
        if path.is_dir():os.chmod(path,0o700)
print('SEALED_ARCHIVE_EXTRACTED_OR_IDENTICAL_NO_DATABASE_ACCESS')
