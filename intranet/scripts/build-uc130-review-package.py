#!/usr/bin/env python3
"""Inventory an explicit UC-130 allowlist; optionally build a review-only archive.

This tool never deploys, installs SQL, activates flags, connects to databases or
reads credential configuration. Only tracked (including staged) text files enter
the package. The archive layout deliberately differs from a hosting release.
"""

from __future__ import annotations

import argparse
import gzip
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import tarfile


DEFAULT_MANIFEST = "intranet/config/uc130-deployment-manifest.json"
ARCHIVE_PREFIX = "UC130-REVIEW-NOT-A-RELEASE"
MAX_TEXT_BYTES = 2 * 1024 * 1024
CATEGORIES = {
    "public-intranet", "private-sif", "private-config-example", "review-sql",
    "review-tools", "review-docs", "review-config",
}
FORBIDDEN_PARTS = {
    "original", "codi-drive", "tests", "prototypes", ".git", "vendor",
    "node_modules", "uploads", "secrets", "credentials",
}
TEXT_SUFFIXES = {".php", ".js", ".css", ".sql", ".md", ".json", ".py", ".puml"}
REVIEW_CONFIGS = {DEFAULT_MANIFEST, "intranet/config/uc130-pay-manifest-delta.json"}
PRIVATE_CONFIG_EXAMPLES = {"intranet/uc130/runtime.example.php", "intranet/uc130/pay-runtime.example.php"}


class PackageError(Exception):
    pass


def fail(code: str) -> None:
    raise PackageError(code)


def relative_path(value: object) -> str:
    if not isinstance(value, str) or not re.fullmatch(r"[A-Za-z0-9_./-]+", value):
        fail("INVALID_RELATIVE_PATH")
    path = PurePosixPath(value)
    if path.is_absolute() or any(part in ("", ".", "..") for part in value.split("/")):
        fail("INVALID_RELATIVE_PATH")
    if str(path) != value:
        fail("INVALID_RELATIVE_PATH")
    return value


def source_policy(source: str, category: str) -> None:
    parts = source.lower().split("/")
    if any(part in FORBIDDEN_PARTS or part.startswith(".env") for part in parts):
        fail("FORBIDDEN_SOURCE")
    leaf = parts[-1]
    if any(word in leaf for word in ("secret", "credential", "password", "private-key")):
        fail("FORBIDDEN_SOURCE")
    suffix = PurePosixPath(source).suffix
    if suffix not in TEXT_SUFFIXES:
        fail("UNSUPPORTED_SOURCE_TYPE")
    if category == "public-intranet":
        if (not source.startswith("intranet/") or suffix not in {".php", ".js", ".css"}
                or any(part in {"scripts", "config", "database"} for part in parts)
                or leaf.endswith(".example.php") or leaf in {"runtime.php", "config.php"}):
            fail("INVALID_PUBLIC_SOURCE")
        # Browser files live in the DocumentRoot subtree. Never reintroduce
        # root-level intranet/js or intranet/css to satisfy a review package.
        if suffix in {".js", ".css"} and not source.startswith("intranet/public/"):
            fail("INVALID_PUBLIC_SOURCE")
    elif category == "private-sif":
        if not source.startswith("sif/src/") or suffix != ".php":
            fail("INVALID_PRIVATE_SOURCE")
    elif category == "private-config-example":
        if source not in PRIVATE_CONFIG_EXAMPLES:
            fail("INVALID_CONFIG_EXAMPLE")
    elif category == "review-sql":
        if not (source.startswith("intranet/database/schema-candidates/")
                or source.startswith("sif/database/schema-candidates/")) or suffix != ".sql":
            fail("INVALID_SCHEMA_CANDIDATE")
    elif category == "review-tools":
        if not source.startswith("intranet/scripts/") or suffix not in {".py", ".php"}:
            fail("INVALID_REVIEW_TOOL")
    elif category == "review-docs":
        if not (source.startswith("documentacio/") or source.startswith("00-control/")) or suffix not in {".md", ".puml"}:
            fail("INVALID_REVIEW_DOCUMENT")
    elif category == "review-config":
        if source not in REVIEW_CONFIGS:
            fail("INVALID_REVIEW_MANIFEST")


