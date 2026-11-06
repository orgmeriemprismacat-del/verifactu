<?php
declare(strict_types=1);
function c51PanelNext():int {
    $root=dirname(__DIR__);
    if (hash_file('sha256',$root.'/steps.json')!==C51_PANEL_STEPS_SHA256) return 2;
    $m=json_decode(file_get_contents($root.'/steps.json'),true,512,JSON_THROW_ON_ERROR);
    $path=$root.'/resultats/last-completed.json';
    $last=is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):null;
    $previous=$last['step']??null;
    foreach ($m['steps'] as $id=>$step) {
        if ($step['previous']===$previous) return c51PanelRun((string)$id);
    }
    // A completed invocation sequence still needs review of canonical postflights.
    return 2;
}
