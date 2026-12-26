<?php
declare(strict_types=1);
require __DIR__.'/../src/bootstrap.php';
if (PHP_SAPI!=='cli') exit(1);
$db=store();
$products=[
 ['Field Backpack','Equipment',8900,8,'Compact everyday pack with adjustable straps and organized compartments.','backpack,рюкзак,field pack'],
 ['Utility Organizer','Equipment',2900,12,'Low-profile organizer for everyday essentials.','organizer,pouch,органайзер,підсумок'],
 ['Tactical Kraken Patch','Patches',1400,5,'Monochrome PVC morale patch with hook backing.','kraken,кракен,патч'],
 ['Radiation Patch','Patches',900,9,'Embroidered monochrome patch with hook backing.','radiation,радіація,нашивка'],
 ['Essential Tee','Apparel',2400,14,'Black cotton everyday T-shirt with a regular fit.','shirt,tee,футболка'],
 ['Field Cap','Apparel',1900,0,'Adjustable monochrome cotton cap.','cap,hat,кепка']
];
$accounts=[];
foreach (['admin','operator','customer'] as $role) {
    $p=bin2hex(random_bytes(12)); $id=uid();
    $accounts[$role]=['user'=>['id'=>$id,'name'=>ucfirst($role),'email'=>$role.'@zone.test','role'=>$role,'password_hash'=>hashPassword($p)],'password'=>$p];
}
$created=$db->change(static function(array &$s)use($products,$accounts):bool {
    if ($s['users'] || $s['products']) return false;
    foreach($products as [$name,$category,$price,$stock,$description,$aliases]) { $id=uid(); $s['products'][$id]=compact('id','name','category','price','stock','description','aliases'); }
    foreach($accounts as $entry) $s['users'][$entry['user']['id']]=$entry['user'];
    $s['prompts'][]=['id'=>uid(),'text'=>'Use a professional, friendly tone.','created'=>now()]; return true;
});
if (!$created) { echo "Existing data preserved. No accounts changed.\n"; exit; }
echo "Local demo accounts (save passwords securely; do not commit):\n";
foreach($accounts as $entry) echo $entry['user']['email'].'  '.$entry['password'].PHP_EOL;
