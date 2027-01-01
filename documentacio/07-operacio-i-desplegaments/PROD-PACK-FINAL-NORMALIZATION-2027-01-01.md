# PROD · Pas final PACK · previsualització comercial independent

[Decisió aprovada](../../00-control/01-governanca/DEC-MIG-PACK-FINAL-2027-01-01-01.md). **No iniciar aquest cron fins que la migració actual i la conciliació final fiscal hagin acabat.** Es prepara ara, sense aplicar res.

## Ordre

1. Acabar i aturar tots els crons de migració. Fer l'auditoria [final SIF PROD](../../sif/private/migration/lots/PROD-FINAL-SIF-AUDIT.md). Aturar el cron d'auditoria quan sigui FINISHED; conservar exactament el report i el SHA-256 dels bytes. El lector exigeix sis plans, cadena completa i dues passades estables (pot mostrar REVIEW_REQUIRED: no autoritza una correcció).
2. Assegurar una finestra de fonts i destinacions estables, sense escriptors comercials concurrents. El lector no certifica el tall: GESTIO pot ser MyISAM i els snapshots de servidors/ticks no són una transacció global.
3. PENJAR només els quatre PHP nous de `sif/private/pack-final-normalization/` a `htdocs/private/pack-final-normalization/` de PAY PROD: `plan.php`, `reader.php`, `preview-cron.php`, `preview.local.example.php`. No substituir cap fitxer de `private/migration/`. Reutilitza els helpers privats ja desplegats per l'auditoria final.
4. Copiar la plantilla com a `preview.local.php` amb permisos 0600. Valors de configuració (emplenar els dos buits amb el run real i el hash de report.json, no el hash del pla):

```php
return [
    'run'=>'prod-pack-final-20270101-01',
    'audit_run'=>'',
    'audit_report_sha256'=>'',
    'budget_seconds'=>12,
    'ca'=>[],
    'fees'=>[],
];
```

Per despeses de gestió només amb evidencia: afegir al mapa privat `fees` l'ID de matrícula, `idpag` real, `before_a_pagar` decimal exacte i `fee` decimal acreditat. El previsualitzador verifica el marcador original, IDPAG, import anterior i coincidència del total amb la tarifa històrica. Sense prova, revisió. No copiar IDs o dades reals a GitHub.
5. Via panell Comvive, PHP CLI, **sense arguments**: `htdocs/private/pack-final-normalization/preview-cron.php`. Cada invocació avança fins a 12 rebuts (pressupost entre rebuts; cada consulta té timeout del lector original). Es pot repetir cada minut. Aturar quan FINISHED o ERROR.
6. Recuperar `htdocs/private/migration-data/pack-final-normalization/<run>/report.json`. Els detalls privats són `pass-1/page-000001.json`, `pass-2/page-000001.json`, etc.; estat i pàgines segellades per run. Si canvien el codi, fees, report d'auditoria o pins, cal run nou; mai editar estat. El hash acumulatiu permet comprovar dues passades idèntiques; DRIFT_REVIEW no és un resultat final utilitzable.

## Classificació i resultat

- `CANDIDATE_COMMERCIAL_ONLY`: nou repartiment calculable, sense evidència observada de pagament/factura/fons/intent. **No** autorització automàtica ni demostració completa d'absència de cobrament.
- `REVIEW_FISCAL_OR_PAYMENT`: proposta aritmètica, cal conciliació individual amb dades econòmiques i propietaris SIF/WEB; no modificar originals.
- `REVIEW_CHECKOUT_SNAPSHOT`: l'alta ja inclou snapshot de preu; no reescriure'l retroactivament.
- `ALREADY_NORMALIZED`: no cal canvi; `PRESERVE_HISTORY`, `EXCLUDED_DUPLICATES`: intactes. `REVIEW_HISTORICAL_MEMBERS`, `REVIEW`: motiu concret, no inferir import; absències d'IDPAG comptades separadament.
- Els totals només sumen famílies amb proposta aritmètica acreditable. Les línies indiquen A_PAGAR abans/després, PAGAMENT abans/proposat, tarifa individual, despesa i excés preservat, tots en cèntims; no contenen PII ni contingut lliure. La tarifa s'observa a la data de matrícula, amb composició exacta i coincidència dels dos catàlegs, mai utilitzant la tarifa comercial actual.
- L'observació SIF és acotada a relacions INSCRIPCIO, moviments de fons i intents Redsys per IDPAG (no és una auditoria fiscal completa ni un lector de tots els pagaments). Es vincula a la conciliació fiscal final prèvia. Cap emissió, reassignació, devolució ni cobrament.

## Escriptura posterior (pendent, NO GO)

El pla és una previsualització i porta sempre `apply_authorized=false`. L'aplicació no està habilitada en aquest cron. Abans del següent pas, enviar report i, si escau, pàgines de revisió per canal privat. Cal corregir la divergència de l'allocator de WEB actual (repartiment greedy del **preu**, no pas del **cobrament**), incorporar el delta comercial a un executor separat que preservi el journal original i les factures/cobraments, i validar el manifest de dades real. Efectuar el canvi únicament sobre WEB, dins una finestra amb escriptors aturats, davant la precondició exacta i amb before/after, journal idempotent i conciliació posterior explícita (no "arreglar" GESTIO per fer coincidir la comparació). Els casos vinculats a dades fiscals requereixen reconciliació de les projeccions, mai reescriure assignacions originals per quadrar una suma.

No es publica cap dada personal ni s'afegeix cap flag. No s'ha executat MySQL ni el hosting. Validació aritmètica local PHP 8.3 WASM; no confondre amb resultat de producció.
