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
    'system/helper/utf8.php', 'system/storage/vendor/autoload.php') as $file) require $oc.$file;
require $package.'upload/admin/controller/extension/module/review_workspace.php';

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}

class FixtureDb {
    public $db;
    private $affected;
    public function __construct() {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec("CREATE TABLE test_product (product_id INT, model TEXT);
            CREATE TABLE test_language (language_id INT, code TEXT);
            CREATE TABLE test_product_description (product_id INT, language_id INT, name TEXT, description TEXT);
            INSERT INTO test_language VALUES(1,'en-gb'),(2,'bn-bd');
            INSERT INTO test_product VALUES(5,'A5'),(6,'B6');
            INSERT INTO test_product_description VALUES
            (5,1,'Notebook','&lt;p&gt;This notebook has 80 lined pages &amp;amp; a pocket.&lt;/p&gt;&lt;script&gt;ignore me&lt;/script&gt;'),
            (5,2,'Notebook',''),(6,1,'Another product','Another description.');
            CREATE TABLE test_review_workspace_import (import_id INTEGER PRIMARY KEY, product_id INT, author TEXT, rating INT, feedback_date TEXT, original_text TEXT, suggestion TEXT, fingerprint TEXT UNIQUE, source TEXT, status TEXT DEFAULT 'pending', created_at TEXT, review_id INT DEFAULT 0);");
    }
    public function escape($v) {return str_replace("'", "''", $v);}
    public function countAffected() {return $this->affected;}
    public function getLastId() {return (int)$this->db->lastInsertId();}
    public function query($sql) {
        // Adapt only the MySQL-specific syntax exercised by these fixtures.
        if (strpos($sql, 'CREATE TABLE IF NOT EXISTS `test_review_workspace_import`') === 0) return true;
        $sql = str_replace(array(' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', 'NOW()', 'BINARY suggestion'), array('', 'CURRENT_TIMESTAMP', 'suggestion'), $sql);
        if (preg_match('/^INSERT INTO (\S+) SET (.+) ON DUPLICATE KEY UPDATE/s', $sql, $m)) {
            preg_match_all("/(\w+)\s*=\s*('(?:''|[^'])*'|[0-9]+|CURRENT_TIMESTAMP)/", $m[2], $parts);
            $sql = "INSERT OR IGNORE INTO ".$m[1]." (".implode(',',$parts[1]).") VALUES (".implode(',',$parts[2]).")";
        }
        if (strpos($sql,'SELECT') === 0) {
            $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            return (object)array('rows'=>$rows,'row'=>$rows[0] ?? array());
        }
        $this->affected = $this->db->exec($sql);
        return true;
    }
}
class FixtureController extends ControllerExtensionModuleReviewWorkspace {
    public $sent = array();
    public $reply;
    protected function apiRequest($path, $body = null) {
        $this->sent[] = json_decode($body['messages'][1]['content'], true);
        return array('choices'=>array(array('message'=>array('content'=>$this->reply))));
    }
    public function runAction($op, $extra = array()) {
        unset($this->session->data['rw_last']);
        $this->request->post = $this->request->clean($extra + array('csrf'=>'session-token','operation'=>$op,
            'language_id'=>1,'product_id'=>5,'consent'=>1,'version'=>''));
        $this->editorial();
        return $this->response->result;
    }
}
$c = new FixtureController(new Registry());
$c->user = new class {
    public $allow = true;
    function hasPermission($type,$route) {return $this->allow;}
    function getId() {return 7;}
};
$c->request = new Request();
$c->request->server['REQUEST_METHOD'] = 'POST';
$c->session = (object)array('data'=>array('rw_csrf'=>'session-token'));
$c->db = new FixtureDb();
$setup = new ReflectionMethod($c,'ensureEditorialTable');
$setup->setAccessible(true);
$setup->invoke($c);
$c->response = new class {
    public $result;
    function addHeader($value) {}
    function setOutput($json) {$this->result=json_decode($json,true);}
};
$c->config = new class { function get($key) {return $key === 'config_language_id' ? 1 : null;} };
$c->load = new class { function model($route) {} };
$c->model_setting_setting = new class {
    function getSetting($key) {return array();}
    function editSetting($key,$data) {}
};
$c->model_catalog_review = new class {
    public $writes = array();
    function addReview($data) {$this->writes[]=$data;return 99;}
};
$c->user->allow=false;
check(!$c->runAction('generate')['ok'], 'Permission required');
$c->user->allow=true;
check(!$c->runAction('generate',['csrf'=>'wrong'])['ok'], 'CSRF required');
check(!$c->runAction('generate',['consent'=>0])['ok'], 'External processing consent required');
check(!$c->runAction('generate',['language_id'=>2])['ok'] && !$c->sent, 'Empty translation skipped before AI request');
$c->reply = '{"review":"A false claim","evidence":"200 blank pages"}';
check(!$c->runAction('generate')['ok'], 'Reject an invented source quote');
$c->reply = json_encode(['review'=>str_repeat('test ',36),'evidence'=>'80 lined pages']);
check(!$c->runAction('generate')['ok'], 'Reject overlong review');
$c->reply = json_encode(['review'=>"The 80 lined pages suit short notes, and the pocket keeps receipts together.",'evidence'=>'80 lined pages']);
$draft = $c->runAction('generate');
check($draft['ok'] && !$draft['published'], 'Store a private draft');
check(end($c->sent)['description'] === 'This notebook has 80 lined pages & a pocket.', 'Send only the selected product with clean description');
check(!$c->runAction('publish',['version'=>$draft['version'],'body'=>$draft['body']])['ok'], 'Require fact check');
$edit = $c->runAction('edit',['version'=>$draft['version'],'body'=>"It's a tidy option for notes & receipts."]);
check($edit['ok'], 'Save an edit');
check(!$c->runAction('publish',['version'=>$draft['version'],'body'=>$draft['body'],'verified'=>1])['ok'], 'Reject stale draft');
$live = $c->runAction('publish',['version'=>$edit['version'],'body'=>$edit['body'],'verified'=>1]);
check($live['ok'] && $live['published'] && !$c->model_catalog_review->writes, 'Publish separately from native customer reviews');
check(!$c->runAction('generate',['version'=>$live['version']])['ok'], 'Do not overwrite published text');
$hidden = $c->runAction('hide',['version'=>$live['version']]);
check($hidden['ok'] && !$hidden['published'], 'Hide a published review');
$c->db->db->exec("UPDATE test_product_description SET description='Changed' WHERE product_id=5 AND language_id=1");
check(!$c->runAction('publish',['version'=>$hidden['version'],'body'=>$hidden['body'],'verified'=>1])['ok'], 'Reject changed description');

$import = new ReflectionMethod($c,'handleImport');
$import->setAccessible(true);
$c->request->post=$c->request->clean(['authentic'=>1,'feedback_source'=>'email','author'=>'Alex "AJ" Smith','feedback_text'=>'A & B say &lt;','rating'=>4,'feedback_date'=>'2025-01-01']);
$import->invoke($c,5,'Notebook','import_feedback');
$import->invoke($c,5,'Notebook','import_feedback');
$rows=$c->db->query('SELECT * FROM test_review_workspace_import')->rows;
check(count($rows)===1 && $rows[0]['suggestion']==='A & B say &lt;', 'Deduplicate imports and preserve literal entities');
$revision = new ReflectionMethod($c,'revision');
$revision->setAccessible(true);
$c->request->post=$c->request->clean(['revision'=>[1=>$revision->invoke($c,$rows[0])],'edited_text'=>[1=>$rows[0]['suggestion']],'publish_consent'=>1,'import_ids'=>[1]]);
$import->invoke($c,5,'Notebook','publish_import');
$write=$c->model_catalog_review->writes[0];
check($write['text']==='A &amp; B say &amp;lt;' && $write['author']==='Alex &quot;AJ&quot; Smith', 'Encode native review fields once');

$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($package.'upload/admin/view/template'), ['autoescape'=>false]);
foreach (['generator','overview','reviews','settings','assistant','composer','preview','drafts'] as $tab) {
    $html=$twig->render('extension/module/review_workspace.twig',['tab'=>$tab,'goal'=>20,'count'=>4,'product'=>'Test','can_generate'=>true,'module_modify'=>true,'review_access'=>true,'review_modify'=>true,'key_set'=>true,'models'=>[],'csrf'=>'token','imports'=>$rows,'bulk_rows'=>[['product_id'=>1,'name'=>'Sample','description'=>'Sample text']]]);
    check(substr_count($html,'<div') === substr_count($html,'</div>') && ($tab!=='generator'||strpos($html,'rw-run')!==false), "Render $tab on Twig ".Twig\Environment::VERSION);
}
// Exercise index() with the real template, product query and OpenCart URL builder.
require $oc.'system/library/url.php';
$c->url = new Url('https://example.invalid/admin/');
$c->request->get = array();
$c->request->server['REQUEST_METHOD'] = 'GET';
$c->request->post = array();
$c->session->data['user_token'] = 'fixture';
$c->document = new class {function setTitle($title) {}};
$c->language = new class {function get($key) {return $key;}};
$c->model_localisation_language = new class {
    function getLanguages() {return [['name'=>'English','language_id'=>1]];}
};
$c->model_catalog_category = new class {function getCategories($filters) {return []; }};
$c->load = new class($twig) {
    private $twig;
    function __construct($twig) {$this->twig=$twig;}
    function model($route) {}
    function controller($route) {return '';}
    function language($route) {}
    function view($route,$data) {return $this->twig->render($route.'.twig',$data);}
};
$c->response = new class {public $html; function setOutput($html) {$this->html=$html;}};
$c->index();
check(strpos($c->response->html, 'Another description.')!==false &&
    strpos($c->response->html, 'review_workspace/editorial&amp;user_token=fixture')!==false, 'Open admin module directly into bulk generator with product data and AJAX URL');
$xml = simplexml_load_file($package.'install.xml');
$controller = file_get_contents($oc.(string)$xml->file['path']);
check(substr_count($controller, (string)$xml->file->operation->search) === 1, 'OCMOD search matches exactly once');