def destination_policy(source: str, destination: str, category: str) -> None:
    """Keep reviewed relative layouts; a safe source cannot be renamed to a secret."""
    if category == "public-intranet":
        relative = source[len("intranet/"):]
        if relative.startswith("public/"):
            relative = relative[len("public/"):]
        expected = "public-intranet/" + relative
    elif category == "private-sif":
        expected = "private-sif/" + source[len("sif/"):]
    elif category == "private-config-example":
        expected = "private-config-example/" + PurePosixPath(source).name
    elif category == "review-docs":
        expected = "review-docs/" + source
    elif category in {"review-tools", "review-config"}:
        expected = category + "/" + PurePosixPath(source).name
    else:
        expected = "review-sql/" + destination.split("/")[-1]
        if not re.fullmatch(r"[0-9]{2}-" + re.escape(PurePosixPath(source).name), destination.split("/")[-1]):
            fail("INVALID_REVIEW_SQL_DESTINATION")
    if destination != expected:
        fail("INVALID_DESTINATION_LAYOUT")


def read_text_file(root: Path, relative: str) -> tuple[bytes, str]:
    """Open every component without following symlinks; read no binary files."""
    descriptor = os.open(root, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        parts = relative.split("/")
        for part in parts[:-1]:
            child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=descriptor)
            os.close(descriptor)
            descriptor = child
        file_descriptor = os.open(parts[-1], os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=descriptor)
        try:
            metadata = os.fstat(file_descriptor)
            if not stat.S_ISREG(metadata.st_mode) or metadata.st_size > MAX_TEXT_BYTES:
                fail("INVALID_SOURCE_FILE")
            with os.fdopen(file_descriptor, "rb", closefd=False) as handle:
                content = handle.read(MAX_TEXT_BYTES + 1)
            if len(content) > MAX_TEXT_BYTES or b"\x00" in content:
                fail("INVALID_SOURCE_TEXT")
            content.decode("utf-8", errors="strict")
            return content, "100755" if metadata.st_mode & 0o111 else "100644"
        finally:
            os.close(file_descriptor)
    except (OSError, UnicodeError):
        fail("SOURCE_UNAVAILABLE_OR_UNSAFE")
    finally:
        os.close(descriptor)


def git(root: Path, *arguments: str, accepted: tuple[int, ...] = (0,)) -> subprocess.CompletedProcess:
    # No shell, credential output or inherited Git hooks/configured aliases.
    result = subprocess.run(["git", "--no-optional-locks", "-c", "core.fsmonitor=false",
                             "-C", str(root), *arguments], stdout=subprocess.PIPE,
                            stderr=subprocess.DEVNULL, check=False)
    if result.returncode not in accepted:
        fail("GIT_VALIDATION_FAILED")
    return result


def sha256(content: bytes) -> str:
    return hashlib.sha256(content).hexdigest()


def tracked_state(root: Path, source: str, content: bytes, file_mode: str) -> tuple[bool, bool]:
    """Compare raw object hashes, without refreshing the index or running filters."""
    records = git(root, "ls-files", "--stage", "-z", "--", source).stdout.split(b"\x00")[:-1]
    if len(records) != 1:
        fail("SOURCE_UNTRACKED_OR_UNMERGED")
    try:
        metadata, path = records[0].split(b"\t", 1)
        mode, object_id, stage = metadata.decode("ascii").split(" ")
        if path.decode("ascii") != source or stage != "0" or mode not in {"100644", "100755"}:
            fail("SOURCE_INDEX_ENTRY_UNSAFE")
        if not re.fullmatch(r"(?:[0-9a-f]{40}|[0-9a-f]{64})", object_id):
            fail("SOURCE_OBJECT_ID_UNSAFE")
        algorithm = "sha1" if len(object_id) == 40 else "sha256"
        actual_id = hashlib.new(algorithm, b"blob " + str(len(content)).encode() + b"\x00" + content).hexdigest()
        head = git(root, "ls-tree", "-z", "HEAD", "--", source).stdout.split(b"\x00")[:-1]
        if len(head) > 1:
            fail("SOURCE_HEAD_ENTRY_UNSAFE")
        indexed = True
        if head:
            head_metadata, head_path = head[0].split(b"\t", 1)
            head_mode, head_type, head_id = head_metadata.decode("ascii").split(" ")
            if head_path.decode("ascii") != source or head_type != "blob":
                fail("SOURCE_HEAD_ENTRY_UNSAFE")
            indexed = (head_mode, head_id) != (mode, object_id)
        return indexed, (actual_id, file_mode) != (object_id, mode)
    except (ValueError, UnicodeError):
        fail("SOURCE_GIT_METADATA_UNSAFE")


