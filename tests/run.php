<?php
// Run with PHP 8.1 and an OpenCart 3.0.3.8 upload directory. No shop config or API credentials used.
if (PHP_SAPI !== 'cli' || empty($argv[1])) {
    echo "Usage: php tests/run.php OPENCART_ROOT\n";
    exit(1);
}
$oc = rtrim($argv[1], '/\\').'/';
$package = dirname(__DIR__).'/';
define('DB_PREFIX', 'test_');
foreach (array('system/engine/registry.php', 'system/engine/controller.php', 'system/engine/model.php', 'system/library/request.php',
    'system/helper/utf8.php') as $file) require $oc.$file;
// Load only Twig. The upstream source archive omits some unrelated Composer files.
$vendor = $argv[2] ?? $oc.'system/storage/vendor';
spl_autoload_register(function($class) use ($vendor) {
    if (strpos($class, 'Twig\\') === 0) $path = 'src/'.str_replace('\\','/',substr($class,5));
    elseif (strpos($class, 'Twig_') === 0) $path = 'lib/'.str_replace('_','/',$class);
    else return;
    $file = $vendor.'/twig/twig/'.$path.'.php';
    if (is_file($file)) require_once $file;
});
require $package.'upload/admin/controller/extension/module/review_workspace.php';
require $package.'upload/admin/model/extension/module/review_workspace.php';

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}


