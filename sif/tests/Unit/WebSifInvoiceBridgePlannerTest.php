<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\WebSifInvoiceBridgePlanner;
use RuntimeException;

final class WebSifInvoiceBridgePlannerTest
{
    private function fixture(): array
    {
        return [
            ['uuid_factura'=>'12345678-1234-1234-1234-123456789abc',
                'document_type'=>'INVOICE','confirmed_in_sif'=>true],
            [
                ['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>9123],
                ['source_type'=>'INSCRIPCIO','source_id'=>120,'factura_relacionada'=>4500],
                ['source_type'=>'INSCRIPCIO','source_id'=>121,'factura_relacionada'=>4500]
            ],
            [
                ['id'=>120,'factura_relacionada'=>4500,'academic_year'=>'2024','entity'=>'E1'],
                ['id'=>121,'factura_relacionada'=>4500,'academic_year'=>'2024','entity'=>'E1'],
                ['id'=>122,'factura_relacionada'=>4500,'academic_year'=>'2024','entity'=>'E1']
            ]
        ];
    }

    private function verify(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException('WEB_BRIDGE_TEST_FAILED: ' . $message);
    }

    public function testOnlySuggestsGroupLinksWithoutGrantingInvoiceAccess(): void
    {
        [$doc,$links,$rows] = $this->fixture();
        $r = (new WebSifInvoiceBridgePlanner())->plan($doc,$links,$rows);
        $this->verify($r['status']==='REVIEW_REQUIRED','review required');
        $this->verify($r['ready_for_write']===false,'never writes');
        $this->verify($r['payment_authorized']===false,'never pays');
        $this->verify($r['invoice_download_authorized']===false,'never grants invoice');
        $this->verify(count($r['candidates'])===1,'one group link');
        $candidate = $r['candidates'][0];
        $this->verify($candidate['factura_relacionada']===4500,'group');
        $this->verify($candidate['sif_enrollment_sources']===2,'2 fiscal source inscriptions');
        $this->verify($candidate['web_group_membership_rows']===3,'3 WEB members not all fiscal');
        $this->verify($candidate['sync_state']==='REVIEW_REQUIRED','not verified');
        $this->verify($candidate['forma_pagament']===null,'never infer payments');
        $this->verify(strlen($candidate['idempotency_key'])===81,'stable key');
    }

    public function testRejectsCrossScopeGroupReuse(): void
    {
        [$d,$l,$w]=$this->fixture();
        $w[2]['academic_year']='2025';
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify($r['candidates']===[],'no group published');
        $this->verify(in_array('GROUP_REUSED_ACROSS_SCOPES',$r['reason_codes'],true),'reused group reason');
    }

    public function testRejectsSifAndWebGroupDisagreement(): void
    {
        [$d,$l,$w]=$this->fixture();
        $l[1]['factura_relacionada']=9999;
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify(in_array('SIF_AND_WEB_GROUP_MISMATCH',$r['reason_codes'],true),'SIF mismatched');
        $this->verify($r['candidates']===[],'no candidate');
    }

    public function testRejectsMissingSifEnrollmentFromWeb(): void
    {
        [$d,$l,$w]=$this->fixture();
        array_pop($w);
        array_pop($w);
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify(in_array('SIF_SOURCE_NOT_FOUND_IN_WEB',$r['reason_codes'],true),'orphan source');
    }

    public function testRejectsUnknownOrUnconfirmedDocument(): void
    {
        [$d,$l,$w]=$this->fixture();
        $d['confirmed_in_sif']=false;
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify(in_array('UNVERIFIED_SIF_DOCUMENT',$r['reason_codes'],true),'unconfirmed');
        $d['confirmed_in_sif']=true;
        $d['document_type']='REFUND';
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify($r['candidates']===[],'invalid type');
    }

    public function testRectificationIsNotAssumedNegativeOrRefund(): void
    {
        [$d,$l,$w]=$this->fixture();
        $d['document_type']='RECTIFICATIVA';
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify($r['candidates'][0]['tipus_document']==='RECTIFICATIVA','rectification type');
        $this->verify($r['candidates'][0]['forma_pagament']===null,'no money semantics');
        $this->verify($r['ready_for_write']===false,'no mutation');
    }

    public function testIdempotentAndOrderIndependentForSameDocument(): void
    {
        [$d,$l,$w]=$this->fixture();
        $p=new WebSifInvoiceBridgePlanner();
        $a=$p->plan($d,$l,$w);
        $b=$p->plan($d,array_reverse($l),array_reverse($w));
        $this->verify($a['candidates']===$b['candidates'],'deterministic');
    }

    public function testRejectsMissingOriginRelationOrInvalidEnrollmentId(): void
    {
        [$d,$l,$w]=$this->fixture();
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,[$l[0]],$w);
        $this->verify(in_array('NO_EXPLICIT_SIF_ENROLLMENT_RELATIONS',$r['reason_codes'],true),'origin needed');
        $l[1]['source_id']='01';
        $r=(new WebSifInvoiceBridgePlanner())->plan($d,$l,$w);
        $this->verify($r['candidates']===[],'reject noncanonical id');
    }
    public function testMixedAbsentAndKnownGroupsRejectEitherOrder(): void
    {
        [$document,$relations,$web] = $this->fixture();
        foreach ([null, ''] as $missing) {
            $duplicate=$relations[1];$duplicate['factura_relacionada']=$missing;
            $evidence=[$relations[1],$duplicate,$relations[2]];
            foreach ([$evidence,array_reverse($evidence)] as $ordered) {
                $r=(new WebSifInvoiceBridgePlanner())->plan($document,$ordered,$web);
                $this->verify($r['candidates']===[],'mixed evidence never becomes a candidate');
                $this->verify($r['reason_codes']===['MIXED_SIF_GROUP_EVIDENCE'],'stable mixed-evidence reason');
            }
        }
    }

    public function testMissingGroupForDifferentSourcePreservesLegacyBehavior(): void
    {
        [$document,$relations,$web] = $this->fixture();
        $relations[1]['factura_relacionada']=null;
        $r=(new WebSifInvoiceBridgePlanner())->plan($document,$relations,$web);
        $this->verify(count($r['candidates'])===1,'different source evidence must not be conflated');
        $relations[2]['factura_relacionada']=null;
        $r=(new WebSifInvoiceBridgePlanner())->plan($document,$relations,$web);
        $this->verify(count($r['candidates'])===1,'entirely absent legacy SIF groups keep WEB resolution');
    }

}
