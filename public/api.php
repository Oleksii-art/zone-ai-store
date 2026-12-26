<?php
declare(strict_types=1);
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/Security.php';
securityHeaders(); header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors','0');
try {
    startSession(); $db=store(); $method=$_SERVER['REQUEST_METHOD']; $action=$_GET['action']??'';
    if (!is_string($action)) fail(400,'Invalid action');
    if (!in_array($method,['GET','POST'],true)) fail(405,'Method not allowed');
    if ($method==='POST') { requireCsrf(); $input=jsonInput(); } else $input=[];
    $state=$db->read(); $user=currentUser($state);
    $result=match ($method.' '.$action) {
        'GET session'=>['csrf'=>$_SESSION['csrf'],'user'=>$user?publicUser($user):null,'modelEnabled'=>Assistant::enabled()],
        'GET products'=>(function()use($state){ $q=$_GET['q']??''; if(!is_string($q)||strlen($q)>120||!preg_match('//u',$q))fail(422,'Invalid search'); return array_slice(searchProducts($state['products'],$q),0,100); })(),
        'POST register'=>(function()use($db,$input){
            rateLimit($db,'register',5,3600); $email=email($input); $name=field($input,'name',80); $hash=hashPassword(passwordInput($input));
            $u=$db->change(static function(array &$s)use($email,$name,$hash){ foreach($s['users'] as $u) if($u['email']===$email)fail(409,'Account already exists'); $id=uid(); return $s['users'][$id]=['id'=>$id,'name'=>$name,'email'=>$email,'role'=>'customer','password_hash'=>$hash]; });
            loginUser($u); return ['user'=>publicUser($u),'csrf'=>$_SESSION['csrf']];
        })(),
        'POST login'=>(function()use($db,$input){
            rateLimit($db,'login',12,900); $email=email($input); $p=passwordInput($input); $u=null;
            foreach($db->read()['users'] as $entry) if($entry['email']===$email){$u=$entry;break;}
            // A dummy hash computation reduces timing differences for unknown accounts.
            if(!$u){hashPassword($p);fail(401,'Invalid credentials');} if(!password_verify($p,$u['password_hash']))fail(401,'Invalid credentials');
            loginUser($u); return ['user'=>publicUser($u),'csrf'=>$_SESSION['csrf']];
        })(),
        'POST logout'=>(function(){ $_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['csrf'=>$_SESSION['csrf']]; })(),
        'POST product.save'=>(function()use($db,$state,$input){requireUser($state,['admin']);$p=productInput($input);$id=isset($input['id'])?field($input,'id',32):uid();return $db->change(static function(array &$s)use($p,$id,$input){if(isset($input['id'])&&!isset($s['products'][$id]))fail(404,'Product not found');return $s['products'][$id]=['id'=>$id]+$p;});})(),
        'POST product.delete'=>(function()use($db,$state,$input){requireUser($state,['admin']);$id=field($input,'id',32);return $db->change(static function(array &$s)use($id){if(!isset($s['products'][$id]))fail(404,'Product not found');unset($s['products'][$id]);return ['ok'=>true];});})(),
        'POST order'=>(function()use($db,$state,$input){$u=requireUser($state,['customer']);rateLimit($db,'order',10,3600);$items=$input['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>30)fail(422,'Invalid cart');return $db->change(static function(array &$s)use($items,$u){$total=0;$lines=[];$seen=[];foreach($items as $item){if(!is_array($item))fail(422,'Invalid item');$id=field($item,'id',32);$qty=integer($item,'qty',1,20);if(isset($seen[$id]))fail(422,'Duplicate item');$seen[$id]=true;$p=$s['products'][$id]??null;if(!$p||$p['stock']<$qty)fail(409,'Product unavailable');$s['products'][$id]['stock']-=$qty;$total+=$p['price']*$qty;$lines[]=['name'=>$p['name'],'price'=>$p['price'],'qty'=>$qty];}$id=uid();return $s['orders'][$id]=['id'=>$id,'user_id'=>$u['id'],'items'=>$lines,'total'=>$total,'created'=>now(),'status'=>'demo'];});})(),
        'GET orders'=>(function()use($state){$u=requireUser($state);return array_values(array_filter($state['orders'],static fn($o)=>$u['role']==='admin'||$o['user_id']===$u['id']));})(),
        'GET conversations'=>(function()use($state){$u=requireUser($state);return array_values(array_filter($state['conversations'],static fn($c)=>$u['role']==='admin'||($u['role']==='operator'&&($c['status']==='waiting'||($c['operator_id']??null)===$u['id']))||$c['user_id']===$u['id']));})(),
        'POST conversation.new'=>(function()use($db,$state){$u=requireUser($state,['customer']);rateLimit($db,'conversation',15,3600);return $db->change(static function(array &$s)use($u){$id=uid();return $s['conversations'][$id]=['id'=>$id,'user_id'=>$u['id'],'status'=>'ai','operator_id'=>null,'messages'=>[],'summary'=>null,'created'=>now()];});})(),
        'POST conversation.send'=>(function()use($db,$state,$input){
            $u=requireUser($state);rateLimit($db,'message',30,60);$id=field($input,'id',32);$text=field($input,'text',2000);$consent=($input['consent']??false)===true;
            $c=$db->change(static function(array &$s)use($id,$u,$text){$c=$s['conversations'][$id]??null;if(!$c)fail(404,'Conversation not found');$customer=$c['user_id']===$u['id']&&$u['role']==='customer';$staff=$c['status']==='human'&&(($c['operator_id']??null)===$u['id']||$u['role']==='admin');if(!$customer&&!$staff)fail(403,'Access denied');if($c['status']==='closed')fail(409,'Conversation closed');if(count($c['messages'])>=200)fail(409,'Start a new conversation');$c['messages'][]=['role'=>$customer?'customer':'operator','text'=>$text,'created'=>now()];if($customer&&$c['status']==='ai'&&handoffRequested($text)){$c['status']='waiting';$c['summary']=summary($c['messages']);$c['messages'][]=['role'=>'assistant','text'=>uk($text)?'Передано оператору.':'Transferred to the operator queue.','created'=>now(),'mode'=>'system'];}return $s['conversations'][$id]=$c;});
            if($u['role']==='customer' && $c['status']==='waiting' && handoffRequested($text) && $consent && Assistant::enabled()) {
                $handoff=Assistant::handoff($c['messages'],$consent);
                return $db->change(static function(array &$s)use($id,$handoff,$c){$current=$s['conversations'][$id];if($current['status']==='waiting'&&count($current['messages'])===count($c['messages'])){$current['summary']=$handoff;$s['conversations'][$id]=$current;}return $current;});
            }
            if($c['status']!=='ai'||$u['role']!=='customer')return $c;
            $history=array_slice($c['messages'],0,-1);$prompt=end($state['prompts']);$reply=Assistant::reply($text,$history,$state['products'],$prompt['text']??'',$consent);
            // Do not append a model reply if a staff member took over while inference ran.
            return $db->change(static function(array &$s)use($id,$reply,$c){$current=$s['conversations'][$id];if($current['status']==='ai'&&count($current['messages'])===count($c['messages'])){$current['messages'][]=['role'=>'assistant','text'=>$reply['text'],'created'=>now(),'mode'=>$reply['mode']];$s['conversations'][$id]=$current;}return $current;});
        })(),
        'POST conversation.take'=>(function()use($db,$state,$input){$u=requireUser($state,['admin','operator']);$id=field($input,'id',32);return $db->change(static function(array &$s)use($u,$id){$c=$s['conversations'][$id]??null;if(!$c)fail(404,'Conversation not found');if($c['status']!=='waiting')fail(409,'Conversation no longer waiting');$c['status']='human';$c['operator_id']=$u['id'];return $s['conversations'][$id]=$c;});})(),
        'POST conversation.close'=>(function()use($db,$state,$input){$u=requireUser($state);$id=field($input,'id',32);return $db->change(static function(array &$s)use($u,$id){$c=$s['conversations'][$id]??null;if(!$c)fail(404,'Conversation not found');if($u['role']!=='admin'&&$c['user_id']!==$u['id']&&$c['operator_id']!==$u['id'])fail(403,'Access denied');$c['status']='closed';return $s['conversations'][$id]=$c;});})(),
        'GET admin'=>(function()use($state){requireUser($state,['admin']);return ['users'=>array_values(array_map('publicUser',$state['users'])),'products'=>array_values($state['products']),'orders'=>array_values($state['orders']),'prompts'=>$state['prompts'],'basePrompt'=>Assistant::BASE_PROMPT,'conversationCount'=>count($state['conversations'])];})(),
        'POST prompt.save'=>(function()use($db,$state,$input){requireUser($state,['admin']);$text=field($input,'text',2000);return $db->change(static function(array &$s)use($text){$p=['id'=>uid(),'text'=>$text,'created'=>now()];$s['prompts'][]=$p;return $p;});})(),
        'POST prompt.test'=>(function()use($db,$state,$input){requireUser($state,['admin']);rateLimit($db,'model-test',10,60);return Assistant::reply(field($input,'text',2000),[],$state['products'],field($input,'prompt',2000,0),($input['consent']??false)===true);})(),
        default=>fail(404,'Endpoint not found')
    };
    echo json_encode(['data'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch(HttpError $e){http_response_code($e->status);echo json_encode(['error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);} catch(Throwable $e){error_log('ZONE API: '.get_class($e));http_response_code(500);echo '{"error":"Internal server error"}';}