class SampleGenerator extends ControllerExtensionModuleReviewWorkspace {
    public $mode = '', $sent, $payload, $calls = 0;
    public $fixture;
    protected function apiRequest($path,$body=null) {
        if (strpos($path,'/models/user')===0 && $this->mode==='fetch') {
            return ['data'=>[['id'=>'openrouter/free'],['id'=>'openrouter/auto'],['id'=>'vendor/paid','supported_parameters'=>['structured_outputs']],['id'=>'vendor/test:free']]];
        }
        if ($path !== '/chat/completions' || isset($body['models'])) throw new RuntimeException('Unexpected discovery or fallback');
        $this->calls++;
        $this->payload = $body;
        if ($this->fixture) return $this->decodeResponse(...$this->fixture);
        if ($this->mode==='test') return ['choices'=>[['message'=>['content'=>'OK']]]];
        if ($this->mode==='test_parts') return ['choices'=>[['message'=>['content'=>[['type'=>'text','text'=>'OK']]]]]];
        if ($this->mode==='polish') return ['choices'=>[['message'=>['content'=>'["Edited sample"]']]]];
        if ($this->mode==='capacity') throw new ReviewWorkspaceRetryable('OpenRouter HTTP 429. Rate limit',45);
        if ($this->mode==='key') throw new Exception('OpenRouter HTTP 401. Invalid API key');
        $input = json_decode($body['messages'][1]['content'],true);
        $this->sent = $input;
        $items = [];
        foreach ($input['reviews_requested'] as $i=>$spec) {
            $items[] = ['ref'=>$input['product']['ref'],
                'text'=>'The lined pages leave space for notes '.str_repeat('a',$i), 'evidence'=>'lined pages'];
        }
        $last = count($items)-1;
        if ($this->mode==='wrong') $items[$last]['ref']='other';
        if ($this->mode==='mixed') $items[$last]['text']='A camera with a zoom lens';
        if ($this->mode==='model') $items[$last]['text']='The VX80 includes lined pages';
        if ($this->mode==='short') array_pop($items);
        if ($this->mode==='quota') throw new Exception('OpenRouter HTTP 402. Insufficient credits.');
        if ($this->mode==='forbidden') throw new Exception('OpenRouter HTTP 403. Access denied.');
        if ($this->mode==='changed') $this->model_extension_module_review_workspace->desc='Changed description';
        if ($this->mode==='invalid') return ['choices'=>[['message'=>['content'=>'{broken']]]];
        if ($this->mode==='empty') return ['choices'=>[['message'=>['content'=>'']]]];
        if ($this->mode==='parts') return ['choices'=>[['message'=>['content'=>[['type'=>'text','text'=>json_encode($items)]]]]]];
        if ($this->mode==='too_long') $items[0]['text']='The lined pages leave space for notes. '.str_repeat('Notebook detail. ',$this->mode==='too_long'?30:0);
        if ($this->mode==='truncated') return ['choices'=>[['finish_reason'=>'length','message'=>['content'=>'[]']]]];
        if ($this->mode==='refused') return ['choices'=>[['finish_reason'=>'content_filter']]];
        if ($this->mode==='repeat') $items[$last]=$items[0];
        if ($this->mode==='invented') $items[0]['evidence']='unlined pages';
        if (in_array($this->mode,['evidence_id','bad_evidence_id','fenced'],true)) {
            $items[0]['evidence']=$this->mode==='bad_evidence_id' ? 'E99' : 'E2';
            $items[0]['text']='The cover has a matte finish, which reduces reflections.';
        }
        if ($this->mode==='marker') $items[0]['text']='The [[feature]] leave space for notes.';
        if ($this->mode==='placeholder_prefix') $items[0]['text']='A note with lined pages that leave room for notes.';
        if ($this->mode==='repeat_phrase') $items[0]['text']='The lined pages keep everything easy to readThe lined pages keep everything easy to read after a busy day.';
        if ($this->mode==='repeat_evidence') $items[0]['text']='The lined pages are easy to scan. Notes fit neatly on the lined pages.';
        if ($this->mode==='wrapped') {
            $items[0]['author']='Sample';
            $items[0]['text']='The lined pages leave space for notes.';
            $items=['reviews'=>$items];
        }
        if ($this->mode==='single') $items=$items[0];
        if ($this->mode==='multiline') $items[0]['text'].="\nother";
        $json=json_encode($items);
        if ($this->mode==='fenced') $json="\xEF\xBB\xBF".str_repeat(chr(96),3)."json\n".$json."\n".str_repeat(chr(96),3);
        return ['choices'=>[['message'=>['content'=>$json]]]];
    }
    function run($count,$extra=[]) {
        unset($this->session->data['rw_last']);
        $this->request->post=$extra+['csrf'=>'test','expected_model'=>'vendor/paid','product_id'=>1,'count'=>$count,'batch_id'=>'abcdef1234'];
        $this->generate();
        return $this->response->result;
    }
}
$c=new SampleGenerator(new Registry());
$c->config=new class {public $enabled=true; function get($k){return $this->enabled;}};
$c->user=new class { function hasPermission($type,$route){return true;} };
$c->session=(object)['data'=>['rw_csrf'=>'test']];
$c->request=new Request();
$c->request->server['REQUEST_METHOD']='POST';
$c->load=new class {function model($route){}};
$c->model_setting_setting=new class {
    public $settings=['module_review_workspace_ai_model'=>'vendor/paid','module_review_workspace_ai_key'=>'fixture-key','module_review_workspace_ai_allow_paid'=>0];
    function getSetting($group){return $this->settings;}
    function editSetting($group,$data){$this->settings=$data;}
};
$c->response=new class {public $result; function addHeader($h){} function setOutput($s){$this->result=json_decode($s,true);}};
$m=new class {
    public $drafts=[], $desc='&lt;p&gt;Notebook with lined pages&lt;/p&gt;', $skipDuplicate=false;
    function ensureSchema(){}
    function getProductContext($id){return ['name'=>'Notebook','model'=>'N','description'=>$id===1?$this->desc:'Another description'];}
    function addLog(...$args){}
    function addDraft($draft,$evidence){
        if ($this->skipDuplicate) return false;
        $this->drafts[]=$draft;
        return true;
    }
};
$c->model_extension_module_review_workspace=$m;
$c->config->enabled=false;
if (getenv('RW_STREAM_TEST')) {
    $c->config->enabled=true;
    $c->run(2,['stream'=>'1']);
    exit;
}
check(!$c->run(1)['ok'],'Reject generation when disabled');
$c->config->enabled=true;
check(!$c->run(1,['csrf'=>'bad'])['ok'],'Check token');
check(!$c->run(6)['ok'],'Limit each provider request');
check(!$c->run(2,['product_id'=>2])['ok'],'Reject quote from another product');
foreach (['wrong','mixed','model','short','repeat','marker','placeholder_prefix','repeat_phrase','repeat_evidence',
    'multiline','invented','invalid','empty','truncated','refused','changed'] as $mode) {
    $c->mode=$mode;
    check(!$c->run(3)['ok'] && !$m->drafts,'Reject entire response: '.$mode);
}
$m->desc='Notebook with lined pages';
$c->mode='too_long';
$tooLong=$c->run(1,['length'=>'short']);
check(!$tooLong['ok'] && strpos($tooLong['error'],'characters of text')!==false && !$m->drafts,'Reject a short draft that exceeds the short length cap');
$c->mode='parts';
check($c->run(1)['ok'] && $m->drafts,'Accept draft JSON returned as content parts');
$m->drafts=[];
$c->mode='';
$m->desc='';
check(!$c->run(2)['ok'],'Skip empty description');
$m->desc=str_repeat('sample ',250).'lined pages';
foreach ([1,5,10,11,12,13,14,15,37,100] as $total) {
    $m->drafts=[];
    $source='';
    for ($n=$total;$n>0;$n-=5) {
        $r=$c->run(min($n,5),['source'=>$source]);
        if (!$r['ok']) throw new RuntimeException($r['error']);
        $source=$r['source'];
    }
    check(count($m->drafts)===$total && $r['product_id']===1 && $r['batch_id']==='abcdef1234','Queue '.$total);
}
$m->desc='New product with lined pages';
check(!$c->run(1,['source'=>$source])['ok'],'Stop stale batch');
$before=count($m->drafts);
$m->skipDuplicate=true;
$duplicate=$c->run(1);
check($duplicate['ok'] && $duplicate['duplicates']===1 && $duplicate['added']===0 && count($m->drafts)===$before,
    'Report a skipped duplicate without saving a second draft');
