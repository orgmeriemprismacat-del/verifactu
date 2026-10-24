# DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01 — matrícula sense revisió manual de l'autenticitat documental

**ACORDADA EXPRESSAMENT** per la responsable el 24/10/2026: «a nosaltres no ens pertoca confirmar que sigui autèntic no? i deixa'm sense revisar el document». **Abast:** UC-087, captura acadèmica WEB i confirmació fiscal PAY/SIF, amb UC-014/015/016 i inscripcions vinculades.

## Regla vigent

1. PrisMa **no verificarà manualment l'autenticitat física del DNI, NIE, passaport o altre document** de cada alumne com a requisit ordinari d'inscripció. **No** crear estat `PENDENT_VERIFICACIO`, tasques de Secretaria, aprovacions d'identitat, càrrega de còpies del document ni bloqueig per una revisió manual.
2. L'alumne **podrà completar la inscripció amb «Altre document acreditatiu»**. Validar automàticament tipus declarat, presència, longitud i sintaxi coherent; comprovar la lletra de control per a DNI/NIE i país emissor quan correspongui. Un format vàlid **no acredita** autenticitat; no prometre detecció de documents falsificats.
3. **Es proposa persistir** tipus i país emissor a `inscripcions`, conservant el número `DNI` i la compatibilitat històrica. No migrar dades ni inferir documentalment l'històric sense evidència. La proposta concreta d'esquema, opcions i compatibilitat requereix una implementació separada.
4. Abans del pagament, la pantalla PAY **continua confirmant i revalidant servidor-side les dades del receptor fiscal**, que pot ser diferent de l'alumne. No implica comprovació física del document ni aprovació de Secretaria. Si canvien les dades fiscals, cal nova confirmació/nonce i preservar els snapshots fiscals emesos.
5. **El bloqueig fiscal és diferent d'una revisió documental**: `IDOtro` roman OFF fins a autorització específica, amb fallada tancada abans del pagament quan les dades del receptor no siguin emetibles legalment. Cap cobrament automàtic alternatiu, cap escriptura fiscal antiga.
6. Obligacions documentals **específiques** d'ajuts, subvencions, descomptes o titulacions es regeixen per les seves UC i no justifiquen crear una verificació general d'autenticitat a UC-087.

## Justificació, alternativa descartada i límits

**SUPERADA PER** aquesta decisió: la proposta anterior no aprovada de deixar el document en «pendent de verificació de Secretaria» i condicionar el procés a aquesta revisió. No era una regla integrada ni un estat de BD aprovat.

La normativa general de facturació exigeix consignar les dades correctes del destinatari quan correspongui, però no estableix com a regla universal inspeccionar o autenticar físicament tots els DNI/passaports dels alumnes. Una normativa sectorial específica, si n'hi ha, preval. Fonts: [RD 1619/2012, art. 6](https://www.boe.es/buscar/act.php?id=BOE-A-2012-14696); [AEAT, registre Veri*Factu](https://www3.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/contenido-registro-facturacion-alta_.html); [AEPD, còpia de DNI en contractació](https://www.aepd.es/preguntas-frecuentes/1-tus-derechos/3-identificacion-con-dni/FAQ-0115-es-necesario-proporcionar-una-copia-del-dni-para-realizar-una-contratacion).

## Impactes i estat

**Codi actual contrastat:** `web/InscripcioCurs.php` té «NIF/NIE»/«Altres»; `web/ajax/enviarInscripcio.php` i `enviarInscripcioPack.php` només insereixen `DNI`; `web/Uc108Validation.php` valida NIF/NIE i tracta «Altres» de manera bàsica. El circuit fiscal existent ja disposa de `web/inc/FiscalRecipientIdentification.php`, `CourseBillingConfirmation.php` i `sif/src/Service/FiscalRecipientIdentificationBoundary.php`.

**DOCUMENTAT/ACORDAT:** en aquesta candidata. **IMPLEMENTAT:** no s'ha desenvolupat la nova persistència del tipus ni el país emissor. **PROVAT/VERIFICAT/DESPLEGAT:** no per al nou contracte d'inscripció. Es manté l'ajornament de proves d'entorn UC-087 #1150. Sense merge, DDL, FTP, canvi de flags o desplegament.

[Registre canònic](registre-decisions.md) · [UC-087](../../documentacio/04-casos-us/UC-087/README.md).