def inventory(root: Path, manifest_path: str) -> tuple[dict, dict[str, bytes]]:
    if git(root, "rev-parse", "--show-toplevel").stdout.decode().strip() != str(root):
        fail("REPOSITORY_ROOT_REQUIRED")
    commit = git(root, "rev-parse", "HEAD").stdout.decode().strip()
    git(root, "ls-files", "--error-unmatch", "--", manifest_path)
    manifest_bytes, manifest_mode = read_text_file(root, manifest_path)
    try:
        manifest = json.loads(manifest_bytes)
    except (ValueError, TypeError):
        fail("INVALID_MANIFEST_JSON")
    if (not isinstance(manifest, dict) or manifest.get("schema_version") != 1
            or manifest.get("status") != "REVIEW_ONLY_NOT_DEPLOYMENT"
            or manifest.get("activation_authorized") is not False
            or not isinstance(manifest.get("entries"), list) or not manifest["entries"]
            or not isinstance(manifest.get("dependencies"), list)):
        fail("INVALID_MANIFEST_SCHEMA")
    entries = []
    contents = {}
    seen_sources = set()
    dirty = False
    for entry in manifest["entries"]:
        if not isinstance(entry, dict):
            fail("INVALID_MANIFEST_ENTRY")
        source = relative_path(entry.get("source"))
        destination = relative_path(entry.get("destination"))
        category = entry.get("category")
        if not isinstance(category, str) or category not in CATEGORIES or destination.split("/")[0] != category or "/" not in destination:
            fail("INVALID_ENTRY_CATEGORY")
        if source in seen_sources or destination in contents:
            fail("DUPLICATE_MANIFEST_ENTRY")
        if not isinstance(entry.get("role"), str) or not isinstance(entry.get("owner"), str):
            fail("INVALID_ENTRY_METADATA")
        source_policy(source, category)
        destination_policy(source, destination, category)
        git(root, "ls-files", "--error-unmatch", "--", source)
        # The packaged manifest is exactly the byte snapshot that chose entries.
        content, file_mode = ((manifest_bytes, manifest_mode) if source == manifest_path
                              else read_text_file(root, source))
        indexed, modified = tracked_state(root, source, content, file_mode)
        dirty = dirty or indexed or modified
        entries.append({**entry, "sha256": sha256(content), "bytes": len(content),
                        "tracked": True, "index_differs_from_head": indexed,
                        "worktree_differs_from_index": modified})
        contents[destination] = content
        seen_sources.add(source)
    # Dependencies are review facts, never executable instructions or fetched URLs.
    for dependency in manifest["dependencies"]:
        if not isinstance(dependency, dict) or not all(isinstance(dependency.get(key), str)
                for key in ("id", "status", "description", "required_for")):
            fail("INVALID_DEPENDENCY_METADATA")
        if "source" in dependency:
            relative_path(dependency["source"])
    plan = {"schema_version": 1, "package": "UC130-INTRANET-REVIEW",
            "status": "REVIEW_ONLY_NOT_DEPLOYMENT", "safe_to_deploy": False,
            "activation_authorized": False, "operational_changes": False,
            "repository_commit": commit, "manifest": manifest_path,
            "manifest_sha256": sha256(manifest_bytes), "working_tree_clean": not dirty,
            "entries": entries, "dependencies": manifest["dependencies"],
            "omissions_policy": "No tests, prototypes, original, codi-drive, secrets or full directories.",
            "installation": "Separate technical review and hosting authorization required; no installer included."}
    return plan, contents


