<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';

class cms {
    public array $config;
    public array $sections = [];
    public string $currentSection = 'thoughts';
    public string $script_path = '';
    public bool $isAdmin = false;
    public bool $isAuthed = false;
    public string $username = '';
    private ?string $filename = null;
    private const TYPES = ['post','html','txt','jpg','jpeg','png','gif','webp','mp3','mp4','wav','ogg','webm','pdf','zip'];

    public function __construct() {
        chdir(__DIR__);
        startSecureSession();
        $configFile = getenv('CMS_CONFIG') ?: __DIR__ . '/config.ini';
        $this->config = is_file($configFile) ? parse_ini_file($configFile, true, INI_SCANNER_RAW) : [];
        if (empty($this->config['site']['admin_password_hash'])) failRequest(503, 'Run php tools/setup.php from a terminal to configure the CMS.');
        $this->script_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (!is_string($path)) failRequest(400, 'Invalid URL.');
        if ($this->script_path !== '' && str_starts_with($path, $this->script_path . '/')) $path = substr($path, strlen($this->script_path));
        $parts = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
        if (count($parts) > 2) failRequest(404, 'Not found.');
        $parts = array_map('rawurldecode', $parts);
        foreach ($parts as $part) if (str_contains($part, '/') || str_contains($part, '\\') || str_contains($part, "\0") || str_starts_with($part, '.')) failRequest(404, 'Not found.');
        $this->currentSection = $parts[0] ?? 'thoughts';
        if ($this->currentSection === 'index.php') $this->currentSection = 'thoughts';
        $this->filename = $parts[1] ?? null;
        foreach (glob(__DIR__ . '/_*', GLOB_ONLYDIR) as $directory) {
            $name = substr(basename($directory), 1);
            if (is_link($directory) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $name)) continue;
            $meta = is_file($directory . '/section.ini') ? parse_ini_file($directory . '/section.ini', false, INI_SCANNER_RAW) : [];
            $this->sections[$name] = ['path'=>realpath($directory), 'name'=>$meta['name'] ?? ucfirst($name), 'order'=>(int)($meta['order'] ?? 100)];
        }
        uasort($this->sections, fn($a, $b) => $a['order'] <=> $b['order']);
        $version = hash('sha256', $this->config['site']['admin_password_hash']);
        $this->isAdmin = !empty($_SESSION['admin']) && ($_SESSION['credential_version'] ?? '') === $version;
        $this->isAuthed = $this->isAdmin || (($_SESSION['authenticated_until'] ?? 0) > time());
        $this->username = $this->isAdmin ? ($this->config['site']['adminuser'] ?? 'Admin') : ($_SESSION['username'] ?? '');
        if ($this->currentSection === 'captcha') $this->captcha();
        if ($this->currentSection === 'auth') $this->authenticate();
        foreach (['adminLogin','adminLogout','addComment'] as $action) {
            if (isset($_GET[$action]) || isset($_POST[$action])) {
                requireMutation();
                $value = $_POST[$action] ?? [];
                if (!is_array($value)) $value = [];
                if ($action === 'adminLogin') $this->login($value);
                if ($action === 'adminLogout') $this->logout();
                if ($action === 'addComment') $this->addComment($value);
            }
        }
        if (isset($_GET['redirect']) || isset($_POST['redirect'])) failRequest(400, 'Unsupported operation.');
        if ($this->currentSection !== 'admin' && !isset($this->sections[$this->currentSection])) failRequest(404, 'Not found.');
        if (isset($_GET['getComments'])) jsonResponse($this->comments($this->contentFile()));
        if ($this->filename !== null) $this->serveFile($this->contentFile());
    }
    private function contentFile(): string {
        $base = $this->sections[$this->currentSection]['path'] ?? null;
        $name = $this->filename;
        if (!$base || !$name || basename($name) !== $name || str_contains($name, '\\') || str_contains($name, ':') || str_starts_with($name, '.')) failRequest(404, 'Not found.');
        $path = $base . DIRECTORY_SEPARATOR . $name;
        $resolved = realpath($path);
        if (!$resolved || !is_file($resolved) || is_link($path) || dirname($resolved) !== $base || !in_array(strtolower(pathinfo($resolved, PATHINFO_EXTENSION)), self::TYPES, true)) failRequest(404, 'Not found.');
        return $resolved;
    }
    private function login(array $input): never {
        rateLimit('login', 5, 900);
        $password = $input['password'] ?? '';
        if (!is_string($password) || strlen($password) > 1024 || !password_verify($password, $this->config['site']['admin_password_hash'])) failRequest(401, 'Invalid login.');
        session_regenerate_id(true);
        $_SESSION = ['admin'=>true, 'credential_version'=>hash('sha256', $this->config['site']['admin_password_hash']), 'created'=>time(), 'seen'=>time(), 'csrf'=>bin2hex(random_bytes(32))];
        header('Location: ' . $this->script_path . '/admin', true, 303); exit;
    }
    private function logout(): never {
        $_SESSION = []; session_destroy();
        $params = session_get_cookie_params();
        setcookie(session_name(), '', ['expires'=>time()-3600, 'path'=>'/', 'secure'=>$params['secure'], 'httponly'=>true, 'samesite'=>'Strict']);
        header('Location: ' . $this->script_path . '/admin', true, 303); exit;
    }
    private function captcha(): never {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') failRequest(405, 'Use GET.');
        rateLimit('captcha', 20, 60);
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyz'; $answer = '';
        for ($i=0; $i<6; $i++) $answer .= $alphabet[random_int(0, strlen($alphabet)-1)];
        $id = $_GET['challenge'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)) {
            http_response_code(400);
            exit('Reload the page to get a new challenge.');
        }
        // Allow several tabs without letting refreshes grow the session indefinitely.
        $active = $_SESSION['challenges'] ?? [];
        if (isset($active[$id])) {
            http_response_code(409);
            exit('Request a new image.');
        }
        $active = array_filter($active, fn($entry) => $entry['expires'] > time());
        $active[$id] = ['answer' => $answer, 'expires' => time() + 300];
        $_SESSION['challenges'] = array_slice($active, -8, null, true);
        header('Cache-Control: no-store');
        $image = imagecreatetruecolor(160, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, 235, 235, 235));
        imagestring($image, 5, 20, 12, implode(' ', str_split($answer)), imagecolorallocate($image, 20, 20, 20));
        header('Content-Type: image/png'); imagepng($image); imagedestroy($image); exit;
    }
    private function verifyCaptcha(): string {
        $id = $_POST['challenge'] ?? '';
        if (!is_string($id)) return 'Refresh the image and try again.';
        $challenge = $_SESSION['challenges'][$id] ?? null;
        unset($_SESSION['challenges'][$id]);
        if (!$challenge || $challenge['expires'] <= time()) return 'This image expired. Try the new image.';
        $response = $_POST['captcha'] ?? '';
        if (!is_string($response)) return 'Enter the characters shown.';
        $response = strtolower(preg_replace('/\s+/', '', $response));
        if (!hash_equals($challenge['answer'], $response)) return 'Those characters didn’t match. Try the new image.';
        return '';
    }
    private function authenticate(): never {
        requireMutation(); rateLimit('captcha-answer', 10, 300);
        $name = $_POST['username'] ?? '';
        if (!is_string($name)) failRequest(400, 'Enter your name.');
        $name = trim($name);
        if ($name === '' || strlen($name)>80 || strcasecmp($name, $this->config['site']['adminuser'] ?? 'Admin')===0) failRequest(400, 'Choose a different name (1-80 bytes). The admin name is reserved.');
        $error = $this->verifyCaptcha();
        if ($error !== '') failRequest(403, $error);
        session_regenerate_id(true);
        $_SESSION['username'] = $name; $_SESSION['authenticated_until'] = time()+1800;
        jsonResponse(['username'=>$name]);
    }
    private function commentPath(string $file): string { return privateDirectory() . '/comments-' . hash('sha256', $file) . '.json'; }
    private function legacyComments(string $file): array {
        $result = []; $path = $file . '.meta';
        if (!is_file($path) || is_link($path) || filesize($path)>1048576) return [];
        $meta = parse_ini_file($path, true, INI_SCANNER_RAW);
        foreach (array_slice($meta['comments'] ?? [], -1000) as $entry) {
            if (!is_string($entry)) continue;
            parse_str($entry, $row);
            if (!is_string($row['author'] ?? null) || !is_string($row['text'] ?? null)) continue;
            $result[] = ['author'=>substr($row['author'],0,80), 'text'=>substr($row['text'],0,4000), 'ts'=>(int)($row['ts'] ?? 0)];
        }
        return $result;
    }
    private function comments(string $file): array {
        $path = $this->commentPath($file);
        $rows = is_file($path) ? json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR) : $this->legacyComments($file);
        return array_map(fn($r) => ['author'=>(string)$r['author'], 'text'=>(string)$r['text'], 'ts'=>(int)$r['ts']], $rows);
    }
    private function addComment(array $input): never {
        if (!$this->isAuthed) failRequest(403, 'Authenticate before commenting.');
        $file = $this->contentFile(); $text = $input['text'] ?? '';
        if (!is_string($text) || trim($text)==='' || strlen($text)>4000) failRequest(400, 'Comments must contain 1–4000 bytes.');
        rateLimit('comment', 5, 60);
        $path = $this->commentPath($file); $legacy = $this->legacyComments($file);
        $saved = updateJson($path, function (&$rows) use ($text, $legacy, $path) {
            if (!is_file($path)) $rows = $legacy;
            if (count($rows)>=1000) return false;
            $rows[] = ['author'=>$this->username, 'text'=>trim($text), 'ts'=>time()]; return true;
        });
        if (!$saved) failRequest(409, 'Comment limit reached for this post.');
        jsonResponse(['ok'=>true]);
    }
    private function serveFile(string $file): never {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (isset($_GET['width']) || isset($_GET['height'])) {
            if (!in_array($ext,['jpg','jpeg','png','gif','webp'],true) || ($_GET['width'] ?? '')!=='200' || ($_GET['height'] ?? '')!=='150') failRequest(400, 'Only 200 × 150 thumbnails are supported.');
            rateLimit('thumbnail',60,60);
            $info = getimagesize($file);
            if (!$info || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>12000000 || filesize($file)>10485760) failRequest(413, 'Image is too large for a thumbnail.');
            $source = imagecreatefromstring(file_get_contents($file));
            if (!$source) failRequest(415, 'Unsupported image.');
            $target = imagecreatetruecolor(200,150);
            $scale = max(200/$info[0],150/$info[1]); $cw=(int)round(200/$scale); $ch=(int)round(150/$scale);
            imagecopyresampled($target,$source,0,0,(int)(($info[0]-$cw)/2),(int)(($info[1]-$ch)/2),200,150,$cw,$ch);
            header('Content-Type: image/jpeg'); imagejpeg($target); imagedestroy($source); imagedestroy($target); exit;
        }
        $types=['post'=>'text/plain','html'=>'text/plain','txt'=>'text/plain','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','mp3'=>'audio/mpeg','mp4'=>'video/mp4','wav'=>'audio/wav','ogg'=>'audio/ogg','webm'=>'video/webm','pdf'=>'application/pdf','zip'=>'application/zip'];
        header('Content-Type: '.$types[$ext]);
        if (in_array($ext,['pdf','zip'],true)) header('Content-Disposition: attachment');
        session_write_close(); readfile($file); exit;
    }
    public function echoMenu(): void {
        echo '<ul id="mainmenu">';
        foreach ($this->sections as $name=>$section) echo '<li id="mainmenuitem"><a href="'.h($this->script_path.'/'.rawurlencode($name)).'">'.h($section['name']).'</a></li>';
        echo '</ul>';
    }
    public function echoSectionList(): void {
        if ($this->currentSection==='admin') {
            echo '<form method="post" action="'.h($this->script_path.'/admin').'"><input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';
            if ($this->isAdmin) echo '<p>Signed in as administrator.</p><button name="adminLogout" value="1">Log out</button>';
            else echo '<label>Password <input type="password" name="adminLogin[password]" autocomplete="current-password" required maxlength="1024"></label><button>Log in</button>';
            echo '</form>'; return;
        }
        echo '<h1>'.h($this->sections[$this->currentSection]['name']).'</h1><div id="authInfo"></div><ul id="sectionContent">';
        $files=[];
        foreach (scandir($this->sections[$this->currentSection]['path']) as $name) {
            $file=$this->sections[$this->currentSection]['path'].DIRECTORY_SEPARATOR.$name;
            if (str_starts_with($name,'.') || !is_file($file) || is_link($file) || !in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),self::TYPES,true)) continue;
            $meta=is_file($file.'.meta') && !is_link($file.'.meta') && filesize($file.'.meta')<1048576 ? parse_ini_file($file.'.meta',true,INI_SCANNER_RAW) : [];
            $files[]=['name'=>$name,'path'=>$file,'meta'=>$meta,'order'=>(int)($meta['order'] ?? filemtime($file))];
        }
        usort($files,fn($a,$b)=>$b['order']<=>$a['order']);
        foreach ($files as $i=>$item) {
            $url=$this->script_path.'/'.rawurlencode($this->currentSection).'/'.rawurlencode($item['name']);
            $ext=strtolower(pathinfo($item['name'],PATHINFO_EXTENSION));
            echo '<li class="sectionItem '.($i%2?'odd':'even').'" data-url="'.h($url).'"><h2>'.h($item['meta']['title'] ?? $item['name']).'</h2>';
            if (in_array($ext,['post','html'],true)) {
                // Trusted site-owner content; comment endpoints never write these files.
                echo '<div class="postContent">'.file_get_contents($item['path']).'</div>';
            } elseif ($ext==='txt') echo '<pre>'.h(file_get_contents($item['path'],false,null,0,10000)).'</pre>';
            elseif (in_array($ext,['jpg','jpeg','png','gif','webp'],true)) echo '<img src="'.h($url).'?width=200&amp;height=150" alt="'.h($item['meta']['title'] ?? $item['name']).'">';
            elseif (in_array($ext,['mp3','wav','ogg'],true)) echo '<audio controls preload="none" src="'.h($url).'"></audio>';
            elseif (in_array($ext,['mp4','webm'],true)) echo '<video controls preload="none" src="'.h($url).'"></video>';
            if (!empty($item['meta']['description'])) echo '<p>'.h($item['meta']['description']).'</p>';
            echo '<p><a href="'.h($url).'">Direct link</a></p><button type="button" class="showComments">Comments</button><div class="comments" hidden></div></li>';
        }
        echo '</ul>';
    }
}
try { $cms=new cms(); }
catch (Throwable $error) { error_log('CMS request failed: '.$error->getMessage()); failRequest(500,'The request could not be completed. Check the server log.'); }
