# UC-087 / UC-078 · Guard PDF de receptor fiscal immutable — prova negativa i regressions

**Data:** 2026-10-16. **Repositori:** orgmeriemprismacat-del/verifactu. **Execució efectiva:** PHP CLI 8.4.24 local (Linux), sense BD, secrets, HTML del motor PDF ni AEAT. Fonts de GitHub del front propietari #928; la PR no és `main` ni PROD.

## Defecte i correcció

`VerifactuFiscalPdfRenderer::immutableRecipientIdentifier` admetia un `payload.billing` aparentment concordant amb `aeat.record.Destinatarios` quan faltava completament `payload.fiscal_snapshot.invoice.billing`, perquè la condició era `is_array($frozen) && $frozen !== $billing`. El lector de snapshot real comprova la integritat, però el renderer ha de fallar tancat per a qualsevol caller i qualsevol ús documental futur. La condició nova és `!is_array($frozen) || $frozen !== $billing`, sense mutar cap registre o requerir el flag IDOtro per a la **lectura**.

**Font actual:** `sif/src/Service/VerifactuFiscalPdfRenderer.php` Git blob **a45e4660418162b55490f191be30609596a627fc**, commit de correcció **bf52c667dca33bc45af8d309e554f471e5237180**.

**Fonts de test publicades:** `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php` blob **b3d7f9133f9477af2ee1e0bd5c34d14811b55085** (fixtures congelades i casos absents/no-array); `sif/tests/run-uc087-pdf-identity-no-db.php` blob **53d8abfc0808c3133bcfd67008896d2789eadb2a** (dos nous casos de rebuig). Commits **3869072583622a002e404d2aa3ae546ba99afcb4**, **0b8387554f07142658392eb3bcba035c4434bebe** i **3baa366774b3cd7b405f3b36101f9e15d06fa435**.

## Execució local exacta sobre el mètode

S'ha copiat **sense alterar-lo** el cos de `private function immutableRecipientIdentifier()` des de l'anterior blob i des del nou al harness PHP local, amb `SifException::conflict` simulada (409). Paritat de les fonts de mètode verificada per FNV-1a sobre unitats de codi UTF-16, en què:

| Versió | Longitud del mètode | FNV32 | Resultat |
| --- | ---: | --- | --- |
| Anterior `09cc59d9e60c16a2647ae1306db7982318e48ea3` | 2727 | `b2e32c9b` | Acceptava indegudament NIF sense `fiscal_snapshot.invoice.billing` |
| Corregida `a45e4660418162b55490f191be30609596a627fc` | 2948 | `80a0adab` | Rebutja l'absència i els desacords |

`php -l` del fragment en classe mínima: **PASS** en ambdues versions. **14/14 PASS** amb el mètode corregit i dues dependències de harness (Reflection i excepció simulada). Casos: NIF amb domicili FR, NIF històric sense `id_type`, IDOtro històric amb flag OFF, billing congelat absent/no array/divergent, choice doble, dos receptors, nom AEAT divergent, número/country diferents, choice AEAT absent, reetiquetatge NIF→IDOtro i F2 simplificada. El control negatiu va reproduir **l'acceptació incorrecta** amb la versió anterior.

**Límit conscient:** mètode *real* en classe mínima, **NO** execució del renderer complet amb autoload del repositori, PDF/QR, unit tests de #928, worker de custòdia, MySQL ni CI remota al HEAD nou. Els tests complets estan **publicats però NO EXECUTATS** en aquesta sessió. El nombre 14 no s'atribueix a GitHub Actions, al circuit PDF real ni a main.

## Conservació del recorregut

El guard evita generar un PDF materialment divergent; errors → conflicte 409 / worker retry-incidència segons política ja establerta. No modificar el registre `factura_registres`, no re-renderitzar un document custodiat preexistent, no reclassificar un IDOtro com NIF. El fitxer `original/`, `codi-drive/`, els manifests de producció, els flags i les dades físiques es mantenen intactes.
