# DEC-MIG-DEV-FIRST-2027-01-01-01 · DEV primer i signe residual

- **Aprovació:** Meriem, 01/01/2027: traspassar la feina històrica existent
  de SIF DEV a PROD incrementalment, reconstruir la resta (factura positiva
  pagament, negativa retorn), prioritzar WEB/SIF, mateix panell, main, no
  repetir migracions, dades ni flags en aquesta intervenció.
- **SUPERADA PARCIALMENT PER aquesta decisió:** DEC-MIG-ECONOMIC-PREPARE-2027-01-01-01
  i DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01, només pel requisit de
  rebut extern per a aquest nou abast de reconstrucció comptable. Es mantenen
  intactes les rutes de rebut revisat, la protecció de factura prèvia, D17,
  exclusions, claims, idempotència, manifest, backup i permís.
- **Motiu:** proves bancàries històriques no disponibles; reutilitzar el
  treball ja fet a DEV i no interpretar els buits PROD com errors previs a
  la migració. No convertir la inferència en confirmació bancària.
- **Alternatives descartades:** copiar BD/UUID DEV, exportar QA, duplicar
  pagaments presents, fabricar DS_ORDER, canviar numeració o flags.
- **Abast i límits:** grafs directes historificats d'un original i retorns
  amb arrel inequívoca; abast residual disjunt. Shared/partial, crèdits,
  transferències, fonts natives o conflictes continuen retinguts a
  l'especialista. Les dades comercials WEB només contrastades pel propietari;
  cap UPDATE general dels imports, cap repartiment de packs antics.
  **PENDENT VALIDACIÓ FISCAL** de la reconstrucció no bancària.
- **Traçabilitat:** `sif/private/migration-economic-final/legacy-source.php`,
  `dev-export-cron.php`, `prepare-cron.php`, escriptors econòmics existents,
  catàleg mestre i README. Implementat; proves de contracte locals, no
  desplegat ni verificat amb BD real. Cap aplicació autoritzada aquí.