def archive(plan: dict, contents: dict[str, bytes], output: str) -> dict:
    """Create an exclusive artifact below /workspace/work without following links."""
    if not output.startswith("/workspace/work/") or not output.endswith(".tar.gz"):
        fail("ARCHIVE_OUTSIDE_WORK_OR_INVALID_SUFFIX")
    relative = relative_path(output[len("/workspace/"):])
    parts = relative.split("/")
    descriptor = os.open("/workspace", os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    output_created = False
    try:
        for part in parts[:-1]:
            try:
                os.mkdir(part, mode=0o700, dir_fd=descriptor)
            except FileExistsError:
                pass
            child = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW, dir_fd=descriptor)
            os.close(descriptor)
            descriptor = child
        fd = os.open(parts[-1], os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW,
                     0o600, dir_fd=descriptor)
        output_created = True
        payloads = dict(contents)
        payloads["REVIEW-PLAN.json"] = (json.dumps(plan, ensure_ascii=False, sort_keys=True, indent=2) + "\n").encode()
        payloads["SHA256SUMS"] = "".join(f"{sha256(value)}  {name}\n" for name, value in sorted(payloads.items())).encode()
        with os.fdopen(fd, "wb") as handle:
            with gzip.GzipFile(filename="", mode="wb", fileobj=handle, mtime=0) as compressed:
                with tarfile.open(fileobj=compressed, mode="w|", format=tarfile.PAX_FORMAT) as tar:
                    for name, value in sorted(payloads.items()):
                        info = tarfile.TarInfo(f"{ARCHIVE_PREFIX}/{name}")
                        info.size, info.mode, info.mtime = len(value), 0o644, 0
                        info.uid = info.gid = 0
                        tar.addfile(info, io.BytesIO(value))
        # Read through the same trusted directory descriptor, not a changed path.
        read_fd = os.open(parts[-1], os.O_RDONLY | os.O_NOFOLLOW, dir_fd=descriptor)
        with os.fdopen(read_fd, "rb") as handle:
            digest = hashlib.file_digest(handle, "sha256").hexdigest()
        return {"path": output, "sha256": digest, "format": "tar.gz", "review_only": True}
    except (OSError, ValueError, tarfile.TarError):
        if output_created:
            os.unlink(parts[-1], dir_fd=descriptor)
        fail("ARCHIVE_UNAVAILABLE_UNSAFE_OR_EXISTS")
    finally:
        os.close(descriptor)


class SafeParser(argparse.ArgumentParser):
    def error(self, message: str) -> None:
        fail("INVALID_ARGUMENTS")


def main() -> int:
    try:
        parser = SafeParser(description=__doc__)
        parser.add_argument("--repository", default=str(Path(__file__).resolve().parents[2]))
        parser.add_argument("--manifest", default=DEFAULT_MANIFEST,
                            help="Explicit tracked manifest relative to repository root")
        parser.add_argument("--archive", metavar="/workspace/work/NAME.tar.gz",
                            help="Create a review-only artifact; default is a no-write JSON inventory")
        args = parser.parse_args()
        root = Path(args.repository).resolve(strict=True)
        manifest_path = relative_path(args.manifest)
        plan, contents = inventory(root, manifest_path)
        plan["mode"] = "archive" if args.archive else "dry-run"
        if args.archive:
            plan["archive"] = archive(plan, contents, args.archive)
        print(json.dumps(plan, ensure_ascii=False, indent=2, sort_keys=True))
        return 0
    except (PackageError, OSError, UnicodeError):
        # Do not echo arbitrary CLI paths, file content, subprocess or env values.
        code = str(sys.exception()) if isinstance(sys.exception(), PackageError) else "PACKAGE_UNAVAILABLE"
        print(json.dumps({"status": "FAIL", "code": code, "safe_to_deploy": False}))
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
