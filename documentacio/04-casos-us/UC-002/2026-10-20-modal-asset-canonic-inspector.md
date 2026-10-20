# UC-002 — Font real del JS del modal: inspector canònic (20/10/2026)

**Base contrastada:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Estat global UC-002: PARCIAL / NO-GO.** És un canvi d'auditoria de codi estàtic, no un cutover, release, revalidació fiscal ni autorització d'entorn.

## Problema reproduït

L'inspector integrat `intranet/tests/uc002-modal-cutover-audit.php` triava `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` i el JS del mateix snapshot quan faltava qualsevol dels dos fitxers canònics. Tot seguit calculava `loaded_modal_javascript` sobre **aquesta pàgina alternativa**. Per tant, amb la pàgina i el JS de codi-drive presents però amb `intranet/js/alumnes-mostrar-alumne.js` absent, el resultat contenia alhora `canonical_modal_present=false` i **`loaded_modal_javascript=true`**. `status=NO_GO` continuava correcte, però el camp de presència de l'asset era falsament positiu i es podia confondre amb cobertura real del canal publicable.

A `main` el PHP canònic `intranet/alumnes-mostrar-alumne.php@7c047b7323a5b29e09ae98c31d4a3b7f4974324b` enllaça `/js/alumnes-mostrar-alumne.js`, però el fitxer JS **no existeix en aquell arbre**. La seva font `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js@e2c11a4db8b19b3783ac859a46fabe1ea91dec95` encara inclou el consumidor GET del modal. `#1130` promociona el JS i `#1167` protegeix els botons save/save-send: totes dues PR són DRAFT, no integrades; aquest lot no toca els seus paths.

## Correcció mínima sense solapaments

- `intranet/tests/uc002-modal-cutover-audit.php`: la propietat `loaded_modal_javascript` passa a consultar **només la pàgina real de `intranet/` i la presència del seu JS canònic**. El fallback a codi-drive es conserva exclusivament per trobar i denunciar consumidors legacy. No afavoreix falsos GO: una absència passa a emetre també `MODAL_JS_NOT_LINKED` i continua `NO_GO`.
- `intranet/tests/test-uc002-modal-cutover-audit.php`: amplia la fixture de 11 a **15 comprovacions** (fallback no compta com a asset carregat, blocker explícit, asset canònic efectiu i desaparició del JS després de tenir la pàgina). Conserva els 11 casos previs, tombstones exactes, proves de GET i negativa d'acceptació productiva.
- Cap modificació d'HTML o JS servit, `original/`, `codi-drive/`, registre fiscal, outbox, flags ni secrets. El runner `run-uc002-tombstones.sh` no es modifica perquè `#903` també en porta una versió.

## Procedència i dependències

| Path | Abans (`main`) | Després (aquesta PR) | Tipus |
| --- | --- | --- | --- |
| `intranet/tests/uc002-modal-cutover-audit.php` | blob `4703c6e7a575d830a5b1016aa37987767427087e` | `537bcf0eb974e74a175ed00c753fd7c7533bcc62` | Adaptat, només inspecció |
| `intranet/tests/test-uc002-modal-cutover-audit.php` | blob `64288a88254684df30f1718ddd4b8daf529dc121` | `f4d0e27ed3e8f0b01d6816a14f028e4d13ff267a` | Proves ampliades |
| `intranet/js/alumnes-mostrar-alumne.js` | absent a main; #1130 | sense canvis | Pendent de promoció |
| `intranet/alumnes-mostrar-alumne.php` i `js/uc002-legacy-modal-guard.js` | pàgina a main / guard només a #1167 | sense canvis | Front propietari #1167 |
| `intranet/ajax/alumnes/guardar{,Enviar}DadesPagament_ConsultaInformacio.php` | ambdós blob `2baa1dd17eef3a195bd03bd4cc4998771526647d` | sense canvis | Substituïts per 410 (integrats) |

**Governança:** `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `registre-decisions.md@fd9149ae82170c54cc174c7e6f7acbd4b96b0712` i `DECISIONS-FRACCIONAMENT-2026-10-11.md@1138901b8c50c0509c0cb8d7f348af2787dd7a06` consultats. Cap decisió nova ni derogació fiscal. **SUPERADA PARCIALMENT** la lectura antiga del camp `loaded_modal_javascript` de [l'auditoria estàtica inicial](04-gate-estatic-cutover-modal-2026-10-09.md); es mantenen la resta de proves, l'històric i els blockers del modal.

## Proves i pendents

**Executat localment:** PHP 8.4.24, `php -l` dels dos fitxers PASS; `php intranet/tests/test-uc002-modal-cutover-audit.php` **15/15 PASS** en un arbre aïllat amb els blobs originals exactes de les dues classes i els tombstones (`git hash-object` contrastat amb les fonts de GitHub). Els blobs finals de codi i tests coincideixen també amb els bytes provats localment.

**NO EXECUTAT:** runner compartit complet sobre checkout privat; PHP HTTP amb sessió/permís, navegador DOM+jQuery, HMAC/CSRF, MySQL, SMTP, CI, PRE/PROD i hosting. Els `503` del workspace, els `410` legacy i l'estat NO-GO no canvien.

**Dependències de consolidació:** #903 (canal, projector WEB), #929 (UC-023 primera fracció), #1130 (JS font real), #1167 (guard i notes). Comprovar junts els blobs, flags, rutes i tests quan els fronts propietaris estiguin reconciliats; una inspecció estàtica no certifica desplegament ni autoritza merge.