#!/usr/bin/env python3
"""UC035 package/source consolidation check; Python stdlib, no PHP or DB execution.

The baseline hashes below were independently computed from GitHub main
e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b, manifest blob
68d8c775dd6a28e6184f06e8ef1115964e958ecd. Compact JSON means UTF-8,
ensure_ascii=False and separators=(',', ':'); list order is significant.

Default mode requires the audited runtime files in this checkout. A deliberately
partial source checkout can use --allow-audited-metadata for the nine legacy
files already audited and pinned in the versioned dependency inventory. That
mode proves source consolidation only, never deployability or live environment.
Private runtime INI/parameter files are never opened, required or executed.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import sys
from pathlib import Path


BASE_SHA = "e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b"
LEGACY_REVIEW_SHA = "ebc252d5fbe687741405b14262c1feddb821b272"
BASE_MANIFEST_BLOB = "68d8c775dd6a28e6184f06e8ef1115964e958ecd"
BASE_SIF_COUNT = 1294
BASE_SIF_HASH = "94e5bc2adf7586af9974677a1f6de848df8e6935ab5f9ea7c7f0ea40caa40abe"
BASE_OTHER_HASH = "0129fd0f1cba77c7c558d0bc4cc557cb5f624af39b3caf2c45133b6168adc026"
LEGACY_INVENTORY_HASH = "747da3ea9c6412d634062bcfa47b4b03a7a92aceba6be6eadaa4b85aa56ae000"
BASE_NAVIGATION_BLOB = "ba3d92dca986b129b70c18ad0686f61e68f3addf"
RECORD_FACTORY_BLOB = "117624bf4614d40a2feecc786317d62bff22ffb4"

SIF_ADDITIONS = [
    "public/api/fiscal-records/query.php",
    "src/Repository/FiscalAuditReadRepository.php",
    "src/Repository/FiscalAuditWorkspaceRepository.php",
    "src/Service/FiscalAuditReadService.php",
    "src/Service/FiscalAuditReadProjector.php",
    "src/Service/FiscalAuditQueryHandler.php",
    "src/Service/FiscalAuditWorkspaceService.php",
    "src/Service/FiscalAuditScope.php",
    "src/Service/FiscalAuditInput.php",
    "src/Service/FiscalAuditCursor.php",
    "src/Service/FiscalAuditChainVerifier.php",
    "src/Service/FiscalAuditEvidenceProjector.php",
    "src/Service/FiscalAuditSignedRequest.php",
    "src/Repository/FiscalAuditGrantRepository.php",
    "src/Service/FiscalAuditGrantService.php",
    "src/Service/FiscalAuditGrantQueryHandler.php",
    "public/api/fiscal-audit-grants/command.php",
    "database/migrations/2026_10_28_000035_add_fiscal_audit_grants.sql",
]
INTRANET_ADDITIONS = [
    "SifFiscalAuditRuntimeGate.php", "SifFiscalAuditClient.php",
    "sif-registre-fiscal.php", "ajax/sif/sifFiscalAudit.php",
    "js/sif-registre-fiscal.js", "css/sif-registre-fiscal.css",
    "SifFiscalAuditNavigation.php", "js/sif-fiscal-workspace.js",
    "SifFiscalAuditAccess.php",
    "SifFiscalAuditGrantSession.php",
    "SifFiscalAuditBeneficiaryLookup.php",
    "SifFiscalAuditGrantClient.php",
    "sif-acces-auditor.php",
    "ajax/sif/sifFiscalAuditGrant.php",
    "js/sif-auditor-grants.js",
]
NAVIGATION_ADDITION = (
    "// Disjoint UC035 navigation only. The UC009 runtime below remains gated unchanged.\n"
    "if (is_file(__DIR__ . '/SifFiscalAuditNavigation.php')) {\n"
    "    require_once __DIR__ . '/SifFiscalAuditNavigation.php';\n"
    "    if (SifFiscalAuditNavigation::render()) return;\n"
    "}\n"
)
PHP_BUILTINS = {
    "PDO", "PDOException", "PDOStatement", "Throwable", "Exception",
    "RuntimeException", "InvalidArgumentException", "LogicException", "JsonException",
    "DateTimeImmutable", "DateTimeZone", "DateTimeInterface", "Closure",
    "self", "static", "parent",
}
METADATA_ONLY_ALLOWED = {
    "intranet/inc/comprovarSessio.php", "intranet/ConnexioIntranet.php",
    "intranet/ConnexioWeb.php", "intranet/InvoiceReadDatabaseConnection.php",
    "intranet/Usuari.php", "intranet/Text.php", "intranet/Intranet.php",
    "intranet/IntranetProva.php", "intranet/LegacyConnexioWeb.php",
}


def compact(value: object, *, sorted_keys: bool = False) -> bytes:
    return json.dumps(value, ensure_ascii=False, sort_keys=sorted_keys,
                      separators=(",", ":")).encode("utf-8")


def digest(value: object, *, sorted_keys: bool = False) -> str:
    return hashlib.sha256(compact(value, sorted_keys=sorted_keys)).hexdigest()


def blob(data: bytes) -> str:
    return hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data).hexdigest()


def require(condition: bool, message: str) -> None:
    if not condition:
        raise AssertionError(message)


def source(root: Path, relative: str) -> str:
    path = root / relative
    require(path.is_file(), f"Missing runtime source: {relative}")
    require(not path.is_symlink() and path.resolve().is_relative_to(root),
            f"Runtime source must remain in the repository: {relative}")
    return path.read_text(encoding="utf-8")


def namespace_dependencies(text: str) -> set[str]:
    """Resolve UC035's simple PHP namespace imports and concrete class references.

    This is a source inventory, not a general PHP parser or executable autoloader.
    Unrecognized namespaced imports fail instead of being silently omitted.
    """
    text = re.sub(r"/\*.*?\*/|(?m:^\s*//[^\n]*)", "", text, flags=re.S)
    text = re.sub(r'''"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*' ''', "", text, flags=re.X)
    match = re.search(r"(?m)^namespace\s+([A-Za-z0-9_\\]+)\s*;", text)
    namespace = match[1] if match else ""
    imports: dict[str, str] = {}
    dependencies: set[str] = set()
    for statement in re.findall(r"(?m)^use\s+([^;]+);", text):
        match = re.fullmatch(r"(Prisma\\Sif\\[A-Za-z0-9_\\]+)(?:\s+as\s+(\w+))?", statement.strip())
        require(match is not None, "Unsupported namespace import; review the package inventory")
        imports[match[2] or match[1].split("\\")[-1]] = match[1]
        dependencies.add("sif/src/" + match[1][len("Prisma\\Sif\\"):].replace("\\", "/") + ".php")
    names = re.findall(r"\bnew\s+(\\?[A-Za-z_][A-Za-z0-9_\\]*)\b", text)
    names += re.findall(r"(?<![A-Za-z0-9_\\])(\\?[A-Z][A-Za-z0-9_\\]*)\s*::", text)
    for name in names:
        if name.lstrip("\\") in PHP_BUILTINS:
            continue
        qualified = name.lstrip("\\") if name.startswith("\\") else imports.get(name, namespace + "\\" + name)
        if qualified.startswith("Prisma\\Sif\\"):
            dependencies.add("sif/src/" + qualified[len("Prisma\\Sif\\"):].replace("\\", "/") + ".php")
    return dependencies


def include_dependencies(text: str, path: Path, root: Path) -> set[str]:
    variables: dict[str, Path] = {}

    def resolve(expression: str) -> Path | None:
        expression = expression.strip()
        if expression in variables:
            return variables[expression]
        if expression == "__DIR__":
            return path.parent
        match = re.fullmatch(r"dirname\(__DIR__(?:,\s*([1-9][0-9]*))?\)", expression)
        if match:
            return path.parent.parents[int(match[1] or "1") - 1]
        match = re.fullmatch(r"(.+?)\s*\.\s*(['\"])([^'\"]+)\2", expression)
        if match:
            base = resolve(match[1])
            return (base / match[3].lstrip("/")).resolve() if base else None
        return None

    for variable, expression in re.findall(r"(\$[A-Za-z_][A-Za-z0-9_]*)\s*=\s*([^;\n]+);", text):
        value = resolve(expression)
        if value is not None:
            variables[variable] = value
    dependencies = set()
    for expression in re.findall(r"\b(?:require|include)(?:_once)?\s+([^;\n]+);", text):
        value = resolve(expression)
        require(value is not None and value.is_relative_to(root),
                f"Unresolved runtime include in {path.relative_to(root)}; review its source")
        dependencies.add(value.relative_to(root).as_posix())
    return dependencies


def run(root: Path, allow_metadata: bool) -> None:
    root = root.resolve()
    manifest = json.loads(source(root, "sif/config/pay-domain-deployment.json"))
    delta = json.loads(source(root, "sif/config/uc035-fiscal-audit-manifest-delta.json"))
    files = manifest["sifFiles"]
    require(isinstance(files, list) and all(isinstance(path, str) for path in files), "Invalid sifFiles list")
    require(len(files) == len(set(files)), "Duplicate manifest paths")
    require(files[-len(SIF_ADDITIONS):] == SIF_ADDITIONS, "UC035 additions must remain an exact append-only tail")
    original = [path for path in files if path not in SIF_ADDITIONS]
    require(len(original) == BASE_SIF_COUNT and digest(original) == BASE_SIF_HASH,
            "An original manifest path or its order changed")
    require(digest({key: value for key, value in manifest.items() if key != "sifFiles"}) == BASE_OTHER_HASH,
            "Unrelated manifest settings or WEB inventories changed")
    require(delta["base_main_sha"] == BASE_SHA and delta["shared_manifest_blob"] == BASE_MANIFEST_BLOB,
            "The consolidation delta no longer identifies its reviewed baseline")
    require(delta["sifFiles_additions"] == SIF_ADDITIONS and delta["intranet_sources"] == INTRANET_ADDITIONS,
            "The documented delta disagrees with the UC035 runtime inventory")
    print(f"PASS manifest preserves {BASE_SIF_COUNT} original paths/order and appends exactly {len(SIF_ADDITIONS)} UC035 paths")
    print("PASS unrelated manifest fields, WEB inventories and reviewed baseline remain unchanged")

    metadata = json.loads(source(root, "documentacio/05-proves-i-evidencies/UC-035/2026-10-28-dependencies.json"))
    require(metadata["reviewed_main_sha"] == LEGACY_REVIEW_SHA, "Dependency inventory baseline changed without revalidation")
    legacy = {item["path"]: {"blob": item["baseline_blob"], "dependencies": item["direct_runtime_dependencies"]}
              for item in metadata["intranet"]["strict_runtime_files"] if item.get("baseline_blob")}
    require(digest(legacy, sorted_keys=True) == LEGACY_INVENTORY_HASH,
            "Audited legacy dependency pins changed; independently revalidate them")

    seen: set[str] = set()
    queue = ["sif/" + path for path in SIF_ADDITIONS]
    while queue:
        relative = queue.pop()
        if relative in seen:
            continue
        seen.add(relative)
        require(relative.startswith("sif/") and relative[4:] in files,
                f"SIF runtime dependency is not packaged: {relative}")
        text = source(root, relative)
        if relative == "sif/src/autoload.php":
            require(blob((root / relative).read_bytes()) == "90a706911186688d3f4e81cdcd3ef137dddadbd8",
                    "Canonical namespace loader changed; revalidate dynamic class mapping")
            continue
        if relative == "sif/src/Aeat/RecordFactory.php":
            # UC035 calls identity(), not freeze()/checkAlta(); the latter use XmlCodec.
            # Pinning the reviewed source makes this method boundary explicit.
            require(blob((root / relative).read_bytes()) == RECORD_FACTORY_BLOB,
                    "RecordFactory changed; revalidate the identity-only dependency boundary")
            continue
        queue += sorted(namespace_dependencies(text))
        queue += sorted(include_dependencies(text, root / relative, root))
    sif_pins = {item["path"]: item["blob_sha"] for item in metadata["sif"]["dependencies"]
                if item.get("type") in {"runtime", "config"}}
    sif_pins["sif/src/Service/InternalInvoiceScopeResolver.php"] = "9b684ed9da47c893265ac65fc1ebaf107f480f27"
    for relative in seen - {"sif/" + path for path in SIF_ADDITIONS}:
        require(relative in sif_pins and blob((root / relative).read_bytes()) == sif_pins[relative],
                f"Shared SIF dependency differs from its reviewed main blob: {relative}")
    print(f"PASS {len(seen)} SIF sources/schema exist and the invoked namespace/include closure is in the manifest")
    print("PASS shared SIF runtime dependency bytes match their reviewed main blobs")

    new_paths = ["sif/" + path for path in SIF_ADDITIONS] + ["intranet/" + path for path in INTRANET_ADDITIONS]
    for relative in new_paths:
        require(not any(part in {"original", "codi-drive"} for part in Path(relative).parts), "Noncanonical UC035 source path")
        text = source(root, relative)
        require(not re.search(r"(?:require|include).*?(?:codi-drive|/original/)", text),
                f"UC035 loads a retired source tree: {relative}")
        if relative.startswith("intranet/") and relative.endswith(".php"):
            for dependency in include_dependencies(text, root / relative, root):
                require(dependency in new_paths or dependency in legacy,
                        f"Uninventoried Intranet runtime include: {dependency}")
                source(root, dependency)
            for asset in re.findall(r'(?:src|href)=["\'](/(?:js|css)/[^"\'<> ]+)', text):
                source(root, "intranet" + asset)
    print("PASS every new canonical SIF/Intranet runtime file, direct PHP include and referenced local asset exists")

    missing = []
    for relative, pin in legacy.items():
        require(all(dependency in legacy for dependency in pin["dependencies"]),
                f"Audited legacy dependency closure is incomplete: {relative}")
        if not (root / relative).is_file():
            require(allow_metadata and relative in METADATA_ONLY_ALLOWED,
                    f"Missing audited legacy source: {relative}; hydrate its exact main blob, never private parameters")
            missing.append(relative)
            continue
        require(blob((root / relative).read_bytes()) == pin["blob"],
                f"Shared legacy source differs from its reviewed main blob: {relative}")
    if missing:
        print(f"PASS pinned legacy inventory; LOCAL_BYTES_NOT_PRESENT for {len(missing)} explicitly allowed existing sources")
        for relative in missing:
            print("LIMIT metadata only: " + relative)
    else:
        print(f"PASS all {len(legacy)} audited legacy runtime sources match their canonical main blobs")

    navigation = source(root, "intranet/sif-registres-aeat.php")
    require(navigation.count(NAVIGATION_ADDITION) == 1, "Unexpected UC035 navigation insertion")
    require(blob(navigation.replace(NAVIGATION_ADDITION, "", 1).encode("utf-8")) == BASE_NAVIGATION_BLOB,
            "UC035 navigation changes pre-existing UC009 runtime or gate")
    require(delta["shared_navigation"]["base_blob"] == BASE_NAVIGATION_BLOB
            and delta["shared_navigation"]["owner_blob_equals_main"] is True,
            "Navigation shared-owner evidence is missing")
    print("PASS navigation is exactly additive; the remaining UC009 bytes equal reviewed main and owner #995")
    print("PASS UC035 package/source consolidation; NO EXECUTAT: hosting, credentials, real sessions, MySQL, deployment or flags")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument("--allow-audited-metadata", action="store_true",
                        help="Partial checkout only: explicitly report pinned legacy files whose local bytes are absent")
    arguments = parser.parse_args()
    try:
        run(arguments.root, arguments.allow_audited_metadata)
    except (AssertionError, OSError, ValueError, KeyError, TypeError) as error:
        print("FAIL UC035 package/source consolidation: " + str(error), file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
