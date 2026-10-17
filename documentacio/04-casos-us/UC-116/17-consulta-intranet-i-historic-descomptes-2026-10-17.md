# UC-116 · Consulta alumne i historial de validació

**Data:** 17/10/2026. **Estat:** IMPLEMENTAT EN BRANCA (lectura de metadades), NO VERIFICAT / NO DESPLEGAT.  
**Decisió:** [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](../../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md).

## Circuit implementat

La Consulta alumne utilitza l'ID d'inscripció del modal original `mostraModalConsultaInformacio`, i una petició POST same-origin a `ajax/alumnes/uc116ResumDescompte.php`. La Intranet verifica sessió i credencial contra el registre actual, CSRF propi i rol explícit autoritzat. La connexió `ConnexioWeb` usa el compte lector `SIF_LEGACY_DB`; SQL parametritzat i sense cap UPDATE, DDL, correu o crida PAY. No s'exposa DNI/nom/fitxer/hash/UUID d'evidència.

El resultat individual mostra el tipus de descompte del WEB, l'estat registrat i `A_PAGAR` històric si existeix. La resposta afirma `sif_documentary_provenance=NOT_VERIFIED_BY_THIS_READ`, `may_pay=false`, `may_decide=false`: no valida una prova ni desbloqueja Redsys. Les inscripcions antigues amb `IDPAG` o estat buit continuen visibles com a no classificades, sense generar valors ficticis.

La Validació de descomptes disposa del llistat de metadades de tipus 5–8 amb cursor decreixent (`LIMIT 51`, màxim 50 resultats per pàgina), accessible en la pàgina canònica i també en `alumnes-descomptes-historics.php`, independent de l'aprovació UC019 USOC. Permet consultar registres antics sense reconstruir-los ni obligar-los a tenir `UC116_DOC`. Els tipus ja reclassificats a 0/1 continuen visibles a Consulta alumne amb el valor WEB actual, però el registre WEB **no permet sempre inferir quin tipus documental anterior tenien** si no es conserva un journal d'origen.

## Integracions i condicions

- `intranet/alumnes-mostrar-alumne.php`: s'afegeix meta CSRF i script d'ampliació del modal preexistent. **El codi d'Intranet.php antic i els seus endpoints de cerca continuen sense promoció íntegra a main**; la visualització per modal dependrà que el canal de consulta original sigui integrat en el tall final.
- `intranet/alumnes-validar-descomptes.php`: conserva la revisió USOC de #1004 i afegeix la vista històrica de consulta, no botons de decisions per a descomptes documentals.
- `intranet/UC116DiscountSummaryAccess.php`: concedeix únicament lectura amb llista de rols `rols.ID/ROL` de la BD Intranet (a partir dels IDs de `usuaris.ROLS` ja revalidats en sessió) explícita, destinada a Gestió/Facturació/Secretaria, a mapejar als rols reals de la base. No es reutilitzen grants sensibles.
- `intranet/UC116DiscountSummaryReader.php` i `UC116DiscountSummary.php`: fonts i política de només lectura, sense inferir validació SIF dels registres històrics.
- `intranet/js/uc116-descompte-consulta.js`: nodus creats mitjançant `textContent` (sense injecció HTML), invalida peticions de modal antigues i pagina les entrades del WEB.

## Pendents de la fase acordada

Proves de sintaxi i contracte, lectura MySQL amb permís mínim, selecció real de rol, recorregut del modal existent, validació de dades i eventual desplegament, tot **PENDENT** per la validació global de canals. No s'han executat eines o proves de GitHub Actions. Cap merge o mutació de dades en aquest canvi.

## Addenda · Entrada directa de Consulta alumne

Per evitar que el resum de descomptes depengui de la promoció completa del modal legacy, `intranet/alumnes-mostrar-alumne.php` també ofereix una consulta directa per l'ID de matrícula WEB. El mateix `uc116-descompte-consulta.js` crida l'API autenticada i dibuixa només text, sense alterar la consulta/modificació original ni assumir que `Intranet.php` estigui operatiu. Si el modal original està disponible, hi injecta igualment el resum per `#id-insc`. Aquesta via directa no és un cercador per DNI ni dona permisos sobre la fitxa personal.

La pantalla canònica `alumnes-validar-descomptes.php` deixa visible el llistat read-only històric amb el rol específic de consulta **encara que la gestió de decisions UC019/USOC estigui desactivada**; els controls USOC només es renderitzen quan la seva pròpia autenticació/flag ho permet. Una validació antiga no es transforma en decisió nova. L'últim `main` ha avançat per altres fronts; aquesta peça continua **EN BRANCA**, sense cutover ni proves executades.