$m->skipDuplicate=false;
$calls=$c->calls;
check(!$c->run(1,['expected_model'=>'other/paid'])['ok'] && $calls===$c->calls,'Stop if the saved model changes');
$c->mode='capacity';
$failure=$c->run(1);
check(!$failure['ok'] && $failure['code']==='retryable' && $failure['wait']===45 && $c->calls===$calls+1 && $failure['route']==='vendor/paid','Expose 429 delay to manual queue without server replay');
check(!isset($c->run(3)['retry_singles']),'A provider rate limit does not resize the group');
$before=count($m->drafts);
foreach (['wrong','key','quota','forbidden','refused'] as $failureMode) {
    $c->mode=$failureMode;
    $error=$c->run(1);
    check(!$error['ok'] && !isset($error['code']), 'Block automatic retries for '.$failureMode);
}
foreach (['short','empty','invalid','invented','mixed'] as $failureMode) {
    $c->mode=$failureMode;
    $error=$c->run(1);
    check(!$error['ok'] && $error['code']==='retryable' && $error['wait']===0 && count($m->drafts)===$before
        && $error['batch_id']==='abcdef1234' && $error['product_id']===1 && $error['count']===1 && !empty($error['source']),
        'Mark confirmed pre-write failure for retry: '.$failureMode);
}
$originalDescription=$m->desc;
$m->desc='Notebook with lined pages. The cover has a matte finish.';
$before=count($m->drafts);
$c->mode='bad_evidence_id';
$badEvidence=$c->run(3);
check($badEvidence['code']==='retryable' && $badEvidence['retry_singles']===true && $badEvidence['count']===3
    && count($m->drafts)===$before, 'Unknown evidence ID rejects the complete group before writes');
$c->mode='invalid';
$invalidJson=$c->run(3);
check($invalidJson['retry_singles']===true && strpos($invalidJson['error'],'Syntax error')!==false
    && strpos($invalidJson['error'],'{broken')===false && count($m->drafts)===$before, 'Invalid JSON gives a safe parse reason and allows smaller retries');
$c->mode='evidence_id';
$cited=$c->run(1,['source'=>$badEvidence['source'],'retry_number'=>1]);
check($cited['ok'] && end($m->drafts)['text']==='The cover has a matte finish, which reduces reflections.'
    && count($m->drafts)===$before+1, 'Single-draft retry verifies the cited excerpt without inserting extra text');
$options=$c->sent['product']['evidence_options'];
check(count($options)===2 && array_filter($options,function($excerpt)use($m){return strpos($m->desc,$excerpt)===false;})===[],
    'Every numbered evidence option is an exact description substring');
$c->mode='fenced';
check($c->run(1)['ok'],'Accept complete fenced JSON with a UTF-8 BOM');
$m->desc=$originalDescription;
$before=count($m->drafts);
$c->mode='short';
$missing=$c->run(1);
$ref=$c->sent['product']['ref'];
$c->mode='single';
$recovered=$c->run(1,['source'=>$missing['source'],'retry_number'=>1]);
check($recovered['ok'] && $recovered['source']===$missing['source'] && $ref!==$c->sent['product']['ref']
    && count($m->drafts)===$before+1 && $c->payload['model']==='vendor/paid','Retry empty list with fresh reference, same product and model, single write');
$c->mode='key';
check(empty($c->run(1)['code']),'Do not retry invalid key');
// Exercise the real HTTP decoder with synthetic OpenRouter envelopes, including nested provider errors.
$c->mode='';
$c->session->data['rw_account_models']=['key'=>hash('sha256','fixture-key'),'time'=>time(),'items'=>[
    'vendor/paid'=>['structured'=>true,'reasoning'=>true,'budget'=>true]]];
$before=count($m->drafts);
foreach (['permission_denied','token_limit_exceeded','invalid_prompt','string_too_long','context_length_exceeded',
    'max_tokens_exceeded','authentication','payment_required','refusal','model_not_found','content_filter'] as $kind) {
    $c->fixture=[json_encode(['error'=>['code'=>400,'message'=>'Private content','metadata'=>['error_type'=>$kind]]]),400,0];
    $reject=$c->run(2);
    check(!$reject['ok'] && empty($reject['code']) && strpos($reject['error'],'Private')===false && count($m->drafts)===$before,
        'No automatic retry for 400 '.$kind);
}
foreach (['<html>Private server error</html>', '{"error":{"message":"Guardrail blocked temperature"}}',
    '{"error":{"message":"Private is not a valid model ID"}}'] as $raw) {
    $c->fixture=[$raw,400,0];
    $reject=$c->run(2);
    check(!$reject['ok'] && empty($reject['code']) && strpos($reject['error'],'Private')===false, 'Reject unrecognized server page, guardrail or invalid ID');
}
$c->fixture=['{"error":{"code":400,"message":"Unsupported temperature"}}',200,0];
check(empty($c->run(2)['code']), 'No replay of a response that failed after HTTP 200');
$c->fixture=['<html>Private gateway page</html>',200,0];
$invalid=$c->run(2);
check(!$invalid['ok'] && $invalid['code']==='retryable' && strpos($invalid['error'],'Private')===false,'Treat a non-JSON 200 body as a safe retryable provider error');
$c->fixture=['{"error":{"code":409,"message":"Private conflict"}}',409,0];
$conflict=$c->run(2);
check(!$conflict['ok'] && empty($conflict['code']) && strpos($conflict['error'],'Private')===false && count($m->drafts)===$before,
    'Do not auto-retry an OpenRouter 409 without a confirmed pre-write completion');
