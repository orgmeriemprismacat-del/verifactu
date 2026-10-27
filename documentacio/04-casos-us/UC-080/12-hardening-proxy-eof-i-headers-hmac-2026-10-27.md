# UC-080 — Enduriment d'envolupant PDF i capçaleres HMAC abans de l'acceptació

**Tall:** 27/10/2026 · PR #1363 `audit/uc080-access-failclosed-20261027` · no `main`. La base inicial de la PR era `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`; `main` ja ha avançat a `c9f054da327c43d4d789ae59acc8aa0753d75b56`, per tant cal tornar a reconciliar abans de la fusió.

## Codi executable publicat

1. **Proxy d'Intranet**: `intranet/ajax/alumnes/sifDocument.php@5c6a5ff8f1ee5eefc331b4eda4451f2d965ee5f8` exigeix conjuntament `%PDF-` inicial i marcador final `%%EOF` seguit només de blancs ASCII (`SP TAB CR LF`). Si la resposta de PAY afirma PDF però el contingut és XML, PNG, incomplet o té bytes després d'EOF: **502 sense lliurar bytes**; no s'alteren els bytes legítims. Aquest és un control de defensa addicional, no substitueix hash/ACL/auditoria del SIF. Aquesta exigència reprodueix el contracte ja incorporat per `InvoiceDocumentAccessService.php@138cf2ff6b9d8a08e5c61285a8f84256e4a7247a`.
2. **Client HMAC d'Intranet**: `intranet/SifInternalDocumentClient.php@8f17775d2ed985028e0628d782c4dc42b83f06d6` rebutja identificador d'actor que contingui bytes de control o UTF-8 invàlid, i valors de rol no textuals, malformats, amb comes, controls o més de 80 bytes. Evita coercions i injeccions de capçaleres en la petició signada. Preserva normalització i deduplicació de rols textuals legítims.
3. **Proves versionades**: `intranet/tests/run-uc080-pdf-proxy-http-no-db.php@cb2682cc38411177dcc8bd60c2e1c23431ab18cb` amplia els negatius XML/PNG ja existents amb PDF sense EOF, EOF no terminal i PDF terminal amb espais permesos. Nou `intranet/tests/run-uc080-signed-client-header-hygiene-no-db.php@436601876084b383c49f9c6f82d3ebfba0fd16fd` comprova amb el client exacte i un gate local simulat els intents de control bytes, separador de rols, tipus i UTF-8. Workflow `.github/workflows/uc080-document-access.yml@4b6037ba1dff75aeda5547c64bfae477febd8e2d` incorpora lint i runner.

## Evidència i límits

- **Executat en PHP 8.4.24 local**: 12/12 casos del predicat aïllat (envelope `%PDF-/%%EOF` i filtres de roles), sense carregar el checkout. Primer fixture amb seqüència literal `\\n` corregit al test local; les 12 proves finals han passat. Aquesta és **prova de predicats equivalents**, no execució de l'endpoint ni del client complet.
- **Versionat, encara NO executat en aquest tall**: runner HTTP complet després d'ampliar-lo, runner de capçaleres HMAC, workflow CI i suite conjunta amb #1362. Les xifres històriques 299 SIF / 62 Intranet corresponien a versions anteriors i no validen aquests nous blobs.
- **Verificació d'entorn pendent**: MySQL 8, HMAC entre hosts, sessions i permisos reals, PDF+QR físics, host DEV/TEST, recuperació i crash #696 ajornat.

## Dependència no resolta de la UC global

La UC històrica inclou consulta de receptor, auditor i **accés extern quan pertoqui**. L'HMAC de funcionariat no és prova de titularitat externa. El contracte UC-102 per a alumnes i UC-126 per a resolució d'identitat encara és incomplet; no hi ha en aquest front cap issuer extern segur amb verificació de receptor fiscal/representació, caducitat i revocació. **No hem creat un token públic, un rol ni un grant fals**: conèixer un UUID, IDPAG o email no concedeix el PDF d'una empresa o de tercers. La DEC-UC080-AUDITORIA-SENSE-FACTURA continua vigent; no permet inferir permisos externs.

**Estat rigorós:** el circuit INTERN és implementat en PR; el desenvolupament de la **UC-080 global NO és encara COMPLET**. PR #1362 de la política autoritativa encara DRAFT, #1363 DRAFT. Sense merge, FTP, DDL, flags, SMTP, AEAT ni desplegament.
