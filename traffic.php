<?php
// Owner dashboard for chrisandandres.com. Requires PHP 8.0+, cURL and HTTPS.
ini_set('display_errors','0');
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
date_default_timezone_set('America/Los_Angeles');
const HOME='/home/soluykqf';
const DIRDATA=HOME.'/.ca-traffic';
const PROJECT='https://wvhnfnmndtnkjrhxfqbf.supabase.co';
const PUB='sb_publishable_aZzf01QkS8Tp1IGtKTtJVA_cZKwy-WW';
const OWNER='chris@chrisandandres.com';
function reply($data,$status=200){
 http_response_code($status);header('Content-Type: application/json');echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
function owner(){
 $token=$_SERVER['HTTP_X_OWNER_TOKEN']??'';
 if(!preg_match('/^[a-zA-Z0-9_.-]{40,8192}$/D',$token))reply(['error'=>'Sign in again.'],401);
 if(!function_exists('curl_init'))reply(['error'=>'Enable PHP cURL in cPanel.'],503);
 $c=curl_init(PROJECT.'/auth/v1/user');
 curl_setopt_array($c,[CURLOPT_HTTPHEADER=>['apikey: '.PUB,'Authorization: Bearer '.$token],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
 $user=json_decode(curl_exec($c)?:'{}',true);
 $status=curl_getinfo($c,CURLINFO_HTTP_CODE);
 if(!$status||$status>=500)reply(['error'=>'Owner verification is temporarily unavailable.'],503);
 if($status!==200||strtolower($user['email']??'')!==OWNER||empty($user['email_confirmed_at']))reply(['error'=>'Verified owner required.'],403);
}
function report($path){
 $f=@fopen($path,'rb');if(!$f)return null;
 $out=['fileTime'=>filemtime($path),'days'=>[]];$part='';
 while(($line=fgets($f))!==false){
  $line=trim($line);
  if(str_starts_with($line,'BEGIN_')){$part=explode(' ',$line)[0];continue;}
  if(str_starts_with($line,'END_')){$part='';continue;}
  $v=preg_split('/\s+/',$line);
  if($part==='BEGIN_GENERAL'&&in_array($v[0],['TotalUnique','TotalVisits','LastUpdate']))$out[$v[0]]=$v[1]??null;
  if($part==='BEGIN_DAY'&&preg_match('/^\d{8}$/D',$v[0])&&count($v)>=5)
   $out['days'][]=[$v[0],(int)$v[4],(int)$v[1],(int)$v[2],(int)$v[3]];
 }
 fclose($f);return $out['days']?$out:null;
}
const TRAFFIC_HOST='chrisandandres.com';
function trafficName($name){
 return is_string($name)&&strlen($name)<=253&&preg_match('/^[a-z0-9][a-z0-9-]*(?:\.[a-z0-9][a-z0-9-]*)+$/D',$name);
}
// At deployment, retain only the hosting name tied to this exact website.
function linkedNames($data){
 $names=[];
 if(!is_array($data))return [];
 $root=rtrim((string)($data['documentroot']??''),'/');
 $hosts=preg_split('/\s+/',strtolower((string)($data['serveralias']??'')));
 $hosts[]=strtolower((string)($data['domain']??''));
 if($root===HOME.'/'.TRAFFIC_HOST && in_array(TRAFFIC_HOST,$hosts,true)){
  foreach(['servername','subdomain','domain'] as $field){
   $v=strtolower((string)($data[$field]??''));
   if(trafficName($v)&&$v!==TRAFFIC_HOST)$names[]=$v;
  }
 }
 foreach($data as $child)if(is_array($child))$names=array_merge($names,linkedNames($child));
 return array_values(array_unique($names));
}
if(PHP_SAPI==='cli'&&($argv[1]??'')==='--map-traffic'){
 umask(0077);
 $api=json_decode(stream_get_contents(STDIN),true);
 if(($api['result']['status']??0)!=1)exit(1);
 $names=linkedNames($api['result']['data']??[]);
 if(!is_dir(DIRDATA)&&!@mkdir(DIRDATA,0700))exit(1);
 $tmp=tempnam(DIRDATA,'mapping');
 if(!$tmp||!file_put_contents($tmp,json_encode($names))||!rename($tmp,DIRDATA.'/hosts.json'))exit(1);
 exit(0);
}
function trafficHosts($root){
 $names=[TRAFFIC_HOST];
 $saved=json_decode(@file_get_contents(DIRDATA.'/hosts.json')?:'[]',true);
 if(is_array($saved))foreach($saved as $name)if(trafficName($name))$names[]=$name;
 foreach([$root,$root.'ssl/'] as $dir){
  foreach(@scandir($dir)?:[] as $file){
   if(!preg_match('/^awstats\.(.+)\.conf$/D',$file,$m)||!trafficName($m[1]))continue;
   $f=@fopen($dir.$file,'rb');if(!$f)continue;
   while(($line=fgets($f))!==false){
    if(!preg_match('/^\s*(?:SiteDomain|HostAliases)\s*=\s*"([^"]*)"/i',$line,$v))continue;
    $hosts=preg_split('/\s+/',strtolower(trim($v[1])));
    if(in_array(TRAFFIC_HOST,$hosts,true)||in_array('www.'.TRAFFIC_HOST,$hosts,true)){
     $names[]=$m[1];break;
    }
   }
   fclose($f);
  }
 }
 return array_values(array_unique($names));
}
function serverData(){
 $stats=[];$logs=[];$root=HOME.'/tmp/awstats/';
 $hosts=trafficHosts($root);
 $dirs=[HOME.'/access-logs/','/etc/apache2/logs/domlogs/'.basename(HOME).'/'];
 $diag=['linked'=>count($hosts)>1,'logsDir'=>false,'statsDir'=>@is_readable($root)||@is_readable($root.'ssl/'),'logFound'=>false,'statsFound'=>false,'unparsed'=>false];
 foreach($dirs as $dir)if(@is_readable($dir))$diag['logsDir']=true;
 foreach(['HTTPS'=>'-ssl_log','HTTP'=>''] as $type=>$suffix){
  foreach($hosts as $host)foreach($dirs as $dir){
   $file=$dir.$host.$suffix;
   if(!@is_file($file))continue;
   $diag['logFound']=true;
   if(($l=recent($file))!==null){$logs[$type]=$l+['host'=>$host];break 2;}
  }
  foreach([date('mY'),date('mY',strtotime('first day of last month'))] as $m){
   foreach($hosts as $host){
    $paths=[$root."awstats$m.$host$suffix.txt"];
    if($type==='HTTPS')array_unshift($paths,$root."ssl/awstats$m.$host.txt");
    foreach($paths as $p){
     if(!@is_file($p))continue;
     $diag['statsFound']=true;
     if(!@is_readable($p))continue;
     if($r=report($p)){$stats[$type.' '.substr($m,0,2).'/'.substr($m,2)]=$r+['host'=>$host];break 2;}
     $diag['unparsed']=true;
    }
   }
  }
 }
 return ['stats'=>$stats,'logs'=>$logs,'diagnostics'=>$diag,'checked'=>time()];
}
function recent($file){
 $f=@fopen($file,'rb');if(!$f)return null;
 $len=fstat($f)['size'];$cap=4194304;
 if($len>$cap){fseek($f,-$cap,SEEK_END);fgets($f);}
 $hits=$bots=$pages=$last=0;$paths=[];$refs=[];
 $now=time();
 while(($s=fgets($f))!==false){
  if(!preg_match('~\[([^\]]+)\] "[A-Z]+ ([^ ]+) [^"]+" (\d+) \S+(?: "([^"]*)" "([^"]*)")?~',$s,$m))continue;
  $t=strtotime($m[1]);if(!$t||$t>$now)continue;
  $last=max($last,$t);if($t<$now-1800)continue;
  $path=explode('?',$m[2],2)[0];if($path==='/traffic.php')continue;
  $hits++;
  if(preg_match('/bot|spider|crawler|slurp|preview|facebookexternalhit|headless|curl|wget|python|monitor/i',$m[5]??'')){$bots++;continue;}
  if(!str_contains($s,'"GET ')||!in_array($m[3],['200','304'])||!preg_match('~^/(?:[a-zA-Z0-9_-]+/)*(?:[a-zA-Z0-9_-]+(?:\.html?)?)?$~D',$path))continue;
  $pages++;
  $key=in_array($path,['/','/privacy/','/terms/','/support/','/two-eras/','/shop/'])?$path:'Other paths';
  $paths[$key]=($paths[$key]??0)+1;
  $host=strtolower(parse_url($m[4]??'',PHP_URL_HOST)?:'');
  $ref=$host?'Other':'No referrer';
  foreach(['instagram.com','tiktok.com','facebook.com','google.com','chrisandandres.com'] as $d)if($host===$d||str_ends_with($host,'.'.$d))$ref=$d;
  $refs[$ref]=($refs[$ref]??0)+1;
 }
 fclose($f);arsort($refs);arsort($paths);
 return compact('hits','bots','pages','last','paths','refs')+['limited'=>$len>$cap];
}

function ownerCount($table,$query=''){
 $token=$_SERVER['HTTP_X_OWNER_TOKEN']??'';
 $total=null;
 $url=PROJECT.'/rest/v1/'.$table.'?select=id&limit=1'.($query?'&'.$query:'');
 $c=curl_init($url);
 curl_setopt_array($c,[CURLOPT_HTTPHEADER=>['apikey: '.PUB,'Authorization: Bearer '.$token,'Prefer: count=exact'],CURLOPT_NOBODY=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>5,
 CURLOPT_HEADERFUNCTION=>function($c,$h)use(&$total){if(preg_match('~^Content-Range: [^/]+/(\d+)\s*$~i',trim($h),$m))$total=(int)$m[1];return strlen($h);}]);
 $ok=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
 return $ok!==false&&in_array($status,[200,206],true)?$total:null;
}
function supportInbox(){
 // Only this dedicated support mailbox. Never access the owner authentication inbox.
 $root=HOME.'/mail/chrisandandres.com/support';
 $dirs=[$root.'/new',$root.'/cur'];
 foreach($dirs as $dir)if(!is_dir($dir)||!is_readable($dir)||realpath($dir)!==$dir)return null;
 $out=['total'=>0,'unread'=>0,'week'=>0,'merch'=>0,'last'=>0,'limited'=>false];
 $cut=strtotime('today -6 days');$seen=[];
 try{
  foreach($dirs as $dir){
   foreach(new DirectoryIterator($dir) as $file){
    if($file->isDot()||$file->isLink()||!$file->isFile())continue;
    $name=$file->getFilename();
    if(!preg_match('/^\d{9,12}\./D',$name))continue;
    $id=explode(':2,',$name,2)[0];if(isset($seen[$id]))continue;$seen[$id]=true;
    if(count($seen)>10000){$out['limited']=true;break 2;}
    $out['total']++;
    $flags=explode(':2,',$name,2)[1]??'';
    if(!str_contains($flags,'S'))$out['unread']++;
    $time=(int)explode('.',$name,2)[0];if($time>$cut&&$time<=time()+300)$out['week']++;
    if($time<=time()+300)$out['last']=max($out['last'],$time);
    // Read only the subject header for category counts; never return sender, subject, or body.
    $f=@fopen($file->getPathname(),'rb');if(!$f){$out['limited']=true;continue;}
    $subject='';$found=false;$bytes=0;
    while(!feof($f)&&$bytes<16384){
     $line=fgets($f,2048);if($line===false)break;$bytes+=strlen($line);
     if(trim($line)==='')break;
     if($found){if(preg_match('/^[ \t]/',$line)){$subject.=' '.trim($line);continue;}break;}
     if(stripos($line,'Subject:')===0){$subject=trim(substr($line,8));$found=true;}
    }
    fclose($f);
    if(function_exists('iconv_mime_decode')){$decoded=@iconv_mime_decode($subject,ICONV_MIME_DECODE_CONTINUE_ON_ERROR,'UTF-8');if($decoded!==false)$subject=$decoded;}
    if(preg_match('/^\s*(?:re:\s*)?two eras\b/iu',$subject))$out['merch']++;
   }
  }
 }catch(Throwable $e){return null;}
 return $out;
}
function engagement(){
 $start=rawurlencode(date(DATE_ATOM,strtotime('today -6 days')));
 return ['inbox'=>supportInbox(),'newsletter'=>[
  'active'=>ownerCount('chrisandandres_subscribers','status=eq.subscribed'),
  'total'=>ownerCount('chrisandandres_subscribers'),
  'week'=>ownerCount('chrisandandres_subscribers','created_at=gte.'.$start)
 ],'shopClicks'=>ownerCount('chrisandandres_shop_clicks','clicked_at=gte.'.$start)];
}

function validGA($d){
 if(!is_array($d)||($d['property']??null)!=='571064712'||!is_int($d['time']??null)||abs(time()-$d['time'])>900)return false;
 foreach(['today','week'] as $k){
  foreach(['users','visits','views'] as $n)if(!is_int($d[$k][$n]??null)||$d[$k][$n]<0)return false;
  foreach(['sources','pages','days'] as $n){
   $a=$d[$k][$n]??null;if(!is_array($a)||count($a)>12)return false;
   foreach($a as $row)if(!is_string($row[0]??null)||strlen($row[0])>180||!is_int($row[1]??null)||$row[1]<0)return false;
  }
 }
 return is_int($d['active']??null)&&$d['active']>=0;
}
if(($_SERVER['HTTPS']??'')!=='on'&&($_SERVER['SERVER_PORT']??0)!=443)reply(['error'=>'Use HTTPS.'],403);
if($_SERVER['REQUEST_METHOD']==='POST'){
 umask(0077);
 $keyfile=DIRDATA.'/writer';$datafile=DIRDATA.'/google.json';
 $action=$_GET['do']??'';
 if($action==='sync'){
  $key=@file_get_contents($keyfile);
  if(!$key||!hash_equals($key,$_SERVER['HTTP_X_REPORT_KEY']??''))reply([],403);
  $raw=file_get_contents('php://input',false,null,0,32769);
  if(strlen($raw)>32768||!validGA(json_decode($raw,true)))reply([],422);
  $tmp=tempnam(DIRDATA,'sync');
  if(!$tmp||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$datafile))reply([],500);
  reply(['saved'=>true]);
 }
 owner();
 if($action==='setup'){
  if(!is_dir(DIRDATA)&&!@mkdir(DIRDATA,0700))reply(['error'=>'Private storage unavailable.'],503);
  if(!file_exists($keyfile)&&($f=@fopen($keyfile,'x'))){fwrite($f,bin2hex(random_bytes(32)));fclose($f);}
  $key=@file_get_contents($keyfile);if(strlen((string)$key)!==64)reply(['error'=>'Cannot initialize Google sync.'],503);
  reply(['key'=>$key]);
 }
 reply(serverData()+['ga'=>json_decode(@file_get_contents($datafile)?:'null',true),'engagement'=>engagement()]);
}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Owner dashboard · Chris & Andrés</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f7f4ee;color:#30233c;font:15px/1.5 system-ui,sans-serif}main{width:min(1100px,92%);margin:auto;padding-bottom:60px}header,.line,nav{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}header{padding:22px 0;border-bottom:1px solid #d9d3cf}b.brand{font: bold 23px Georgia}i{color:#cd5146}h1,h2,h3,p{margin:0}h1{font:clamp(36px,5vw,56px) Georgia;letter-spacing:-2px}h2{font:28px Georgia}h3{font-size:16px;margin-bottom:12px}p,small{color:#675f6c}small{font-size:13px}section{margin:28px 0}.panel,article,details{background:#fffefa;border:1px solid #e3ddd5;border-radius:19px;padding:22px;min-width:0}button,select,input{font:inherit;border:1px solid #d8d1ca;padding:10px 15px;border-radius:12px;color:inherit;background:white;max-width:100%}button,select{cursor:pointer}button:hover{border-color:#be5048}button.primary,button[aria-pressed=true]{background:#382743;color:white;border-color:#382743}button:disabled{opacity:.6}.grid,.cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:15px}.cards{grid-template-columns:repeat(4,minmax(0,1fr))}.cards b{display:block;font-size:clamp(25px,4vw,38px);letter-spacing:-1px}.cards article:first-child{background:#382743;color:white}.cards article:first-child small{color:#ffe1d7}.row{margin:12px 0;overflow-wrap:anywhere}.bar{height:6px;background:#f3eee8;border-radius:6px;margin-top:5px}.bar div{height:100%;border-radius:6px;background:#ce6053}.server .bar div{background:#378277}.chart{display:flex;align-items:end;gap:3%;height:165px}.col{flex:1;text-align:center;font-size:12px}.col div{background:#dd7466;border-radius:6px 6px 2px 2px;margin:5px auto;max-width:64px}.server .col div{background:#398077}.pill{background:#e1eee7;color:#21594c;padding:6px 12px;border-radius:16px;font-size:13px}.warn{background:#ffecd3;color:#884112}.intro{margin:36px 0 25px}.intro p{margin-top:6px}.empty{margin-top:14px}summary{cursor:pointer;font-weight:600}details{margin-top:15px}li{margin:9px 0}a{color:#853832}#engagement .cards{grid-template-columns:repeat(2,minmax(0,1fr))}#engagement .cards article{padding:12px;border-radius:12px}#engagement .cards b{font-size:clamp(21px,3vw,28px)}#login{max-width:450px;margin:11vh auto}#login>*{margin-bottom:15px;width:100%}#login input{text-align:center}#err{color:#973c30;margin-top:12px}nav{gap:6px}footer{margin-top:24px} [hidden]{display:none!important}
@media(max-width:700px){.cards{grid-template-columns:1fr 1fr}.grid{grid-template-columns:1fr}article,.panel,details{padding:15px}.line{gap:8px}.cards,.grid{gap:9px}button,select{font-size:14px;padding:10px}h2{font-size:24px}}
</style>
<main><header><b class="brand">Chris <i>&amp;</i> Andrés</b><nav id="actions" hidden><button id="refresh" class="primary">↻ Refresh</button><button id="logout">Sign out</button></nav></header>
<p role="alert" id="err"></p>
<form class="panel" id="login" method="post">
<small>CHRISANDANDRES.COM · OWNER ACCESS</small>
<h1>Owner command center</h1>
<label for="account">Owner email</label>
<input id="account" type="email" autocomplete="username" value="<?=OWNER?>" readonly>
<label for="password">Chris &amp; Andrés account password</label>
<input id="password" type="password" autocomplete="current-password" required>
<button class="primary" type="submit" id="verify">Sign in</button>
<p>Use your existing Chris &amp; Andrés site password.</p>
</form>
<div id="dashboard" hidden><div class="intro"><h1>Owner command center</h1><p id="checked"></p></div>
<section id="activity"><div class="line"><h2>Messages &amp; community</h2><span class="pill">Private · owner only</span></div><div id="engagement"></div></section><section><div class="line"><h2>Google Analytics</h2><nav><button id="today" aria-pressed="true">Today</button><button id="week" aria-pressed="false">Last 7 days</button></nav></div>
<div id="google"></div>
<details id="setup"><summary>Connect Google Analytics</summary>
<p>One-time setup for property 571064712. The script sends summary counts every 15 minutes. Keep your script private because it contains a write-only key.</p>
<ol><li><button id="copy">Copy my Google script</button> <span id="copied" role="status"></span></li>
<li>Open <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener">a new Google Apps Script project</a> with your Analytics account. Replace all starter code with the copied script and save.</li>
<li>Click <b>+</b> beside Services, select <b>Google Analytics Data API</b> (AnalyticsData), and click Add.</li>
<li>Select <b>installTraffic</b>, click Run and review Google's permissions. Return here and press Refresh after it finishes.</li></ol>
<p>To stop syncing, run removeTraffic in that project. The last snapshot stays visible with its timestamp.</p></details></section>
<section class="server"><div class="line"><h2>Namecheap · access logs</h2><select id="protocol" aria-label="Access log protocol"></select></div><div id="logs"></div></section>
<section class="server"><div class="line"><h2>Namecheap · AWStats</h2><select id="month" aria-label="AWStats report month and protocol"></select></div><div id="stats"></div></section>
<footer><small>Google counts tagged activity. Server logs also include files, crawlers and requests without analytics consent. AWStats uses its own visitor estimates and server dates. Compare trends across sources without adding them together.</small></footer></div></main>
<script type="text/plain" id="template">
const endpoint='https://chrisandandres.com/traffic.php?do=sync';
const writer='__KEY__';
const property='571064712';
function installTraffic(){
  sendTraffic();
  removeTraffic();
  ScriptApp.newTrigger('sendTraffic').timeBased().everyMinutes(15).create();
}
function removeTraffic(){
  ScriptApp.getProjectTriggers().filter(t=>t.getHandlerFunction()==='sendTraffic').forEach(t=>ScriptApp.deleteTrigger(t));
}
function sendTraffic(){
  const id='properties/'+property;
  function period(startDate){
    function run(names,dimension){
      const request={dateRanges:[{startDate,endDate:'today'}],metrics:names.map(name=>({name}))};
      if(dimension){
        request.dimensions=[{name:dimension}];
        request.orderBys=dimension==='date'?[{dimension:{dimensionName:dimension}}]:[{metric:{metricName:names[0]},desc:true}];
        request.limit='8';
      }
      return AnalyticsData.Properties.runReport(request,id).rows||[];
    }
    const totals=run(['activeUsers','sessions','screenPageViews'])[0];
    const [users,visits,views]=totals?totals.metricValues.map(m=>Number(m.value)):[0,0,0];
    function rows(metric,dimension){
      return run([metric],dimension).map(r=>[r.dimensionValues[0].value.slice(0,45),Number(r.metricValues[0].value)]);
    }
    return {users,visits,views,sources:rows('sessions','sessionSourceMedium'),pages:rows('screenPageViews','pagePath'),days:rows('sessions','date')};
  }
  const live=AnalyticsData.Properties.runRealtimeReport({metrics:[{name:'activeUsers'}]},id);
  const active=Number(live.rows?.[0]?.metricValues[0].value||0);
  const data={property,active,today:period('today'),week:period('6daysAgo'),time:Math.floor(Date.now()/1000)};
  const response=UrlFetchApp.fetch(endpoint,{method:'post',headers:{'X-Report-Key':writer},contentType:'application/json',payload:JSON.stringify(data),followRedirects:false});
  if(response.getResponseCode()!==200||JSON.parse(response.getContentText()).saved!==true)throw Error('Dashboard did not confirm receipt');
}
</script>
<script>
const $=id=>document.getElementById(id),base='<?=PROJECT?>/auth/v1/',key='<?=PUB?>',email='<?=OWNER?>';
let period='today',data,session,loading=false;
const esc=v=>String(v).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;');
const fmt=n=>n==null?'—':Number(n).toLocaleString('en-US');
const stamp=t=>t?new Date(t*1000).toLocaleString('en-US',{timeZone:'America/Los_Angeles',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'})+' PT':'Unknown';
const md=d=>Number(d.slice(4,6))+'/'+Number(d.slice(6,8));
function cards(map){return '<div class="cards">'+Object.entries(map).map(([k,v])=>'<article><small>'+k+'</small><b>'+fmt(v)+'</b></article>').join('')+'</div>'}
function list(title,rows){
 const max=Math.max(1,...rows.map(r=>r[1]));
 return '<article><h3>'+title+'</h3>'+(rows.map(([n,v])=>'<div class="row"><div class="line"><span>'+esc(n)+'</span><b>'+fmt(v)+'</b></div><div class="bar"><div style="width:'+100*v/max+'%"></div></div></div>').join('')||'<p>No results reported.</p>')+'</article>';
}
function chart(title,rows){
 const max=Math.max(1,...rows.map(r=>r[1]));
 return '<article class="empty"><h3>'+title+'</h3><div class="chart">'+rows.slice(-7).map(([d,v])=>'<div class="col">'+fmt(v)+'<div style="height:'+Math.round(108*v/max)+'px"></div>'+esc(md(d))+'</div>').join('')+'</div></article>';
}
const empty=s=>'<article class="empty"><p>'+s+'</p></article>';
function engagement(){
 const e=data.engagement||{},m=e.inbox,n=e.newsletter||{};
 $('engagement').innerHTML='<div class="grid"><article><h3>Support inbox</h3><small>support@chrisandandres.com · Current Inbox only</small>'+
 (m?cards({'Unread':m.unread,'Inbox messages':m.total,'Received · 7 days':m.week,'Two Eras subjects':m.merch})+'<p class="row">Latest delivery '+stamp(m.last)+(m.limited?' · Partial count or unreadable header':'')+'. Includes general mail and possible spam; excludes moved or deleted messages.</p>':'<p class="row">Mailbox data is not readable from this server. No count is reported.</p>')+
 '<p><a href="https://webmail.chrisandandres.com/" target="_blank" rel="noopener noreferrer">Open webmail</a></p></article>'+
 '<article><h3>Newsletter · Chris &amp; Andrés + Vegan Life Together</h3><small>Shared list · live Supabase records</small>'+cards({'Active subscribers':n.active,'New records · 7 days':n.week,'Total records':n.total})+
 '<p class="row"><a href="/newsletter-admin.html">Manage subscribers &amp; campaigns</a></p></article></div>'+
 '<div class="grid"><article><h3>Shopping interest</h3>'+cards({'Vegan shop clicks · 7 days':e.shopClicks})+'<p class="row">Outbound retailer clicks are not sales. Two Eras email inquiries are counted in the support inbox.</p></article>'+
 '<article><h3>Contributions &amp; orders</h3><p>PayPal completed payments are not connected yet. Two Eras is a collection preview without checkout. No revenue estimates are shown.</p></article></div>'+
 '<p class="row"><a href="/two-eras/">Two Eras</a> · <a href="/videos/">Video library</a> · <a href="/support/">Support page</a></p>';
}

function google(){
 for(const k of ['week','today'])$(k).setAttribute('aria-pressed',String(k===period));
 const g=data.ga;
 if(!g){$('google').innerHTML=empty('Waiting for the first Google report. Use the connection steps below.');return}
 const d=g[period],late=data.checked-g.time>1800;
 $('google').innerHTML='<p class="row"><span class="pill '+(late?'warn':'')+'">'+(late?'Delayed · ':'')+'Synced '+stamp(g.time)+'</span> &nbsp; Property time zone · includes today</p>'+
 cards({'Active users':d.users,'Sessions':d.visits,'Page views':d.views,'Active · 30 min at sync':g.active})+
 (period==='week'&&d.days.length?chart('Daily sessions · reported dates',d.days):'')+
 '<div class="grid">'+list('Sessions by source',d.sources)+list('Views by page',d.pages)+'</div>';
}
function options(id,map){
 const el=$(id),old=el.value;el.replaceChildren(...Object.keys(map).filter(k=>map[k]).map(k=>new Option(k,k)));el.hidden=!el.length;if(map[old])el.value=old;
}
function missing(kind){
 const d=data.diagnostics||{},raw=kind==='logs';
 const title=raw?'No readable access log. ':'No AWStats data. ';
 const mapping=d.linked?'A linked name was detected. ':'No linked name was confirmed. ';
 if(!raw&&d.unparsed)return empty(title+'A report file exists but has no recognized daily records. Check the last update in cPanel → Metrics → AWStats.');
 if(raw?d.logFound:d.statsFound)return empty(title+'The file exists but could not be opened. Ask Namecheap to check account read access.');
 if(!(raw?d.logsDir:d.statsDir))return empty(title+'PHP cannot see a readable report directory. Check cPanel → Metrics → '+(raw?'Raw Access':'AWStats')+' for this site. '+mapping);
 return empty(title+'The folder is readable but there is no matching '+(raw?'domain log':'report for this or last month')+'. '+mapping+'Check the linked domain in cPanel → Metrics → AWStats.');
}
function logs(){
 const l=data.logs[$('protocol').value];
 $('logs').innerHTML=l?'<p class="row">'+esc(l.host||'chrisandandres.com')+' · Last 30 minutes · latest log entry '+stamp(l.last)+(l.limited?' · Limited to the last 4 MB':'')+'</p>'+
 cards({'Page requests':l.pages,'All requests':l.hits,'Likely bot requests':l.bots,'Other requests':l.hits-l.pages-l.bots})+
 '<div class="grid">'+list('Requested pages',Object.entries(l.paths))+list('Referring sites',Object.entries(l.refs))+'</div><p class="row">Dashboard requests excluded. Page counts cover successful HTML-like GETs after filtering common bot names. Log rotation, buffering and unrecognized bots may affect counts.</p>':missing('logs');
}
function stats(){
 const d=data.stats[$('month').value];
 if(!d){$('stats').innerHTML=missing('stats');return}
 const days=d.days.slice().sort((a,b)=>a[0].localeCompare(b[0])),sum=i=>days.reduce((t,r)=>t+r[i],0);
 $('stats').innerHTML='<p class="row">'+esc(d.host||'chrisandandres.com')+' · Report file updated '+stamp(d.fileTime)+' · Monthly totals</p>'+cards({'Unique visitors':d.TotalUnique,'Visits':d.TotalVisits??sum(1),'Pages':sum(2),'Hits':sum(3)})+chart('Visits · latest reported dates',days)+
 '<details><summary>Daily visits, pages and hits</summary>'+days.reverse().map(([day,v,p,h])=>'<div class="line row"><b>'+esc(md(day))+'</b><span>'+fmt(v)+' visits · '+fmt(p)+' pages · '+fmt(h)+' hits</span></div>').join('')+'</details>';
}
async function auth(path,body){
 const r=await fetch(base+path,{method:'POST',headers:{apikey:key,'Content-Type':'application/json'},body:JSON.stringify(body)});
 if(!r.ok){
  if(r.status===429)throw Error('Too many attempts. Please wait before trying again.');
  if(r.status>=500)throw Error('Sign-in service unavailable. Try again shortly.');
  if(path.includes('refresh_token')){clearSession();throw Error('Session expired. Please sign in.')}
  throw Error('Could not sign in. Check your Chris & Andrés password.');
 }
 return r.json();
}
function save(s){session=s;sessionStorage.setItem('caTraffic',JSON.stringify(s))}
function clearSession(){sessionStorage.removeItem('caTraffic');$('login').hidden=false;$('dashboard').hidden=$('actions').hidden=true;session=null}
function reset(){clearSession();location.reload()}
async function request(action){
 if(!session)throw Error('Sign in first.');
 if(Date.now()/1000>session.expires_at-90)save(await auth('token?grant_type=refresh_token',{refresh_token:session.refresh_token}));
 const r=await fetch('?do='+action,{method:'POST',headers:{'X-Owner-Token':session.access_token},cache:'no-store'});
 if([401,403].includes(r.status))clearSession();
 const result=await r.json();if(!r.ok)throw Error(result.error||'Report unavailable.');return result;
}
async function refresh(){
 if(loading||!session)return;loading=true;$('refresh').disabled=true;
 try{
  data=await request('read');$('err').textContent='';
  options('protocol',data.logs);options('month',data.stats);engagement();google();logs();stats();
  $('checked').textContent='chrisandandres.com · Checked '+stamp(data.checked)+' · Checks every 5 minutes while open';
  $('login').hidden=true;$('dashboard').hidden=$('actions').hidden=false;
 }catch(e){$('err').textContent='Could not refresh. '+e.message+' Any displayed data is from the previous check.'}
 finally{loading=false;$('refresh').disabled=false}
}
function bind(id,fn){$(id).onclick=async()=>{$(id).disabled=true;$('err').textContent='';try{await fn()}catch(e){$('err').textContent=e.message}finally{$(id).disabled=false}}}
$('login').onsubmit=async event=>{
 event.preventDefault();
 if($('verify').disabled)return;
 $('verify').disabled=true;$('err').textContent='';
 try{
  const s=await auth('token?grant_type=password',{email,password:$('password').value});
  $('password').value='';
  if(!s.access_token||s.user?.email?.toLowerCase()!==email)throw Error('Owner sign-in required.');
  save(s);await refresh();
 }catch(e){$('err').textContent=e.message}
 finally{$('verify').disabled=false}
};
bind('copy',async()=>{const task=request('setup').then(r=>$('template').textContent.replace('__KEY__',r.key));
 if(window.ClipboardItem&&navigator.clipboard.write)await navigator.clipboard.write([new ClipboardItem({'text/plain':task.then(t=>new Blob([t],{type:'text/plain'}))})]);else await navigator.clipboard.writeText(await task);
 $('copied').textContent='Copied. Paste only into your private Google project.'});
$('logout').onclick=async()=>{try{await fetch(base+'logout?scope=local',{method:'POST',headers:{apikey:key,Authorization:'Bearer '+session.access_token}})}finally{reset()}};
$('refresh').onclick=refresh;$('protocol').onchange=logs;$('month').onchange=stats;
for(const p of ['today','week'])$(p).onclick=()=>{period=p;google()};
session=JSON.parse(sessionStorage.getItem('caTraffic')||'null');refresh();
setInterval(()=>{if(!document.hidden)refresh()},300000);
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&session)refresh()});
</script></html>
