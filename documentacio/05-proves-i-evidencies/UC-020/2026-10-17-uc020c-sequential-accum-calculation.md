# UC-020c · Càlcul seqüencial aprovat segons promocions.ACUM

**Decisió nova:** [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md), confirmada expressament per la responsable. **Branca:** [PR #978](https://github.com/orgmeriemprismacat-del/verifactu/pull/978). **DATA:** 17/10/2026.

## Implementat — codi real i règim de càlcul

`web/inc/CoursePromotionSequentialQuote.php` és una funció de negoci **pura, sense MySQL ni efectes secundaris**, sobre una fila `promocions` prèviament verificada per un servei autoritzat:

- `ACUM=1`: la base del codi és el **net** resultant dels descomptes anteriors. Base 100 €, descompte previ 20 % (net 80 €), codi 10 % → **72 €**. Les dues reduccions són 20 € i 8 €; total 28 €.
- `ACUM=0`: la base del codi és el **preu original** i reemplaça el descompte previ. Base 100 €, descompte previ 20 % (net 80 €), codi 10 % → **90 €**. Només la reducció del codi, 10 €, és aplicable. **No s'ha d'elevar silenciosament un preu ja mostrat de 80 a 90 €**: el resultat porta `raises_price_against_current=true` i necessita reconfirmació explícita al checkout.
- `TIPUS_CALC=0`: percentatge sobre la base triada, reducció arrodonida a cèntims una única vegada.
- `TIPUS_CALC=1`: resta import fix `promocions.PREU` sobre la base triada.
- `TIPUS_CALC=2`: `promocions.PREU_FIX` és preu final absolut; si `ACUM=1` no es permet que augmenti el net que ja tenia l'alumne. Aquesta protecció deriva del mode fix històric i necessita contrast amb el checkout antic abans de GO.
- Valida `ID`, codi canònic, `ACUM` exacte 0/1, `TIPUS_CALC` 0/1/2, `USED=0`, `VALID_NOW=1` retornat per MySQL, imports decimals exactes i net positiu. **Cap valor de l'usuari/navegador no s'hauria de passar com a fila validada**.
- Exposa separadament `existing_reduction_cents`, `promotion_reduction_cents`, `total_reduction_cents`, `final_net_cents`, fingerprint comparatiu (no és una firma) i indicadors de reconfirmació.

## Evidència PHP executada

Entorn local: **PHP 8.4.24**, sense base de dades ni pagaments. El codi executat coincideix **byte a byte** amb el blob Git de #978:

| Fitxer | SHA GitHub = `git hash-object` local | Resultat |
| --- | --- | --- |
| `web/inc/CoursePromotionSequentialQuote.php` | `f6741feec6675bfd846b310fa14b742205ae68d6` | `php -l` PASS |
| `web/tests/uc020c_sequential_quote_offline_test.php` | `030a10e1f75d6be1e3bb9bcb72f79c6c14768f00` | `php -l` PASS; **4.255/4.255 PASS** |

La prova inclou: càlcul 72 €/90 €, acumulacions de reducció fixa, modes de preu final, condicions d'increment, cèntims exactes, codis/identitats, validesa i estat `USED`, propietats de conservació del total `base = net + reduccions`, codis invalidats i rebuig de floats.

Comanda realment executada:

```bash
php web/tests/uc020c_sequential_quote_offline_test.php
```

A més, s'han reexecutat en el mateix entorn i sense modificacions els tests anteriors **53/53** motor WEB temporal, **26/26** gate de procedència ACUM, **12/12** coherència WEB/SIF, **14.343/14.343** paritat aritmètica WEB/SIF i **40/40** guard fiscal final. **Total natiu executat en aquesta continuació: 18.729 PASS** (4.255+53+26+12+14.343+40), sobre els fitxers declarats i els SHA propis de cada prova. Aquest total no és E2E ni SQL.

## Projecció de línies fiscals preparada, no executable en producció

`sif/tests/Offline/Uc020cSequentialFiscalProjectionOfflineTest.php` és una prova de la infraestructura fiscal pura ja existent `InvoiceDiscountLineSplitter`, `CourseInstallmentDiscountAllocator` i `CourseInstallmentDiscountComponentsAllocator`:

- En l'escenari `ACUM=1` projecta línia de curs 100 €, descompte temporal −20 € i codi −8 €, amb capçalera de 72 €, sense generar dues inscripcions.
- En l'escenari `ACUM=0` projecta curs 100 € i **una sola** línia de codi −10 €, capçalera 90 €.
- Verifica que dues fraccions de 36 € no tornin a aplicar el descompte complet i sumen les reduccions exactes 20 + 8 €.
- **La prova està versionada i configurada al preflight/CI, però no consta encara una execució PHP nativa acreditada d'aquesta prova concreta.** No és una factura i no s'ha creat cap dada fiscal.

La classe `TemporalCourseInvoiceSnapshotGuard` actual encara rebutja expressament un snapshot comercial amb `discount.components` per a UC-020c, perquè el codi acumulat encara no té una prova immutable WEB/claim signada i llegida per PAY/SIF. No relaxar aquest guard fins que la cadena de prova dual funcioni.

## Propietat i bloquejos d'integració

- **#967:** prop. de `CourseRegistrationPromotionGuard` i `CourseRegistrationPriceGuard` per al code claim i la validació/lock de fila `promocions`. Se li ha traslladat l'API de quotes seqüencials i la necessitat de reconfirmar `ACUM=0` quan és pitjor que el descompte anterior.
- **#963:** propietari del preview, de la tarifa mostrada i la discrepància de selecció especial `TIPUS=15`, separada de l'ACUM.
- **#978:** motor pur, regressions, manifest WEB/PAY i decisions. El preflight temporal actual continua rebutjant el checkout combinat amb `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY`, per no cobrar sense línies fiscals immutables.
- **NO-GO:** falta CAS del codi, snapshot immutable de les dues components, reconfirmació WEB, lectura/validació PAY/SIF, fraccions reals, prova MySQL de dues sessions i Redsys sandbox / factura/PDF/AEAT. Migracions, secrets, flags, FTP, merge i desplegament **NO EXECUTATS**.

**No confondre `promocions.ACUM` amb `descomptes.TIPUS=15`: el primer defineix la base del codi, el segon és una categoria d'oferta del catàleg.**
