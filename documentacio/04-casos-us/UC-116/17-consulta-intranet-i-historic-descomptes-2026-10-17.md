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
- `intranet/UC116DiscountSummaryAccess.php`: després de revalidar la sessió contra `usuaris.ROLS`, consulta els IDs de rol a `intranet.rols(ID,ROL)` i només autoritza el rol de nom exacte Secretaria, Gestió o Facturació. Sense mapa de rol numèric ni variable `SIF_UC116_DISCOUNT_SUMMARY_ROLES`. Connexió/rol desconeguts fallen tancat. No es reutilitzen grants d'evidència sensible.
- `intranet/UC116DiscountSummaryReader.php` i `UC116DiscountSummary.php`: fonts i política de només lectura, sense inferir validació SIF dels registres històrics.
- `intranet/js/uc116-descompte-consulta.js`: nodus creats mitjançant `textContent` (sense injecció HTML), invalida peticions de modal antigues i pagina les entrades del WEB.

## Pendents de la fase acordada

Proves de sintaxi i contracte, lectura MySQL amb permís mínim, selecció real de rol, recorregut del modal existent, validació de dades i eventual desplegament, tot **PENDENT** per la validació global de canals. No s'han executat eines o proves de GitHub Actions. Cap merge o mutació de dades en aquest canvi.

## Addenda · Entrada directa de Consulta alumne

Per evitar que el resum de descomptes depengui de la promoció completa del modal legacy, `intranet/alumnes-mostrar-alumne.php` també ofereix una consulta directa per l'ID de matrícula WEB. El mateix `uc116-descompte-consulta.js` crida l'API autenticada i dibuixa només text, sense alterar la consulta/modificació original ni assumir que `Intranet.php` estigui operatiu. Si el modal original està disponible, hi injecta igualment el resum per `#id-insc`. Aquesta via directa no és un cercador per DNI ni dona permisos sobre la fitxa personal.

La pantalla canònica `alumnes-validar-descomptes.php` deixa visible el llistat read-only històric amb el rol específic de consulta **encara que la gestió de decisions UC019/USOC estigui desactivada**; els controls USOC només es renderitzen quan la seva pròpia autenticació/flag ho permet. Una validació antiga no es transforma en decisió nova. L'últim `main` ha avançat per altres fronts; aquesta peça continua **EN BRANCA**, sense cutover ni proves executades.

## Addenda · Semàntica històrica contrastada amb el codi original

S'ha inspeccionat la còpia completa `codi-drive/intranet-actual/Intranet.php` (blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`, pàgina de validació i càlcul del preu després de la resolució). La tipologia comercial històrica queda determinada sense preguntar de nou a la responsable:

| TIPUS_DESC | Tipus acreditat al codi original | Condició documental |
|---|---|---|
| 5 | Discapacitat superior al 33% | El llegat mostrava carnet/justificant; accés actual als bytes només pel circuit privat |
| 6 | Família nombrosa | El llegat mostrava carnet de família nombrosa |
| 7 | Família monoparental | El llegat mostrava carnet de família monoparental |
| 8 | Víctima de violència de gènere | El llegat seleccionava aquesta categoria al productor comercial; la validació antiga reutilitzava incorrectament la icona del tipus 7 |

La UI de consulta mostra el **nom real de la categoria** únicament als rols administratius autoritzats per `rols.ID/ROL`. Aquesta informació pot revelar dades personals especialment sensibles (en particular tipus 5 i 8), per tant **no s'ofereix cap endpoint públic, fitxer, nom/DNI ni enllaç al justificant**. Les regles de prova exacta per tipus, vigència documental i retenció segueixen el seu procediment de dades i no s'infereixen d'un icona del llegat.

La pantalla `alumnes-validar-descomptes.php` té ara **dos permisos independents**: el llistat històric de lectura i els controls de decisió USOC. Cap dels dos queda bloquejat perquè l'altre no estigui autoritzat. A `alumnes-mostrar-alumne.php`, el formulari de consulta i el seu client JS només es renderitzen amb permís de metadades; això no invalida l'accés general a la pàgina per altres funcions d'Intranet.

**Totes les proves i verificacions queden PENDENTS de la validació conjunta**, per instrucció expressa. Codi en branca, sense merge/BD/deploy.

## Compleció documental de la prova d'origen (WEB)

A `codi-drive/web-actual/InscripcioCurs.php` (blob `3dcdbc1e2ea6b00dd36d82d3134b350e6237a56d`), el formulari original declara el carnet vigent de discapacitat, família nombrosa i família monoparental i l'opció de víctima de violència de gènere, amb camp de càrrega `carnet`. A `original/web/PaginaDescomptes.php` (blob `3379eedc93851186d0bfb767f64eb682473fb95c`), el text de negoci indica que s'adjunta un document justificatiu, per exemple carnet o resolució, i es **requereix validació posterior** abans de pagar; l'import és el de la tarifa aplicable, no una quantitat universal.

Per tant el circuit UC-116 ja tracta els tipus 5–8 com a prova documental **aportada per l'alumne i revisada manualment per Secretaria**, sense exigir ni deduir un document nominal únic addicional que el mateix original no identifica. La classificació de documents admissibles, vigència i excepcions legals/privades queda per al procediment de verificació corresponent, no per a una nova decisió sobre si la càrrega i validació són necessàries. **El tipus 8 és una categoria especialment sensible i no pot derivar-se de la icona històrica (incorrecta).** Aquesta addenda no canvia la política de permisos dels bytes ni obre nous accessos.

En el nou lector, els noms es mostren només a personal autenticat amb `rols.ROL` exacte Secretaria/Gestió/Facturació, sense dades identificatives de la persona ni URL de fitxer. Gestió/Facturació no poden validar un dret per aquesta pantalla: només veure'n el valor enregistrat al WEB.

Proves, concurrència, permisos reals d'host i navegació final: **PENDENTS** de la campanya de validació global, sense execució en aquesta tasca.
