# UC-111 · Consulta de saldo JASOM de titular Moodle (#1061) — 18/10/2026

**Main revisat:** 69f3696fcd0de263e0c15e0880e0a80e51eb2ca5, arbre 6a345c22d9ba8ac7419bc8ad3e4d9618403afe35. **Branca d'origen preservada:** archive/uc111-pr1061-before-reconcile-81433c4-20261018, head antic 81433c4befe909d694805fc53096506c92220bc6. Els 13 paths font eren nous respecte a main; mantenir-ne els 9 fitxers no adaptats amb blob original, i corregir quatre fitxers de la mateixa PR propietària.

## Decisions vigents i traça

DEC-USOC-JASOM-SALDOS-2026-10-15-01: l'aprovació per Secretaria no crea saldo. Només la matrícula JASOM completament facturada, cobrada i conciliada pot concedir una única promoció nominativa i parcialment consumible, sense convertir-la en saldo bancari.

DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02: la correspondència Moodle↔WEB és automàtica a partir del username autenticat i inscripcions.USUARI. Ha SUPERAT la proposta de taula uc106_campus_enrollment_binding/VERIFIED. La classe de compatibilitat Uc106VerifiedCampusAccess al main vigent ja exigeix username decimal canònic i compara literalment USUARI sota SQL preparat; Moodle.user.id no substitueix USUARI. Cap vinculació manual de Secretaria.

El portal intranet-alumne/saldo-docent-novell.php amb AJAX GET/POST i sesskey de Moodle demana a WEB, mitjançant HMAC signat i l'ID original de matrícula, consultar el saldo. WEB revalida l'owner canònic sota transacció InnoDB i un curs JASOM; SifNoviceHolderBalanceClient fa consulta PAY signada al host correcte de l'entorn. PAY exigeix rol de lectura específic, rellegeix WEB/SIF participant i estats pendents/aprovats, i delega al lector canònic StudentBalanceSummaryService. El JSON retornat és minimitzat: saldo i usos, sense UUID, claus de correu ni documents privats. La lectura no emet grants, factures, pagaments o correus.

## Adaptacions de codi

1. web/ajax/uc111PortalBalanceInternal.php: eliminar el SELECT/requirement InnoDB de uc106_campus_enrollment_binding; preflight només de inscripcions, que és la taula real bloquejada FOR UPDATE. Preservar la verificació automàtica amb Uc106VerifiedCampusAccess i la consulta PAY.
2. web/inc/SifNoviceHolderBalanceClient.php: abans es menystenien fallades de curl_setopt_array() i CURLOPT_PROTOCOLS. Ara aquestes fallen tancades abans de curl_exec(), preservant CURLOPT_SSL_VERIFYPEER i la prohibició de redirect.
3. web/tests/uc111-holder-balance-boundary-contract.cjs: assert nou que no existeix dependència de taula antiga i que la fallada de les opcions TLS bloqueja el client; textos del guard de titular canònic.
4. intranet-alumne/saldo-docent-novell.php: corregir text d'alumne que demanava tramitar un vincle manual amb Secretaria, contrari a DEC-UC106.

Els altres components de la PR es mantenen sense reimplementar serveis de saldo ni escriptures fiscals. No editar original/codi-drive.

## Dependències i errors

Es requereix l'alta JASOM staged (#1109/#1018), decisió duradora de Secretaria (#915), dret real postpagament (#1046), projecció minimitzada SIF i lector de factura/saldo ja existents al main. La consulta de secretaria #970 i el JS compartit #1130 són fronts independents. Un owner o HMAC invàlid, saldo divergent, BD o configuració inexistent han de retornar error genèric; cap deducció de dret a partir de dades del navegador. Les flags UC111_PORTAL_BALANCE_ENABLED i SIF_NOVICE_HOLDER_BALANCE_ENABLED romanen OFF.

**Revisió estàtica:** contrast de 13 paths absents a main i transformacions d'ancoratges únics; decisió UC106 i classe automàtica llegides al main. **No executat en aquesta continuació:** lint PHP dels fitxers nous, Node/PHP runners sobre el HEAD final, MySQL, HTTP/HMAC, Moodle, navegador, SMTP, Redsys, AEAT, E2E i hosting. No atribuir PASS històrics al candidat.

**Estats separats:** DOCUMENTAT i IMPLEMENTAT en branca, PROVAT només estàtica, VERIFICAT E2E NO, DESPLEGAT NO. **UC-111 NO acabada; cap merge, FTP, DDL, migració o flag.**
