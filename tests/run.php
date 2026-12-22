<?php
// Run with PHP 8.1 and an OpenCart 3.0.3.8 upload directory. No shop config or API credentials used.
if (PHP_SAPI !== 'cli' || empty($argv[1])) {
    echo "Usage: php tests/run.php OPENCART_ROOT\n";
    exit(1);
}
$oc = rtrim($argv[1], '/\\').'/';
$package = dirname(__DIR__).'/';
define('DB_PREFIX', 'test_');
foreach (array('system/engine/registry.php', 'system/engine/controller.php', 'system/library/request.php',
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

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}


class SampleGenerator extends ControllerExtensionModuleReviewWorkspace {
    public $mode = '', $sent;
    protected function apiRequest($path,$body=null) {
        if ($path==='/models') return ['data'=>[['id'=>'vendor/test:free'],['id'=>'vendor/paid']]];
        if ($this->mode==='capacity') throw new Exception('OpenRouter HTTP 429. Rate limit');
        if ($this->mode==='key') throw new Exception('OpenRouter HTTP 401. Invalid API key');
        $input = json_decode($body['messages'][1]['content'],true);
        $this->sent = $input;
        if ($body['model'] !== ($this->mode==='recover' ? 'vendor/test:free' : 'openrouter/free')) throw new RuntimeException('Expected free model');
        $items = [];
        foreach ($input['reviews_requested'] as $i=>$spec) {
            $items[] = ['ref'=>$input['product']['ref'], 'author'=>'Test',
                'text'=>'The lined pages leave space for notes '.str_repeat('a',$i), 'evidence'=>'lined pages'];
        }
        $last = count($items)-1;
        if ($this->mode==='wrong') $items[$last]['ref']='other';
        if ($this->mode==='mixed') $items[$last]['text']='A camera with a zoom lens';
        if ($this->mode==='model') $items[$last]['text']='The VX80 includes lined pages';
        if ($this->mode==='short') array_pop($items);
        if ($this->mode==='changed') $this->model_extension_module_review_workspace->desc='Changed description';
        return ['choices'=>[['message'=>['content'=>json_encode($items)]]]];
    }
    function run($count,$extra=[]) {
        unset($this->session->data['rw_last']);
        $this->request->post=$extra+['csrf'=>'test','product_id'=>1,'count'=>$count,'batch_id'=>'abcdef1234'];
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
$c->model_setting_setting=new class {function getSetting($group){return [$group.'_model'=>'vendor/paid',$group.'_key'=>'fixture-key'];}};
$c->response=new class {public $result; function addHeader($h){} function setOutput($s){$this->result=json_decode($s,true);}};
$m=new class {
    public $drafts=[], $desc='&lt;p&gt;Notebook with lined pages&lt;/p&gt;';
    function ensureSchema(){}
    function getProductContext($id){return ['name'=>'Notebook','model'=>'N','description'=>$id===1?$this->desc:'Another description'];}
    function addLog(...$args){}
    function isDuplicate($id,$text){return false;}
    function addDraft($draft){$this->drafts[]=$draft;}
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
foreach (['wrong','mixed','model','short','changed'] as $mode) {
    $c->mode=$mode;
    check(!$c->run(3)['ok'] && !$m->drafts,'Reject entire response: '.$mode);
}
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
$c->mode='capacity';
$failure=$c->run(1);
check($failure['retry'] && $failure['wait']===30,'Back off on 429');
check(!$c->run(1,['attempt'=>2])['retry'],'Stop after third attempt');
$c->mode='key';
check(!$c->run(1)['retry'],'Do not retry invalid key');
check(isset($c->session->data['rw_health']['until']['vendor/test:free']), 'Failed named route enters cooldown');
unset($c->session->data['rw_health']);
$c->mode='recover';
check($c->run(1,['attempt'=>1])['route']==='vendor/test:free','Recover via discovered free model');
check($c->run(1)['route']==='vendor/test:free','Reuse healthy model');
$twig=new Twig\Environment(new Twig\Loader\FilesystemLoader($package.'upload/admin/view/template'), ['autoescape'=>false]);
foreach (['dashboard','generator','drafts','reviews','genuine','settings','logs'] as $tab) {
    $html=$twig->render('extension/module/review_workspace.twig',['tab'=>$tab,'max_per_product'=>5,'key_set'=>true,'can_modify'=>true,'token'=>'sample','csrf'=>'sample']);
    check(strlen($html)>500,'Render '.$tab);
    if ($tab==='generator') check(strpos($html,'max="100"')!==false && strpos($html,'Start manual queue')!==false,'Queue controls');
    if (!empty($argv[3])) {
        preg_match_all('~<script>(.*?)</script>~s',$html,$matches);
        file_put_contents($argv[3].'/'.$tab.'.js',implode("\n",$matches[1]));
    }
}

$c->session->data['user_token']='demo';
$c->url=new class {function link($route,$args,$secure){return 'index.php?route='.$route.'&amp;'.$args;}};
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
