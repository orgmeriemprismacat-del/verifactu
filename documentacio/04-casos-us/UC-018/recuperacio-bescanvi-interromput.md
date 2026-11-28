# UC-018 — alta provisional i recuperació

Seguiment #722 / #1916. Tall de codi: recuperació del POST exacte en la mateixa pàgina i guard SIF de candidats ambigus. No és autorització de desplegament.

## Estat persistent i frontera de confirmació

L'INSERT WEB és necessari perquè el SIF resolgui el titular i l'edició a partir d'una ID_INSC compromesa. No implica consum. No s'ha de canviar el significat de `regal.USAT` ni afegir un segon marcador lliure a OBSERVACIONS.

- PROVISIONAL: fila CURS REGAL amb codi coincident i USAT nul/zero; pot correspondre a SIF sense operació, RESERVED o CONSUMED amb reconciliació pendent. No inferir el resultat econòmic a partir del WEB.
- RECONCILED: USAT coincideix amb ID_INSC; en el flux SIF cal contrastar també el dret CONSUMED, la destinació i els moviments autoritatius. Els registres històrics no acreditats no es transformen automàticament.
- REVIEW: múltiples candidats, referència contradictòria, manca de proves, estat remot incert o edició no elegible. No esborrem matrícula, no alliberem regal ni inventem un pagament.
- L'outbox SMTP és un efecte separat. No enviar manualment a partir d'un error ambigu.

## Inventari WEB de candidats (només lectura, ús privat)

```sql
SELECT r.ID AS gift_id, COUNT(i.ID) AS candidates,
       CASE WHEN COUNT(i.ID) = 1 THEN MIN(i.ID) ELSE NULL END AS enrollment_id,
       CASE
         WHEN COUNT(i.ID) <> 1 THEN 'REVIEW'
         WHEN SUM(CASE WHEN i.A_PAGAR = 0
                      AND i.FACTURA_RELACIONADA <=> r.FACT_REL
                      AND i.OBSERVACIONS LIKE '%CURS REGAL%'
                      THEN 1 ELSE 0 END) <> 1 THEN 'REVIEW'
         ELSE 'PROVISIONAL_REQUIRES_SIF_CHECK'
       END AS status
FROM regal r
JOIN inscripcions i ON i.pag_observacions = r.CODI
WHERE (r.USAT IS NULL OR r.USAT = 0)
GROUP BY r.ID
ORDER BY r.ID;
```

La consulta no mostra codis, DNI, correus ni noms. No prova titularitat, vigència o consum. Contrastar cadascun dels candidats amb el SIF abans de qualsevol actuació. No executar updates ni backfill massiu.

## Recuperació

1. Amb la pàgina encara oberta, un resultat ambigu conserva el POST exacte en memòria. El botó original demana confirmació per recuperar la mateixa sol·licitud; no refà comprovacions acadèmiques prèvies, no usa camps editats i no crea una altra via d'escriptura. El servidor torna a validar el contracte.
2. En tancar/recarregar la pàgina no es conserva PII en localStorage, sessionStorage o URL. La recuperació operativa exigeix verificar titularitat i identificar la mateixa matrícula; no reobrir un regal usat a partir del codi sol. El servei HMAC existent `/api/gifts/redemption/redeem.php` permet repetir ID_INSC i codi ja acreditats des d'un client de confiança. Reutilitza stager, consum, reconciliació i outbox. No és un endpoint públic d'autoservei.
3. Per a una matrícula sense operació SIF, verificar elegibilitat i vigència abans d'autoritzar reexecució; per a un dret ja consumit, comprovar exactament la destinació original. Si l'estat no es pot acreditar, REVIEW i Secretaria.

## Pendents de tancament

- Inventariar i adaptar consumidors acadèmics WEB/INTRA/Moodle (llistats, exportacions, alta a Moodle, certificació i correus) perquè no tractin una alta provisional com una matrícula definitiva. No es pot declarar aquesta barrera completada només per distingir USAT.
- Recuperació privada des d'Intranet amb permís, titularitat i auditoria; no obrir accés per ID o codi sol. Coordinar #2042 per resguard amb token caducat.
- QA aparcat: error abans del commit, després del commit, després de RESERVE, després de CONSUME, després de CAS USAT, pèrdua del cos de resposta, doble pestanya, canvi de dades, candidats múltiples, regal caducat, SMTP ambigu, recàrrega i caducitat de token. Verificar WEB/PAY i MySQL8 en DEV/PRE. No modificar flags, DDL, producció ni GitHub Actions en aquest tall.
