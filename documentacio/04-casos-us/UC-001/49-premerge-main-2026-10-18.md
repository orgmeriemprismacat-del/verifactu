# UC-001 · Integració autoritzada i composició sobre main (18/10/2026)

**Tipus:** fotografia de preintegració de la PR [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939). **Autorització expressa:** instrucció de la responsable al xat el 18/10/2026: «integrala amb el main». Aquesta autorització afecta la fusió del codi revisat, **no** desplegament, FTP, migracions, DDL, flags o emissions reals.

## SHA i procedència

- Base revisada: `main@1c505ade36545099fe0d16251016ed2ef7b9fa7f`.
- Candidata anterior: `#939@24affd4c4e5099ea0406f7dae8d007e0f3317f18`, reconciliada sobre l'antic `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`.
- Els **36 commits recents** de main afecten **36 fitxers**; només `00-control/01-governanca/registre-decisions.md` coincideix amb els **119 fitxers** de la candidata.
- El manifest [48](48-manifest-reconciliacio-main-2026-10-18.json) conserva el catàleg de 117 fitxers i modes originals. Aquest lot copia els seus blobs exactes llevat del registre documental i l'actualització explícita del README; també conserva els dossiers 47 i 48. No es restauren versions de `original/` ni `codi-drive/`.
- La composició additiva manté **byte per byte** el cos de decisions que ja existia a main (inclosa DEC-UC128) i hi afegeix les dues decisions UC-001 aprovades (DEC-UC001-INSC-FACTREL-2026-10-18-01 i DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02). Es preserven `SUPERADA PER` i totes les referències històriques.

## Recorregut i compatibilitat

- `issue.php` → autenticació interna → `InternalInvoiceIssuePayloadPolicy` (R/R1–R5 fora de l'entrada genèrica; UC-004/REDSYS separats) → `InvoiceService` transaccional. `InvoiceService.php`, `InvoicePayloadValidator.php`, `FiscalMapper.php` i `SifInternalApiClient.php` són els blobs de main, no variants antigues de la PR.
- `alumnes-factura.php` només obre si passen el gate de dependències i els pins explícits; lectura UC-007 separada de l'edició UC-005. Les dues rutes de mutació legacy segueixen tombstones 410.
- `Uc001LegacyInvoiceLookup` utilitza `Uc001HistoricalFullReadGate` local (sense `../sif/src`) per al lector FULL WEB/GESTIO, amb sessió i rols refrescats. El lector de documents històrics invoca PAY/SIF mitjançant els clients interns signats; no regenera PDF antics.
- `SifLegacyInvoiceMutationGuard`: primer cerca cobertura SIF per origen; `NULL`, `0`, `''` a les dues columnes són absència legacy legítima, mentre valors corruptes/overflow són 503, no una absència aparent. L'issue #444 manté **proves d'entorn ajornades expressament**, no una decisió funcional pendent.

## Verificació i límits de la fusió

**PASS de revisió estàtica:** ancestre i SHA, intersecció exacta d'un únic fitxer, comprovació additiva de les decisions i preservació d'orígens no solapats. Aquests controls no equivalen a una prova PHP/MySQL ni E2E.

**NO EXECUTAT sobre el HEAD compost:** `sif/tests/run-uc001-code-complete-no-db.sh` en un checkout privat complet, concurrència/SQL real, HTTP signat amb sessió, navegador, PDF/QR i custòdia real, AEAT, Redsys, SMTP, PRE/PROD. Els workflows GitHub del HEAD anterior han fallat abans de passos (`runner_name=""` i `steps=[]`), no són errors funcionals acreditats. Els 19/19 PASS del test de lector aïllat pertanyen a una fixture del bloc anterior; no es traslladen al HEAD nou.

**Estat:** aquest document és una fotografia **abans de la fusió**. Consultar l'estat efectiu de [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939) i el SHA de merge per confirmar la integració. La fusió autoritzada no equival a GO d'entorn ni permet activar cap flag.

**SUPERADA PARCIALMENT** la fotografia del dossier 47 només quant al `main` de base, l'ancestre i els commits concurrents; es preserva el dossier 47 com a històric.