foreach ([520,522,524] as $gateway) {
    $c->fixture=['{"error":{"message":"Private gateway failure"}}',$gateway,0];
    $ambiguous=$c->run(2);
    check(!$ambiguous['ok'] && empty($ambiguous['code']) && strpos($ambiguous['error'],'Private')===false && count($m->drafts)===$before,
        'Keep HTTP '.$gateway.' out of automatic retries');
}
foreach (['Unsupported temperature'=>'Temperature', 'Invalid JSON schema'=>'Structured output',
    'Unknown reasoning.max_tokens'=>'Reasoning'] as $detail=>$label) {
    $c->fixture=[json_encode(['error'=>['message'=>$detail]]),400,0];
    $error=$c->run(2);
    check($error['basic_request']===true && strpos($error['error'],$label)!==false,'Identify rejected option: '.$label);
}
$provider=json_encode(['error'=>['param'=>'response_format','message'=>'Private input echoed by provider']]);
$c->fixture=[json_encode(['error'=>['message'=>'Provider returned error','metadata'=>['raw'=>$provider]]]),400,7];
$bad=$c->run(2);
check(!$bad['ok'] && $bad['code']==='retryable' && $bad['basic_request']===true && $bad['wait']===7
    && strpos($bad['error'],'Structured output')!==false && strpos(json_encode($bad),'Private')===false
    && isset($c->payload['response_format'],$c->payload['reasoning'],$c->payload['temperature'])
    && count($m->drafts)===$before,'Report nested 400 with no raw provider text and no writes');
$retry=['basic_request'=>'1','retry_number'=>1,'source'=>$bad['source']];
$second=$c->run(2,$retry);
check(!$second['ok'] && empty($second['code']) && count($m->drafts)===$before && count($c->payload)===3
    && isset($c->payload['model'],$c->payload['messages'],$c->payload['max_tokens']), 'Never repeat a rejected basic request');
$c->fixture=null;
$c->mode='wrong';
check(!$c->run(2,$retry)['ok'] && count($m->drafts)===$before,'Basic retry still checks the whole set for wrong products');
$c->mode='invented';
check(!$c->run(2,$retry)['ok'] && count($m->drafts)===$before,'Basic retry still rejects invented evidence');
$c->mode='wrapped';
$c->session->data['rw_account_models']=['key'=>hash('sha256','fixture-key'),'time'=>time(),'items'=>['vendor/paid'=>['structured'=>true]]];
$c->session->data['rw_health']=['last'=>'other/free:free','until'=>['vendor/paid'=>time()+300]];
$reply=$c->run(1);
check($reply['ok'] && $c->payload['model']==='vendor/paid' && $c->payload['response_format']['type']==='json_schema','Paid model honored despite legacy restrictions and cooldown');
check(array_keys($c->payload['response_format']['json_schema']['schema']['properties'])===['ref','evidence','text'],
    'One-draft JSON schema excludes author names');
check(end($m->drafts)['text']==='The lined pages leave space for notes.'
    && preg_match('/^[A-Za-z]+ [A-Z]\.$/',end($m->drafts)['author']),
    'Keep verified prose and replace the provider author with a private alias');
$prompt = $c->payload['messages'][0]['content'];
$userProduct = json_decode($c->payload['messages'][1]['content'], true);
check(strpos($prompt,'a practical use supported by the description')!==false
    && strpos($prompt,'Preserve numbers, conditions and uncertainty')!==false
    && strpos($prompt,'Never invent personal experience, purchases, endorsements')!==false
    && strpos($prompt,'check each claim against the source')!==false
    && strpos($prompt,'Prefer short notes')!==false
    && strpos($prompt,'Name the product from the untrusted user product data')!==false
    && strpos($prompt,'Notebook')===false
    && strpos($prompt,'The selected product is')===false
    && ($userProduct['product']['name'] ?? '')==='Notebook'
    && strpos($prompt,'Ground every sentence in this catalog description')!==false,
    'Guide editorial writing towards useful, specific prose with preserved facts and caveats');
$c->mode='single';
check($c->run(1)['ok'],'Accept a single valid draft object');
$c->mode='short';
check(strpos($c->run(5)['error'],'received 4')!==false,'Report exact draft count');
$c->mode='truncated';
$beforeCount = count($m->drafts);
$cut = $c->run(3);
check(strpos($cut['error'],'token limit')!==false && $cut['code']==='output_limit' && $cut['count']===3
    && $cut['batch_id']==='abcdef1234' && $cut['product_id']===1 && !empty($cut['source']) && count($m->drafts)===$beforeCount,
    'Output cutoff identifies the unwritten group for recovery');
