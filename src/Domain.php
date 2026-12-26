<?php
declare(strict_types=1);

function field(array $input, string $key, int $max, int $min = 1): string {
    $value = $input[$key] ?? null;
    if (!is_string($value) || !preg_match('//u', $value)) fail(422, "Invalid $key");
    $value = trim($value);
    if (strlen($value) < $min || strlen($value) > $max) fail(422, "Invalid length: $key");
    return $value;
}
function email(array $input): string {
    $value = strtolower(field($input, 'email', 254));
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) fail(422, 'Invalid email');
    return $value;
}
function passwordInput(array $input): string {
    $p = $input['password'] ?? null;
    if (!is_string($p) || strlen($p) < 12 || strlen($p) > 256 || str_contains($p, "\0")) fail(422, 'Password must be 12–256 bytes');
    return $p;
}
function hashPassword(string $p): string {
    if (!in_array('argon2id', password_algos(), true)) throw new RuntimeException('Argon2id support is required');
    return password_hash($p, PASSWORD_ARGON2ID, ['memory_cost'=>65536, 'time_cost'=>3, 'threads'=>1]);
}
function publicUser(array $user): array { return array_intersect_key($user, array_flip(['id','name','email','role'])); }
function integer(array $input, string $key, int $min, int $max): int {
    $value = $input[$key] ?? null;
    if (!is_int($value) || $value < $min || $value > $max) fail(422, "Invalid $key");
    return $value;
}
function productInput(array $input): array {
    $category = field($input, 'category', 20);
    if (!in_array($category, ['Equipment','Patches','Apparel'], true)) fail(422, 'Invalid category');
    return ['name'=>field($input,'name',100), 'description'=>field($input,'description',1200),
        'category'=>$category, 'price'=>integer($input,'price',0,1000000), 'stock'=>integer($input,'stock',0,100000),
        'aliases'=>field($input,'aliases',300,0)];
}
function normalize(string $s): string {
    // Unicode-aware Ukrainian case folding without requiring mbstring.
    $upper = preg_split('//u', 'АБВГҐДЕЄЖЗИІЇЙКЛМНОПРСТУФХЦЧШЩЬЮЯ', -1, PREG_SPLIT_NO_EMPTY);
    $lower = preg_split('//u', 'абвгґдеєжзиіїйклмнопрстуфхцчшщьюя', -1, PREG_SPLIT_NO_EMPTY);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', strtr(strtolower($s), array_combine($upper,$lower))) ?? '');
}
function chars(string $s): array { return preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: []; }
function distance(string $a, string $b): int {
    $x=chars($a); $y=chars($b); $row=range(0,count($y));
    foreach ($x as $i=>$c) {
        $next=[$i+1];
        foreach ($y as $j=>$d) $next[]=min($next[$j]+1,$row[$j+1]+1,$row[$j]+($c===$d?0:1));
        $row=$next;
    }
    return $row[count($y)];
}
/** Match every query token, using exact, prefix, and bounded edit-distance scores. */
function searchProducts(array $products, string $query): array {
    $query=normalize($query);
    if ($query==='') return array_values($products);
    $tokens=array_slice(explode(' ',$query),0,8); $ranked=[];
    foreach ($products as $p) {
        $words=explode(' ',normalize($p['name'].' '.$p['category'].' '.$p['aliases'])); $score=0;
        foreach ($tokens as $token) {
            $best=0;
            foreach ($words as $word) {
                if ($word===$token) $best=max($best,100);
                elseif (str_starts_with($word,$token)) $best=max($best,80);
                elseif (count(chars($token))>=3 && abs(count(chars($token))-count(chars($word)))<=2) {
                    $d=distance($token,$word); if ($d<= (count(chars($token))>=6?2:1)) $best=max($best,55-10*$d);
                }
            }
            if (!$best) { $score=0; break; } $score+=$best;
        }
        if ($score) $ranked[]=['score'=>$score,'product'=>$p];
    }
    usort($ranked,static fn($a,$b)=>$b['score']<=>$a['score'] ?: strcmp($a['product']['name'],$b['product']['name']));
    return array_column($ranked,'product');
}
function uk(string $message): bool { return (bool)preg_match('/\p{Cyrillic}/u',$message); }
function handoffRequested(string $message): bool {
    return (bool)preg_match('/\b(?:operator|human|live agent|real person)\b|оператор|людин[ау]|менеджер/iu',$message);
}
function summary(array $messages): array {
    $customer=array_values(array_filter($messages,static fn($m)=>$m['role']==='customer'));
    $assistant=array_values(array_filter($messages,static fn($m)=>$m['role']==='assistant'));
    $substantive=array_values(array_filter($customer,static fn($m)=>!handoffRequested($m['text'])));
    $last=$customer[count($customer)-1]['text']??'';
    return ['language'=>uk($last)?'UK':'EN','customer_intent'=>$substantive[count($substantive)-1]['text']??$last,
        'recent_customer_messages'=>array_column(array_slice($customer,-3),'text'),
        'last_assistant_reply'=>$assistant[count($assistant)-1]['text']??'',
        'unresolved_request'=>uk($last)?'Клієнт очікує оператора.':'Customer requested a human operator.', 'method'=>'extractive'];
}
