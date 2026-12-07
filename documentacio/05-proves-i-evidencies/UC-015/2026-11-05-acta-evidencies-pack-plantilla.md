# UC-015 · Acta d'evidències de compra PACK (plantilla; NO és una execució)
**Guia associada:** [protocol oficial guiats 05/11](../../04-casos-us/UC-015/2026-11-05-guia-operativa-i-acceptacio-pack-dev.md)
**Estat inicial:** NO EXECUTAT. Una acta en blanc no acredita cap compra.

## A. Identificació de prova
| Camp | Valor que s'ha d'emplenar |
|---|---|
| Codi únic | PACK-AAAAMMDD-NN |
| Data, hora i zona horària | |
| Persona que fa la prova | |
| Persona que fa la revisió tècnica | |
| Entorn autoritzat | WEB-DEV / PAY-DEV / SIF-DEV / Redsys TEST |
| URL de la fitxa del PACK, sense tokens | |
| Nom i identificador intern del PACK | |
| Versió/commit **desplegat** WEB | PENDENT |
| Versió/commit **desplegat** PAY | PENDENT |
| Versió/commit **desplegat** SIF | PENDENT |
| Versió main de comparació | 90f8f4ecb5b61dd425a83ca3ec3144ca64864fb1 (05/11/2026) |
| Navegador / dispositiu | |
| Identificació no sensible de dades de prova | |
| Nombre de cursos/inscripcions previstes | |
| Import previst (€) | |
| Variant: receptor únic, no fraccionat, sense factura prèvia | SÍ / NO — si NO, crear altra acta |

## B. Captures de secretaria (emplenar, no marcar per anticipat)
| Evidència | Captura PNG | Hora | PASS/KO/BLOQUEJAT | Observació |
|---|---|---|---|---|
| E01 PACK i URL | | | NO EXECUTAT | |
| E02 Composició i edicions | | | NO EXECUTAT | |
| E03 Formulari d'un alumne | | | NO EXECUTAT | |
| E04 Import i Enviar dades | | | NO EXECUTAT | |
| E05 Confirmació d'alta | | | NO EXECUTAT | |
| E06 Resum de pagament | | | NO EXECUTAT | |
| E07 Formulari fiscal i pagador declarat | | | NO EXECUTAT | |
| E08 Dades fiscals confirmades | | | NO EXECUTAT | |
| E09 Import i Confirmo el pagament | | | NO EXECUTAT | |
| E10 Redsys TEST | | | NO EXECUTAT | |
| E11 Consulta del cobrament PACK | | | NO EXECUTAT | |
| E12 Correus de prova | | | NO EXECUTAT | |
| E13 Inscripcions, PDF i QR | | | NO EXECUTAT | |
| E14 Acta i fitxers | | | NO EXECUTAT | |

## C. Verificacions tècniques
| Control | Prova / registre sanejat | Resultat | Responsable |
|---|---|---|---|
| T01 Desplegament/flags efectius | | NO EXECUTAT | |
| T02 Esquema WEB/SIF, SQL només lectura | | NO EXECUTAT | |
| T03 N inscripcions, únic IDPAG, imports exactes | | NO EXECUTAT | |
| T04 RID/RH1 coherents | | NO EXECUTAT | |
| T05 Destinatari fiscal, intenció i DS_ORDER únics | | NO EXECUTAT | |
| T06 Callback Redsys signat i worker | | NO EXECUTAT | |
| T07 Un CHARGE, assignacions, factura si escau | | NO EXECUTAT | |
| T08 Projecció econòmica WEB UC-047 | | NO EXECUTAT | |
| T09 Avisos d'alta/cobrament, PDF i QR | | NO EXECUTAT | |
| T10 Regresió idempotència controlada | | NO EXECUTAT | |
| T11 Concurrència, ACK/COMMIT, recuperació en fixture aïllada | | NO EXECUTAT | |

## D. Correlació, imports i resultat
**No adjuntar credencials, cap targeta, URL amb view/token ni dades personals completes.** Referències internes dins el repositori d'evidències d'accés restringit, o hash parcial si el sistema ho admet:

| Concepte | Valor |
|---|---|
| IDPAG intern | |
| RID / RH1 (només presència i consistència, sense publicar valors) | |
| DS_ORDER (emmagatzemat en custòdia privada; referència sanejada) | |
| UUID_PAYMENT (referència controlada) | |
| UUID_FACTURA / número fiscal (si correspon) | |
| Nombre d'inscripcions esperat / real | |
| Total previst / total registrat / total assignat | |
| Estat SIF terminal | |
| Estat de projecció WEB | |
| PDF disponible i QR llegible? (no equival a acceptació AEAT) | |
| Avisos d'alta i pagament separats? | |
| Duplicats detectats? | |

## E. Incidències
| ID incidència | Pas | Hora | Text literal visible, sense dades personals | Impacte | Issue/PR |
|---|---|---|---|---|---|
| | | | | | |

## F. Veredicte de la variant BC-01
Marcar exactament un: **[ ] ACCEPTAT**  **[ ] REBUTJAT**  **[ ] BLOQUEJAT / PENDENT**.
Motiu i controls pendents:

Signatura secretaria: ___________________ · Data: __________
Signatura revisió tècnica: _______________ · Data: __________

**Regles de tancament:** no signar acceptació amb només el navegador o Redsys URLOK. Cal traça de callback/worker, estat SIF, import, inscripcions, CHARGE i factura quan correspongui. No extrapolar BC-01 a PRODUCCIÓ, AEAT, receptors múltiples ni fraccions.

## G. Arxiu i custòdia
Carpeta d'evidències suggerida **PACK-AAAAMMDD-NN**. Guardar les captures com CODI_E01_...png, l'acta com 00_acta i un inventari amb hash SHA-256 dels originals, si és possible. Dades personals i evidències bancàries, només en una ubicació amb accés limitat; les versions destinades a GitHub/Trello han d'estar sanejades. No versionar tokens/URL confidencials/credencials dins el repositori.

## Annex fiscal SIF
El veredicte d'aquesta acta és **funcional** i no equival a acreditació del SIF. Cal adjuntar una acta complementària F01–F14: [matriu d'evidències fiscals del SIF](2026-11-05-matriu-evidencies-fiscals-sif-pack.md). Registrar per separat hash/encadenament del registre fiscal, remissió/resposta AEAT quan pertoqui, PDF/QR i declaració responsable per versió. Sense proves reals, mantenir **NO EXECUTAT**.