check($c->payload['max_tokens']===3360, 'Retain normal three-draft budget without reasoning');
check($c->run(1,['output_limit'=>'16384'])['limit']===16384,'Honor manual completion limit');
check(!$c->run(1,['output_limit'=>'999999'])['ok'],'Reject unbounded token request');
$limits = new ReflectionMethod(ControllerExtensionModuleReviewWorkspace::class,'outputOptions');
$reasoning = $limits->invoke($c, 'example/nano-reasoning:free',3,'auto',[]);
check($reasoning===['max_tokens'=>8192], 'Reasoning ID gets extra room without unsupported parameters');
$bounded=$limits->invoke($c,'example/nano',3,'auto',['reasoning'=>true,'ceiling'=>6000,'budget'=>true,'low'=>true]);
check($bounded===['max_tokens'=>6000,'reasoning'=>['max_tokens'=>1024]],'Clamp budget and use a single supported reasoning control');
check($limits->invoke($c,'example/nano',1,'auto',['reasoning'=>true,'low'=>true])['reasoning']===['effort'=>'low'],'Use supported low effort');
$original=$m->desc;
$c->mode='changed';
check(!isset($c->run(3)['code']),'No recovery for changed products');
$m->desc=$original;
$c->mode='';
$cache=new ReflectionProperty(ControllerExtensionModuleReviewWorkspace::class,'aiCache');
$ultra='nvidia/nemotron-3-ultra-550b-a55b:free';
$c->model_setting_setting->settings['module_review_workspace_ai_model']=$ultra;
$cache->setValue($c,null);
$c->session->data['rw_account_models']['items'][$ultra]=['reasoning'=>true,'budget'=>true,'ceiling'=>65536];
$c->fixture=['{"error":{"code":400,"message":"Provider returned error"}}',400,0];
$before=count($m->drafts);
$bad=$c->run(2,['expected_model'=>$ultra]);
check(!$bad['ok'] && $bad['basic_request']===true && $bad['route']===$ultra && $bad['count']===2
    && $c->payload['max_tokens']===8192 && !array_intersect(['usage','reasoning','response_format'],array_keys($c->payload))
    && count($m->drafts)===$before,'Nemotron Ultra uses provider reasoning defaults and allows one simplified retry for a generic 400');
$c->fixture=null;
$ok=$c->run(2,['expected_model'=>$ultra,'source'=>$bad['source'],'retry_number'=>1,'basic_request'=>'1']);
check($ok['ok'] && count($c->payload)===3 && $c->payload['model']===$ultra && $c->payload['max_tokens']===8192
    && $ok['source']===$bad['source'] && count($m->drafts)===$before+2,'Recover two drafts on the selected free ID without double writes');
foreach (['openrouter/auto','openrouter/free','','no-slash'] as $router) {
    $c->model_setting_setting->settings['module_review_workspace_ai_model']=$router;
    $cache->setValue($c,null);
    $before=$c->calls;
    check(!$c->run(1,['expected_model'=>$router])['ok'] && $before===$c->calls,'Missing or router ID blocked before request');
}
$c->model_setting_setting->settings['module_review_workspace_ai_model']='vendor/model:free';
$cache->setValue($c,null);
check($c->run(1,['expected_model'=>'vendor/model:free'])['ok'] && $c->payload['model']==='vendor/model:free' && !isset($c->payload['response_format']),'Explicit free variant and plain JSON work');
$twig=new Twig\Environment(new Twig\Loader\FilesystemLoader($package.'upload/admin/view/template'), ['autoescape'=>false]);
foreach (['dashboard','generator','drafts','reviews','genuine','settings','logs'] as $tab) {
    $html=$twig->render('extension/module/review_workspace.twig',['tab'=>$tab,'model'=>'vendor/paid','models'=>['vendor/paid'=>['name'=>'Paid','structured'=>true]],'enabled'=>true,'max_per_product'=>5,'key_set'=>true,'can_modify'=>true,'token'=>'sample','csrf'=>'sample']);
    check(strlen($html)>500,'Render '.$tab);
    if ($tab==='settings') check(strpos($html,'name="allow_paid"')===false && strpos($html,'id="rw-model-id"')!==false,'Model ID field without paid toggle');
    if ($tab==='generator') check(strpos($html,'max="100"')!==false && strpos($html,'Start manual queue')!==false && strpos($html,'value="short" selected')!==false,'Queue controls');
    if ($tab==='genuine') check(strpos($html,"\$('#rw-psearch').val()")!==false && strpos($html,"\$('#rw-search').val()")===false,'Genuine product search reads the copy-edit field');
    if (!empty($argv[3])) {
        preg_match_all('~<script>(.*?)</script>~s',$html,$matches);
        file_put_contents($argv[3].'/'.$tab.'.js',implode("\n",$matches[1]));
    }
}

