# UC071 — Revalidació DEV de despeses de gestió restablertes · 29/12/2026

**Abast:** AL-010/AL-011, [DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md). Complement de l'[evidència de tarifa buida](2026-12-29-uc071-tarifa-buida-reconsulta.md) i el [smoke anterior](2026-12-29-uc071-dev-baixa-canvi-superior.md).

Meriem comunica que ja ha omplert les despeses de gestió. S'ha comprovat DEV autenticat amb recàrrega i nova consulta, sense escriptura ni enviament. L'asset que serveix continua essent `9.25-uc071`, no la 9.26 de main.

## Resultats reals

| Hores origen | Original a pagar | Pagat | Preu destí ALBUM abril 2027 | Noves despeses (tipus 4) | Total i pendent de destí |
|---:|---:|---:|---:|---:|---:|
| 40 | 80,00 € | 0,00 € | 80,00 € | 20,00 € | 100,00 € |
| 30 | 60,00 € | 0,00 € | 80,00 € | 15,00 € | 95,00 € |

Tarifa ordinària destí 90,00 €, tarifa d'alumne 80,00 €. El càlcul separa el pendent del curs i de les despeses, i en els dos casos habilita Continuar per previsualitzar. La revisió server conserva el desglossament (20,00/15,00 de despeses) i el pendent PAY corresponent (100,00/95,00). Iframe de correu generat. Desapareix l'anterior bloqueig INVALID per a aquestes dues durades. No s'ha verificat una matrícula elegible de 15, 60 o 100 h; no s'infereix el seu import. No hi ha canvis de criteri: l'import es llegeix de la tarifa de l'origen, sense cap valor codificat nou.

## Estat operatiu

En les dues revisions «Falta configurar el perfil d’escriptura de Canvi de curs a WEB» i confirmació desactivada. No s'ha executat el canvi, mogut diners, creat factura o enviat correu. Moodle pendent de comprovar; acreditació FAC044 real continua obligatòria segons [DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01](../../../00-control/01-governanca/DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01.md).

Main `5c50f69c0f0467bde10cf01238eb8e99001d4707` manté l'asset V9.26 i els blobs de lector i JS de la PR #2737. Aquesta actualització és només documental; no es desplega, no s'activa cap flag i no es modifica cap import, permís o credencial. No es declara el backend complet a partir de l'asset ni la validació E2E. Proves de codi de la PR anterior PASS Node; PHP/servidor executiu pendents.

**NO GO per execució completa**, tot i que la incidència de tarifa queda resolta per als casos reals de 30 i 40 h. Següent pas: verificar 15/60/100 h (si corresponen a matrícules elegibles), qualificar el perfil WEB i propietaris en DEV, validar la V9.26 i els efectes amb un cas autoritzat.
