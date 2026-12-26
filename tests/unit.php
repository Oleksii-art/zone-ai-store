<?php
declare(strict_types=1);
require __DIR__.'/../src/bootstrap.php';
function check(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message);echo "PASS $message\n"; }
$p=[['id'=>'a','name'=>'Tactical Kraken Patch','category'=>'Patches','aliases'=>'kraken,кракен,патч','price'=>1400,'stock'=>4,'description'=>'PVC patch.'],['id'=>'b','name'=>'Field Backpack','category'=>'Equipment','aliases'=>'backpack,рюкзак','price'=>8900,'stock'=>0,'description'=>'Everyday backpack.']];
check(searchProducts($p,'krakn')[0]['id']==='a','English typo');
check(searchProducts($p,'КРАКЕН')[0]['id']==='a','Ukrainian case folding');
check(searchProducts($p,'рюкзк')[0]['id']==='b','Ukrainian typo');
check(searchProducts($p,'zzzzzz')===[],'No fabricated search results');
check(handoffRequested('Хочу оператора'),'Ukrainian handoff');
check(handoffRequested('human agent'),'English handoff');
check(str_contains(Assistant::offline('Kraken price?',$p),'$14.00'),'Catalog-grounded price');
check(str_contains(Assistant::offline('Чи є кракен?',$p),'Є в наявності'),'Ukrainian reply');
check(str_contains(Assistant::offline('backpack',$p),'Out of stock'),'Inventory grounding');
check(str_contains(Assistant::offline('Do you sell helmets?',$p),'specify'),'Unknown product fallback');
check(password_verify('long-demo-password',hashPassword('long-demo-password')),'Argon2id password verification');
$s=summary([['role'=>'customer','text'=>'Kraken price?'],['role'=>'assistant','text'=>'$14'],['role'=>'customer','text'=>'operator please']]);
check($s['customer_intent']==='Kraken price?'&&$s['last_assistant_reply']==='$14','Handoff preserves prior request');
try{productInput(['category'=>'Equipment','name'=>'test','description'=>'test','aliases'=>'','price'=>-5,'stock'=>1]);throw new RuntimeException('Negative price accepted');}catch(HttpError $e){check($e->status===422,'Reject negative price');}