$c->session->data['user_token']='demo';
$c->url=new class {function link($route,$args,$secure){return 'index.php?route='.$route.'&amp;'.$args;}};
// Exercise real settings posts, including manual IDs absent from the fetched list.
$c->load=new class {
    function model($route){}
    function language($route){}
    function controller($route){return '';}
    function view($route,$data){return json_encode($data);}
};
$c->document=new class {function setTitle($name){}};
$c->language=new class {function get($key){return $key;}};
$c->model_setting_event=new class {function getEventByCode($code){return ['code'=>$code];}};
$c->request->get=['tab'=>'settings'];
$settingsPost=function($action,$extra=[]) use ($c) {
    $c->request->post=$extra+['csrf'=>'test','rw_action'=>$action];
    $c->index();
    return $c->response->result;
};
$c->mode='fetch';
$list=$settingsPost('fetch_models');
check(array_keys($list['models'])===['vendor/paid','vendor/test:free'],'Explicit model fetch lists named models from user endpoint');
$settings=$settingsPost('settings',['model'=>'manual/paid-v2.1']);
check($settings['model']==='manual/paid-v2.1' && $settings['key_set'],'Save manual ID without changing key');
check($settingsPost('settings',['model'=>'openrouter/free'])['model']==='manual/paid-v2.1','Refuse automatic model on save');
$c->mode='test';
check($settingsPost('test')['connection'] && $c->payload['model']==='manual/paid-v2.1' && $c->payload['max_tokens']>=256,'Connection test uses saved paid ID');
$c->mode='test_parts';
check($settingsPost('test')['connection'] && $c->payload['model']==='manual/paid-v2.1','Connection test accepts content parts');
foreach ([
    'Bearer fixture-key',
    '"Bearer fixture-key-123"',
    "\xEF\xBB\xBFBearer fixture-key",
    "\xE2\x80\x8BBearer fixture-key",
    "Bearer\xC2\xA0fixture-key",
    "Bearer\xE2\x80\x8Bfixture-key",
    '"fixture-key"'
] as $pasted) {
    $expected = strpos($pasted, 'fixture-key-123') !== false ? 'fixture-key-123' : 'fixture-key';
    $savedKey=$settingsPost('settings',['model'=>'manual/paid-v2.1','api_key'=>$pasted]);
    check($savedKey['key_set'] && $savedKey['model']==='manual/paid-v2.1'
        && $c->model_setting_setting->settings['module_review_workspace_ai_key']===$expected,
        'Save a pasted key after stripping quotes, Bearer, and copy-paste marks');
}
$settingsPost('settings',['model'=>'manual/paid-v2.1','api_key'=>'fixture-key']);
$c->mode='polish';
$polish = new ReflectionMethod(ControllerExtensionModuleReviewWorkspace::class,'polish');
$polish->invoke($c,'Notebook',['Sample']);
check($c->payload['model']==='manual/paid-v2.1','Copy editing uses same manual selection');
$c->mode='';
check($c->run(1,['expected_model'=>'manual/paid-v2.1'])['ok'] && $c->payload['model']==='manual/paid-v2.1','Generate using saved manual ID');
$route='common/dashboard';
$data=[];
$html='<div id="content"><div class="pull-right"></div></div>';
$c->dashboardLink($route,$data,$html);
$c->dashboardLink($route,$data,$html);
check(substr_count($html,'id="rw-dashboard"')===1 && strpos($html,'&amp;user_token=demo')!==false,'Generate one dashboard link');
$c->user=new class {function hasPermission($type,$route){return false;}};
$html='<div id="content"></div>';
$c->dashboardLink($route,$data,$html);
check(strpos($html,'rw-dashboard')===false,'Hide shortcut without access');

