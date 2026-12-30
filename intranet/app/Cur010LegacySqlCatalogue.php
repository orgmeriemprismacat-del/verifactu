<?php
declare(strict_types=1);

/** Exact fingerprints of the Intranet.php WEB mutation catalogue, including
 * its reviewed runtime variants. Unknown changes require a scoped review;
 * this is not a SQL parser or an authorization to write economic fields. */
final class Cur010LegacySqlCatalogue
{
    private const POLICIES=[
        'bcf80181317ce56efa9252697233416890cd7124e307e5995aa8edb4b06f9c91'=>['cur013MarkPendingNotice','ENROLLMENT_ID',6],
        '4ae2ed960466d0499a8696244da95b09374a7d0b5a4152c101f13179cb874578'=>['cur013MarkPendingNotice','ENROLLMENT_ID',6],
        '82d2323aab8bff9cff4f3774ec06558a0e5bab659a3b920b9733343ed68cfc09'=>['insertRegInscCanvi','OWNER',31],
        'a07cda8035ad2b345f4915c40f1acaec81209594d1d51efacf779166734a4670'=>['insertCurs','NEW_EDITION',14],
        '287e277aeb97b292e2d45d17959726678131651c7cb0abbc73c854ea6435c8d2'=>['updInscCanviCurs','OWNER',4],
        '4fde657b7d81f08b27dc9d958f43ea5115ee3ee4ffda5aae934f319975a4d8b7'=>['updInscBaixaCurs','OWNER',4],
        '82985078f50bdfb97e0419a91f2627f0a01bba570f0cae4cfa22f9707c1fb862'=>['updInscDadesPersCerca','ENROLLMENT_ID',11],
        '0972a455a765bc54f3fc98ca6ed8fca36b07afd882f8d9b831d71a5dce26577c'=>['updInscFacturaPrePag','OWNER',5],
        'bc66359d74cf2833008c72ecbdef59c0a7df8b02c530e6c4bda7b07033a80d7c'=>['updGeneratCertificat','ENROLLMENT_ID',2],
        '585b72e216e7fbe16aa37b4da70bc1bda76a05338681f1a6dcc9b7b342dfdafe'=>['updInscDadesPersInfo','OWNER',23],
        'e1f64e71626be8e3ff55d659a53b9da29c12581e722123ed3f62b9fca4b2def0'=>['updInscDadesPagInfo','OWNER',11],
        'f7f783ae970ec2a32efc08d6b65d38b4f15aa4b2a38d48710fb5f4328610ecfe'=>['updCertInscr','ENROLLMENT_ID',3],
        '2bb634e27dff7386aeeb0e7fe08a672be008bc12febf357b78d75a56f186ff88'=>['updDataBloqueig','OWNER_EXACT_EDITION',1],
        '83604e24fcfdc9f68fcc0d6f2d3124ea2c51b62c012f9204bbb789e60f726da9'=>['updDataQualificacio','OWNER_EXACT_EDITION',1],
        'f506e9e8213f3d5b119bb7fb815a0dd4433e097437fc48c6aa9badf5fd6181b7'=>['updDataValoracio','OWNER_EXACT_EDITION',1],
        '418565590f7368d737ccda1e13e55013c2c70198be894770abb6522761f34a75'=>['updPujadaAO','OWNER',6],
        'a1afe0a686994e59a52d232f0ceaa9d3d682dcf9fa38608fbb5a771ef96b630a'=>['updPujadaInsc','OWNER',6],
        '5263e84f10c1502f053b8bfed2ae43ff925ba758dfdf7f062c5843ebd2de625a'=>['updDataValoracioFISS','OWNER_EXACT_EDITION',1],
        '0b93bc4e7028b73a518cedb75adf9121a5025e657d2eea9282719c7ec1f93eb8'=>['updInscAnulFact','OWNER',3],
        '8f0f8ee1b9c0edea6b85a21f6ba14b2e42fd4314c312fd338ae2f51ac978b441'=>['updInscAnulFact2','OWNER',2],
        'ea4d3290fb0a1e710245c4c5ac51c33e5bb91fd6d60733dd54b005fc306cfdb3'=>['updInscDataPagAnulFact','OWNER',1],
        'e22969c45c6c490222badcf43bbbfc7f02f4edc651806cd94484b63e5ef4d38c'=>['updInscFraccAnulFact','OWNER',1],
        'a3709bd2ed34cb2f16754248461bda855eace1ceefe14919c16b265e1759a2fc'=>['updInscDadesPers_Pujada','ENROLLMENT_ID',8],
        'fd708d45cbe21ffff98462f06835dcac99042240b81acad8955765afb5865050'=>['updFactRegal','OWNER',2],
        'ed8f5ef738fabae843ebaaf82cb519df82777b1048336048768d72a64caa954c'=>['updPagObsByIdPag','OWNER',2],
        '72e9c1b10b2233edc50b2e54ba186c41ba3d1a9c5e5a85b727736a3694b04608'=>['updDateInscr','OWNER',2],
        '5856756d95d4edc6e0ad3bed54ce262976fe2f208a7d2875b40767b504edcd58'=>['updPayInscr','OWNER',3],
        '7c9aa97be4bbe898f847da5198f64933cc02d26e1c7722e3cb7b5233640d6a33'=>['updPayInscr2','OWNER',2],
        '8931706d97994ab67a02690af8340c9bae8e49e871648cbf5460d6c89ee5e189'=>['updFactInscr','OWNER',2],
        '5fa848fc5d57613a47e253f968efa5d8a9359672d3acd90557ed61380fb7812e'=>['updPayInscrByIdPag','OWNER',3],
        'd51aa076b88dccbbce3aba594fd03189923a8648ad4a448e67bf18dc6036859c'=>['updPayInscrByIdPag2','OWNER',2],
        'c22b145741d2f64b730cbda1c445cefd0835557aec496c3aa82df3971ab39b13'=>['updDateInscrByIdPag','OWNER',2],
        '385cc54099d67fcbfda52a8f0da7eaed75becc51e5c20f54c82eb3e4e890756b'=>['updFraccBD','OWNER',2],
        'a8df6c0fec8b836ff5555a6f76786850408a1b2ca2745dde43a7377cb97260a9'=>['updFraccBDByFact','OWNER',2],
        '2ab5d2ddc3b7f083dc67f4be570d3486c4c536430bd96bb0cc3d66803c6436cf'=>['updEdicioCursos','COURSE_ID',14],
        '430f95cefd58dd07ee030cb2271875e500301da40593e1d2d75cc1564492ffa4'=>['updEstatCurs','OWNER',4],
        'b1ec17c5fbffc2758d40e8390417017d97ff8fe5e144f4ba1a95859d879e1587'=>['updCorreuPendentInici','ENROLLMENT_ID',2],
        'cc8b2b4adf636f8af0b0c341e6f669c2e0d7d8d402b3fc549bae5d4c7f296072'=>['updCorreuPendentIniciGen','ENROLLMENT_ID',2],
        '43e695f5e770e2253dbac2aab472ee9e6b861482ee99e3f005ab86d71152e357'=>['updCorreuInfoCertificat','ENROLLMENT_ID',2],
        '35aa9d71bb6ce66b359d892f0fb4431fc52710af496926456b13238971f2ebe9'=>['updCorreuInfoCorreuConf','ENROLLMENT_ID',2],
        '52c7a6b17df12be82b16b154a6a730deb9a1419053018aaff2eaa3361386a067'=>['saveObsInsc','ENROLLMENT_ID',2],
        '773b77acb0465333173eed0c33012178f257f58f30680438d5fc2fa6468bff04'=>['updCertificat','ENROLLMENT_ID',2],
        'c5cec1fa9166c976c13e73a197ca2608a3f5245405b33325c289eea9a66d26ba'=>['updCorreuCursSuperat','ENROLLMENT_ID',1],
        'b515dcf592f181027c34f8e5e2009624c71da497d1a13259344cdc52984079f5'=>['updValidDescByInsc','OWNER',2],
        'd0b0a03b713847d87e5b30f7ffff719b360d8d43249f2634790795cc56ed6202'=>['updValidDescByInscPreu','OWNER',4],
        'db89770a0d6ad010fa66a1f63dd260fc0db44e89923c2b7d03f54d6383d69cd0'=>['updPrimeraReclamacio','ENROLLMENT_ID',1],
        '66ce5106f048be05427bbeea3c8f4bdcea8ed64a2cfd2adc3fc89b0efcb3c3b5'=>['updClaimDonarBaixa','ENROLLMENT_ID',2],
        'b5d759b9b331e5e6d5b6322014c7e58fc062f469c97fed2a4e50ff8104897eb6'=>['updClaimRecPag','OWNER',3],
        '963e9a0fd90e786eb63a046a51fc03498b22b7c6927cbb0dab2ccaded67020a9'=>['updInscCursBaixaiMoros','OWNER',6],
        '0ae090b2e34923e54586c65d0c204b3607a7fbd8a74130d2e8f0df983004d28f'=>['updReclamatDefaulter','OWNER',3],
        'aec7ce48d5feda41ad6eada85c393f3ca37303a8bd700ffffd694ec615879485'=>['inlineCourseChangePaymentProjection','OWNER',5],
        '1af9d00aed53b497432879b601c5b2ac1f2046535fc7eb9edd3d217d555400f7'=>['updCertInscr#empty','ENROLLMENT_ID',3],
        '1eb516f0f0f8f1c94750e257e99064c7cdc46f8fccf78f88f9d85f1c7121f7be'=>['updDataBloqueig#exact','COURSE_ID',1],
        '4312521a2878171a56edfcb8155ec5340f55445af6c0afa795dab7850bca7c1a'=>['updDataQualificacio#exact','COURSE_ID',1],
        'e1272b1b81caf4e3c7575ace22e805a913dd6c161c5ec137717c7d99414cf240'=>['updDataValoracio#exact','COURSE_ID',1],
        '497c6b12439fe20c2513ff418d28bd48e6f8ad53290334429483e77b9b49c2aa'=>['updPujadaAO#exact','OWNER',6],
        '1555f76e8d4f31b4235e2ffb9cb2f5bb402efabb0483440998d3c8ed47db411a'=>['updPujadaInsc#exact','OWNER',6],
        '62a738d54d33694fc5d2a35ab92daf6972306650477a8ae66d791e1cd0784677'=>['updDataValoracioFISS#exact','COURSE_ID',1],
    ];

    public static function policy(string $sql):?array
    {
        $normalized=preg_replace('/\s+/',' ',trim($sql));
        return self::POLICIES[hash('sha256',$normalized)]??null;
    }

    public static function protectedMutation(string $sql):bool
    {
        return preg_match('/^\s*(?:UPDATE|INSERT\s+INTO|DELETE\s+FROM|REPLACE\s+INTO)\s+`?(?:inscripcions|curs|regal|respGrups)`?(?:\s|\()/i',$sql)===1;
    }
}
