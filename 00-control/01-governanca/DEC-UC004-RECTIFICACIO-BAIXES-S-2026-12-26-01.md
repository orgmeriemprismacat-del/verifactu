# DEC-UC004-RECTIFICACIO-BAIXES-S-2026-12-26-01

Estat: implementació transitòria; activació i acceptació fiscal pendents. Complementa DEC-UC004-RECTIFICACIO-MEMBRES i DEC-UC004-RECTIFICACIO-CONTINUITAT de 2026-12-25.

## Baixa individual (UC006 → UC074 → UC005 → FAC044)

- Només expedient de baixa en REVIEW, actor propietari, matrícula ordinària i identificada pel servidor, una única F1 UC004 agrupada anterior al cobrament amb saldo fiscal de membre positiu. El SIF revalida el snapshot contra l'expedient DECISION_REQUIRED i torna a comprovar-lo a l'aprovació.
- La proposta exigeix import fiscal final del membre, modalitat, tipus fiscal i justificació; no infereix l'import fiscal del retorn. No fa baixa acadèmica, moviment de fons, reserva, emissió ni aprovació. En mode transitori només previsualització si les portes d'escriptura existents no ho permeten.
- Si les portes ja estan habilitades en un entorn autoritzat, es desa la proposta UC074 amb l'expedient, matrícula, factura i hash del snapshot, amb caducitat habitual. Recuperació des de factura manual per la factura i mateix actor, aprovació explícita. Si l'evidència ha variat, nova revisió. No es canvien flags, rols o permisos.
- UC006/FAC044 manté validació independent de la rectificativa confirmada i de la devolució; no es crea una devolució només per una proposta.

## Substitució després de diferències

Només família UC004 E1 amb prova de correcció d'abast de membre, ALTA i confirmació verificables. Es congelen identitats F1 i de totes les I anteriors del mateix emissor i l'import signat acumulat. Exemple: F1 450, I -150, base substituïda 300, S 225, efecte -75. La línia fiscal resta única; la matrícula i l'ancoratge econòmic intern continuen a la F1. Els identificadors fiscals addicionals consten en el snapshot immutable/ALTA i en la prova de confirmació, sense duplicar els enllaços econòmics de factura_rectificacio. No es permet un segon S, un augment, una substitució a zero ni una cadena prèvia sense atribució confirmada. La referència de proposta S incorpora l'historial previ; els documents antics no es reescriuen.

Aquesta decisió elimina únicament el bloqueig de codi de S després d'I confirmades; no acredita l'acceptació fiscal d'aquesta seqüència mixta. Abans d'activar portes, verificar amb responsable fiscal i entorn AEAT de proves la representació multipreferència i base signada, amb casos F1+I+S i F1+I+I+S. La representació de substitució després d'I queda pendent d'acceptació real, no es presenta com a política normativa validada.

## Validació

Proves de càlcul i mapatge local sense BD. Pendent acceptació HTTP amb ACL, MySQL real, concurrència, caducitat/reintent, devolució parcial i total, i validació fiscal AEAT. Sense migració ni activació de cap flag.
