<?php
declare(strict_types=1);

function securityHeaders(): void {
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store');
    if (getenv('APP_ENV')==='production') header('Strict-Transport-Security: max-age=31536000');
}
function startSession(): void {
    $prod=getenv('APP_ENV')==='production';
    if ($prod && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) fail(403,'HTTPS required');
    ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1'); ini_set('session.use_trans_sid','0');
    session_name('ZONESESSION');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$prod || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Strict']);
    session_start();
    if (isset($_SESSION['seen']) && time()-$_SESSION['seen']>1800) { $_SESSION=[]; session_regenerate_id(true); }
    $_SESSION['seen']=time();
    $_SESSION['csrf']??=bin2hex(random_bytes(32));
}
function currentUser(array $state): ?array { return $state['users'][$_SESSION['user']??'']??null; }
function requireUser(array $state, array $roles=[]): array {
    $user=currentUser($state);
    if (!$user) fail(401,'Sign in to continue');
    if ($roles && !in_array($user['role'],$roles,true)) fail(403,'Access denied');
    return $user;
}
function loginUser(array $user): void {
    session_regenerate_id(true); $_SESSION=['user'=>$user['id'],'csrf'=>bin2hex(random_bytes(32)),'seen'=>time()];
}
function requireCsrf(): void {
    $token=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'],$token)) fail(403,'Invalid CSRF token');
}
function jsonInput(): array {
    if (!preg_match('/^application\/json(?:\s*;.*)?$/i',$_SERVER['CONTENT_TYPE']??'')) fail(415,'JSON required');
    $raw=file_get_contents('php://input',false,null,0,65537);
    if ($raw===false || strlen($raw)>65536) fail(413,'Request too large');
    try { $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR); } catch(JsonException) { fail(400,'Invalid JSON'); }
    if (!is_array($data) || array_is_list($data) && $data!==[]) fail(400,'JSON object required');
    return $data;
}
/** Persist rate limits across sessions. Do not trust forwarded IP headers. */
function rateLimit(Store $db,string $bucket,int $max,int $window): void {
    $key=hash('sha256',$bucket.'|'.($_SERVER['REMOTE_ADDR']??'local'));
    $allowed=$db->change(static function(array &$s)use($key,$max,$window): bool {
        $t=time(); foreach ($s['limits'] as $k=>$v) if ($v['expires']<=$t) unset($s['limits'][$k]);
        $r=$s['limits'][$key]??['count'=>0,'expires'=>$t+$window];
        if ($r['count'] >= $max) return false;
        $r['count']++; $s['limits'][$key]=$r; return true;
    });
    if (!$allowed) { header('Retry-After: '. $window); fail(429,'Too many requests; try later'); }
}
