# DEC-UC058-PACK-CORREU-PARITAT-2026-11-17-01 — Recuperació de la confirmació del pagament PACK

**Data d'aprovació:** 17/11/2026  
**Estat de decisió:** ACORDADA expressament per la responsable (contrast de la primera captura històrica amb el correu DEV de 17/11/2026).  
**Estat tècnic:** IMPLEMENTAT A `main` via PR #1910 (squash `03aa0fe7a6938c6a18099be7d9aa4fc5ebb7afb3`). Revisió estàtica de sintaxi superficial i contractes PASS; tests PHP executables no realitzats per indisponibilitat dels runners GitHub Actions. Sense validació MySQL8, HTTP/SMTP DEV/PRE ni desplegament.  
**Abast:** UC-058 i UC-015; presentació del correu de pagament confirmat de PACK, consumidors tradicionals i receptor fiscal segregat UC-088.

## Regles acordades

1. **Salutació nominal.** Usar el nom identificat del destinatari; donar prioritat al nom del circuit corresponent i, quan falti, al contacte verificat del snapshot congelat amb el mateix correu de destinació. No derivar el nom d'un DNI, d'un altre participant ni d'una factura aliena.
2. **Cursos vinculats.** Cada curs mostra nom en blau PrisMa `#496baa`, amb enllaç a la fitxa real només si el camí amigable s'ha obtingut del catàleg WEB en l'intent congelat i supera validació d'URL local. Respectar l'entorn WEB DEV/PRE/PROD. Si falta el camí o és insegur, conservar el nom en blau però no inventar un enllaç.
3. **Durada i calendari.** Cada línia inclou les hores fiables i les dates de l'edició amb negreta, seguint `EdicioPack::mostrarEdicioInscripcioPack` històric. No suplir dates, hores o URL amb dades fictícies.
4. **Requadre i moment del cobrament.** Conservar el requadre blau original, número de comanda, concepte, correu, import, resultat i data i hora signades de Redsys (Europa/Madrid); situar «Data i hora» després de «Resultat». No utilitzar l'hora d'execució del worker.
5. **Campus.** Per al primer curs cronològic futur: «rebreu» i l'avís dels dos dies laborables previs. Si ja ha començat: «heu rebut» i sense avís temporal passat; si l'estat congelat d'inscripció és `0`, també «En menys de 24 hores laborables podeu accedir al primer curs». Per dates absents o curs acabat, no formular promeses d'accés no demostrades. La finestra efectiva de matrícula oberta no es reconstrueix des de paràmetres WEB mutables.
6. **Factures reals.** Si hi ha exactament una factura i el seu PDF ha estat verificat com a adjunt: «T’adjuntem la factura corresponent a aquest cobrament». Si n'hi ha diverses realment adjuntes: plural. Sense adjunt comprovat, no afirmar que l'hem adjuntat. Una factura prèvia pot rebre més d'un cobrament; cap regla sobre nombre de factures s'infereix del nombre de cursos o de fraccions.
7. **Pagament fraccionat.** Preservar import actual, import acumulat i deute pendent, només a partir de la cobertura confirmada; cap canvi en numeració de factures, destinataris fiscals ni assignacions.

## Garanties tècniques

- `OriginalPaymentMailSnapshot::pack()` continua produint exactament els camps acadèmics v1 immutables de l'outbox. Els atributs extra només s'afegeixen en un `packPresentation()` transitori des de l'intent signat i sense escriptura.
- Abans de substituir la llista acadèmica en memòria, es comprova que títols i dates coincideixen amb la llista que ja consta a l'outbox; davant diferències no s'envia un correu contradictori.
- No canviar `DS_ORDER`, claus idempotents, pagaments, documents privats, factures o registes AEAT. No reenviar notificacions `SENT`.
- La URL del catàleg és un camí local autoritzat (no URL externa ni `javascript:`) i el domini WEB es resol segons `SIF_ENV`.
- Mateixos sistemes de custòdia PDF, comprovació del destinatari fiscal, redirecció QA DEV i un sol worker amb còpia interna, sense nous correus duplicats.

## Traçabilitat i verificació

Fonts de contrast: `original/web/EdicioPack.php`, `original/web/realitzaPagamentPackAutomatic.php`, `sif/src/Service/OriginalPaymentMailTemplate.php`, `sif/src/Service/OriginalPaymentMailSnapshot.php` i `sif/src/Service/NotificationMailComposer.php`.

Proves afegides/actualitzades: `sif/tests/run-uc058-original-mail-details-no-db.php` i `sif/tests/run-uc058-positive-pack-group-original-mail-no-db.php`: nom, URL segura, 30 hores, dates, diferència de curs futur/començat, avís 24 hores, text singular/plural i confirmació que un PDF absent no figura com a adjunt.

**Pendent:** executar tests natius PHP i integració MySQL8, confirmar un intent nou DEV amb la URL real del curs, SMTP a QA, inspeccionar el HTML a Gmail/altres clients, validar el text a PRE i obtenir autorització separada per al desplegament. La fusió de codi a `main` no equival a aquestes validacions ni a desplegament.
