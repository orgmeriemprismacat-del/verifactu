<?php
const I1='11111111-1111-4111-8111-111111111111';
const I2='22222222-2222-4222-8222-222222222222';
const P1='33333333-3333-4333-8333-333333333333';
const P2='44444444-4444-4444-8444-444444444444';

function fixture(): array {
    $invoice1=['uuid_factura'=>I1,'estat_factura'=>'ISSUED','tipus_serie'=>'A','tipus_factura'=>'F1','has_rectification'=>false,'billing_nif'=>'12345678Z','total'=>'40.00',
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'relation_type'=>'ORIGIN']],
        'lines'=>[['id'=>101,'source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'45.00','desc_import'=>'0.00'],['id'=>102,'source_type'=>null,'source_id'=>null,'total'=>'-5.00','desc_import'=>'5.00']]];
    $invoice2=['uuid_factura'=>I2,'estat_factura'=>'ISSUED','tipus_serie'=>'A','tipus_factura'=>'F1','has_rectification'=>false,'billing_nif'=>'12345678Z','total'=>'50.00',
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'relation_type'=>'ORIGIN']],
        'lines'=>[['id'=>103,'source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'60.00','desc_import'=>'0.00'],['id'=>104,'source_type'=>null,'source_id'=>null,'total'=>'-10.00','desc_import'=>'10.00']]];
    $p1=['uuid_payment'=>P1,'uuid_factura'=>I1,'amount'=>'40.00','allocation_type'=>'INSTALLMENT_PAYMENT',
        'payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
        'idpag'=>15,'payment_amount'=>'40.00','movement_date'=>'2026-10-15 10:00:00'];
    $p2=['uuid_payment'=>P2,'uuid_factura'=>I2,'amount'=>'50.00','allocation_type'=>'INSTALLMENT_PAYMENT',
        'payment_status'=>'CONFIRMED','movement_type'=>'CHARGE','source_channel'=>'INTRANET','method'=>'MANUAL',
        'idpag'=>15,'payment_amount'=>'50.00','movement_date'=>'2026-10-16 12:00:00'];
    $f1=['uuid_payment'=>P1,'uuid_factura'=>I1,'id_factura_linia'=>101,'id_insc_desti'=>10,
        'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'40.00','currency'=>'EUR'];
    $f2=['uuid_payment'=>P2,'uuid_factura'=>I2,'id_factura_linia'=>103,'id_insc_desti'=>10,
        'id_insc_origen'=>null,'movement_type'=>'EXTERNAL_ALLOCATION','amount'=>'50.00','currency'=>'EUR'];
    return [[$invoice1,$invoice2],[$p1,$p2],[$f1,$f2]];
}