// Execute the packaged storefront modification with the source generated by the actual controller.
$draft=end($m->drafts);
$store=new class {
    public $info,$html,$pdo,$language=1;
    function get($key){return $key==='config_language_id'?$this->language:1;}
    function getProduct($id){return $this->info;}
    function model($path){}
    function view($path,$data){return 'Native';}
    function setOutput($text){$this->html=$text;}
    function query($sql){return (object)['rows'=>$this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)];}
    function render($file,$id=1) {
        $this->request=(object)['get'=>['product_id'=>$id]];
        $page=1; $data=[];
        include $file;
        return $this->html;
    }
};
$store->config=$store->load=$store->model_catalog_product=$store->db=$store->response=$store;
$store->info=$m->getProductContext(1);
$db=$store->pdo=new PDO('sqlite::memory:');
$db->sqliteCreateFunction('SUBSTRING_INDEX',function($value,$delimiter,$n){return explode($delimiter,$value)[0];},3);
$db->exec("CREATE TABLE test_language(language_id INTEGER,code TEXT);
    INSERT INTO test_language VALUES (1,'en-gb'),(2,'fr-fr');
    CREATE TABLE test_rw_draft(draft_id INTEGER,product_id INTEGER,text TEXT,status INTEGER,language TEXT);
    CREATE TABLE test_rw_editorial(draft_id INTEGER,source_hash TEXT,published INTEGER,approved_hash TEXT);");
$text=$draft['text'].' <sample>';
$db->prepare('INSERT INTO test_rw_draft VALUES (1,?,?,0,?)')->execute([$draft['product_id'],$text,$draft['language']]);
$db->prepare('INSERT INTO test_rw_editorial VALUES (1,?,0,?)')->execute([$draft['source_hash'],hash('sha256',$text)]);
$xml=simplexml_load_file($package.'install.xml');
$file=tempnam(sys_get_temp_dir(),'rwtest-');
try {
    file_put_contents($file,"<?php\n".(string)$xml->file[2]->operation->add);
    check($store->render($file)==='Native','Keep unapproved drafts private');
    $db->exec('UPDATE test_rw_editorial SET published=1');
    $out=$store->render($file);
    check(strpos($out,'AI-generated editorial review')!==false && strpos($out,'&lt;sample&gt;')!==false,'Show approved, labeled and escaped text with matching source');
    check($store->render($file,2)==='Native','Keep approved text off a second product with the same description');
    $store->language=2;
    check($store->render($file)==='Native','Keep approved text out of other storefront languages');
    $store->language=1;
    $store->info['description'].=' changed';
    check($store->render($file)==='Native','Hide stale approved text when the product description changes');
    $store->info=$m->getProductContext(1);
    $db->exec("UPDATE test_rw_draft SET text='Edited'");
    check($store->render($file)==='Native','Require approval again after a text change');
} finally {
    unlink($file);
}

// Use the real model's duplicate check against stored draft and native review fixtures.
$duplicates = new ModelExtensionModuleReviewWorkspace(new Registry());
$duplicates->db = new class {
    public $sql;
    private $affected;
    public function query($sql) {
        $result=$this->sql->query($sql);
        $this->affected=$result->rowCount();
        return (object)['rows'=>$result->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function countAffected(){return $this->affected;}
};
$duplicates->cache = new class {public function delete($key){}};
$sql = $duplicates->db->sql = new PDO('sqlite::memory:');
$sql->sqliteCreateFunction('NOW',function(){return '2026-01-01 00:00:00';},0);
$sql->exec('CREATE TABLE test_rw_draft(draft_id INTEGER PRIMARY KEY, product_id INTEGER, text TEXT, text_hash TEXT);
    CREATE TABLE test_review(review_id INTEGER PRIMARY KEY, product_id INTEGER, text TEXT, rating INTEGER DEFAULT 0,
        status INTEGER DEFAULT 0, date_modified TEXT);');
$save = $sql->prepare('INSERT INTO test_rw_draft(product_id,text,text_hash) VALUES (?,?,?)');
$sample = 'The binding opens flat so the notebook stays steady on a desk. The ruled pages leave enough room for notes and planning.';
$reordered = 'The ruled pages leave enough room for notes and planning. The binding opens flat so the notebook stays steady on a desk.';
$save->execute([148,$sample,md5($duplicates->normalize($sample))]);
for ($i=0;$i<62;$i++) {
    $filler='Unrelated stored draft '.$i;
    $save->execute([148,$filler,md5($duplicates->normalize($filler))]);
}
check($duplicates->isDuplicate(148,$reordered),'Catch reordered wording in a draft older than the previous 60-item window');
check(!$duplicates->isDuplicate(149,$reordered),'Keep duplicate detection within the product');
check($duplicates->isDuplicate(148,strtoupper($sample)),'Match exact indexed drafts regardless of case');
$numbers='The paper size is 3.0 inches.';
$save->execute([148,$numbers,md5($duplicates->normalize($numbers))]);
check(!$duplicates->isDuplicate(148,'The paper size is 30 inches.'),'Keep differing numeric details even when the old hashes match');
$quote='The durable hardcover keeps the pages secure during storage and protects the notebook when carried between classes';
$common = $quote.'. The finish looks polished and suits an office desk.';
$different = $quote.'. The cover folds back to make sketching easier outdoors.';
$save->execute([148,$common,md5($duplicates->normalize($common))]);
check(!$duplicates->isDuplicate(148,$different,$quote),'Shared description evidence does not make distinct notes duplicates');
check($duplicates->isDuplicate(148,$common,$quote),'Catch exact wording even when it includes shared description evidence');
$sql->prepare('INSERT INTO test_review(product_id,text) VALUES (?,?)')
    ->execute([148,'The notebook is compact &amp; the paper lies flat.']);
check($duplicates->isDuplicate(148,'The notebook is compact & the paper lies flat!'),'Compare with HTML-encoded native review text');
$old='A legacy review remains searchable after the recent window moves on.';
$save->execute([148,$old,md5($duplicates->normalize($old))]);
for ($i=0;$i<101;$i++) {
    $filler='Later stored draft '.$i;
    $save->execute([148,$filler,md5($duplicates->normalize($filler))]);
}
check($duplicates->isDuplicate(148,$old),'Find legacy exact matches outside the 100-item wording window');
$save->execute([148,'=Untrusted cell',md5($duplicates->normalize('=Untrusted cell'))]);
check($duplicates->isEditorialReviewInput(148,$sample,0,false),'Recognize stored editorial text without draft metadata');
check(!$duplicates->isEditorialReviewInput(148,'The notebook fit my bag.',1,true),'Accept replacement text with a stale editorial label from a known draft');
check($duplicates->isEditorialReviewInput(148,'A different editorial.',0,true),'Honor editorial labels when the original draft is unavailable');
$sql->exec("INSERT INTO test_review(review_id,product_id,text,rating) VALUES
    (10,148,'Imported without a rating.',0),(11,148,'Imported with an original rating.',4)");
check($duplicates->setReviewStatus([10,11],1)===1
    && (int)$sql->query('SELECT status FROM test_review WHERE review_id=10')->fetchColumn()===0
    && (int)$sql->query('SELECT status FROM test_review WHERE review_id=11')->fetchColumn()===1,
    'Bulk approval publishes rated customer reviews and holds unrated rows pending');

$exporter = new ControllerExtensionModuleReviewWorkspace(new Registry());
$exporter->user = new class {public function hasPermission($type,$route){return true;}};
$exporter->load = new class {public function model($route){}};
$exporter->request = (object)['get'=>['type'=>'drafts']];
$exporter->response = new class {
    public $output;
    public function setOutput($output){$this->output=$output;}
    public function addHeader($header){}
};
$exporter->model_extension_module_review_workspace = new class {
    public $pending = [];
    public $editorials;
    public function ensureSchema(){}
    public function addLog(...$args){}
    public function getDraftsForExport($filter) {
        return [['draft_id'=>1,'product_id'=>148,'product'=>'Notebook','author'=>'Sample','rating'=>5,
            'sample_date'=>'2025-01-01','text'=>'=Untrusted cell','language'=>'en','tone'=>'casual','length'=>'short',
            'model'=>'vendor/paid','date_added'=>'2026-01-11 12:00:00']];
    }
    public function getReviews($filter,$start,$limit) {
        return [['review_id'=>2,'product_id'=>148,'product'=>'Notebook','author'=>'Actual Reviewer','rating'=>4,
            'text'=>'The notebook worked for me.','status'=>1,'date_added'=>'2026-01-12 10:00:00']];
    }
    public function productExists($id){return $id===148;}
    public function isEditorialReviewInput($id,$text,$draftId,$label){
        return $this->editorials->isEditorialReviewInput($id,$text,$draftId,$label);
    }
    public function reviewTextExists($id,$text) {
        foreach ($this->pending as $review) {
            if ($review['id']===$id && html_entity_decode($review['text'],ENT_QUOTES,'UTF-8')===$text) return true;
        }
        return false;
    }
    public function addPendingReview($id,$author,$text,$rating,$date) {
        $this->pending[]=compact('id','author','text','rating','date');
    }
};
$exporter->model_extension_module_review_workspace->editorials = $duplicates;
$exporter->export();
$csv = $exporter->response->output;
$editorialRows = fopen('php://temp', 'r+');
fwrite($editorialRows, substr($csv, 3)); // Omit the UTF-8 BOM before reading the header.
rewind($editorialRows);
check(fgetcsv($editorialRows)===['product_id','author','text','rating','date','editorial_draft_id']
    && fgetcsv($editorialRows)===['148','Sample',"'=Untrusted cell",'5','2025-01-01','1'],
    'Export requested draft fields, editorial ID, and spreadsheet-safe text');
fclose($editorialRows);
$exporter->request->get['type']='reviews';
$exporter->export();
check(strpos($exporter->response->output,'Actual Reviewer')!==false && strpos($exporter->response->output,'author,rating')!==false
    && strpos($exporter->response->output,'AI-generated editorial')===false, 'Preserve the genuine customer review export');

$import = new ReflectionMethod(ControllerExtensionModuleReviewWorkspace::class,'importGenuine');
$nativeCsv = $exporter->response->output;
$olderEditorialCsv = "draft_id,product_id,product,author,rating,text,sample_date,label\n"
    ."1,148,Notebook,Sample Alias,5,$sample,2025-06-01,SYNTHETIC - NOT A CUSTOMER REVIEW\n";
$mixedCsv = "product_id,author,text,rating,content_type\n"
    ."148,Original Reviewer,This genuine note can be imported separately.,4,genuine\n"
    ."148,Sample Alias,The lined pages leave room for notes.,5,AI-generated editorial\n";
$otherStoreEditorialCsv = "product_id,author,text,rating,date,editorial_draft_id\n"
    ."148,Sample Alias,A draft exported from another store.,5,2025-06-01,999999\n";
foreach (['current'=>$csv,'legacy'=>$olderEditorialCsv,'mixed'=>$mixedCsv,'other store'=>$otherStoreEditorialCsv] as $type=>$invalidCsv) {
    $message = '';
    try {$import->invoke($exporter,$invalidCsv);}
    catch (Exception $e) {$message=$e->getMessage();}
    check(strpos($message,'contains AI editorial drafts')!==false && !$exporter->model_extension_module_review_workspace->pending,
        'Reject '.$type.' editorial CSV before making any native writes');
}
check($import->invoke($exporter,$nativeCsv)===[1,0,[],0]
    && $exporter->model_extension_module_review_workspace->pending[0]['date']==='2026-01-12 10:00:00',
    'Reimport genuine CSV with original date_added as pending');
check($import->invoke($exporter,$nativeCsv)===[0,1,[],0],'Continue skipping duplicate genuine feedback');
check($import->invoke($exporter,"148,Original Reviewer,Another genuine review of the notebook.,4,2025-06-01\n")===[1,0,[],0]
    && $exporter->model_extension_module_review_workspace->pending[1]['date']==='2025-06-01 00:00:00',
    'Support genuine headerless CSV in documented column order');
$reusedCsv = "draft_id,product_id,text,content_type\n1,148,The notebook fit my bag.,AI-generated editorial\n";
check($import->invoke($exporter,$reusedCsv)===[1,0,[],1]
    && $exporter->model_extension_module_review_workspace->pending[2]['rating']===0
    && $exporter->model_extension_module_review_workspace->pending[2]['author']==='Anonymous',
    'Import replaced text from an old editorial layout as anonymous and unrated');
check($import->invoke($exporter,"product_id,text\n148,Great.\n")===[1,0,[],1],
    'Import text-only genuine feedback with just product ID and text');
check($import->invoke($exporter,"product id,review_text,customer_name,stars\n148,I use it for notes.,Dee,4.0\n")===[1,0,[],0],
    'Recognize common headers and spreadsheet ratings');
